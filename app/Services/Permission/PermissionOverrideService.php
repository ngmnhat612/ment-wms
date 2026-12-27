<?php

namespace App\Services\Permission;

use App\Models\Master\Account;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;

/**
 * Quyền riêng theo tài khoản: cấp thêm, từ chối, khôi phục mặc định.
 * Mỗi lần lưu ghi một dòng lịch sử (activity_log, log_name = permission).
 */
class PermissionOverrideService
{
    private const EFFECTS = ['allow', 'deny'];

    public function __construct(private readonly PermissionResolver $resolver) {}

    /**
     * @param array<string, ?string> $changes quyền => 'allow' | 'deny' | null (theo mặc định).
     *                                        Quyền không có trong mảng được giữ nguyên.
     */
    public function apply(Account $actor, Account $target, array $changes, ?string $reason = null): void
    {
        Gate::forUser($actor)->authorize('permission.manage');

        $reason = trim((string) $reason);

        if (mb_strlen($reason) > 500) {
            throw new DomainException('Lý do tối đa 500 ký tự.');
        }

        $reasonValue = $reason !== '' ? $reason : null;

        if ($target->hasRole('Admin')) {
            throw new DomainException('Admin luôn có toàn quyền, không chỉnh quyền riêng.');
        }

        $this->validate($changes);

        DB::transaction(function () use ($actor, $target, $changes, $reasonValue) {
            $current = $this->overrides($target);
            $old = $new = [];

            foreach ($changes as $name => $effect) {
                if (($current[$name] ?? null) === $effect) {
                    continue;
                }

                $key = [
                    'account_id'    => $target->getKey(),
                    'permission_id' => Permission::findByName($name, 'web')->getKey(),
                ];
                $row = DB::table('account_permission_overrides')->where($key);

                if ($effect === null) {
                    $row->delete();
                } else {
                    $values = [
                        'effect' => $effect, 'reason' => $reasonValue,
                        'created_by' => $actor->getKey(), 'updated_at' => now(),
                    ];
                    isset($current[$name])
                        ? $row->update($values)
                        : DB::table('account_permission_overrides')->insert($key + $values + ['created_at' => now()]);
                }

                $old[$name] = $current[$name] ?? 'default';
                $new[$name] = $effect ?? 'default';
            }

            if ($new === []) {
                return;
            }

            activity('permission')
                ->causedBy($actor)
                ->performedOn($target)
                ->event('permission_changed')
                ->withProperties(['old' => $old, 'attributes' => $new, 'reason' => $reasonValue])
                ->log('Đổi quyền riêng của tài khoản ' . $target->username);
        });

        $this->resolver->flush();
    }

    /** Xóa toàn bộ quyền riêng của tài khoản. */
    public function restoreDefaults(Account $actor, Account $target, ?string $reason = null): void
    {
        $current = array_intersect_key($this->overrides($target), config('permission_catalog'));

        $this->apply($actor, $target, array_fill_keys(array_keys($current), null), $reason);
    }

    /** @return array<string, string> quyền => effect */
    private function overrides(Account $target): array
    {
        return DB::table('account_permission_overrides as o')
            ->join('permissions as p', 'p.id', '=', 'o.permission_id')
            ->where('o.account_id', $target->getKey())
            ->pluck('o.effect', 'p.name')
            ->all();
    }

    private function validate(array $changes): void
    {
        $catalog = config('permission_catalog');

        foreach ($changes as $name => $effect) {
            if (! isset($catalog[$name])) {
                throw new DomainException("Quyền không tồn tại: {$name}.");
            }

            if ($effect !== null && ! in_array($effect, self::EFFECTS, true)) {
                throw new DomainException("Giá trị không hợp lệ cho quyền {$name}.");
            }

            if ($effect !== null && ($catalog[$name]['admin_only'] ?? false)) {
                throw new DomainException("Quyền \"{$catalog[$name]['label']}\" chỉ dành cho Admin.");
            }
        }
    }
}
