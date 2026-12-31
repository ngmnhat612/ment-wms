<?php

namespace App\Repositories\Eloquent\Stocktake;

use App\Enums\InventoryCheckScope;
use App\Models\Master\Location;
use App\Models\Master\Warehouse;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryCheckDetail;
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
                'location_id' => $row['location_id'],
            ]);
        }
    }

    public function lockWarehouse(int $warehouseId): void
    {
        Warehouse::query()->whereKey($warehouseId)->lockForUpdate()->first();
    }

    public function frozenLocationIds(int $warehouseId): array
    {
        $activeFreezes = InventoryFreeze::query()
            ->where('warehouse_id', $warehouseId)
            ->whereNull('unfrozen_at')
            ->with('details')
            ->get();

        if ($activeFreezes->isEmpty()) {
            return [];
        }

        if ($activeFreezes->contains(fn (InventoryFreeze $f) => $f->check_type === InventoryCheckScope::EntireWarehouse)) {
            return Location::query()
                ->where('warehouse_id', $warehouseId)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $baseIds = [];
        foreach ($activeFreezes as $freeze) {
            $detailLocs = $freeze->details
                ->pluck('location_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($detailLocs !== []) {
                $baseIds = array_merge($baseIds, $detailLocs);
            } else {
                $checkLocs = InventoryCheckDetail::query()
                    ->where('inventory_check_id', $freeze->check_id)
                    ->whereNotNull('system_location_id')
                    ->distinct()
                    ->pluck('system_location_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $baseIds = array_merge($baseIds, $checkLocs);
            }
        }

        $baseIds = array_values(array_unique($baseIds));
        if ($baseIds === []) {
            return [];
        }

        $childrenByParent = [];
        foreach (Location::query()->where('warehouse_id', $warehouseId)->whereNotNull('parent_id')->get(['id', 'parent_id']) as $loc) {
            $childrenByParent[(int) $loc->parent_id][] = (int) $loc->id;
        }

        $visited = [];
        $queue = $baseIds;
        while ($queue !== []) {
            $cur = array_shift($queue);
            if (isset($visited[$cur])) {
                continue;
            }
            $visited[$cur] = true;
            foreach ($childrenByParent[$cur] ?? [] as $childId) {
                if (! isset($visited[$childId])) {
                    $queue[] = $childId;
                }
            }
        }

        return array_keys($visited);
    }
}
