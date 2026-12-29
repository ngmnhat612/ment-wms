<?php

namespace App\Repositories\Contracts\Stocktake;

use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryFreeze;

interface InventoryFreezeRepositoryInterface
{
    public function create(array $headerData): InventoryFreeze;

    public function unfreeze(InventoryFreeze $freeze): InventoryFreeze;

    public function hasActiveFreeze(InventoryCheck $inventoryCheck): bool;

    public function createDetails(InventoryFreeze $freeze, array $rows): void;

    public function lockWarehouse(int $warehouseId): void;

    public function frozenLocationIds(int $warehouseId): array;
}
