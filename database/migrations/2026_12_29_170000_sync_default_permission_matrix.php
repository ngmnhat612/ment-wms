<?php

use App\Rules\ReservedWarehouseDepartmentName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $catalog = config('permission_catalog', []);
        $permissions = DB::table('permissions')
            ->where('guard_name', 'web')
            ->pluck('id', 'name');

        if ($permissions->isEmpty()) {
            return;
        }

        $roles = DB::table('roles')
            ->whereIn('name', ['Quản lý', 'Nhân viên'])
            ->get(['id', 'name']);

        $departments = DB::table('departments')->get(['id', 'name']);

        if ($roles->isEmpty() || $departments->isEmpty()) {
            return;
        }

        $now = now();

        foreach ($departments as $department) {
            foreach ($roles as $role) {
                $group = ($role->name === 'Quản lý' ? 'ql' : 'nv')
                    .($department->name === ReservedWarehouseDepartmentName::NAME ? 'k' : '');

                $desiredIds = [];
                foreach ($catalog as $name => $definition) {
                    if (in_array($group, $definition['default'], true) && isset($permissions[$name])) {
                        $desiredIds[] = (int) $permissions[$name];
                    }
                }

                DB::table('role_department_permissions')
                    ->where('role_id', $role->id)
                    ->where('department_id', $department->id)
                    ->delete();

                $rows = array_map(fn (int $permId) => [
                    'role_id' => $role->id,
                    'department_id' => $department->id,
                    'permission_id' => $permId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $desiredIds);

                if ($rows !== []) {
                    DB::table('role_department_permissions')->insert($rows);
                }
            }
        }
    }

    public function down(): void {}
};
