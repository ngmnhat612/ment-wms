<?php

namespace App\Services\Permission;

use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Services\Concurrency\LockManager;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

class RoleDefaultService
{
    public const ROLES = ['Quản lý', 'Nhân viên'];

    public function __construct(
        private readonly PermissionResolver $resolver,
        private readonly ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    public function editable(): array
    {
        return array_filter(
            config('permission_catalog'),
            fn (array $definition, string $name) => ! ($definition['admin_only'] ?? false) && $name !== 'activity_log.view',
            ARRAY_FILTER_USE_BOTH,
        );
    }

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

    public function save(Account $actor, Role $role, Department $department, array $permissions, ?string $reason = null): void
    {
        Gate::forUser($actor)->authorize('permission.manage');

        $reason = trim((string) $reason);
        $editable = array_keys($this->editable());
        $permissions = array_values(array_unique($permissions));

        if (mb_strlen($reason) > 500) {
            throw new DomainException('Lý do tối đa 500 ký tự.');
        }

        if (! in_array($role->name, self::ROLES, true)) {
            throw new DomainException('Chỉ chỉnh được quyền của Quản lý và Nhân viên.');
        }

        if (array_diff($permissions, $editable)) {
            throw new DomainException('Danh sách có quyền không được phép đặt làm mặc định.');
        }

        if (! $permissions) {
            throw new DomainException('Cần giữ ít nhất một quyền. Muốn chặn một người, dùng quyền riêng theo tài khoản.');
        }

        DB::transaction(function () use ($actor, $role, $department, $permissions, $reason, $editable) {
            // Tier 1.4 -> Tier 4.1: lock parent department & role FIRST to eliminate write-skew & duplicate insert (RC-12)
            $this->locks()->lockDepartments([$department->id]);
            $this->locks()->lockRoles([$role->id]);

            $current = array_intersect($this->current($role, $department), $editable);
            $added = array_values(array_diff($permissions, $current));
            $removed = array_values(array_diff($current, $permissions));

            if (! $added && ! $removed) {
                return;
            }

            $ids = DB::table('permissions')
                ->where('guard_name', 'web')
                ->whereIn('name', [...$added, ...$removed])
                ->pluck('id', 'name');

            $pair = ['role_id' => $role->id, 'department_id' => $department->id];

            if (! DB::table('role_department_permission_states')->where($pair)->exists()) {
                DB::table('role_department_permission_states')->insert(
                    $pair + ['seeded_at' => now()]
                );
            }

            if ($removed !== []) {
                $removeIds = array_map(fn ($n) => (int) $ids[$n], $removed);
                sort($removeIds, SORT_NUMERIC);
                DB::table('role_department_permissions')
                    ->where($pair)
                    ->whereIn('permission_id', $removeIds)
                    ->delete();
            }

            if ($added !== []) {
                $addRows = array_map(
                    fn ($n) => $pair + ['permission_id' => (int) $ids[$n], 'created_at' => now(), 'updated_at' => now()],
                    $added,
                );
                usort($addRows, fn ($a, $b) => $a['permission_id'] <=> $b['permission_id']);
                DB::table('role_department_permissions')->insert($addRows);
            }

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
        }, 3);

        $this->resolver->flush();
    }
}
