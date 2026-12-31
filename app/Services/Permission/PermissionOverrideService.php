<?php

namespace App\Services\Permission;

use App\Models\Master\Account;
use App\Services\Concurrency\LockManager;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PermissionOverrideService
{
    private const EFFECTS = ['allow', 'deny'];

    public function __construct(
        private readonly PermissionResolver $resolver,
        private readonly ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    public function apply(Account $actor, Account $target, array $changes, ?string $reason = null): void
    {
        Gate::forUser($actor)->authorize('permission.manage');

        $reason = trim((string) $reason);

        if (mb_strlen($reason) > 500) {
            throw new DomainException('Lý do tối đa 500 ký tự.');
        }

        $reasonValue = $reason !== '' ? $reason : null;

        $this->validate($changes);

        DB::transaction(function () use ($actor, $target, $changes, $reasonValue) {
            // Tier 1.3 -> Tier 4.2: lock account row FIRST (serializes all override edits for this account, eliminates RC-12 deadlock!)
            $this->locks()->lockAccounts([$target->getKey()]);

            $lockedTarget = Account::query()->whereKey($target->getKey())->first();
            if (! $lockedTarget) {
                throw new DomainException('Tài khoản không còn tồn tại.');
            }

            if ($lockedTarget->hasRole('Admin')) {
                throw new DomainException('Admin luôn có toàn quyền, không chỉnh quyền riêng.');
            }

            $current = $this->overrides($lockedTarget);

            // Resolve permission IDs directly from DB (avoids Spatie cache MERGE [cache] inside tx - RC-27!)
            $permIds = $changes !== []
                ? DB::table('permissions')
                    ->where('guard_name', 'web')
                    ->whereIn('name', array_keys($changes))
                    ->pluck('id', 'name')
                    ->all()
                : [];

            // Sort operations deterministically by permission_id ASC
            $orderedNames = array_keys($changes);
            usort($orderedNames, fn (string $a, string $b) => ((int) ($permIds[$a] ?? 0)) <=> ((int) ($permIds[$b] ?? 0)));

            $old = $new = [];

            foreach ($orderedNames as $name) {
                $effect = $changes[$name];
                if (($current[$name] ?? null) === $effect) {
                    continue;
                }

                $permissionId = (int) ($permIds[$name] ?? 0);
                if ($permissionId <= 0) {
                    throw new DomainException("Quyền không tồn tại: {$name}.");
                }

                $key = [
                    'account_id' => $lockedTarget->getKey(),
                    'permission_id' => $permissionId,
                ];
                $row = DB::table('account_permission_overrides')->where($key);

                if ($effect === null) {
                    $row->delete();
                } else {
                    $values = [
                        'effect' => $effect,
                        'reason' => $reasonValue,
                        'created_by' => $actor->getKey(),
                        'updated_at' => now(),
                    ];

                    if (isset($current[$name])) {
                        $updated = $row->update($values);
                        if ($updated === 0) {
                            DB::table('account_permission_overrides')->insert($key + $values + ['created_at' => now()]);
                        }
                    } else {
                        DB::table('account_permission_overrides')->insert($key + $values + ['created_at' => now()]);
                    }
                }

                $old[$name] = $current[$name] ?? 'default';
                $new[$name] = $effect ?? 'default';
            }

            if ($new === []) {
                return;
            }

            activity('permission')
                ->causedBy($actor)
                ->performedOn($lockedTarget)
                ->event('permission_changed')
                ->withProperties(['old' => $old, 'attributes' => $new, 'reason' => $reasonValue])
                ->log('Đổi quyền riêng của tài khoản '.$lockedTarget->username);
        }, 3);

        $this->resolver->flush();
    }

    public function restoreDefaults(Account $actor, Account $target, ?string $reason = null): void
    {
        Gate::forUser($actor)->authorize('permission.manage');

        $reason = trim((string) $reason);
        if (mb_strlen($reason) > 500) {
            throw new DomainException('Lý do tối đa 500 ký tự.');
        }

        $reasonValue = $reason !== '' ? $reason : null;

        DB::transaction(function () use ($actor, $target, $reasonValue) {
            // Lock account FIRST, then read & clear all overrides atomically inside tx (fixes RC-12 restore race)
            $this->locks()->lockAccounts([$target->getKey()]);

            $lockedTarget = Account::query()->whereKey($target->getKey())->first();
            if (! $lockedTarget) {
                throw new DomainException('Tài khoản không còn tồn tại.');
            }

            if ($lockedTarget->hasRole('Admin')) {
                throw new DomainException('Admin luôn có toàn quyền, không chỉnh quyền riêng.');
            }

            $current = array_intersect_key($this->overrides($lockedTarget), config('permission_catalog'));
            if ($current === []) {
                return;
            }

            $permIds = DB::table('permissions')
                ->where('guard_name', 'web')
                ->whereIn('name', array_keys($current))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            sort($permIds, SORT_NUMERIC);

            if ($permIds !== []) {
                DB::table('account_permission_overrides')
                    ->where('account_id', $lockedTarget->getKey())
                    ->whereIn('permission_id', $permIds)
                    ->delete();
            }

            activity('permission')
                ->causedBy($actor)
                ->performedOn($lockedTarget)
                ->event('permission_changed')
                ->withProperties([
                    'old' => $current,
                    'attributes' => array_fill_keys(array_keys($current), 'default'),
                    'reason' => $reasonValue,
                ])
                ->log('Đổi quyền riêng của tài khoản '.$lockedTarget->username);
        }, 3);

        $this->resolver->flush();
    }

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
