<?php

namespace Tests\Concerns;

use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Services\Permission\PermissionResolver;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Contracts\Auth\Authenticatable;
use Spatie\Permission\Models\Role;

/**
 * Nạp quyền mặc định trước khi đăng nhập, sau khi test đã tạo chức vụ và bộ phận.
 */
trait SeedsPermissionCatalog
{
    /** Tài khoản thuộc một bộ phận với chức vụ cho trước (chức vụ phải được seed trước). */
    protected function memberOf(string $department, string $role = 'Nhân viên'): Account
    {
        Role::findOrCreate($role, 'web');

        $dept = Department::firstWhere('name', $department)
            ?? Department::create(['code' => 'M' . (Department::count() + 1), 'name' => $department, 'status' => 1]);
        $account = Account::factory()->create([
            'employee_id' => Employee::factory()->create(['department_id' => $dept->id])->id,
        ]);
        $account->assignRole($role);

        return $account;
    }

    public function actingAs(Authenticatable $user, $guard = null)
    {
        (new PermissionCatalogSeeder())->run();
        app(PermissionResolver::class)->flush();

        return parent::actingAs($user, $guard);
    }
}
