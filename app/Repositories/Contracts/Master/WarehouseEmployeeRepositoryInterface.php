<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Warehouse;
use App\Models\Master\WarehouseEmployee;

interface WarehouseEmployeeRepositoryInterface
{
    public function findWarehouseOrFail(int $warehouseId): Warehouse;

    public function create(array $data): WarehouseEmployee;

    public function update(WarehouseEmployee $warehouseEmployee, array $data): WarehouseEmployee;

    public function delete(WarehouseEmployee $warehouseEmployee): bool;

    public function clearPrimaryForWarehouse(int $warehouseId): void;

    public function clearPrimaryForWarehouseExcept(int $warehouseId, int $exceptId): void;
}
