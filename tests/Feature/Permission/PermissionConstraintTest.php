<?php

namespace Tests\Feature\Permission;

use App\Enums\DocumentStatus;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use App\Services\Inventory\StockService;
use App\Services\Permission\PermissionResolver;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** TC-PERM-012..014, 018..024, 026, 027, 042 và TC-REG-002 (PQ chú thích 1-3). */
class PermissionConstraintTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;
    private Location $location;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([
            RoleSeeder::class, DepartmentSeeder::class, PermissionCatalogSeeder::class,
            EmployeeSeeder::class, AccountSeeder::class,
        ]);
        $this->warehouse = Warehouse::factory()->create();
        $this->location  = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->product   = Product::factory()->create(['tracking_type' => 1]);
    }

    // ── Tài khoản, nhân viên (REQ-PERM-100..102, 130) ──

    public function test_tc_perm_012_employee_has_zero_or_one_department(): void
    {
        $this->assertNull($this->user('nodepartment')->employee->department_id);

        $department = Department::where('name', 'Điện')->firstOrFail();
        $this->actingAs($this->user('admin'))->post(route('master.employee.store'), [
            'code' => 'TC012', 'name' => 'Người thử', 'department_id' => $department->id, 'status' => 1,
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame($department->id, (int) Employee::where('code', 'TC012')->value('department_id'));
    }

    public function test_tc_perm_013_account_always_has_exactly_one_role(): void
    {
        $account = $this->user('employee');
        $this->actingAs($this->user('admin'));

        foreach (['Quản lý', 'Nhân viên', 'Quản lý'] as $role) {
            $this->put(route('master.employee.account.update', $account->employee), [
                'role' => $role, 'account_status' => 1,
            ])->assertSessionHasNoErrors();

            $this->assertSame([$role], $account->fresh()->roles()->pluck('name')->all());
            $this->assertSame(1, DB::table('model_has_roles')->where('model_id', $account->id)->count());
        }
    }

    public function test_tc_perm_014_admin_is_recognised_by_role_only(): void
    {
        $manager = $this->user('manager');
        $this->actingAs($manager)->get(route('permissions.defaults'))->assertForbidden();
        $this->actingAs($this->user('admin'))->get(route('permissions.defaults'))->assertOk();

        // Đổi role là đủ, không phụ thuộc tên đăng nhập hay cờ is_protected.
        $manager->syncRoles(['Admin']);
        app(PermissionResolver::class)->flush();
        $this->assertFalse((bool) $manager->fresh()->is_protected);
        $this->actingAs($manager->fresh())->get(route('permissions.defaults'))->assertOk();
    }

    public function test_tc_perm_042_changing_department_and_role_keeps_overrides(): void
    {
        $account = $this->user('employee');
        $this->override($account, 'report.export', 'allow');
        $this->override($account, 'stock_request.create', 'deny');
        $overrides = fn () => DB::table('account_permission_overrides')->where('account_id', $account->id)
            ->orderBy('permission_id')->get(['permission_id', 'effect'])->toJson();
        $before = $overrides();
        $this->assertTrue($this->can($account, 'receipt.create'));

        $this->actingAs($this->user('admin'))->put(route('master.employee.update', $account->employee), [
            'name' => $account->employee->name, 'status' => 1,
            'department_id' => Department::where('name', 'Điện')->value('id'),
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame($before, $overrides());
        $moved = $account->fresh();
        $this->assertFalse($this->can($moved, 'receipt.create'), 'mặc định phải theo bộ phận mới');
        $this->assertTrue($this->can($moved, 'report.export'));
        $this->assertFalse($this->can($moved, 'stock_request.create'));

        $this->assertFalse($this->can($moved, 'reorder_rule.create'));
        $this->actingAs($this->user('admin'))->put(route('master.employee.account.update', $account->employee), [
            'role' => 'Quản lý', 'account_status' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame($before, $overrides());
        $promoted = $account->fresh();
        $this->assertTrue($this->can($promoted, 'reorder_rule.create'), 'mặc định phải theo chức vụ mới');
        $this->assertTrue($this->can($promoted, 'report.export'));
        $this->assertFalse($this->can($promoted, 'stock_request.create'));
    }

    // ── Sửa/hủy phiếu không còn Nháp (REQ-PERM-106..109) ──

    public static function lockedDocuments(): array
    {
        $cases = [];
        foreach (['018 sửa phiếu nhập' => ['receipts', 'edit'], '019 hủy phiếu nhập' => ['receipts', 'cancel'],
            '020 sửa phiếu xuất' => ['issues', 'edit'], '021 hủy phiếu xuất' => ['issues', 'cancel']] as $tc => $c) {
            foreach ([DocumentStatus::Completed, DocumentStatus::Cancelled] as $status) {
                $cases["TC-PERM-{$tc} {$status->name}"] = [...$c, $status];
            }
        }

        return $cases;
    }

    #[DataProvider('lockedDocuments')]
    public function test_locked_document_needs_the_approving_permission(string $type, string $action, DocumentStatus $status): void
    {
        $gate = $type === 'receipts' ? 'receipt.approve' : 'issue.complete';
        $document = $type === 'receipts' ? $this->receive(10) : $this->draftIssueWithStock();
        $final = $status === DocumentStatus::Cancelled ? 'cancel' : ($type === 'receipts' ? 'approve' : 'complete');
        $this->actingAs($this->user('manager'))->post(route("{$type}.{$final}", $document))->assertSessionMissing('error');
        $this->assertSame($status, $document->fresh()->status);

        $staff = $this->user('employee');
        $this->override($staff, $gate, 'deny');
        $this->assertTrue($this->can($staff, str_replace('s.', '.', "{$type}.{$action}")));
        $before = $this->snapshot($document);

        $send = fn () => $action === 'cancel'
            ? $this->post(route("{$type}.cancel", $document))
            : $this->put(route("{$type}.update", $document), $this->documentPayload($type));

        $this->actingAs($staff);
        $send()->assertForbidden();
        if ($action === 'edit') {
            $this->get(route("{$type}.edit", $document))->assertForbidden();
        }
        $this->assertSame($before, $this->snapshot($document));

        // Có thêm quyền duyệt/hoàn thành: qua được Policy, Service vẫn chặn theo trạng thái.
        $this->override($staff, $gate, 'allow');
        $send()->assertRedirect()->assertSessionHas('error');
        $this->assertSame($before, $this->snapshot($document));
    }

    #[DataProvider('documentTypes')]
    public function test_draft_document_needs_no_approving_permission(string $type): void
    {
        $document = $type === 'receipts' ? $this->receive(10) : $this->draftIssueWithStock();
        $staff = $this->user('employee');
        $this->override($staff, $type === 'receipts' ? 'receipt.approve' : 'issue.complete', 'deny');
        $this->actingAs($staff);

        $this->put(route("{$type}.update", $document), $this->documentPayload($type))
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame('sửa thử', $document->fresh()->note);

        $this->post(route("{$type}.cancel", $document))->assertSessionMissing('error');
        $this->assertSame(DocumentStatus::Cancelled, $document->fresh()->status);
    }

    public static function documentTypes(): array
    {
        return ['phiếu nhập' => ['receipts'], 'phiếu xuất' => ['issues']];
    }

    // ── In phiếu (REQ-PERM-110, 111) ──

    #[DataProvider('documentTypes')]
    public function test_tc_perm_022_023_print_needs_view_and_warehouse_department(string $type): void
    {
        $document = $type === 'receipts' ? $this->receive(10) : $this->draftIssueWithStock();
        $view = $type === 'receipts' ? 'receipt.view' : 'issue.view';
        $url = route("{$type}.print", $document);

        foreach (['admin', 'manager', 'employee'] as $name) {
            $this->actingAs($this->user($name))->get($url)->assertOk();
        }

        foreach (['electricmanager', 'electricemployee', 'nodepartment'] as $name) {
            $account = $this->user($name);
            $this->override($account, $view, 'allow');
            $this->assertTrue($this->can($account, $view), $name);
            $this->actingAs($account)->get($url)->assertForbidden();
        }

        $this->override($this->user('employee'), $view, 'deny');
        $this->actingAs($this->user('employee'))->get($url)->assertForbidden();
    }

    // ── Xóa yêu cầu cấp riêng (REQ-PERM-112) ──

    #[DataProvider('requestTypes')]
    public function test_tc_perm_024_delete_stock_request_can_be_granted(string $type, string $model, string $dateColumn): void
    {
        $this->actingAs($this->user('manager'));
        foreach ([1, 2] as $i) {
            $this->post(route("{$type}.store"), $this->requestPayload($dateColumn))->assertSessionHasNoErrors();
        }
        [$draft, $completed] = $model::orderBy('id')->get()->all();
        $this->post(route("{$type}.complete", $completed))->assertSessionMissing('error');

        $staff = $this->user('employee');
        $this->actingAs($staff)->delete(route("{$type}.destroy", $draft))->assertForbidden();
        $this->assertNotNull($draft->fresh());

        // Cấp qua đúng màn Quyền theo người dùng.
        $this->actingAs($this->user('admin'))->put(route('permissions.account.save', $staff), [
            'overrides' => ['stock_request.delete' => 'allow'], 'reason' => 'TC-PERM-024',
        ])->assertSessionHasNoErrors();

        $this->actingAs($staff->fresh())->delete(route("{$type}.destroy", $draft))->assertSessionMissing('error');
        $this->assertNull($draft->fresh());

        $this->delete(route("{$type}.destroy", $completed))->assertSessionHas('error');
        $this->assertNotNull($completed->fresh());
    }

    public static function requestTypes(): array
    {
        return [
            'yêu cầu nhập' => ['stock-in-requests', StockInRequest::class, 'received_date'],
            'yêu cầu xuất' => ['stock-out-requests', StockOutRequest::class, 'issue_date'],
        ];
    }

    // ── Route (REQ-PERM-114, 115) ──

    public function test_tc_perm_026_brand_routes_are_hidden(): void
    {
        $this->assertFalse(Route::has('master.brand.index'));

        foreach (['admin', 'manager'] as $name) {
            $this->actingAs($this->user($name));
            $this->get('/master/brand')->assertNotFound();
            $this->get(route('dashboard'))->assertOk()->assertDontSee('master/brand');
        }
    }

    public function test_tc_perm_027_stock_movements_needs_both_view_permissions(): void
    {
        $account = $this->user('nodepartment');
        $expect = function (string $receipt, string $issue, int $status) use ($account) {
            $this->override($account, 'receipt.view', $receipt);
            $this->override($account, 'issue.view', $issue);
            $this->actingAs($account->fresh())->get(route('stock-movements.index'))->assertStatus($status);
        };

        $this->actingAs($account)->get(route('stock-movements.index'))->assertForbidden();
        $expect('allow', 'deny', 403);
        $expect('deny', 'allow', 403);
        $expect('allow', 'allow', 200);
    }

    // ── Hồi quy giữ chỗ của PR #79 (REQ-REG-002) ──

    public static function countedQuantities(): array
    {
        return ['còn đúng bằng lượng giữ' => [8, false], 'thấp hơn lượng giữ 1' => [7, true]];
    }

    #[DataProvider('countedQuantities')]
    public function test_tc_reg_002_adjustment_at_the_reserved_boundary(int $counted, bool $blocked): void
    {
        $this->receiveAndApprove(10);
        $this->issue(8);
        $this->post(route('stocktakes.store'), [
            'warehouse_id' => $this->warehouse->id, 'check_scope' => 1, 'check_type' => 1,
            'check_date' => now()->toDateString(),
        ])->assertSessionMissing('error');
        $check = InventoryCheck::firstOrFail();
        $this->post(route('stocktakes.start', $check))->assertSessionMissing('error');
        $detail = $check->details()->firstOrFail();
        $this->put(route('stocktakes.details.update', $check), [
            'details' => [['id' => $detail->id, 'actual_qty' => $counted]],
        ])->assertSessionMissing('error');
        $this->post(route('stocktakes.complete', $check))->assertSessionMissing('error');
        $this->post(route('stocktakes.adjustment.store', $check), [
            'adjustment_date' => now()->toDateString(), 'detail_ids' => [$detail->id],
        ])->assertSessionMissing('error');
        $adjustment = StockAdjustment::firstOrFail();

        $response = $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]));

        $blocked ? $response->assertSessionHas('error') : $response->assertSessionMissing('error');
        $this->assertStock($blocked ? 10 : $counted, 8);
    }

    public function test_tc_reg_002_issues_still_complete_when_everything_is_reserved(): void
    {
        $this->receiveAndApprove(10);
        $first = $this->issue(9);
        $second = $this->issue(1);
        $this->assertStock(10, 10);

        $this->post(route('issues.complete', $first))->assertSessionMissing('error');
        $this->assertStock(1, 1);
        $this->post(route('issues.complete', $second))->assertSessionMissing('error');
        $this->assertStock(0, 0);
    }

    public function test_tc_reg_002_relocate_is_blocked_by_any_reservation(): void
    {
        $this->receiveAndApprove(10);
        $issue = $this->issue(1);
        $to = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $move = fn () => app(StockService::class)->relocate([
            'product_id' => $this->product->id, 'lot_id' => Stock::firstOrFail()->lot_id,
            'from_location_id' => $this->location->id, 'to_location_id' => $to->id,
        ]);

        try {
            $move();
            $this->fail('Phải chặn khi đang giữ chỗ 1.');
        } catch (\DomainException) {
            $this->assertSame($this->location->id, (int) Stock::firstOrFail()->current_location_id);
        }

        $this->post(route('issues.cancel', $issue))->assertSessionMissing('error');
        $move();
        $this->assertSame($to->id, (int) Stock::firstOrFail()->current_location_id);
        $this->assertStock(10, 0);
    }

    // ── Helper ──

    private function user(string $name): Account
    {
        return Account::where('username', "{$name}@warehouse.local")->firstOrFail();
    }

    private function can(Account $account, string $permission): bool
    {
        app(PermissionResolver::class)->flush();

        return Gate::forUser($account->fresh())->allows($permission);
    }

    private function override(Account $account, string $permission, string $effect): void
    {
        DB::table('account_permission_overrides')->updateOrInsert(
            ['account_id' => $account->id, 'permission_id' => Permission::findByName($permission)->id],
            ['effect' => $effect],
        );
        app(PermissionResolver::class)->flush();
    }

    private function requestPayload(string $dateColumn): array
    {
        return [
            'warehouse_id' => $this->warehouse->id,
            'details' => [[
                $dateColumn => now()->toDateString(), 'product_code' => $this->product->code,
                'product_name' => $this->product->name, 'quantity' => 1, 'actual_qty' => 1,
            ]],
        ];
    }

    private function line(float $qty, array $extra = []): array
    {
        return array_merge([
            'product_id' => $this->product->id, 'uom_id' => $this->product->uom_id,
            'expected_qty' => $qty, 'actual_qty' => $qty, 'location_id' => $this->location->id,
            'receiver_id' => $this->user('manager')->employee_id,
        ], $extra);
    }

    private function lotLine(float $qty): array
    {
        $lot = Lot::where('product_id', $this->product->id)->firstOrFail();

        return $this->line($qty, ['lot_number' => (string) $lot->lot_number]);
    }

    private function documentPayload(string $type): array
    {
        return $type === 'receipts'
            ? ['warehouse_id' => $this->warehouse->id, 'receipt_date' => now()->toDateString(),
                'note' => 'sửa thử', 'lines' => [$this->line(3)]]
            : ['warehouse_id' => $this->warehouse->id, 'issue_date' => now()->toDateString(),
                'note' => 'sửa thử', 'lines' => [$this->lotLine(3)]];
    }

    private function receive(float $qty): StockReceipt
    {
        $this->actingAs($this->user('manager'))->post(route('receipts.store'), [
            'warehouse_id' => $this->warehouse->id, 'receipt_date' => now()->toDateString(),
            'lines' => [$this->line($qty)],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return StockReceipt::latest('id')->firstOrFail();
    }

    private function receiveAndApprove(float $qty): void
    {
        $this->post(route('receipts.approve', $this->receive($qty)))->assertSessionMissing('error');
    }

    private function issue(float $qty): StockIssue
    {
        $this->actingAs($this->user('manager'))->post(route('issues.store'), [
            'warehouse_id' => $this->warehouse->id, 'issue_date' => now()->toDateString(),
            'lines' => [$this->lotLine($qty)],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return StockIssue::latest('id')->firstOrFail();
    }

    private function draftIssueWithStock(): StockIssue
    {
        $this->receiveAndApprove(10);

        return $this->issue(2);
    }

    /** Toàn bộ dữ liệu một lần sửa/hủy có thể đụng tới. */
    private function snapshot(StockReceipt|StockIssue $document): string
    {
        $document = $document->fresh();

        return json_encode([
            $document->getAttributes(),
            $document->details()->get()->map->getAttributes(),
            Stock::orderBy('id')->get()->map->getAttributes(),
            StockLedger::count(),
        ]);
    }

    private function assertStock(float $quantity, float $reserved): void
    {
        $this->assertSame($quantity, (float) Stock::sum('quantity'), 'quantity');
        $this->assertSame($reserved, (float) Stock::sum('reserved_qty'), 'reserved');
    }
}
