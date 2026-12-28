<?php

namespace Tests\Feature\Permission;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Models\ActivityLog;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\PutawayRule;
use App\Models\Master\ReorderRule;
use App\Models\Master\Sn;
use App\Models\Master\Supplier;
use App\Models\Master\Uom;
use App\Models\Master\Warehouse;
use App\Models\Master\WarehouseEmployee;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use App\Services\Permission\PermissionResolver;
use App\Services\Stocktake\InventoryCheckService;
use Closure;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TC-PM-001..088 × 6 nhóm (528 ca): can(), rồi từng route của quyền qua HTTP,
 * kiểm cả mã trả về và trạng thái dữ liệu. Chưa kiểm ẩn/hiện nút trên giao diện.
 *
 * Expected chép từ 02_REQUIREMENT_TRACEABILITY_MATRIX.md, cố ý không đọc
 * config/permission_catalog.php.
 */
class PermissionFullMatrixTest extends TestCase
{
    use RefreshDatabase;

    /** Thứ tự cột của ma trận. */
    private const GROUPS = [
        'AD' => ['admin'],
        'QLK' => ['manager'],
        'NVK' => ['employee'],
        'QLX' => ['electricmanager', 'supplymanager'],
        'NVX' => ['electricemployee', 'otheremployee'],
        'KBP' => ['nodepartment'],
    ];

    private const ALL = '111110';   // mọi người có bộ phận
    private const KHO_QL = '110000'; // Admin + Quản lý Kho
    private const KHO = '111000';    // Admin + Kho
    private const QL = '110100';     // Admin + Quản lý mọi bộ phận
    private const ADMIN = '100000';

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([
            RoleSeeder::class, DepartmentSeeder::class, PermissionCatalogSeeder::class,
            WarehouseSeeder::class, EmployeeSeeder::class, AccountSeeder::class,
        ]);

        // EmployeeFactory sinh mã NV#### ngẫu nhiên nên có thể trùng NV0001..NV0007 của seeder (flaky).
        Employee::query()->get()->each(
            fn (Employee $e) => $e->update(['code' => 'SEED-'.$e->id])
        );

        // 03: QL Cung ứng không có trong AccountSeeder.
        $supply = Account::factory()->create([
            'username' => 'supplymanager@warehouse.local',
            'employee_id' => Employee::factory()->create([
                'department_id' => Department::firstWhere('name', 'Cung ứng')->id,
            ])->id,
        ]);
        $supply->assignRole('Quản lý');
    }

    private static function matrix(): array
    {
        $rows = [];
        $add = function (string $allowed, array $permissions) use (&$rows) {
            foreach ($permissions as $permission) {
                $rows[] = [$permission, $allowed];
            }
        };
        $crud = fn (string $module) => ["{$module}.create", "{$module}.edit", "{$module}.delete"];

        // Đúng thứ tự REQ-PERM-001..088 để số TC khớp.
        $add(self::ALL, ['project.view', 'product.view', 'category.view', 'putaway_rule.view', 'supplier.view', 'location.view']);
        $add(self::KHO_QL, [...$crud('project'), ...$crud('product'), ...$crud('category'), ...$crud('putaway_rule'), ...$crud('supplier'), ...$crud('location')]);
        $add(self::ALL, ['reorder_rule.view']);
        $add(self::QL, $crud('reorder_rule'));
        $add(self::KHO_QL, ['uom.view', ...$crud('uom'), 'brand.view', ...$crud('brand'), 'department.view', ...$crud('department')]);
        $add(self::ALL, ['stock_request.view']);
        $add(self::QL, ['stock_request.create', 'stock_request.edit', 'stock_request.cancel', 'stock_request.complete']);
        $add(self::ALL, ['receipt.view', 'issue.view']);
        $add(self::KHO, ['receipt.create', 'receipt.edit', 'receipt.cancel', 'issue.create', 'issue.edit', 'issue.cancel']);
        $add(self::KHO_QL, ['receipt.approve', 'issue.complete']);
        $add(self::KHO, ['stocktake.view']);
        $add(self::KHO_QL, ['stocktake.create', 'stocktake.edit', 'stocktake.manage', 'stocktake.cancel', 'stocktake.export']);
        $add(self::KHO, ['adjustment.view']);
        $add(self::KHO_QL, ['adjustment.create', 'adjustment.edit', 'adjustment.complete', 'adjustment.cancel']);
        $add(self::KHO, ['inventory.view']);
        $add(self::KHO_QL, ['inventory.relocate']);
        $add(self::KHO, ['ledger.view']);
        $add(self::KHO_QL, ['ledger.export']);
        $add(self::KHO, ['report.view']);
        $add(self::KHO_QL, ['report.export']);
        $add(self::KHO, ['dashboard.view']);
        $add(self::ADMIN, [
            'warehouse.view', ...$crud('warehouse'), 'employee.view', ...$crud('employee'),
            'account.view', ...$crud('account'), 'permission.manage', 'activity_log.view',
        ]);

        return $rows;
    }

    public static function cases(): array
    {
        $cases = [];

        foreach (self::matrix() as $i => [$permission, $allowed]) {
            foreach (array_keys(self::GROUPS) as $g => $group) {
                $id = sprintf('TC-PM-%03d-%s', $i + 1, $group);
                $cases["{$id} {$permission}"] = [$permission, $group, $allowed[$g] === '1'];
            }
        }

        return $cases;
    }

    public function test_matrix_covers_the_whole_catalog(): void
    {
        $permissions = array_column(self::matrix(), 0);

        $this->assertCount(87, $permissions);
        $this->assertEqualsCanonicalizing(array_keys(config('permission_catalog')), $permissions);
        $this->assertCount(522, self::cases());
    }

    #[DataProvider('cases')]
    public function test_permission_matrix(string $permission, string $group, bool $allowed): void
    {
        foreach (self::GROUPS[$group] as $user) {
            $username = "{$user}@warehouse.local";

            $this->assertSame($allowed, Gate::forUser($this->account($username))->check($permission), "{$username} can({$permission})");

            foreach ($this->actions($permission) as $name => $arrange) {
                $this->runAction($username, "{$username} {$permission} [{$name}]", $allowed, $arrange);
            }
        }
    }

    /**
     * Một action trả về ['method', 'url', 'data'?, 'done'?]. 'done' cho biết
     * thao tác ghi đã có hiệu lực hay chưa.
     */
    private function runAction(string $username, string $label, bool $allowed, Closure $arrange): void
    {
        $this->be_('admin@warehouse.local');
        $action = $arrange();
        $done = $action['done'] ?? null;

        if ($done) {
            $this->assertFalse($done(), "{$label}: dữ liệu đã ở trạng thái đích trước khi gọi");
        }

        $this->be_($username);
        $this->flushSession();
        $response = $this->call($action['method'], $action['url'], $action['data'] ?? []);
        $status = $response->getStatusCode();

        if (! $allowed) {
            // Riêng dashboard: bị chặn bằng chuyển hướng, không phải 403.
            if ($action['url'] === route('dashboard')) {
                $this->assertSame(302, $status, "{$label}: phải chuyển hướng");
            } else {
                $this->assertSame(403, $status, "{$label}: phải bị chặn");
            }
        } else {
            $error = session('error') ?? session('errors')?->first();
            $this->assertNull($error, "{$label}: {$error}");
            $this->assertSame($action['method'] === 'GET' ? 200 : 302, $status, $label);
        }

        if ($done) {
            $this->assertSame($allowed, $done(), "{$label}: trạng thái dữ liệu sau khi gọi");
        }
    }

    private function account(string $username): Account
    {
        return Account::where('username', $username)->firstOrFail();
    }

    private function be_(string $username): void
    {
        app(PermissionResolver::class)->flush();
        $this->actingAs($this->account($username));
    }

    // ── Danh sách route theo quyền ─────────────────────────────────────────

    private function actions(string $permission): array
    {
        [$module, $verb] = explode('.', $permission);

        return match ($module) {
            'project' => $this->masterActions($verb, 'sn', Sn::class, fn ($r, $m) => ['name' => $r, 'status' => 1, 'code' => $m?->code], show: true),
            'category' => $this->masterActions($verb, 'category', Category::class, fn ($r, $m) => ['name' => $r, 'status' => 1, 'code' => $m?->code]),
            'supplier' => $this->masterActions($verb, 'supplier', Supplier::class, fn ($r) => ['name' => $r, 'status' => 1]),
            'uom' => $this->masterActions($verb, 'uom', Uom::class, fn ($r, $m) => ['name' => $r, 'status' => 1, 'code' => $m?->code]),
            'department' => $this->masterActions($verb, 'department', Department::class, fn ($r, $m) => ['name' => $r, 'status' => 1, 'code' => $m?->code]),
            'location' => $this->masterActions($verb, 'location', Location::class, fn ($r, $m) => ['name' => $r, 'status' => 1, 'code' => $m?->code]),
            'warehouse' => $this->masterActions($verb, 'warehouse', Warehouse::class, fn ($r, $m) => [
                'name' => $r, 'status' => 1, 'manager_id' => Employee::factory()->create()->id,
                // BUG-001: bỏ trống mã thì tạo kho lỗi trên dữ liệu seed; nhập mã để ca này chỉ đo quyền.
                'code' => $m?->code ?? $r,
            ]),
            'employee' => $this->masterActions($verb, 'employee', Employee::class, fn ($r) => [
                'name' => $r, 'status' => 1, 'department_id' => Department::firstWhere('name', 'Điện')->id,
            ]),
            'product' => $this->productActions($verb),
            'putaway_rule' => $this->putawayActions($verb),
            'reorder_rule' => $this->reorderActions($verb),
            'brand' => [], // route đang ẩn: 03 chỉ yêu cầu kiểm can()
            'account' => $this->accountActions($verb),
            'stock_request' => $this->requestActions($verb),
            'receipt' => $this->receiptActions($verb),
            'issue' => $this->issueActions($verb),
            'stocktake' => $this->stocktakeActions($verb),
            'adjustment' => $this->adjustmentActions($verb),
            'inventory' => $this->inventoryActions($verb),
            'ledger' => $this->ledgerActions($verb),
            'report' => $this->reportActions($verb),
            'dashboard' => ['index' => $this->get_(fn () => route('dashboard'))],
            'permission' => $this->permissionActions(),
            'activity_log' => [
                'index' => $this->get_(fn () => route('activity-log.index')),
                'show' => $this->get_(function () {
                    activity()->log('matrix');

                    return route('activity-log.show', ActivityLog::query()->latest('id')->value('id'));
                }),
            ],
        };
    }

    private function get_(Closure $url): Closure
    {
        return fn () => ['method' => 'GET', 'url' => $url()];
    }

    private function next(): string
    {
        return 'PMX' . ++$this->seq;
    }

    private function masterActions(string $verb, string $route, string $model, Closure $payload, bool $show = false): array
    {
        $base = "master.{$route}";

        return match ($verb) {
            'view' => array_filter([
                'index' => $this->get_(fn () => route("{$base}.index")),
                'check-code' => $this->get_(fn () => route("{$base}.checkCode", ['code' => 'ZZZ'])),
                'show' => $show ? $this->get_(fn () => route("{$base}.show", $model::factory()->create())) : null,
            ]),
            'create' => ['store' => function () use ($base, $model, $payload) {
                $name = $this->next();

                return ['method' => 'POST', 'url' => route("{$base}.store"), 'data' => array_filter($payload($name, null), fn ($v) => $v !== null),
                    'done' => fn () => $model::where('name', $name)->exists()];
            }],
            'edit' => ['update' => function () use ($base, $model, $payload) {
                $record = $model::factory()->create();
                $name = $this->next();

                return ['method' => 'PUT', 'url' => route("{$base}.update", $record), 'data' => $payload($name, $record),
                    'done' => fn () => $record->fresh()->name === $name];
            }],
            'delete' => ['destroy' => function () use ($base, $model) {
                $record = $model::factory()->create();

                return ['method' => 'DELETE', 'url' => route("{$base}.destroy", $record),
                    'done' => fn () => ! $model::whereKey($record->id)->exists()];
            }],
        };
    }

    private function productActions(string $verb): array
    {
        $payload = fn (string $name, Product $p) => [
            'name' => $name, 'category_id' => $p->category_id, 'uom_name' => $p->uom->name,
            'tracking_type' => 1, 'stock_rotation' => 1, 'status' => 1,
        ];

        return match ($verb) {
            'view' => [
                'index' => $this->get_(fn () => route('master.product.index')),
                'check-code' => $this->get_(fn () => route('master.product.checkCode', ['code' => 'ZZZ'])),
                'find' => $this->get_(fn () => route('master.product.find', ['code' => Product::factory()->create()->code])),
            ],
            'create' => [
                'store' => function () use ($payload) {
                    $name = $this->next();

                    return ['method' => 'POST', 'url' => route('master.product.store'), 'data' => $payload($name, Product::factory()->create()),
                        'done' => fn () => Product::where('name', $name)->exists()];
                },
                'variant' => function () {
                    $name = $this->next();
                    $parent = Product::factory()->create();

                    return ['method' => 'POST', 'url' => route('master.product.storeVariant'),
                        'data' => ['parent_code' => $parent->code, 'name' => $name, 'status' => 1],
                        'done' => fn () => Product::where('name', $name)->exists()];
                },
            ],
            'edit' => ['update' => function () use ($payload) {
                $record = Product::factory()->create();
                $name = $this->next();

                return ['method' => 'PUT', 'url' => route('master.product.update', $record), 'data' => $payload($name, $record),
                    'done' => fn () => $record->fresh()->name === $name];
            }],
            'delete' => ['destroy' => function () {
                $record = Product::factory()->create();

                return ['method' => 'DELETE', 'url' => route('master.product.destroy', $record),
                    'done' => fn () => ! Product::whereKey($record->id)->exists()];
            }],
        };
    }

    private function putawayActions(string $verb): array
    {
        $payload = fn (PutawayRule $r, string $note) => [
            'apply_on' => 'product', 'product_id' => $r->product_id, 'warehouse_id' => $r->warehouse_id,
            'location_id' => $r->location_id, 'note' => $note, 'status' => 1,
        ];

        return $this->ruleActions($verb, 'master.putaway-rule', PutawayRule::class, $payload);
    }

    private function reorderActions(string $verb): array
    {
        $payload = fn (ReorderRule $r, string $note) => [
            'product_id' => $r->product_id, 'warehouse_id' => $r->warehouse_id, 'employee_id' => $r->employee_id,
            'min_qty' => 1, 'max_qty' => 5, 'note' => $note, 'status' => 1,
        ];

        return $this->ruleActions($verb, 'master.reorder-rule', ReorderRule::class, $payload);
    }

    private function ruleActions(string $verb, string $base, string $model, Closure $payload): array
    {
        return match ($verb) {
            'view' => ['index' => $this->get_(fn () => route("{$base}.index"))],
            'create' => ['store' => function () use ($base, $model, $payload) {
                $note = $this->next();
                $template = $model::factory()->make();
                // make() đã tạo các bản ghi liên quan; chính quy tắc thì chưa lưu.
                return ['method' => 'POST', 'url' => route("{$base}.store"), 'data' => $payload($template, $note),
                    'done' => fn () => $model::where('note', $note)->exists()];
            }],
            'edit' => ['update' => function () use ($base, $model, $payload) {
                $record = $model::factory()->create();
                $note = $this->next();

                return ['method' => 'PUT', 'url' => route("{$base}.update", $record), 'data' => $payload($record, $note),
                    'done' => fn () => $record->fresh()->note === $note];
            }],
            'delete' => ['destroy' => function () use ($base, $model) {
                $record = $model::factory()->create();

                return ['method' => 'DELETE', 'url' => route("{$base}.destroy", $record),
                    'done' => fn () => ! $model::whereKey($record->id)->exists()];
            }],
        };
    }

    private function accountActions(string $verb): array
    {
        return match ($verb) {
            // Không có route index riêng; danh sách tài khoản nằm trên trang Nhân viên.
            'view' => ['employee-page' => $this->get_(fn () => route('master.employee.index'))],
            'create' => [
                'check-username' => $this->get_(fn () => route('master.employee.account.checkUsername', ['username' => 'zzz'])),
                'store' => function () {
                    $employee = Employee::factory()->create();
                    $username = strtolower($this->next());

                    return ['method' => 'POST', 'url' => route('master.employee.account.store', $employee), 'data' => [
                        'employee_id' => $employee->id, 'username' => $username, 'password' => 'Test@1234',
                        'password_confirmation' => 'Test@1234', 'role' => 'Nhân viên', 'account_status' => 1,
                    ], 'done' => fn () => Account::where('username', $username)->exists()];
                },
            ],
            'edit' => ['update' => function () {
                $target = Account::factory()->create();
                $target->assignRole('Nhân viên');

                return ['method' => 'PUT', 'url' => route('master.employee.account.update', $target->employee_id),
                    'data' => ['role' => 'Quản lý', 'account_status' => 1],
                    'done' => fn () => $target->fresh()->hasRole('Quản lý')];
            }],
            'delete' => ['destroy' => function () {
                $target = Account::factory()->create();
                $target->assignRole('Nhân viên');

                return ['method' => 'DELETE', 'url' => route('master.employee.account.destroy', $target->employee_id),
                    'done' => fn () => ! Account::whereKey($target->id)->exists()];
            }],
        };
    }

    private function permissionActions(): array
    {
        $staff = fn () => $this->account('electricemployee@warehouse.local');
        $overrides = fn () => \DB::table('account_permission_overrides')->where('account_id', $staff()->id)->count();

        return [
            'defaults' => $this->get_(fn () => route('permissions.defaults')),
            'accounts' => $this->get_(fn () => route('permissions.accounts')),
            'account' => $this->get_(fn () => route('permissions.account', $staff())),
            'save-defaults' => function () {
                $role = \Spatie\Permission\Models\Role::findByName('Nhân viên', 'web');
                $department = Department::firstWhere('name', 'Điện');
                $count = fn () => \DB::table('role_department_permissions')
                    ->where(['role_id' => $role->id, 'department_id' => $department->id])->count();

                return ['method' => 'PUT', 'url' => route('permissions.defaults.save'), 'data' => [
                    'role_id' => $role->id, 'department_id' => $department->id,
                    'permissions' => ['project.view'], 'reason' => 'matrix',
                ], 'done' => fn () => $count() === 1];
            },
            'save-account' => function () use ($staff, $overrides) {
                \DB::table('account_permission_overrides')->where('account_id', $staff()->id)->delete();

                return [
                    'method' => 'PUT', 'url' => route('permissions.account.save', $staff()),
                    'data' => ['overrides' => ['inventory.view' => 'allow'], 'reason' => 'matrix'],
                    'done' => fn () => $overrides() === 1,
                ];
            },
            'restore' => function () use ($staff, $overrides) {
                app(\App\Services\Permission\PermissionOverrideService::class)->apply(
                    $this->account('admin@warehouse.local'), $staff(), ['inventory.view' => 'allow'], 'arrange'
                );

                return ['method' => 'DELETE', 'url' => route('permissions.account.restore', $staff()),
                    'data' => ['reason' => 'matrix'], 'done' => fn () => $overrides() === 0];
            },
        ];
    }

    // ── Dữ liệu kho ────────────────────────────────────────────────────────

    /** Mỗi action một kho riêng: kiểm kê đang mở sẽ đóng băng cả kho. */
    private function fixture(): array
    {
        $warehouse = Warehouse::factory()->create();
        $from = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $to = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $product = Product::factory()->create();
        $lot = Lot::create(['product_id' => $product->id, 'lot_code' => $this->next(), 'lot_number' => 1]);
        $stock = Stock::create([
            'warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'lot_id' => $lot->id,
            'current_location_id' => $from->id, 'quantity' => 10, 'reserved_qty' => 0,
        ]);

        return compact('warehouse', 'from', 'to', 'product', 'lot', 'stock');
    }

    private function documentData(array $f, string $dateField, string $note): array
    {
        return [
            'warehouse_id' => $f['warehouse']->id, 'code' => '', 'note' => $note, $dateField => now()->toDateString(),
            'lines' => [[
                'product_id' => $f['product']->id, 'uom_id' => $f['product']->uom_id,
                'expected_qty' => 2, 'actual_qty' => 0, 'location_id' => $f['from']->id,
                'receiver_id' => Employee::factory()->create()->id, 'lot_number' => '1',
            ]],
        ];
    }

    /** Tạo phiếu Nháp qua route thật, bằng Admin (đang đăng nhập lúc arrange). */
    private function draft(string $route, string $model, string $dateField, array $f): object
    {
        $note = $this->next();
        $this->post(route("{$route}.store"), $this->documentData($f, $dateField, $note))->assertSessionHasNoErrors();

        return $model::where('note', $note)->firstOrFail();
    }

    private function documentActions(string $verb, string $route, string $model, string $dateField): array
    {
        $draft = fn () => $this->draft($route, $model, $dateField, $this->fixture());
        $hasStatus = fn (object $doc, DocumentStatus $status) => fn () => $doc->fresh()->status === $status;

        return match ($verb) {
            'view' => [
                'list' => $this->get_(fn () => route('stock-movements.index')),
                'show' => $this->get_(fn () => route("{$route}.show", $draft())),
            ],
            'create' => [
                'form' => $this->get_(fn () => route("{$route}.create")),
                'store' => function () use ($route, $model, $dateField) {
                    $note = $this->next();

                    return ['method' => 'POST', 'url' => route("{$route}.store"), 'data' => $this->documentData($this->fixture(), $dateField, $note),
                        'done' => fn () => $model::where('note', $note)->exists()];
                },
            ],
            'edit' => [
                'form' => $this->get_(fn () => route("{$route}.edit", $draft())),
                'update' => function () use ($route, $model, $dateField) {
                    $f = $this->fixture();
                    $doc = $this->draft($route, $model, $dateField, $f);
                    $note = $this->next();

                    return ['method' => 'PUT', 'url' => route("{$route}.update", $doc),
                        'data' => array_merge($this->documentData($f, $dateField, $note), ['lock_version' => $doc->lock_version]),
                        'done' => fn () => $doc->fresh()->note === $note];
                },
            ],
            'cancel' => ['cancel' => function () use ($route, $draft, $hasStatus) {
                $doc = $draft();

                return ['method' => 'POST', 'url' => route("{$route}.cancel", $doc), 'data' => ['lock_version' => $doc->lock_version], 'done' => $hasStatus($doc, DocumentStatus::Cancelled)];
            }],
            'approve', 'complete' => [$verb => function () use ($verb, $route, $draft, $hasStatus) {
                $doc = $draft();

                return ['method' => 'POST', 'url' => route("{$route}.{$verb}", $doc), 'data' => ['lock_version' => $doc->lock_version], 'done' => $hasStatus($doc, DocumentStatus::Completed)];
            }],
        };
    }

    private function receiptActions(string $verb): array
    {
        return $this->documentActions($verb, 'receipts', StockReceipt::class, 'receipt_date');
    }

    private function issueActions(string $verb): array
    {
        $actions = $this->documentActions($verb, 'issues', StockIssue::class, 'issue_date');

        if ($verb === 'create') {
            $actions['stock-locations'] = $this->get_(fn () => route('issues.stock-locations', $this->fixture()['product']));
        }

        return $actions;
    }

    private function requestActions(string $verb): array
    {
        $actions = [];

        if ($verb === 'view') {
            $actions['list'] = $this->get_(fn () => route('stock-requests.index'));
        }

        foreach (['in' => StockInRequest::class, 'out' => StockOutRequest::class] as $dir => $model) {
            $route = "stock-{$dir}-requests";
            $data = fn (string $note) => [
                'warehouse_id' => Warehouse::factory()->create()->id, 'note' => $note,
                'details' => [['product_name' => 'Ốc', 'quantity' => 2, 'actual_qty' => 0, 'received_date' => now()->toDateString()]],
            ];
            $draft = function () use ($route, $model, $data) {
                $note = $this->next();
                $this->post(route("{$route}.store"), $data($note))->assertSessionHasNoErrors();

                return $model::where('note', $note)->firstOrFail();
            };
            $change = function (string $method, string $name, Closure $done) use ($route, $draft) {
                return function () use ($method, $name, $done, $route, $draft) {
                    $doc = $draft();

                    return ['method' => $method, 'url' => route("{$route}.{$name}", $doc), 'data' => ['lock_version' => $doc->lock_version], 'done' => fn () => $done($doc)];
                };
            };

            $actions += match ($verb) {
                'view' => ["{$dir}-show" => $this->get_(fn () => route("{$route}.show", $draft()))],
                'create' => [
                    "{$dir}-form" => $this->get_(fn () => route("{$route}.create")),
                    "{$dir}-store" => function () use ($route, $model, $data) {
                        $note = $this->next();

                        return ['method' => 'POST', 'url' => route("{$route}.store"), 'data' => $data($note),
                            'done' => fn () => $model::where('note', $note)->exists()];
                    },
                ],
                'edit' => [
                    "{$dir}-form" => $this->get_(fn () => route("{$route}.edit", $draft())),
                    "{$dir}-update" => function () use ($route, $draft, $data) {
                        $doc = $draft();
                        $note = $this->next();

                        return ['method' => 'PUT', 'url' => route("{$route}.update", $doc),
                            'data' => array_merge($data($note), ['lock_version' => $doc->lock_version]),
                            'done' => fn () => $doc->fresh()->note === $note];
                    },
                ],
                'cancel' => ["{$dir}-cancel" => $change('POST', 'cancel', fn ($d) => $d->fresh()->status === DocumentStatus::Cancelled)],
                'complete' => ["{$dir}-complete" => $change('POST', 'complete', fn ($d) => $d->fresh()->status === DocumentStatus::Completed)],
            };
        }

        return $actions;
    }

    // ── Kiểm kê và điều chỉnh ──────────────────────────────────────────────

    private function draftCheck(array $f): InventoryCheck
    {
        return app(InventoryCheckService::class)->create([
            'warehouse_id' => $f['warehouse']->id,
            'check_scope' => InventoryCheckScope::EntireWarehouse->value,
            'check_type' => InventoryCheckType::Quantity->value,
            'check_date' => now()->toDateString(),
        ], []);
    }

    private function assignDefaultCounter(InventoryCheck $check): InventoryCheck
    {
        $kho = Department::firstWhere('name', 'Kho');
        $counter = Employee::factory()->create(['department_id' => $kho->id]);
        WarehouseEmployee::firstOrCreate(['warehouse_id' => $check->warehouse_id, 'employee_id' => $counter->id]);
        app(InventoryCheckService::class)->assignCounter($check, $check->details()->pluck('id')->all(), $counter->id);

        return $check->fresh();
    }

    private function startedCheck(array $f): InventoryCheck
    {
        return app(InventoryCheckService::class)->start($this->assignDefaultCounter($this->draftCheck($f)));
    }

    /** Kiểm kê đã đếm thiếu 2 so với tồn hệ thống. */
    private function countedCheck(array $f): InventoryCheck
    {
        $check = $this->startedCheck($f);
        app(InventoryCheckService::class)->updateDetails($check, [['id' => $check->details()->first()->id, 'actual_qty' => 8]]);

        return $check->fresh();
    }

    private function completedCheck(array $f): InventoryCheck
    {
        return app(InventoryCheckService::class)->complete($this->countedCheck($f));
    }

    private function stocktakeActions(string $verb): array
    {
        $checkData = fn (array $f, string $note) => [
            'warehouse_id' => $f['warehouse']->id, 'check_scope' => InventoryCheckScope::EntireWarehouse->value,
            'check_type' => InventoryCheckType::Quantity->value, 'check_date' => now()->toDateString(), 'note' => $note,
        ];
        $status = fn (InventoryCheck $c, InventoryCheckStatus $s) => fn () => $c->fresh()->status === $s;

        return match ($verb) {
            'view' => [
                'index' => $this->get_(fn () => route('stocktakes.index')),
                'show' => $this->get_(fn () => route('stocktakes.show', $this->draftCheck($this->fixture()))),
                'print' => $this->get_(fn () => route('stocktakes.print', $this->startedCheck($this->fixture()))),
            ],
            'create' => [
                'form' => $this->get_(fn () => route('stocktakes.create')),
                'store' => function () use ($checkData) {
                    $note = $this->next();

                    return ['method' => 'POST', 'url' => route('stocktakes.store'), 'data' => $checkData($this->fixture(), $note),
                        'done' => fn () => InventoryCheck::where('note', $note)->exists()];
                },
            ],
            'edit' => [
                'form' => $this->get_(fn () => route('stocktakes.edit', $this->draftCheck($this->fixture()))),
                'update' => function () use ($checkData) {
                    $f = $this->fixture();
                    $check = $this->draftCheck($f);
                    $note = $this->next();

                    return ['method' => 'PUT', 'url' => route('stocktakes.update', $check),
                        'data' => array_merge($checkData($f, $note), ['lock_version' => $check->lock_version]),
                        'done' => fn () => $check->fresh()->note === $note];
                },
            ],
            'manage' => [
                'start' => function () use ($status) {
                    $check = $this->assignDefaultCounter($this->draftCheck($this->fixture()));

                    return ['method' => 'POST', 'url' => route('stocktakes.start', $check), 'data' => ['lock_version' => $check->lock_version], 'done' => $status($check, InventoryCheckStatus::InProgress)];
                },
                'complete' => function () use ($status) {
                    $check = $this->countedCheck($this->fixture());

                    return ['method' => 'POST', 'url' => route('stocktakes.complete', $check), 'data' => ['lock_version' => $check->lock_version], 'done' => $status($check, InventoryCheckStatus::Adjusting)];
                },
                'details' => function () {
                    $check = $this->startedCheck($this->fixture());
                    $detail = $check->details()->first();

                    return ['method' => 'PUT', 'url' => route('stocktakes.details.update', $check),
                        'data' => ['details' => [['id' => $detail->id, 'actual_qty' => 7, 'lock_version' => $detail->lock_version]]],
                        'done' => fn () => $detail->fresh()->actual_qty !== null && (float) $detail->fresh()->actual_qty === 7.0];
                },
                'assign-counter' => function () {
                    $f = $this->fixture();
                    $check = $this->draftCheck($f);
                    $detail = $check->details()->first();
                    $kho = Department::firstWhere('name', 'Kho');
                    $counter = Employee::factory()->create(['department_id' => $kho->id]);
                    WarehouseEmployee::create(['warehouse_id' => $f['warehouse']->id, 'employee_id' => $counter->id]);

                    return ['method' => 'POST', 'url' => route('stocktakes.assign-counter', $check),
                        'data' => ['detail_ids' => [$detail->id], 'employee_id' => $counter->id, 'lock_version' => $check->lock_version],
                        'done' => fn () => (int) $detail->fresh()->assignment_id === $counter->id];
                },
            ],
            'cancel' => ['cancel' => function () use ($status) {
                $check = $this->draftCheck($this->fixture());

                return ['method' => 'POST', 'url' => route('stocktakes.cancel', $check), 'data' => ['lock_version' => $check->lock_version], 'done' => $status($check, InventoryCheckStatus::Cancelled)];
            }],
            'export' => ['discrepancy' => $this->get_(fn () => route('stocktakes.export-discrepancy', $this->countedCheck($this->fixture())))],
        };
    }

    private function adjustmentData(InventoryCheck $check, string $note): array
    {
        return [
            'adjustment_date' => now()->toDateString(), 'note' => $note,
            'detail_ids' => [$check->details()->first()->id],
        ];
    }

    private function draftAdjustment(): array
    {
        $check = $this->completedCheck($this->fixture());
        $note = $this->next();
        $this->post(route('stocktakes.adjustment.store', $check), $this->adjustmentData($check, $note))->assertSessionHasNoErrors();

        return [$check, StockAdjustment::where('note', $note)->firstOrFail()];
    }

    private function adjustmentActions(string $verb): array
    {
        $change = function (string $name, DocumentStatus $target) {
            return function () use ($name, $target) {
                [$check, $adjustment] = $this->draftAdjustment();

                return ['method' => 'POST', 'url' => route("stocktakes.adjustment.{$name}", [$check, $adjustment]),
                    'data' => ['lock_version' => $adjustment->lock_version],
                    'done' => fn () => $adjustment->fresh()->status === $target];
            };
        };

        return match ($verb) {
            'view' => ['show' => $this->get_(fn () => route('stocktakes.adjustment.show', $this->draftAdjustment()))],
            'create' => [
                'form' => $this->get_(fn () => route('stocktakes.adjustment.create', $this->completedCheck($this->fixture()))),
                'store' => function () {
                    $check = $this->completedCheck($this->fixture());
                    $note = $this->next();

                    return ['method' => 'POST', 'url' => route('stocktakes.adjustment.store', $check), 'data' => $this->adjustmentData($check, $note),
                        'done' => fn () => StockAdjustment::where('note', $note)->exists()];
                },
            ],
            'edit' => [
                'form' => $this->get_(fn () => route('stocktakes.adjustment.edit', $this->draftAdjustment())),
                'update' => function () {
                    [$check, $adjustment] = $this->draftAdjustment();
                    $note = $this->next();

                    return ['method' => 'PUT', 'url' => route('stocktakes.adjustment.update', [$check, $adjustment]),
                        'data' => array_merge($this->adjustmentData($check, $note), ['lock_version' => $adjustment->lock_version]),
                        'done' => fn () => $adjustment->fresh()->note === $note];
                },
            ],
            'complete' => ['complete' => $change('complete', DocumentStatus::Completed)],
            'cancel' => ['cancel' => $change('cancel', DocumentStatus::Cancelled)],
        };
    }

    // ── Tồn kho, nhật ký, báo cáo ──────────────────────────────────────────

    private function inventoryActions(string $verb): array
    {
        return match ($verb) {
            'view' => [
                'index' => $this->get_(fn () => route('inventory.index')),
                'lot-serials' => $this->get_(function () {
                    $f = $this->fixture();

                    return route('inventory.lotSerials', ['product_id' => $f['product']->id, 'location_id' => $f['from']->id]);
                }),
            ],
            'relocate' => ['update-location' => function () {
                $f = $this->fixture();

                return ['method' => 'POST', 'url' => route('inventory.updateLocation'), 'data' => [
                    'product_id' => $f['product']->id, 'lot_id' => $f['lot']->id,
                    'from_location_id' => $f['from']->id, 'to_location_id' => $f['to']->id,
                ], 'done' => fn () => Stock::where(['lot_id' => $f['lot']->id, 'current_location_id' => $f['to']->id])->exists()];
            }],
        };
    }

    private function ledgerActions(string $verb): array
    {
        return match ($verb) {
            'view' => [
                'index' => $this->get_(fn () => route('inventory.ledger')),
                'serials' => $this->get_(function () {
                    $data = $this->documentData($this->fixture(), 'receipt_date', $this->next());
                    $data['lines'][0]['actual_qty'] = 2; // 0 thì duyệt không phát sinh ledger
                    $this->post(route('receipts.store'), $data)->assertSessionHasNoErrors();
                    $receipt = StockReceipt::where('note', $data['note'])->firstOrFail();
                    $this->post(route('receipts.approve', $receipt), ['lock_version' => $receipt->lock_version])->assertSessionMissing('error');

                    return route('inventory.ledger.serials', StockLedger::query()->latest('id')->value('id'));
                }),
            ],
            'export' => ['export' => $this->get_(fn () => route('inventory.ledger.export'))],
        };
    }

    private function reportActions(string $verb): array
    {
        $routes = $verb === 'view'
            ? ['reports.index', 'reports.alerts.below_min', 'reports.alerts.slow_moving', 'reports.alerts.near_expiry']
            : ['reports.export', 'reports.pdf', 'reports.alerts.below_min.export', 'reports.alerts.slow_moving.export', 'reports.alerts.near_expiry.export'];

        return collect($routes)->mapWithKeys(fn ($r) => [$r => $this->get_(fn () => route($r))])->all();
    }
}
