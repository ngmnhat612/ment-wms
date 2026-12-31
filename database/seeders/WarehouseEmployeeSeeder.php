<?php

namespace Database\Seeders;

use App\Models\Master\Employee;
use App\Models\Master\Warehouse;
use App\Models\Master\WarehouseEmployee;
use Illuminate\Database\Seeder;

class WarehouseEmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $warehouse = Warehouse::where('code', 'WH0001')->firstOrFail();

        $codes = ['NV0001', 'NV0002', 'NV0003', 'NV0004'];

        foreach ($codes as $code) {
            $employee = Employee::where('code', $code)->firstOrFail();

            WarehouseEmployee::firstOrCreate(
                [
                    'warehouse_id' => $warehouse->id,
                    'employee_id' => $employee->id,
                ],
                ['is_primary' => $code === 'NV0002']
            );
        }

        $thuKho = Employee::where('code', 'NV0002')->firstOrFail();
        if (! $warehouse->manager_id) {
            $warehouse->update(['manager_id' => $thuKho->id]);
        }
    }
}
