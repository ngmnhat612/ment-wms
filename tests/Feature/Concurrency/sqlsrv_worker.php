<?php

declare(strict_types=1);

/**
 * Parallel worker executed via proc_open() by SqlServerConcurrencyFixTest.
 * Runs real Laravel services against the live SQL Server connection configured in .env.
 */

use App\Enums\InventoryCheckScope;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockRequest\StockInRequest;
use App\Models\Stocktake\InventoryCheck;
use App\Repositories\Contracts\Master\UomRepositoryInterface;
use App\Repositories\Contracts\StockMovement\StockReceiptRepositoryInterface;
use App\Services\Inventory\StockService;
use App\Services\Master\AccountService;
use App\Services\Master\CategoryService;
use App\Services\Master\EmployeeService;
use App\Services\Master\LocationService;
use App\Services\Master\ProductService;
use App\Services\Permission\PermissionOverrideService;
use App\Services\Permission\RoleDefaultService;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use App\Services\StockRequest\StockInRequestService;
use App\Services\Stocktake\InventoryCheckService;
use App\Services\Stocktake\InventoryFreezeService;
use App\Services\Stocktake\StockAdjustmentService;
use App\Support\SubmissionToken;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$payloadRaw = $argv[1] ?? null;
if (! $payloadRaw) {
    fwrite(STDERR, "Missing JSON payload argument\n");
    exit(2);
}

$payload = json_decode(base64_decode($payloadRaw, true) ?: $payloadRaw, true);
if (! is_array($payload)) {
    fwrite(STDERR, "Invalid JSON payload\n");
    exit(2);
}

$app = require dirname(__DIR__, 3).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Force real SQL Server connection regardless of phpunit env defaults
if (DB::getDriverName() !== 'sqlsrv') {
    echo json_encode([
        'ok' => false,
        'error' => 'Worker is not connected to sqlsrv (driver='.DB::getDriverName().')',
        'class' => 'RuntimeException',
        'sqlstate' => null,
    ]);
    exit(0);
}

// Optional file-based barrier to align both workers to the same millisecond
if (! empty($payload['barrier_ready']) && ! empty($payload['barrier_go'])) {
    file_put_contents($payload['barrier_ready'], (string) getmypid());
    $deadline = microtime(true) + 10.0;
    while (! is_file($payload['barrier_go']) && microtime(true) < $deadline) {
        usleep(5000);
    }
}

if (! empty($payload['auth_account_id'])) {
    $acc = Account::query()->with('employee.department', 'roles')->find((int) $payload['auth_account_id']);
    if ($acc) {
        Auth::setUser($acc);
    }
}

$action = (string) ($payload['action'] ?? '');

try {
    $result = match ($action) {
        'rc01_relocate' => [
            'affected' => app(StockService::class)->relocate($payload['params']),
        ],
        'rc02_receipt_approve' => (function () use ($payload): array {
            $receipt = StockReceipt::findOrFail((int) $payload['receipt_id']);
            app(StockReceiptService::class)->approve($receipt);

            return ['status' => $receipt->fresh()->status->value];
        })(),
        'rc02_stocktake_start' => (function () use ($payload): array {
            $check = InventoryCheck::findOrFail((int) $payload['check_id']);
            app(InventoryCheckService::class)->start($check);

            return ['status' => $check->fresh()->status->value];
        })(),
        'rc03_issue_complete' => (function () use ($payload): array {
            $issue = StockIssue::findOrFail((int) $payload['issue_id']);
            app(StockIssueService::class)->complete($issue);

            return ['status' => $issue->fresh()->status->value];
        })(),
        'rc03_issue_create' => (function () use ($payload): array {
            $issue = app(StockIssueService::class)->create($payload['header'], $payload['lines']);

            return ['issue_id' => $issue->id, 'code' => $issue->code];
        })(),
        'rc03_receipt_cancel' => (function () use ($payload): array {
            $receipt = StockReceipt::findOrFail((int) $payload['receipt_id']);
            app(StockReceiptService::class)->cancel($receipt);

            return ['status' => $receipt->fresh()->status->value];
        })(),
        'rc04_employee_delete' => (function () use ($payload): array {
            $emp = Employee::findOrFail((int) $payload['employee_id']);
            app(EmployeeService::class)->delete($emp);

            return ['deleted' => true];
        })(),
        'rc04_account_update' => (function () use ($payload): array {
            $acc = Account::findOrFail((int) $payload['account_id']);
            $updated = app(AccountService::class)->update($acc, $payload['data']);

            return ['account_id' => $updated->id, 'lock_version' => (int) $updated->lock_version];
        })(),
        'rc05_receipt_create_serial' => (function () use ($payload): array {
            $receipt = app(StockReceiptService::class)->create($payload['header'], $payload['lines']);
            $detail = $receipt->details()->first();

            return [
                'receipt_id' => $receipt->id,
                'lot_id' => $detail?->lot_id,
                'serial_id' => $detail?->serial_id,
            ];
        })(),
        'rc07_location_reparent' => (function () use ($payload): array {
            $loc = Location::findOrFail((int) $payload['location_id']);
            $updated = app(LocationService::class)->update($loc, $payload['data']);

            return ['id' => $updated->id, 'parent_id' => $updated->parent_id];
        })(),
        'rc09_generate_codes' => (function () use ($payload): array {
            $repo = app(StockReceiptRepositoryInterface::class);
            $codes = [];
            $count = (int) ($payload['count'] ?? 5);
            for ($i = 0; $i < $count; $i++) {
                $codes[] = $repo->generateCode();
            }

            return ['codes' => $codes];
        })(),
        'rc09_receipt_create_autolot' => (function () use ($payload): array {
            $receipt = app(StockReceiptService::class)->create($payload['header'], $payload['lines']);
            $detail = $receipt->details()->first();

            return [
                'receipt_id' => $receipt->id,
                'lot_id' => $detail?->lot_id,
                'lot_number' => $detail?->lot_number_snapshot,
            ];
        })(),
        'rc10_consume_token' => [
            'consumed' => SubmissionToken::consume((string) $payload['token']),
        ],
        'rc11_uom_find_or_create' => (function () use ($payload): array {
            $uom = app(UomRepositoryInterface::class)->findOrCreateByName((string) $payload['name']);

            return ['id' => $uom->id, 'name' => $uom->name];
        })(),
        'rc12_role_default_save' => (function () use ($payload): array {
            $actor = Account::findOrFail((int) $payload['actor_id']);
            $role = Role::findByName((string) $payload['role_name'], 'web');
            $dept = Department::findOrFail((int) $payload['department_id']);
            app(RoleDefaultService::class)->save($actor, $role, $dept, $payload['permissions'], 'sqlsrv concurrency test');

            return ['saved' => true];
        })(),
        'rc12_rc27_override_apply' => (function () use ($payload): array {
            if (! empty($payload['forget_cache'])) {
                app(PermissionRegistrar::class)->forgetCachedPermissions();
            }
            $actor = Account::findOrFail((int) $payload['actor_id']);
            $target = Account::findOrFail((int) $payload['target_id']);
            app(PermissionOverrideService::class)->apply($actor, $target, $payload['overrides'], 'sqlsrv concurrency test');

            return ['applied' => true];
        })(),
        'rc13_in_request_complete' => (function () use ($payload): array {
            $req = StockInRequest::findOrFail((int) $payload['request_id']);
            app(StockInRequestService::class)->complete($req);

            return ['status' => $req->fresh()->status->value];
        })(),
        'rc14_check_create' => (function () use ($payload): array {
            $check = app(InventoryCheckService::class)->create($payload['header'], $payload['location_ids'] ?? []);

            return ['check_id' => $check->id, 'code' => $check->code];
        })(),
        'rc14_freeze' => (function () use ($payload): array {
            $check = InventoryCheck::findOrFail((int) $payload['check_id']);
            $freeze = app(InventoryFreezeService::class)->freeze(
                $check,
                (int) ($payload['scope'] ?? InventoryCheckScope::EntireWarehouse->value),
                $payload['location_ids'] ?? []
            );

            return ['freeze_id' => $freeze->id];
        })(),
        'rc15_create_variant' => (function () use ($payload): array {
            $variant = app(ProductService::class)->createVariant($payload['data']);

            return ['id' => $variant->id, 'code' => $variant->code];
        })(),
        'rc06_category_delete' => (function () use ($payload): array {
            $category = Category::findOrFail((int) $payload['category_id']);
            app(CategoryService::class)->delete($category);

            return ['deleted' => true];
        })(),
        'rc06_product_delete' => (function () use ($payload): array {
            $product = Product::findOrFail((int) $payload['product_id']);
            app(ProductService::class)->delete($product);

            return ['deleted' => true];
        })(),
        'rc16_decrease_then_increase' => (function () use ($payload): array {
            $stockService = app(StockService::class);
            $stockService->decrease($payload['decrease_params']);
            $afterDecrease = (int) DB::table('lots')->where('id', $payload['lot_id'])->value('status');
            $stockService->increase($payload['increase_params']);
            $afterIncrease = (int) DB::table('lots')->where('id', $payload['lot_id'])->value('status');

            return [
                'lot_status_after_decrease' => $afterDecrease,
                'lot_status_after_increase' => $afterIncrease,
            ];
        })(),
        'rc19_adjustment_override' => (function () use ($payload): array {
            $check = InventoryCheck::findOrFail((int) $payload['check_id']);
            $adj = app(StockAdjustmentService::class)->create(
                $check,
                $payload['header'],
                $payload['detail_ids'],
                [],
                [],
                $payload['actual_qty'] ?? [],
                $payload['actual_location_id'] ?? []
            );

            return ['adjustment_id' => $adj->id];
        })(),
        'rc18_employee_update' => (function () use ($payload): array {
            $emp = Employee::findOrFail((int) $payload['employee_id']);
            $updated = app(EmployeeService::class)->update(
                $emp,
                $payload['data'],
                isset($payload['expected_version']) ? (int) $payload['expected_version'] : null
            );

            return ['id' => $updated->id, 'lock_version' => (int) $updated->lock_version];
        })(),
        default => throw new InvalidArgumentException("Unknown action: {$action}"),
    };

    echo json_encode([
        'ok' => true,
        'result' => $result,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $sqlstate = null;
    if ($e instanceof PDOException || method_exists($e, 'getCode')) {
        $sqlstate = (string) $e->getCode();
    }
    echo json_encode([
        'ok' => false,
        'error' => $e->getMessage(),
        'class' => $e::class,
        'sqlstate' => $sqlstate,
    ], JSON_UNESCAPED_UNICODE);
}
