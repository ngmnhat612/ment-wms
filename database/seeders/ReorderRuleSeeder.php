<?php

namespace Database\Seeders;

use App\Enums\ActiveStatus;
use App\Models\Master\Employee;
use App\Models\Master\Product;
use App\Models\Master\ReorderRule;
use App\Models\Master\Warehouse;
use Illuminate\Database\Seeder;

class ReorderRuleSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() && ! config('app.seed_demo', false)) {
            return;
        }

        $warehouseId = Warehouse::where('code', 'WH0001')->firstOrFail()->id;
        $employeeId = Employee::where('code', 'NV0002')->value('id');

        $rules = [
            'DEMO-DUOIMIN' => [50, 200],
            'DEMO-HETHANG' => [20, 100],
            'DEMO-DUHANG' => [20, 600],
        ];

        foreach ($rules as $code => [$min, $max]) {
            ReorderRule::firstOrCreate(
                [
                    'product_id' => Product::where('code', $code)->firstOrFail()->id,
                    'warehouse_id' => $warehouseId,
                ],
                [
                    'employee_id' => $employeeId,
                    'min_qty' => $min,
                    'max_qty' => $max,
                    'status' => ActiveStatus::Active->value,
                ]
            );
        }
    }
}
