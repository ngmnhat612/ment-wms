<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Repositories\Contracts\Master\AccountRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AccountService
{
    public function __construct(
        private readonly AccountRepositoryInterface $accountRepository,
    ) {}

    public function create(Employee $employee, array $data): Account
    {
        if ($employee->account()->exists()) {
            throw new \RuntimeException("Nhân viên \"{$employee->name}\" đã có tài khoản.");
        }

        return DB::transaction(function () use ($employee, $data) {
            $account = $this->accountRepository->create([
                'employee_id' => $employee->id,
                'username' => $data['username'],
                'password' => Hash::make($data['password']),
                'status' => $data['account_status'] ?? 1,
            ]);

            $this->syncRole($account, $data['role']);

            return $account;
        });
    }

    public function update(Account $account, array $data): Account
    {
        DB::transaction(function () use ($account, $data) {
            $payload = ['status' => $data['account_status']];

            if (! empty($data['new_password'])) {
                $payload['password'] = Hash::make($data['new_password']);
            }

            $this->accountRepository->update($account, $payload);

            if (! empty($data['new_password'])) {
                $this->logPasswordChange($account, 'Đặt lại mật khẩu');
            }

            $this->syncRole($account, $data['role']);
        });

        return $account->fresh();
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
        if ($account->is_protected) {
            throw new \RuntimeException('Không thể xoá tài khoản được bảo vệ.');
        }

        $this->accountRepository->delete($account);
    }

    public function usernameExists(string $username): bool
    {
        return $this->accountRepository->usernameExists($username);
    }

    public function deactivate(Account $account): void
    {
        if ($account->is_protected) {
            return;
        }

        $this->accountRepository->update($account, ['status' => ActiveStatus::Inactive->value]);
    }
}
