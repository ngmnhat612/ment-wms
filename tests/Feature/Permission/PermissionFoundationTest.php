<?php

namespace Tests\Feature\Permission;

use App\Enums\ActiveStatus;
use App\Models\Master\Account;
use App\Models\Master\Department;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PermissionFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->withoutVite();
    }

    private function account(string $role): Account
    {
        return tap(Account::factory()->create())->assignRole($role);
    }

    private function updateDepartment(Department $department, string $name)
    {
        return $this->actingAs($this->account('Admin'))->put(route('master.department.update', $department), [
            'name' => $name, 'code' => $department->code, 'status' => 1,
        ]);
    }

    public function test_kho_cannot_be_renamed_and_name_cannot_be_taken(): void
    {
        $kho = Department::factory()->create(['name' => 'Kho']);
        $other = Department::factory()->create(['name' => 'Điện']);

        $this->updateDepartment($kho, 'Kho cũ')->assertSessionHasErrors('name');
        $this->updateDepartment($other, 'kho')->assertSessionHasErrors('name');
        $this->updateDepartment($kho, 'Kho')->assertSessionHasNoErrors();
        $this->assertSame('Điện', $other->fresh()->name);
    }

    public function test_locked_account_is_logged_out_on_next_request(): void
    {
        $account = $this->account('Admin');
        $this->actingAs($account);
        $account->update(['status' => ActiveStatus::Inactive->value]);

        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_admin_cannot_deactivate_or_delete_own_employee_record(): void
    {
        $admin = $this->account('Admin');
        $employee = $admin->employee;
        $this->actingAs($admin);

        $this->put(route('master.employee.update', $employee), [
            'code' => $employee->code, 'name' => $employee->name, 'department_id' => Department::factory()->create()->id, 'status' => 0,
        ])->assertSessionHas('error');
        $this->delete(route('master.employee.destroy', $employee))->assertSessionHas('error');

        $this->assertTrue($admin->fresh()->isActive());
        $this->assertTrue($employee->fresh()->isActive());
    }

    public function test_seeder_applies_matrix_and_is_safe_to_rerun(): void
    {
        $kho = Department::factory()->create(['name' => 'Kho']);
        $dien = Department::factory()->create(['name' => 'Điện']);
        $this->seed(PermissionCatalogSeeder::class);

        $has = fn (string $role, Department $d, string $permission) => DB::table('role_department_permissions as x')
            ->join('roles', 'roles.id', '=', 'x.role_id')->join('permissions', 'permissions.id', '=', 'x.permission_id')
            ->where(['roles.name' => $role, 'x.department_id' => $d->id, 'permissions.name' => $permission])->exists();

        $this->assertTrue($has('Nhân viên', $kho, 'receipt.create'));
        $this->assertFalse($has('Nhân viên', $kho, 'receipt.approve'));
        $this->assertTrue($has('Quản lý', $dien, 'stock_request.complete'));
        $this->assertTrue($has('Quản lý', $dien, 'reorder_rule.edit'));
        $this->assertFalse($has('Quản lý', $dien, 'dashboard.view'));
        $this->assertTrue($has('Quản lý', $kho, 'employee.view'));
        $this->assertFalse($has('Quản lý', $kho, 'employee.create'));
        $this->assertTrue($has('Nhân viên', $dien, 'stock_request.create'));
        $this->assertFalse($has('Nhân viên', $dien, 'stock_request.complete'));

        $count = DB::table('role_department_permissions')->count();
        $this->seed(PermissionCatalogSeeder::class);
        $this->assertSame($count, DB::table('role_department_permissions')->count());

        $staffRoleId = DB::table('roles')->where('name', 'Nhân viên')->value('id');
        DB::table('role_department_permissions')
            ->where('role_id', $staffRoleId)
            ->where('department_id', $dien->id)
            ->delete();

        $this->seed(PermissionCatalogSeeder::class);
        $this->assertFalse(
            DB::table('role_department_permissions')
                ->where('role_id', $staffRoleId)
                ->where('department_id', $dien->id)
                ->exists(),
            'Seeder không được khôi phục lại quyền mặc định của cặp (role, department) đã từng khởi tạo và bị xóa hết quyền.'
        );

        $moi = Department::factory()->create(['name' => 'Cơ khí mới']);
        $this->seed(PermissionCatalogSeeder::class);
        $this->assertTrue($has('Nhân viên', $moi, 'stock_request.create'));

        $this->actingAs($this->account('Admin'))->delete(route('master.department.destroy', $dien))
            ->assertSessionHas('success');
    }
}
