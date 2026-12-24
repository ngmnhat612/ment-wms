<?php

namespace Tests\Feature\Permission;

use App\Enums\ActiveStatus;
use App\Enums\DocumentStatus;
use App\Models\Inventory\Lot;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\Stocktake\StockAdjustment;
use App\Models\StockMovement\StockReceipt;
use App\Services\Permission\PermissionResolver;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** TC-PERM-001..010, TC-PERM-046 và bảng quyết định của PermissionResolver (PQ dòng 27-38). */
class PermissionResolverDecisionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([
            RoleSeeder::class, DepartmentSeeder::class, PermissionCatalogSeeder::class,
            WarehouseSeeder::class, EmployeeSeeder::class, AccountSeeder::class,
        ]);

        // EmployeeFactory sinh mã NV#### ngẫu nhiên nên có thể trùng NV0001..NV0007 của seeder.
        Employee::query()->get()->each(fn (Employee $e) => $e->update(['code' => 'SEED-'.$e->id]));
    }

    private function user(string $name): Account
    {
        return Account::where('username', "{$name}@warehouse.local")->firstOrFail();
    }

    private function can(Account $account, string $permission): bool
    {
        return Gate::forUser($account)->allows($permission);
    }

    private function override(Account $account, string $permission, string $effect): void
    {
        DB::table('account_permission_overrides')->insert([
            'account_id' => $account->id,
            'permission_id' => Permission::findByName($permission)->id,
            'effect' => $effect,
        ]);
        app(PermissionResolver::class)->flush();
    }

    public static function catalog(): array
    {
        $names = array_keys(require __DIR__.'/../../../config/permission_catalog.php');

        return array_combine($names, array_map(fn (string $n) => [$n], $names));
    }

    public function test_tc_perm_001_unknown_permission_is_denied_even_for_admin(): void
    {
        foreach (['admin', 'manager', 'employee'] as $name) {
            $this->assertFalse($this->can($this->user($name), 'khong.ton_tai'), $name);
            $this->assertFalse(app(PermissionResolver::class)->allows($this->user($name), 'khong.ton_tai'), $name);
        }
    }

    public function test_tc_perm_002_locked_account_is_denied_everything(): void
    {
        $manager = $this->user('manager');
        $this->override($manager, 'receipt.view', 'allow');
        $this->assertTrue($this->can($manager, 'receipt.view'));

        foreach ([$manager, $this->user('admin')] as $account) {
            $account->update(['status' => ActiveStatus::Inactive->value]);
            app(PermissionResolver::class)->flush();

            foreach (array_keys(config('permission_catalog')) as $permission) {
                $this->assertFalse($this->can($account, $permission), "{$account->username} {$permission}");
            }
        }
    }

    #[DataProvider('catalog')]
    public function test_tc_perm_003_admin_has_every_catalog_permission(string $permission): void
    {
        $this->assertTrue($this->can($this->user('admin'), $permission));
    }

    public function test_tc_perm_004_admin_only_is_denied_to_non_admin_despite_allow_row(): void
    {
        $manager = $this->user('manager');
        $adminOnly = array_keys(array_filter(config('permission_catalog'), fn (array $d) => $d['admin_only'] ?? false));
        $this->assertContains('warehouse.view', $adminOnly);

        foreach ($adminOnly as $permission) {
            $this->override($manager, $permission, 'allow');
            $this->assertFalse($this->can($manager, $permission), $permission);
        }
    }

    public function test_tc_perm_005_personal_deny_beats_default(): void
    {
        $employee = $this->user('employee');
        $this->assertTrue($this->can($employee, 'receipt.create'));
        $this->actingAs($employee)->get(route('receipts.create'))->assertOk();

        $this->override($employee, 'receipt.create', 'deny');

        $this->assertFalse($this->can($employee, 'receipt.create'));
        $this->actingAs($employee)->get(route('receipts.create'))->assertForbidden();
    }

    public function test_tc_perm_006_personal_allow_opens_permission_outside_default(): void
    {
        $employee = $this->user('employee');
        $this->assertFalse($this->can($employee, 'report.export'));
        $this->actingAs($employee)->get(route('reports.export'))->assertForbidden();

        $this->override($employee, 'report.export', 'allow');

        $this->assertTrue($this->can($employee, 'report.export'));
        $this->actingAs($employee)->get(route('reports.export'))->assertOk()->assertDownload();
    }

    public function test_tc_perm_007_default_of_role_and_department_allows(): void
    {
        $this->assertTrue($this->can($this->user('manager'), 'project.create'));
    }

    public function test_tc_perm_008_no_matching_rule_denies(): void
    {
        $this->assertFalse($this->can($this->user('employee'), 'project.create'));
    }

    #[DataProvider('catalog')]
    public function test_tc_perm_009_no_department_has_no_default(string $permission): void
    {
        $this->assertFalse($this->can($this->user('nodepartment'), $permission));
    }

    public function test_tc_perm_010_admin_cannot_edit_a_completed_receipt(): void
    {
        $this->actingAs($this->user('admin'));

        $warehouse = Warehouse::factory()->create();
        $location = Location::factory()->create(['warehouse_id' => $warehouse->id]);
        $product = Product::factory()->create();
        Lot::create(['product_id' => $product->id, 'lot_code' => 'TC010', 'lot_number' => 1]);
        $payload = [
            'warehouse_id' => $warehouse->id, 'code' => '', 'note' => 'TC010', 'receipt_date' => now()->toDateString(),
            'lines' => [[
                'product_id' => $product->id, 'uom_id' => $product->uom_id,
                'expected_qty' => 2, 'actual_qty' => 2, 'location_id' => $location->id,
                'receiver_id' => Employee::factory()->create()->id, 'lot_number' => '1',
            ]],
        ];

        $this->post(route('receipts.store'), $payload)->assertSessionHasNoErrors();
        $receipt = StockReceipt::where('note', 'TC010')->firstOrFail();
        $this->post(route('receipts.approve', $receipt))->assertSessionHasNoErrors();
        $this->assertSame(DocumentStatus::Completed, $receipt->fresh()->status);

        $before = $this->snapshot($receipt);
        $payload['note'] = 'TC010-changed';
        $payload['lines'][0]['actual_qty'] = 9;

        $this->put(route('receipts.update', $receipt), $payload)
            ->assertRedirect(route('receipts.edit', $receipt))
            ->assertSessionHas('error');

        $this->assertSame($before, $this->snapshot($receipt));
    }

    private function snapshot(StockReceipt $receipt): array
    {
        return [
            (array) DB::table($receipt->getTable())->find($receipt->id),
            $receipt->details()->orderBy('id')->get()->map->getAttributes()->all(),
            DB::table('stocks')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        ];
    }

    /** PQ dòng 38: ràng buộc trong Policy áp dụng cả với Admin. */
    public function test_admin_is_still_bound_by_policy_rules(): void
    {
        $admin = $this->user('admin');
        $gate = Gate::forUser($admin);

        $this->assertFalse($gate->allows('delete', $admin), 'tự xóa mình');

        $other = Account::factory()->create(['is_protected' => true]);
        $this->assertFalse($gate->allows('update', $other), 'sửa tài khoản được bảo vệ');
        $this->assertFalse($gate->allows('delete', $other), 'xóa tài khoản được bảo vệ');

        $this->assertTrue($gate->allows('update', new StockAdjustment(['status' => DocumentStatus::Draft])));
        $this->assertFalse($gate->allows('update', new StockAdjustment(['status' => DocumentStatus::Completed])));
        $this->assertFalse($gate->allows('update', new StockAdjustment(['status' => DocumentStatus::Cancelled])));
    }

    public function test_tc_perm_046_catalog_matches_permissions_table(): void
    {
        $code = array_keys(config('permission_catalog'));
        $db = Permission::where('guard_name', 'web')->pluck('name')->all();
        sort($code);
        sort($db);

        $this->assertCount(88, $code);
        $this->assertSame($code, $db);
    }

    /** Mọi tổ hợp của 5 điều kiện quyết định: 2 × 2 × 2 × 3 × 2 = 48 ca. */
    public static function decisions(): array
    {
        $cases = [];

        foreach ([false, true] as $locked) {
            foreach ([false, true] as $isAdmin) {
                foreach ([false, true] as $adminOnly) {
                    foreach ([null, 'allow', 'deny'] as $override) {
                        foreach ([false, true] as $hasDefault) {
                            // Thứ tự theo PQ dòng 31-37, dừng ở dòng đầu khớp.
                            $expected = match (true) {
                                $locked => false,
                                $isAdmin => true,
                                $adminOnly => false,
                                $override === 'deny' => false,
                                $override === 'allow' => true,
                                default => $hasDefault,
                            };
                            $name = implode(' ', [
                                $locked ? 'locked' : 'active', $isAdmin ? 'admin' : 'manager',
                                $adminOnly ? 'admin_only' : 'normal', $override ?? 'no-override',
                                $hasDefault ? 'default' : 'no-default',
                            ]);
                            $cases[$name] = [$locked, $isAdmin, $adminOnly, $override, $hasDefault, $expected];
                        }
                    }
                }
            }
        }

        return $cases;
    }

    #[DataProvider('decisions')]
    public function test_decision_table(bool $locked, bool $isAdmin, bool $adminOnly, ?string $override, bool $hasDefault, bool $expected): void
    {
        $permission = $adminOnly ? 'warehouse.view' : 'project.create';
        $account = $this->user($isAdmin ? 'admin' : 'manager');

        // Admin seed không có bộ phận; gán Kho để điều kiện "default" có ý nghĩa.
        $departmentId = $this->user('manager')->employee->department_id;
        $account->employee->update(['department_id' => $departmentId]);

        $pair = [
            'role_id' => $account->roles->first()->id,
            'department_id' => $departmentId,
            'permission_id' => Permission::findByName($permission)->id,
        ];
        DB::table('role_department_permissions')->where($pair)->delete();
        if ($hasDefault) {
            DB::table('role_department_permissions')->insert($pair);
        }
        if ($override !== null) {
            $this->override($account, $permission, $override);
        }
        if ($locked) {
            $account->update(['status' => ActiveStatus::Inactive->value]);
        }
        app(PermissionResolver::class)->flush();

        $this->assertSame($expected, $this->can($account->fresh(), $permission));
    }
}
