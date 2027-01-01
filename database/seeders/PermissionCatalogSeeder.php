<?php

namespace Database\Seeders;

use App\Models\Master\Department;
use App\Rules\ReservedWarehouseDepartmentName;
use App\Services\Permission\PermissionResolver;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionCatalogSeeder extends Seeder
{
    public function run(): void
    {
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
                        .($department->name === ReservedWarehouseDepartmentName::NAME ? 'k' : '');
                    $pair = ['role_id' => $role->id, 'department_id' => $department->id];
                    $existingPermIds = DB::table('role_department_permissions')
                        ->where($pair)
                        ->pluck('permission_id')
                        ->flip()
                        ->all();
                    $stateExists = DB::table('role_department_permission_states')->where($pair)->exists();
                    $configured = $stateExists || $existingPermIds !== [];
                    $rows = [];

                    foreach ($catalog as $name => $definition) {
                        $permission = $permissions[$name];

                        if (in_array($group, $definition['default'], true)
                            && (! $configured || $permission->wasRecentlyCreated)
                            && ! isset($existingPermIds[$permission->id])) {
                            $rows[] = $pair + ['permission_id' => $permission->id, 'created_at' => now(), 'updated_at' => now()];
                        }
                    }

                    if ($rows) {
                        DB::table('role_department_permissions')->insert($rows);
                    }

                    if (! $stateExists) {
                        DB::table('role_department_permission_states')->insert(
                            $pair + ['seeded_at' => now()]
                        );
                    }
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(PermissionResolver::class)->flush();
    }
}
