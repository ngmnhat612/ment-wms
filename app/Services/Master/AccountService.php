<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Repositories\Contracts\Master\AccountRepositoryInterface;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use App\Services\Permission\PermissionResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class AccountService
{
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly AccountRepositoryInterface $accountRepository,
        private readonly ?LockManager $lockManager = null,
        private readonly ?PermissionResolver $permissionResolver = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    private function flushPermissions(): void
    {
        ($this->permissionResolver ?? app(PermissionResolver::class))->flush();
    }

    public function create(Employee $employee, array $data): Account
    {
        // Compute bcrypt OUTSIDE DB transaction (RC-17)
        $hashedPassword = Hash::make($data['password']);

        try {
            $account = $this->runMasterTransaction(function () use ($employee, $data, $hashedPassword) {
                // Tier 1.3: lock employee BEFORE account
                if ($this->hasDatabase() && $employee->exists) {
                    $this->locks()->lockEmployees([$employee->id]);
                }

                $lockedEmployee = ($this->hasDatabase() && $employee->exists)
                    ? Employee::query()->whereKey($employee->id)->first()
                    : $employee;
                if (! $lockedEmployee) {
                    throw new \RuntimeException('Hồ sơ nhân viên không tồn tại hoặc đã bị xóa.');
                }

                if ($lockedEmployee->status === ActiveStatus::Inactive) {
                    throw new \RuntimeException("Không thể tạo tài khoản cho nhân viên \"{$lockedEmployee->name}\" đã ngưng hoạt động.");
                }

                if ($lockedEmployee->account()->exists()) {
                    throw new \RuntimeException("Nhân viên \"{$lockedEmployee->name}\" đã có tài khoản.");
                }

                $account = $this->accountRepository->create([
                    'employee_id' => $lockedEmployee->id,
                    'username' => $data['username'],
                    'password' => $hashedPassword,
                    'status' => $data['account_status'] ?? 1,
                ]);

                $this->syncRole($account, $data['role']);

                return $account;
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Tên đăng nhập đã tồn tại hoặc nhân viên này đã có tài khoản.');
            }

            throw $e;
        }

        $this->flushPermissions();

        return $account;
    }

    public function update(Account $account, array $data, ?int $expectedVersion = null): Account
    {
        // Compute bcrypt OUTSIDE DB transaction (RC-17)
        $hashedPassword = ! empty($data['new_password']) ? Hash::make($data['new_password']) : null;

        $this->runMasterTransaction(function () use ($account, $data, $hashedPassword, $expectedVersion) {
            // Tier 1.3: lock employee FIRST, then account(s)
            if ($this->hasDatabase() && $account->employee_id) {
                $this->locks()->lockEmployees([(int) $account->employee_id]);
            }

            // Lock all Admin accounts (id ASC) if target could be an Admin being demoted/deactivated (RC-08)
            $lockedAdmins = $this->hasDatabase() ? $this->locks()->lockAdminAccounts() : [];
            $locked = $this->lockAndAssertVersion(
                $account,
                $expectedVersion,
                'Tài khoản vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
            );
            $target = $locked ?? $account;

            if ($target->is_protected) {
                throw new \RuntimeException('Không thể cập nhật tài khoản được bảo vệ.');
            }

            $becomingNonAdmin = $data['role'] !== 'Admin';
            $becomingInactive = (int) $data['account_status'] === ActiveStatus::Inactive->value;

            if (! $becomingInactive && $target->employee && ! $target->employee->isActive()) {
                throw new \RuntimeException('Không thể kích hoạt tài khoản khi hồ sơ nhân viên đang ngưng hoạt động.');
            }

            if ($locked && $target->hasRole('Admin') && ($becomingNonAdmin || $becomingInactive)) {
                $this->assertAnotherActiveAdminExists($lockedAdmins, (int) $target->id);
            }

            $payload = [
                'status' => $data['account_status'],
            ];

            if ($hashedPassword !== null) {
                $payload['password'] = $hashedPassword;
            }

            $this->accountRepository->update($account, $payload);
            $this->bumpLockVersion($locked);

            if ($hashedPassword !== null || $becomingInactive) {
                $this->invalidateSessionsAndRememberToken((int) $target->id);
            }

            if ($hashedPassword !== null) {
                $this->logPasswordChange($account, 'Đặt lại mật khẩu');
            }

            $this->syncRole($account, $data['role']);
        });

        $this->flushPermissions();

        return $account->fresh();
    }

    public function changePassword(Account $account, string $plainPassword): void
    {
        // Compute bcrypt OUTSIDE DB transaction (RC-17 / RC-18)
        $hashedPassword = Hash::make($plainPassword);

        $this->runMasterTransaction(function () use ($account, $hashedPassword) {
            if ($this->hasDatabase() && $account->employee_id) {
                $this->locks()->lockEmployees([(int) $account->employee_id]);
            }

            $locked = $this->lockAndAssertVersion($account, null, 'Tài khoản không còn tồn tại.');

            $this->accountRepository->update($account, [
                'password' => $hashedPassword,
            ]);
            $this->bumpLockVersion($locked);

            $currentSessionId = app()->bound('session') ? session()->getId() : null;
            $this->invalidateSessionsAndRememberToken((int) ($locked?->id ?? $account->id), $currentSessionId);

            $this->logPasswordChange($account);
        });

        $account->refresh();
    }

    public function logPasswordChange(Account $account, string $action = 'Đổi mật khẩu'): void
    {
        activity('account')
            ->performedOn($account)
            ->event('password_changed')
            ->log("{$action} tài khoản \"{$account->username}\"");
    }

    private function syncRole(Account $account, string $role): void
    {
        $old = $account->roles()->pluck('name')->all();
        $account->syncRoles([$role]);
        $new = $account->roles()->pluck('name')->all();

        if ($old !== $new) {
            activity('account')
                ->performedOn($account)
                ->event('role_changed')
                ->withProperties(['old' => ['role' => $old], 'attributes' => ['role' => $new]])
                ->log("Thay đổi vai trò tài khoản \"{$account->username}\"");
        }
    }

    public function delete(Account $account): void
    {
        $this->runMasterTransaction(function () use ($account) {
            // Tier 1.3: lock employee BEFORE account(s)
            if ($this->hasDatabase() && $account->employee_id) {
                $this->locks()->lockEmployees([(int) $account->employee_id]);
            }

            $lockedAdmins = $this->hasDatabase() ? $this->locks()->lockAdminAccounts() : [];
            $locked = ($this->hasDatabase() && $account->exists)
                ? Account::query()->whereKey($account->id)->lockForUpdate()->first()
                : null;

            if ($this->hasDatabase() && $account->exists && ! $locked) {
                return;
            }

            $target = $locked ?? $account;

            if ($target->is_protected) {
                throw new \RuntimeException('Không thể xoá tài khoản được bảo vệ.');
            }

            if ($locked && $target->hasRole('Admin')) {
                $this->assertAnotherActiveAdminExists($lockedAdmins, (int) $target->id);
            }

            $this->accountRepository->delete($account);
        });

        $this->flushPermissions();
    }

    public function usernameExists(string $username): bool
    {
        return $this->accountRepository->usernameExists($username);
    }

    public function deactivate(Account $account): void
    {
        $this->runMasterTransaction(function () use ($account) {
            // Tier 1.3: lock Admin accounts (id ASC) BEFORE target account to avoid AB-BA deadlock
            $lockedAdmins = $this->hasDatabase() ? $this->locks()->lockAdminAccounts() : [];
            $locked = ($this->hasDatabase() && $account->exists)
                ? Account::query()->whereKey($account->id)->lockForUpdate()->first()
                : null;
            $target = $locked ?? $account;

            if (($this->hasDatabase() && $account->exists && ! $locked) || $target->is_protected) {
                return;
            }

            if ($locked && $target->hasRole('Admin')) {
                $this->assertAnotherActiveAdminExists($lockedAdmins, (int) $target->id);
            }

            $this->accountRepository->update($account, [
                'status' => ActiveStatus::Inactive->value,
            ]);
            $this->bumpLockVersion($locked);
            $this->invalidateSessionsAndRememberToken((int) $target->id);
        });

        $this->flushPermissions();
    }

    private function invalidateSessionsAndRememberToken(int $accountId, ?string $exceptSessionId = null): void
    {
        if (! $this->hasDatabase() || $accountId <= 0) {
            return;
        }

        DB::table('accounts')
            ->where('id', $accountId)
            ->update(['remember_token' => Str::random(60)]);

        if (config('session.driver') === 'database') {
            $table = (string) config('session.table', 'sessions');
            if (Schema::hasTable($table)) {
                DB::table($table)
                    ->where('user_id', $accountId)
                    ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))
                    ->delete();
            }
        }
    }

    public function assertNotLastAdminForAccount(Account $account): void
    {
        $lockedAdmins = $this->locks()->lockAdminAccounts();
        if ($account->hasRole('Admin')) {
            $this->assertAnotherActiveAdminExists($lockedAdmins, (int) $account->id);
        }
    }

    private function assertAnotherActiveAdminExists(array $lockedAdmins, int $excludeAccountId): void
    {
        $remaining = 0;
        foreach ($lockedAdmins as $admin) {
            if ((int) $admin->id === $excludeAccountId) {
                continue;
            }
            $status = $admin->status instanceof ActiveStatus ? $admin->status : ActiveStatus::tryFrom((int) $admin->status);
            if ($status === ActiveStatus::Active) {
                $remaining++;
            }
        }

        if ($remaining < 1) {
            throw new \RuntimeException('Không thể xóa hoặc vô hiệu hóa tài khoản Admin hoạt động cuối cùng của hệ thống.');
        }
    }
}
