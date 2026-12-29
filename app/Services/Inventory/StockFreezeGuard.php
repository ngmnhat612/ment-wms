<?php

namespace App\Services\Inventory;

use App\Enums\InventoryCheckScope;
use App\Models\Master\Location;
use App\Models\Master\Warehouse;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Models\Stocktake\InventoryFreeze;
use Illuminate\Support\Facades\DB;

class StockFreezeGuard
{
    public function assertNotFrozen(int $warehouseId, array $locationIds): void
    {

        if (DB::transactionLevel() > 0) {
            Warehouse::query()->whereKey($warehouseId)->lockForUpdate()->first();
        }

        $freezes = InventoryFreeze::query()
            ->active()
            ->where('warehouse_id', $warehouseId)
            ->with('inventoryCheck:id,code')
            ->get();

        if ($freezes->isEmpty()) {
            return;
        }

        $locationIds = array_values(array_unique(array_map('intval', array_filter($locationIds))));

        foreach ($freezes as $freeze) {
            $checkCode = (string) ($freeze->inventoryCheck?->code ?? $freeze->check_id);

            if ($freeze->check_type === InventoryCheckScope::EntireWarehouse) {
                throw new StockFrozenException(
                    "Kho đang bị đóng băng để kiểm kê toàn kho (phiếu kiểm kê {$checkCode}).",
                    $checkCode
                );
            }

            $hit = array_values(array_intersect($locationIds, $this->frozenLocationIds($freeze)));

            if ($hit) {
                $locationCode = Location::query()->whereKey($hit[0])->value('code') ?? "#{$hit[0]}";

                throw new StockFrozenException(
                    "Vị trí {$locationCode} đang bị đóng băng để kiểm kê (phiếu kiểm kê {$checkCode}).",
                    $checkCode
                );
            }
        }
    }

    private function frozenLocationIds(InventoryFreeze $freeze): array
    {
        $base = $freeze->details()
            ->whereNotNull('location_id')
            ->pluck('location_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($base === []) {
            $base = InventoryCheckDetail::query()
                ->where('inventory_check_id', $freeze->check_id)
                ->whereNotNull('system_location_id')
                ->distinct()
                ->pluck('system_location_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $all = $base;

        foreach (Location::query()->whereIn('id', $base)->get() as $location) {
            $all = array_merge($all, $location->getDescendantIds());
        }

        return array_values(array_unique($all));
    }
}
