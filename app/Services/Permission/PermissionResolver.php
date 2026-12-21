<?php

namespace App\Services\Permission;

use App\Enums\ActiveStatus;
use App\Models\Master\Account;
use Illuminate\Support\Facades\DB;

/**
 * Nơi duy nhất tính quyền hiệu lực. Thứ tự, dừng ở dòng đầu khớp:
 * tài khoản khóa → Admin → quyền chỉ Admin → từ chối riêng → cấp riêng → mặc định → từ chối.
 *
 * Kết quả được nhớ trong một request. Code đổi quyền, chức vụ hoặc bộ phận rồi
 * kiểm quyền ngay trong cùng request phải gọi flush().
 */
class PermissionResolver
{
    /** @var array<int, array{defaults: array<string, true>, overrides: array<string, string>}> */
    private array $loaded = [];

    public function allows(Account $account, string $permission): bool
    {
        $definition = config('permission_catalog')[$permission] ?? null;

        if ($definition === null || $account->status === ActiveStatus::Inactive) {
            return false;
        }

        if ($account->hasRole('Admin')) {
            return true;
        }

        if ($definition['admin_only'] ?? false) {
            return false;
        }

        ['defaults' => $defaults, 'overrides' => $overrides] = $this->load($account);

        return match ($overrides[$permission] ?? null) {
            'deny'  => false,
            'allow' => true,
            default => isset($defaults[$permission]),
        };
    }

    /**
     * Toàn bộ danh mục kèm nguồn gốc của từng quyền, dùng cho màn hình quản trị.
     *
     * @return array<string, array{default: bool, override: ?string, effective: bool}>
     */
    public function explain(Account $account): array
    {
        ['defaults' => $defaults, 'overrides' => $overrides] = $this->load($account);
        $result = [];

        foreach (array_keys(config('permission_catalog')) as $permission) {
            $result[$permission] = [
                'default'   => isset($defaults[$permission]),
                'override'  => $overrides[$permission] ?? null,
                'effective' => $this->allows($account, $permission),
            ];
        }

        return $result;
    }

    public function flush(): void
    {
        $this->loaded = [];
    }

    private function load(Account $account): array
    {
        return $this->loaded[$account->getKey()] ??= [
            'defaults'  => $this->defaults($account),
            'overrides' => DB::table('account_permission_overrides as o')
                ->join('permissions as p', 'p.id', '=', 'o.permission_id')
                ->where('o.account_id', $account->getKey())
                ->pluck('o.effect', 'p.name')
                ->all(),
        ];
    }

    private function defaults(Account $account): array
    {
        $departmentId = $account->employee?->department_id;

        if ($departmentId === null) {
            return [];
        }

        return DB::table('role_department_permissions as d')
            ->join('permissions as p', 'p.id', '=', 'd.permission_id')
            ->where('d.department_id', $departmentId)
            ->whereIn('d.role_id', $account->roles->pluck('id'))
            ->pluck('p.name')
            ->mapWithKeys(fn (string $name) => [$name => true])
            ->all();
    }
}
