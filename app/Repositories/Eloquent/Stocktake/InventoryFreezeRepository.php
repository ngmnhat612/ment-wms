<?php

namespace App\Repositories\Eloquent\Stocktake;

use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Models\Master\Warehouse;
use App\Models\Stocktake\InventoryFreeze;
use App\Repositories\Contracts\Stocktake\InventoryFreezeRepositoryInterface;

class InventoryFreezeRepository implements InventoryFreezeRepositoryInterface
{
    public function create(array $headerData): InventoryFreeze
    {
        return InventoryFreeze::create($headerData);
    }

    public function unfreeze(InventoryFreeze $freeze): InventoryFreeze
    {
        $freeze->update(['unfrozen_at' => now()]);

        return $freeze->fresh();
    }

    public function hasActiveFreeze(InventoryCheck $inventoryCheck): bool
    {
        return $inventoryCheck->freezes()->whereNull('unfrozen_at')->exists();
    }

    public function createDetails(InventoryFreeze $freeze, array $rows): void
    {
        foreach ($rows as $row) {
            $freeze->details()->create([
                'freeze_scope' => $row['freeze_scope'],
                'location_id'  => $row['location_id'],
            ]);
        }
    }

    public function lockWarehouse(int $warehouseId): void
    {
        Warehouse::query()->whereKey($warehouseId)->lockForUpdate()->first();
    }

    public function frozenLocationIds(int $warehouseId): array
    {
        $activeCheckIds = InventoryFreeze::query()
            ->where('warehouse_id', $warehouseId)
            ->whereNull('unfrozen_at')
            ->pluck('check_id');

        if ($activeCheckIds->isEmpty()) {
            return [];
        }

        return InventoryCheckDetail::query()
            ->whereIn('inventory_check_id', $activeCheckIds)
            ->whereNotNull('system_location_id')
            ->distinct()
            ->pluck('system_location_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}