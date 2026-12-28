<?php

namespace Tests\Feature\Permission;

use App\Enums\ActiveStatus;
use App\Enums\DocumentStatus;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Models\Stocktake\InventoryCheck;
use App\Services\Permission\PermissionResolver;
use App\Services\StockRequest\StockRequestExcelReader as Reader;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** TC-PERM-017, TC-SEC-005, 007..010, 012..014, 016 và 4 route nhập Excel của PR #83. */
class PermissionSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([
            RoleSeeder::class, DepartmentSeeder::class, PermissionCatalogSeeder::class,
            EmployeeSeeder::class, AccountSeeder::class,
        ]);
    }

    // ── Admin cuối cùng (REQ-PERM-105, REQ-SEC-016) ──

    public function test_tc_perm_017_tc_sec_016_only_admin_cannot_be_locked_or_deleted(): void
    {
        $admin = $this->user('admin');
        // Bỏ cờ bảo vệ để thấy các lớp chặn còn lại có tự đứng được không.
        $admin->update(['is_protected' => false]);
        $employee = $admin->employee;
        $this->assertSame(1, Account::role('Admin')->count());
        $this->actingAs($admin);

        $this->put(route('master.employee.account.update', $employee), ['role' => 'Admin', 'account_status' => 0])
            ->assertForbidden();
        $this->put(route('master.employee.account.update', $employee), ['role' => 'Nhân viên', 'account_status' => 1])
            ->assertForbidden();
        $this->delete(route('master.employee.account.destroy', $employee))->assertForbidden();
        $this->put(route('master.employee.update', $employee), [
            // Form trên main còn bắt buộc bộ phận (BUG-003), nên gửi kèm một bộ phận.
            'name' => $employee->name, 'status' => 0, 'department_id' => Department::value('id'),
        ])->assertSessionHas('error');
        $this->delete(route('master.employee.destroy', $employee))->assertSessionHas('error');

        $admin = $admin->fresh();
        $this->assertNotNull($admin);
        $this->assertSame(ActiveStatus::Active, $admin->status);
        $this->assertSame(ActiveStatus::Active, $admin->employee->status);
        $this->assertTrue($admin->hasRole('Admin'));
    }

    // ── Route (REQ-SEC-005, 007) ──

    public function test_tc_sec_005_suggest_putaway_route_is_gone(): void
    {
        $this->assertFalse(Route::has('receipts.suggest-putaway'));
    }

    public function test_tc_sec_007_assign_counter_is_declared_once(): void
    {
        // Đọc mã nguồn vì bộ định tuyến tự gộp khai báo trùng.
        $source = file_get_contents(base_path('routes/web.php'));

        $this->assertSame(1, substr_count($source, "'stocktakes/{stocktake}/assign-counter'"));
        $this->assertTrue(Route::has('stocktakes.assign-counter'));
    }

    // ── Tự leo quyền (REQ-SEC-008..010) ──

    public function test_tc_sec_008_staff_cannot_change_permissions(): void
    {
        $staff = $this->user('employee');
        $before = $this->permissionTables();
        $this->actingAs($staff);

        $this->put(route('permissions.account.save', $staff), [
            'overrides' => ['report.export' => 'allow'], 'reason' => 'x',
        ])->assertForbidden();
        $this->delete(route('permissions.account.restore', $staff), ['reason' => 'x'])->assertForbidden();
        $this->put(route('permissions.defaults.save'), [
            'role_id' => Role::findByName('Nhân viên')->id, 'department_id' => $staff->employee->department_id,
            'permissions' => ['report.export'], 'reason' => 'x',
        ])->assertForbidden();

        $this->assertSame($before, $this->permissionTables());
    }

    public function test_tc_sec_009_010_staff_cannot_change_own_role_or_department(): void
    {
        $staff = $this->user('employee');
        $employee = $staff->employee;
        $other = $this->user('electricemployee')->employee;
        $otherName = $other->name;
        $departmentId = $employee->department_id;
        $newDepartment = Department::firstWhere('name', 'Điện')->id;
        $this->actingAs($staff);

        $this->put(route('master.employee.account.update', $employee), ['role' => 'Admin', 'account_status' => 1])
            ->assertForbidden();
        $this->put(route('master.employee.update', $employee), [
            'name' => $employee->name, 'status' => 1, 'department_id' => $newDepartment,
        ])->assertForbidden();

        // Hồ sơ cá nhân: trường thừa bị bỏ qua, kể cả ID của người khác.
        $this->patch(route('profile.update'), [
            'name' => 'Tên mới', 'role' => 'Admin', 'department_id' => $newDepartment,
            'employee_id' => $other->id, 'id' => $other->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Tên mới', $employee->fresh()->name);
        $this->assertSame($departmentId, $employee->fresh()->department_id);
        $this->assertSame($employee->id, $staff->fresh()->employee_id);
        $this->assertSame(['Nhân viên'], $staff->fresh()->roles()->pluck('name')->all());
        $this->assertSame($otherName, $other->fresh()->name);
    }

    // ── Endpoint JSON (REQ-SEC-012) ──

    private const JSON_ENDPOINTS = [
        'master.uom.checkCode', 'master.category.checkCode', 'master.supplier.checkCode',
        'master.employee.checkCode', 'master.employee.account.checkUsername', 'master.location.checkCode',
        'master.product.find', 'master.product.checkCode', 'master.warehouse.checkCode',
        'master.department.checkCode', 'master.sn.checkCode', 'issues.stock-locations', 'inventory.lotSerials',
    ];

    public function test_tc_sec_012_json_endpoint_list_is_complete(): void
    {
        $found = collect(Route::getRoutes())->map->getName()->filter(
            fn ($n) => $n && preg_match('/\.(check[A-Z]\w*|find|stock-locations|lotSerials)$/', $n),
        )->values()->all();

        $this->assertEqualsCanonicalizing(self::JSON_ENDPOINTS, $found);
    }

    public static function jsonEndpoints(): array
    {
        return array_combine(self::JSON_ENDPOINTS, array_map(fn ($n) => [$n], self::JSON_ENDPOINTS));
    }

    #[DataProvider('jsonEndpoints')]
    public function test_tc_sec_012_json_endpoint_is_forbidden_without_permission(string $name): void
    {
        $product = Product::factory()->create(['code' => 'BIMAT01', 'name' => 'Vật tư bí mật']);
        $parameters = $name === 'issues.stock-locations' ? ['product' => $product->id] : [];
        $query = ['code' => 'BIMAT01', 'username' => 'admin@warehouse.local', 'q' => 'BIMAT01',
            'product_id' => $product->id, 'warehouse_id' => 1, 'location_id' => 1];

        $response = $this->actingAs($this->user('nodepartment'))
            ->getJson(route($name, $parameters + $query));

        $response->assertForbidden();
        $this->assertStringNotContainsString('bí mật', (string) json_encode($response->json(), JSON_UNESCAPED_UNICODE));
    }

    // ── Xuất file (REQ-SEC-013) ──

    public static function exports(): array
    {
        $map = [
            'inventory.ledger.export' => ['ledger.export'],
            'stocktakes.export-discrepancy' => ['stocktake.export'],
            'reports.export' => ['report.export'],
            'reports.pdf' => ['report.export'],
            'reports.alerts.below_min.export' => ['report.view', 'report.export'],
            'reports.alerts.slow_moving.export' => ['report.view', 'report.export'],
            'reports.alerts.near_expiry.export' => ['report.view', 'report.export'],
            'stock-in-requests.template' => ['stock_request.create'],
            'stock-out-requests.template' => ['stock_request.create'],
        ];

        return array_combine(array_keys($map), array_map(fn ($n, $p) => [$n, $p], array_keys($map), $map));
    }

    #[DataProvider('exports')]
    public function test_tc_sec_013_export_needs_its_permissions(string $name, array $permissions): void
    {
        $manager = $this->user('manager');
        $parameters = $name === 'stocktakes.export-discrepancy' ? [$this->startedStocktake()] : [];
        $url = route($name, $parameters);

        // Đối chứng: đủ quyền thì tải được file.
        $this->actingAs($manager)->get($url)->assertOk()->assertHeader('content-disposition');

        foreach ($permissions as $permission) {
            $this->override($manager, $permission, 'deny');
            $this->actingAs($manager->fresh())->get($url)
                ->assertForbidden()->assertHeaderMissing('content-disposition');
            $this->override($manager, $permission, 'allow');
        }

        // Nhân viên Kho (mặc định không có quyền xuất) và người chưa có bộ phận.
        foreach (['employee', 'nodepartment'] as $denied) {
            $this->actingAs($this->user($denied))->get($url)
                ->assertForbidden()->assertHeaderMissing('content-disposition');
        }
    }

    // ── Đổi ID (REQ-SEC-014) ──

    public function test_tc_sec_014_changing_ids_gives_no_extra_access(): void
    {
        $receipt = $this->draftReceipt();
        $issue = $this->draftIssue($receipt);
        $check = $this->startedStocktake();
        $target = $this->user('employee');
        $before = [$receipt->fresh()->getAttributes(), $check->fresh()->getAttributes(), $this->permissionTables(),
            $target->fresh()->getAttributes(), $issue->fresh()->getAttributes()];
        $this->actingAs($this->user('electricmanager'));

        $this->get(route('receipts.show', $receipt))->assertOk();
        $this->get(route('receipts.show', $receipt->id + 999))->assertNotFound();
        $this->get(route('receipts.edit', $receipt))->assertForbidden();
        $this->get(route('receipts.print', $receipt))->assertForbidden();
        $this->post(route('receipts.approve', $receipt))->assertForbidden();
        $this->post(route('receipts.cancel', $receipt))->assertForbidden();
        $this->get(route('issues.show', $issue))->assertOk();
        $this->get(route('issues.show', $issue->id + 999))->assertNotFound();
        $this->get(route('issues.edit', $issue))->assertForbidden();
        $this->get(route('issues.print', $issue))->assertForbidden();
        $this->post(route('issues.complete', $issue))->assertForbidden();
        $this->post(route('issues.cancel', $issue))->assertForbidden();
        $this->get(route('stocktakes.show', $check))->assertForbidden();
        $this->post(route('stocktakes.complete', $check))->assertForbidden();
        $this->get(route('permissions.account', $target))->assertForbidden();
        $this->put(route('master.employee.account.update', $target->employee), [
            'role' => 'Quản lý', 'account_status' => 0,
        ])->assertForbidden();

        $this->assertSame($before, [$receipt->fresh()->getAttributes(), $check->fresh()->getAttributes(),
            $this->permissionTables(), $target->fresh()->getAttributes(), $issue->fresh()->getAttributes()]);
    }

    // ── Nhập Excel của PR #83 ──

    public static function imports(): array
    {
        return [
            'yêu cầu nhập' => ['stock-in-requests', Reader::IN_COLUMNS],
            'yêu cầu xuất' => ['stock-out-requests', Reader::OUT_COLUMNS],
        ];
    }

    #[DataProvider('imports')]
    public function test_excel_import_needs_create_permission_and_writes_nothing(string $type, array $columns): void
    {
        $url = route("{$type}.import");
        $counts = fn () => [StockInRequest::count(), StockOutRequest::count(), DB::table('activity_log')->count()];
        $before = $counts();

        foreach (['employee', 'nodepartment'] as $name) {
            $this->actingAs($this->user($name));
            $this->postJson($url, ['file' => $this->excel($columns)])->assertForbidden();
            $this->postJson($url)->assertForbidden();
        }

        $this->actingAs($this->user('manager'));
        $this->postJson($url)->assertStatus(422);
        $this->postJson($url, ['file' => $this->excel($columns)])->assertOk()->assertJsonCount(1, 'rows');

        $this->assertSame($before, $counts());
    }

    // ── Helper ──

    private function user(string $name): Account
    {
        return Account::where('username', "{$name}@warehouse.local")->firstOrFail();
    }

    private function override(Account $account, string $permission, string $effect): void
    {
        DB::table('account_permission_overrides')->updateOrInsert(
            ['account_id' => $account->id, 'permission_id' => Permission::findByName($permission)->id],
            ['effect' => $effect],
        );
        app(PermissionResolver::class)->flush();
    }

    private function permissionTables(): string
    {
        return json_encode([
            DB::table('account_permission_overrides')->orderBy('account_id')->orderBy('permission_id')->get(),
            DB::table('role_department_permissions')
                ->orderBy('role_id')->orderBy('department_id')->orderBy('permission_id')->get(),
        ]);
    }

    private function excel(array $columns): UploadedFile
    {
        $row = array_map(fn ($key) => ['quantity' => 1, 'product_name' => 'Ốc', 'uom_name' => 'Cái'][$key] ?? null, array_keys($columns));
        $export = new class([array_column(array_values($columns), 0), $row]) implements FromArray {
            public function __construct(private array $data) {}
            public function array(): array { return $this->data; }
        };

        return UploadedFile::fake()->createWithContent('a.xlsx', Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
    }

    private function draftReceipt(): StockReceipt
    {
        $warehouse = Warehouse::factory()->create();
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $product = Product::factory()->create(['tracking_type' => 1]);

        $this->actingAs($this->user('manager'))->post(route('receipts.store'), [
            'warehouse_id' => $warehouse->id, 'receipt_date' => now()->toDateString(),
            'lines' => [[
                'product_id' => $product->id, 'uom_id' => $product->uom_id, 'expected_qty' => 5,
                'actual_qty' => 5, 'location_id' => $location->id, 'receiver_id' => $this->user('manager')->employee_id,
            ]],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return StockReceipt::latest('id')->firstOrFail();
    }

    private function draftIssue(StockReceipt $receipt): StockIssue
    {
        $this->approve($receipt);
        $line = $receipt->details()->firstOrFail();
        $lot = Lot::findOrFail($line->lot_id);

        $this->actingAs($this->user('manager'))->post(route('issues.store'), [
            'warehouse_id' => $receipt->warehouse_id, 'issue_date' => now()->toDateString(),
            'lines' => [[
                'product_id' => $lot->product_id, 'uom_id' => $line->uom_id ?? Product::findOrFail($lot->product_id)->uom_id,
                'expected_qty' => 1, 'actual_qty' => 1, 'lot_number' => (string) $lot->lot_number,
                'location_id' => Stock::where('lot_id', $lot->id)->firstOrFail()->current_location_id,
                'receiver_id' => $this->user('manager')->employee_id,
            ]],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return StockIssue::latest('id')->firstOrFail();
    }

    private function approve(StockReceipt $receipt): void
    {
        $this->actingAs($this->user('manager'));

        if ($receipt->fresh()->status === DocumentStatus::Draft) {
            $this->post(route('receipts.approve', $receipt), ['lock_version' => $receipt->fresh()->lock_version])->assertSessionMissing('error');
        }
    }

    private function startedStocktake(): InventoryCheck
    {
        $receipt = StockReceipt::first() ?? $this->draftReceipt();
        $this->approve($receipt);
        $this->post(route('stocktakes.store'), [
            'warehouse_id' => $receipt->warehouse_id, 'check_scope' => 1, 'check_type' => 1,
            'check_date' => now()->toDateString(),
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $check = InventoryCheck::latest('id')->firstOrFail();
        $counter = $this->user('employee')->employee;
        \App\Models\Master\WarehouseEmployee::firstOrCreate(['warehouse_id' => $receipt->warehouse_id, 'employee_id' => $counter->id]);
        $this->post(route('stocktakes.assign-counter', $check), [
            'lock_version' => $check->lock_version,
            'detail_ids' => $check->details()->pluck('id')->all(), 'employee_id' => $counter->id,
        ])->assertSessionMissing('error');
        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version])->assertSessionMissing('error');
        // Đếm lệch so với tồn để có dòng chênh lệch cho việc xuất file.
        $detail = $check->details()->firstOrFail();
        $this->put(route('stocktakes.details.update', $check), [
            'details' => [['id' => $detail->id, 'actual_qty' => 3, 'lock_version' => $detail->lock_version]],
        ])->assertSessionMissing('error');

        return $check->fresh();
    }
}
