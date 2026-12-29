<?php

namespace App\Services\Master;

use App\Models\Master\WarehouseEmployee;
use App\Repositories\Contracts\Master\WarehouseEmployeeRepositoryInterface;
use Illuminate\Support\Facades\DB;

class WarehouseEmployeeService
{
    public function __construct(
        private readonly WarehouseEmployeeRepositoryInterface $warehouseEmployeeRepository,
    ) {}

    public function assign(array $data): WarehouseEmployee
    {

        $this->warehouseEmployeeRepository->findWarehouseOrFail($data['warehouse_id']);

        return DB::transaction(function () use ($data) {
            if (! empty($data['is_primary'])) {
                $this->warehouseEmployeeRepository->clearPrimaryForWarehouse($data['warehouse_id']);
            }

            return $this->warehouseEmployeeRepository->create([
                'warehouse_id' => $data['warehouse_id'],
                'employee_id' => $data['employee_id'],
                'is_primary' => (bool) ($data['is_primary'] ?? false),
            ]);
        });
    }

    public function updatePrimary(WarehouseEmployee $warehouseEmployee, array $data): WarehouseEmployee
    {
        $isPrimary = (bool) ($data['is_primary'] ?? false);

        return DB::transaction(function () use ($warehouseEmployee, $isPrimary) {
            if ($isPrimary) {
                $this->warehouseEmployeeRepository->clearPrimaryForWarehouseExcept(
                    $warehouseEmployee->warehouse_id,
                    $warehouseEmployee->id,
                );
            }

            return $this->warehouseEmployeeRepository->update($warehouseEmployee, [
                'is_primary' => $isPrimary,
            ]);
        });
    }

    public function unassign(WarehouseEmployee $warehouseEmployee): bool
    {
        return $this->warehouseEmployeeRepository->delete($warehouseEmployee);
    }
}
