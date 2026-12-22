<?php

namespace Database\Seeders;

use App\Enums\ActiveStatus;
use App\Models\Master\Employee;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $employees = [
            [
                'code'            => 'NV0001',
                'name'            => 'Administrator',
                'unique_name'     => 'Administrator',
                'department_name' => null, // không thuộc bộ phận nào
            ],
            [
                'code'            => 'NV0002',
                'name'            => 'Nguyễn Thủ Kho',
                'unique_name'     => 'Nguyễn Thủ Kho NV0002',
                'department_name' => 'Kho',
            ],
            [
                'code'            => 'NV0003',
                'name'            => 'Trần Nhân Viên Kho',
                'unique_name'     => 'Trần Nhân Viên Kho NV0003',
                'department_name' => 'Kho',
            ],
            [
                'code'            => 'NV0004',
                'name'            => 'Lê Cung Ứng',
                'unique_name'     => 'Lê Cung Ứng NV0004',
                'department_name' => 'Cung ứng',
            ],
            [
                'code'            => 'NV0005',
                'name'            => 'Phạm Quản Lý Điện',
                'unique_name'     => 'Phạm Quản Lý Điện NV0005',
                'department_name' => 'Điện',
            ],
            [
                'code'            => 'NV0006',
                'name'            => 'Hoàng Nhân Viên Điện',
                'unique_name'     => 'Hoàng Nhân Viên Điện NV0006',
                'department_name' => 'Điện',
            ],
            [
                'code'            => 'NV0007',
                'name'            => 'Vũ Chưa Có Bộ Phận',
                'unique_name'     => 'Vũ Chưa Có Bộ Phận NV0007',
                'department_name' => null, // dùng để thử tài khoản chưa được phân bộ phận
            ],
        ];

        foreach ($employees as $data) {
            $departmentId = $data['department_name']
                ? DB::table('departments')->where('name', $data['department_name'])->value('id')
                : null;

            Employee::firstOrCreate(
                ['code' => $data['code']],
                [
                    'name'          => $data['name'],
                    'unique_name'   => $data['unique_name'],
                    'phone_number'  => null,
                    'department_id' => $departmentId,
                    'status'        => ActiveStatus::Active->value,
                ]
            );
        }
    }
}