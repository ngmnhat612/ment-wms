<?php

namespace App\Services\Permission;

use App\Models\Master\Account;
use App\Models\Master\Department;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Quyền mặc định theo (chức vụ, bộ phận), kèm lịch sử (log_name = permission). */
class RoleDefaultService
{
    public const ROLES = ['Quản lý', 'Nhân viên'];

    public function __construct(private readonly PermissionResolver $resolver) {}

    /** @return array<string, array> quyền được đặt làm mặc định: bỏ nhóm chỉ Admin và nhật ký hệ thống. */
    public function editable(): array
    {
        return array_filter(
            config('permission_catalog'),
            fn (array $definition, string $name) => ! ($definition['admin_only'] ?? false) && $name !== 'activity_log.view',
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** @return string[] */
    public function current(Role $role, Department $department): array
    {
        return DB::table('role_department_permissions as d')
            ->join('permissions as p', 'p.id', '=', 'd.permission_id')
            ->where(['d.role_id' => $role->id, 'd.department_id' => $department->id])
            ->pluck('p.name')
            ->all();
    }

    public function affectedCount(Role $role, Department $department): int
    {
        return Account::role($role->name)
            ->whereHas('employee', fn ($q) => $q->where('department_id', $department->id))
            ->count();
    }

    /** @param string[] $permissions toàn bộ quyền được tick */
    public function save(Account $actor, Role $role, Department $department, array $permissions, ?string $reason = null): void
    {
        Gate::forUser($actor)->authorize('permission.manage');

        $reason = trim((string) $reason);
        $editable = array_keys($this->editable());

        if (mb_strlen($reason) > 500) {
            throw new DomainException('Lý do tối đa 500 ký tự.');
        }

        if (! in_array($role->name, self::ROLES, true)) {
            throw new DomainException('Chỉ chỉnh được quyền của Quản lý và Nhân viên.');
        }

        if (array_diff($permissions, $editable)) {
            throw new DomainException('Danh sách có quyền không được phép đặt làm mặc định.');
        }

        // Tổ hợp rỗng bị PermissionCatalogSeeder coi là "chưa cấu hình" và cấp lại mặc định.
        if (! $permissions) {
            throw new DomainException('Cần giữ ít nhất một quyền. Muốn chặn một người, dùng quyền riêng theo tài khoản.');
        }

        DB::transaction(function () use ($actor, $role, $department, $permissions, $reason, $editable) {
            $current = array_intersect($this->current($role, $department), $editable);
            $added = array_values(array_diff($permissions, $current));
            $removed = array_values(array_diff($current, $permissions));

            if (! $added && ! $removed) {
                return;
            }

            $ids = Permission::whereIn('name', [...$added, ...$removed])->pluck('id', 'name');
            $pair = ['role_id' => $role->id, 'department_id' => $department->id];

            DB::table('role_department_permissions')->where($pair)
                ->whereIn('permission_id', array_map(fn ($n) => $ids[$n], $removed))
                ->delete();
            DB::table('role_department_permissions')->insert(array_map(
                fn ($n) => $pair + ['permission_id' => $ids[$n], 'created_at' => now(), 'updated_at' => now()],
                $added,
            ));

            activity('permission')
                ->causedBy($actor)
                ->performedOn($department)
                ->event('permission_changed')
                ->withProperties([
                    'old' => array_fill_keys($added, 'off') + array_fill_keys($removed, 'on'),
                    'attributes' => array_fill_keys($added, 'on') + array_fill_keys($removed, 'off'),
                    'reason' => $reason !== '' ? $reason : null,
                ])
                ->log("Đổi quyền mặc định: {$role->name} - {$department->name}");
        });

        $this->resolver->flush();
    }
}
