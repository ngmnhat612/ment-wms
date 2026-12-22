<?php

namespace Database\Seeders;

use App\Models\Master\Department;
use App\Rules\ReservedWarehouseDepartmentName;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Chạy lại được: thêm quyền mới, cấp mặc định cho tổ hợp chức vụ + bộ phận chưa có gì.
 * Tổ hợp đã cấu hình chỉ nhận thêm quyền mới, không bị ghi đè.
 */
class PermissionCatalogSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function () {
            $catalog = config('permission_catalog');
            $permissions = [];

            foreach (array_keys($catalog) as $name) {
                $permissions[$name] = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }

            $roles = Role::whereIn('name', ['Quản lý', 'Nhân viên'])->get();

            foreach (Department::all() as $department) {
                foreach ($roles as $role) {
                    $group = ($role->name === 'Quản lý' ? 'ql' : 'nv')
                        . ($department->name === ReservedWarehouseDepartmentName::NAME ? 'k' : '');
                    $pair = ['role_id' => $role->id, 'department_id' => $department->id];
                    $configured = DB::table('role_department_permissions')->where($pair)->exists();
                    $rows = [];

                    foreach ($catalog as $name => $definition) {
                        $permission = $permissions[$name];

                        if (in_array($group, $definition['default'], true)
                            && (! $configured || $permission->wasRecentlyCreated)) {
                            $rows[] = $pair + ['permission_id' => $permission->id, 'created_at' => now(), 'updated_at' => now()];
                        }
                    }

                    if ($rows) {
                        DB::table('role_department_permissions')->insert($rows);
                    }
                }
            }
        });
    }
}
