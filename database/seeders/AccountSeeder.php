<?php

namespace Database\Seeders;

use App\Enums\ActiveStatus;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AccountSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() && ! config('app.seed_demo', false)) {
            $adminPassword = (string) config('app.seed_admin_password', '');
            if (strlen($adminPassword) < 12) {
                throw new \RuntimeException(
                    'Trong môi trường production, vui lòng cấu hình SEED_ADMIN_PASSWORD (>= 12 ký tự) trước khi chạy AccountSeeder.'
                );
            }

            $accounts = [[
                'employee_code' => 'NV0001',
                'username' => (string) config('app.seed_admin_username', 'admin@warehouse.local'),
                'password' => $adminPassword,
                'role' => 'Admin',
                'is_protected' => true,
            ]];
        } else {
            $accounts = [
                [
                    'employee_code' => 'NV0001',
                    'username' => 'admin@warehouse.local',
                    'password' => 'Admin@1234',
                    'role' => 'Admin',
                    'is_protected' => true,
                ],
                [
                    'employee_code' => 'NV0002',
                    'username' => 'manager@warehouse.local',
                    'password' => 'Test@1234',
                    'role' => 'Quản lý',
                    'is_protected' => false,
                ],
                [
                    'employee_code' => 'NV0003',
                    'username' => 'employee@warehouse.local',
                    'password' => 'Test@1234',
                    'role' => 'Nhân viên',
                    'is_protected' => false,
                ],
                [
                    'employee_code' => 'NV0004',
                    'username' => 'otheremployee@warehouse.local',
                    'password' => 'Test@1234',
                    'role' => 'Nhân viên',
                    'is_protected' => false,
                ],
                [
                    'employee_code' => 'NV0005',
                    'username' => 'electricmanager@warehouse.local',
                    'password' => 'Test@1234',
                    'role' => 'Quản lý',
                    'is_protected' => false,
                ],
                [
                    'employee_code' => 'NV0006',
                    'username' => 'electricemployee@warehouse.local',
                    'password' => 'Test@1234',
                    'role' => 'Nhân viên',
                    'is_protected' => false,
                ],
                [
                    'employee_code' => 'NV0007',
                    'username' => 'nodepartment@warehouse.local',
                    'password' => 'Test@1234',
                    'role' => 'Nhân viên',
                    'is_protected' => false,
                ],
            ];
        }

        foreach ($accounts as $data) {
            $employee = Employee::where('code', $data['employee_code'])->firstOrFail();

            $account = Account::where('employee_id', $employee->id)->first()
                ?? Account::where('username', $data['username'])->first();

            if (! $account) {
                $account = new Account([
                    'employee_id' => $employee->id,
                    'username' => $data['username'],
                    'password' => Hash::make($data['password']),
                    'status' => ActiveStatus::Active->value,
                ]);
                $account->is_protected = $data['is_protected'];
                $account->save();
            } elseif ($account->is_protected !== $data['is_protected'] && $data['is_protected']) {
                $account->is_protected = true;
                $account->save();
            }

            if ($account->wasRecentlyCreated || $account->roles()->doesntExist()) {
                $account->syncRoles([$data['role']]);
            }
        }
    }
}
