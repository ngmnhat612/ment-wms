<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissionId = DB::table('permissions')
            ->where('name', 'inventory.view')
            ->where('guard_name', 'web')
            ->value('id');

        if (! $permissionId) {
            return;
        }

        $roleIds = DB::table('roles')
            ->whereIn('name', ['Quản lý', 'Nhân viên'])
            ->pluck('id');

        $departmentIds = DB::table('departments')->pluck('id');

        if ($roleIds->isEmpty() || $departmentIds->isEmpty()) {
            return;
        }

        $now = now();
        $rows = [];

        foreach ($departmentIds as $departmentId) {
            foreach ($roleIds as $roleId) {
                $exists = DB::table('role_department_permissions')
                    ->where('role_id', $roleId)
                    ->where('department_id', $departmentId)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (! $exists) {
                    $rows[] = [
                        'role_id' => $roleId,
                        'department_id' => $departmentId,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        if ($rows !== []) {
            DB::table('role_department_permissions')->insert($rows);
        }
    }

    public function down(): void {}
};
