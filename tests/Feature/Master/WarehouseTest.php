<?php

namespace Tests\Feature\Master;

use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A7 — Danh mục Kho qua HTTP: danh sách/lọc/sắp xếp, thêm (tự sinh mã + vị trí
 * ảo gốc), sửa, xóa cứng có chặn ràng buộc, kiểm tra mã (AJAX) và phân quyền.
 *
 * Bảng warehouses xóa cứng (không soft delete) nên dùng assertDatabaseMissing.
 */
class WarehouseTest extends TestCase
{
    use RefreshDatabase;

    private Employee $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->manager = Employee::factory()->create();
    }

    // ───────────── Khách chưa đăng nhập ─────────────

    public function test_guest_is_redirected_to_login_from_index(): void
    {
        $this->get(route('master.warehouse.index'))->assertRedirect(route('login'));
    }

    public function test_guest_cannot_store_update_destroy_or_check_code(): void
    {
        $warehouse = Warehouse::factory()->create();

        $this->post(route('master.warehouse.store'), $this->payload())->assertRedirect(route('login'));
        $this->put(route('master.warehouse.update', $warehouse), $this->payload(['code' => $warehouse->code]))->assertRedirect(route('login'));
        $this->delete(route('master.warehouse.destroy', $warehouse))->assertRedirect(route('login'));
        $this->get(route('master.warehouse.checkCode', ['code' => 'ABC']))->assertRedirect(route('login'));

        $this->assertDatabaseHas('warehouses', ['id' => $warehouse->id]);
    }

    // ───────────── Danh sách / lọc / sắp xếp ─────────────

    public function test_admin_can_view_index_with_counts(): void
    {
        $this->actingAsAdmin();
        Warehouse::factory()->count(2)->create();
        Warehouse::factory()->create(['status' => 0]);

        $this->get(route('master.warehouse.index'))
            ->assertOk()
            ->assertViewIs('master.warehouse.index')
            ->assertViewHas('totalCount', 3)
            ->assertViewHas('activeCount', 2);
    }

    public function test_index_can_search_by_code_or_name(): void
    {
        $this->actingAsAdmin();
        Warehouse::factory()->create(['code' => 'KB01', 'name' => 'Kho Miền Bắc']);
        Warehouse::factory()->create(['code' => 'KN01', 'name' => 'Kho Miền Nam']);

        $byCode = $this->get(route('master.warehouse.index', ['search' => 'KN01']))->assertOk();
        $this->assertSame(['KN01'], $byCode->viewData('warehouses')->pluck('code')->all());

        $byName = $this->get(route('master.warehouse.index', ['search' => 'Miền Bắc']))->assertOk();
        $this->assertSame(['KB01'], $byName->viewData('warehouses')->pluck('code')->all());
    }

    public function test_index_can_filter_by_status(): void
    {
        $this->actingAsAdmin();
        Warehouse::factory()->create(['code' => 'KON', 'status' => 1]);
        Warehouse::factory()->create(['code' => 'KOFF', 'status' => 0]);

        $response = $this->get(route('master.warehouse.index', ['status' => '0']))->assertOk();

        $this->assertSame(['KOFF'], $response->viewData('warehouses')->pluck('code')->all());
    }

    public function test_index_can_sort_by_code(): void
    {
        $this->actingAsAdmin();
        Warehouse::factory()->create(['code' => 'KB']);
        Warehouse::factory()->create(['code' => 'KC']);
        Warehouse::factory()->create(['code' => 'KA']);

        $asc  = $this->get(route('master.warehouse.index', ['sort' => 'code', 'dir' => 'asc']));
        $desc = $this->get(route('master.warehouse.index', ['sort' => 'code', 'dir' => 'desc']));

        $this->assertSame(['KA', 'KB', 'KC'], $asc->viewData('warehouses')->pluck('code')->all());
        $this->assertSame(['KC', 'KB', 'KA'], $desc->viewData('warehouses')->pluck('code')->all());
    }

    // ───────────── Thêm ─────────────

    public function test_admin_can_create_warehouse_with_generated_code_and_root_location(): void
    {
        $this->actingAsAdmin();

        $this->post(route('master.warehouse.store'), $this->payload(['name' => 'Kho Hà Nội']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('master.warehouse.index'))
            ->assertSessionHas('success', 'Đã thêm kho "Kho Hà Nội" thành công.');

        $warehouse = Warehouse::firstOrFail();
        $this->assertMatchesRegularExpression('/^K\d{4}$/', $warehouse->code);
        $this->assertSame($this->manager->id, (int) $warehouse->manager_id);

        // Vị trí ảo gốc được tạo tự động và gán làm root_location_id.
        $this->assertNotNull($warehouse->root_location_id);
        $this->assertDatabaseHas('locations', [
            'id'           => $warehouse->root_location_id,
            'warehouse_id' => $warehouse->id,
            'code'         => 'VIR-' . $warehouse->code,
            'type'         => 2,
        ]);
    }

    public function test_store_uppercases_and_trims_given_code(): void
    {
        $this->actingAsAdmin();

        $this->post(route('master.warehouse.store'), $this->payload(['code' => ' kho-a ']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('warehouses', ['code' => 'KHO-A']);
    }

    public function test_store_validation_errors(): void
    {
        $this->actingAsAdmin();

        $cases = [
            'name'       => $this->payload(['name' => '']),
            'manager_id' => $this->payload(['manager_id' => null]),
            'status'     => $this->payload(['status' => '']),
            'code'       => $this->payload(['code' => str_repeat('K', 51)]),
        ];

        foreach ($cases as $field => $data) {
            $this->post(route('master.warehouse.store'), $data)->assertSessionHasErrors($field);
        }

        $this->post(route('master.warehouse.store'), $this->payload(['manager_id' => 999999]))
            ->assertSessionHasErrors(['manager_id' => 'Quản lý kho không hợp lệ.']);
        $this->post(route('master.warehouse.store'), $this->payload(['status' => 2]))
            ->assertSessionHasErrors('status');

        $this->assertSame(0, Warehouse::count());
    }

    public function test_store_rejects_duplicate_code(): void
    {
        $this->actingAsAdmin();
        $this->post(route('master.warehouse.store'), $this->payload(['code' => 'KHO-A']))->assertSessionHasNoErrors();

        $this->post(route('master.warehouse.store'), $this->payload(['code' => 'KHO-A', 'name' => 'Kho khác']))
            ->assertSessionHasErrors(['code' => 'Mã kho đã tồn tại.']);

        $this->assertSame(1, Warehouse::count());
    }

    // ───────────── Sửa ─────────────

    public function test_admin_can_update_warehouse(): void
    {
        $this->actingAsAdmin();
        $warehouse = Warehouse::factory()->create(['code' => 'KHO-A']);
        $newManager = Employee::factory()->create();

        $this->put(route('master.warehouse.update', $warehouse), $this->payload([
            'code'       => 'KHO-A',
            'name'       => 'Tên mới',
            'manager_id' => $newManager->id,
            'phone'      => '0901234567',
            'status'     => 0,
        ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('master.warehouse.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('warehouses', [
            'id'         => $warehouse->id,
            'name'       => 'Tên mới',
            'manager_id' => $newManager->id,
            'phone'      => '0901234567',
            'status'     => 0,
        ]);
    }

    public function test_update_rejects_code_used_by_another_warehouse(): void
    {
        $this->actingAsAdmin();
        Warehouse::factory()->create(['code' => 'KHO-A']);
        $other = Warehouse::factory()->create(['code' => 'KHO-B']);

        $this->put(route('master.warehouse.update', $other), $this->payload(['code' => 'KHO-A']))
            ->assertSessionHasErrors(['code' => 'Mã kho đã tồn tại.']);

        $this->assertDatabaseHas('warehouses', ['id' => $other->id, 'code' => 'KHO-B']);
    }

    public function test_update_does_not_change_existing_code(): void
    {
        $this->actingAsAdmin();
        $warehouse = Warehouse::factory()->create(['code' => 'KHO-A']);

        $this->put(route('master.warehouse.update', $warehouse), $this->payload(['code' => 'KHO-MOI']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('warehouses', ['id' => $warehouse->id, 'code' => 'KHO-A']);
    }

    // ───────────── Xóa ─────────────

    public function test_admin_can_delete_unused_warehouse(): void
    {
        $this->actingAsAdmin();
        $warehouse = Warehouse::factory()->create(['name' => 'Kho tạm']);

        $this->delete(route('master.warehouse.destroy', $warehouse))
            ->assertRedirect(route('master.warehouse.index'))
            ->assertSessionHas('success', 'Đã xóa kho "Kho tạm" thành công.');

        $this->assertDatabaseMissing('warehouses', ['id' => $warehouse->id]);
    }

    public function test_delete_is_blocked_when_warehouse_is_in_use(): void
    {
        $this->actingAsAdmin();
        $warehouse = Warehouse::factory()->create();
        Location::factory()->create(['warehouse_id' => $warehouse->id]);

        $this->delete(route('master.warehouse.destroy', $warehouse))
            ->assertRedirect(route('master.warehouse.index'))
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'vì đang được sử dụng bởi'));

        $this->assertDatabaseHas('warehouses', ['id' => $warehouse->id]);
    }

    public function test_delete_is_blocked_when_warehouse_has_child_warehouse(): void
    {
        $this->actingAsAdmin();
        $parent = Warehouse::factory()->create();
        Warehouse::factory()->create(['parent_id' => $parent->id]);

        $this->delete(route('master.warehouse.destroy', $parent))
            ->assertRedirect(route('master.warehouse.index'))
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'vì có kho con'));

        $this->assertDatabaseHas('warehouses', ['id' => $parent->id]);
    }

    // ───────────── Kiểm tra mã (AJAX) ─────────────

    public function test_check_code_reports_whether_code_exists(): void
    {
        $this->actingAsAdmin();
        Warehouse::factory()->create(['code' => 'KHO-A']);

        $this->getJson(route('master.warehouse.checkCode', ['code' => 'KHO-A']))
            ->assertOk()->assertJson(['exists' => true]);

        $this->getJson(route('master.warehouse.checkCode', ['code' => ' kho-a ']))
            ->assertOk()->assertJson(['exists' => true]);   // chuẩn hóa như lúc lưu

        $this->getJson(route('master.warehouse.checkCode', ['code' => 'KHO-Z']))
            ->assertOk()->assertJson(['exists' => false]);
    }

    public function test_check_code_can_exclude_the_warehouse_being_edited(): void
    {
        $this->actingAsAdmin();
        $warehouse = Warehouse::factory()->create(['code' => 'KHO-A']);

        $this->getJson(route('master.warehouse.checkCode', ['code' => 'KHO-A', 'exclude_id' => $warehouse->id]))
            ->assertOk()->assertJson(['exists' => false]);
    }

    public function test_check_code_requires_code(): void
    {
        $this->actingAsAdmin();

        $this->getJson(route('master.warehouse.checkCode'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    // ───────────── Phân quyền ─────────────

    public function test_warehouse_department_manager_is_forbidden(): void
    {
        $warehouse = Warehouse::factory()->create();
        $this->actingAsQuanLy('Kho');

        $this->assertForbiddenEverywhere($warehouse);
    }

    public function test_staff_is_forbidden(): void
    {
        $warehouse = Warehouse::factory()->create();
        $account = Account::factory()->create();
        $account->assignRole('Nhân viên');
        $this->actingAs($account);

        $this->assertForbiddenEverywhere($warehouse);
    }

    // ───────────── Helpers ─────────────

    private function assertForbiddenEverywhere(Warehouse $warehouse): void
    {
        $this->get(route('master.warehouse.index'))->assertForbidden();
        $this->post(route('master.warehouse.store'), $this->payload())->assertForbidden();
        $this->put(route('master.warehouse.update', $warehouse), $this->payload(['code' => $warehouse->code]))->assertForbidden();
        $this->delete(route('master.warehouse.destroy', $warehouse))->assertForbidden();
        $this->getJson(route('master.warehouse.checkCode', ['code' => 'ABC']))->assertForbidden();

        $this->assertDatabaseHas('warehouses', ['id' => $warehouse->id, 'name' => $warehouse->name]);
        $this->assertSame(1, Warehouse::count());
    }

    private function payload(array $override = []): array
    {
        return array_replace([
            'name'       => 'Kho test',
            'manager_id' => $this->manager->id,
            'status'     => 1,
        ], $override);
    }

    private function actingAsAdmin(): Account
    {
        $account = Account::factory()->create();
        $account->assignRole('Admin');
        $this->actingAs($account);

        return $account;
    }

    // ───────────── BUG-001: mã vị trí gốc đã bị dùng ─────────────

    public function test_auto_code_skips_numbers_whose_root_location_is_taken(): void
    {
        $this->seedRootLocation('VIR-K0001');
        $this->seedRootLocation('VIR-K0002');
        $this->actingAsAdmin();

        $this->post(route('master.warehouse.store'), $this->payload(['code' => '']))
            ->assertSessionHas('success');

        $warehouse = Warehouse::query()->latest('id')->firstOrFail();
        $this->assertSame('K0003', $warehouse->code);
        $this->assertSame('VIR-K0003', $warehouse->rootLocation->code);
    }

    public function test_manual_code_with_taken_root_location_shows_a_readable_error(): void
    {
        $this->seedRootLocation('VIR-K0001');
        $this->actingAsAdmin();
        $total = Warehouse::count();

        $this->post(route('master.warehouse.store'), $this->payload(['code' => 'k0001']))
            ->assertSessionHas('error', 'Không dùng được mã kho "K0001" vì mã vị trí gốc "VIR-K0001" đã tồn tại.');

        $this->assertSame($total, Warehouse::count());
    }

    private function seedRootLocation(string $code): void
    {
        Location::factory()->create(['code' => $code, 'warehouse_id' => Warehouse::factory()->create()->id]);
    }

    private function actingAsQuanLy(string $departmentName): Account
    {
        $department = Department::create(['code' => 'KHO', 'name' => $departmentName, 'status' => 1]);
        $employee   = Employee::factory()->create(['department_id' => $department->id]);
        $account    = Account::factory()->create(['employee_id' => $employee->id]);
        $account->assignRole('Quản lý');
        $this->actingAs($account);

        return $account;
    }
}
