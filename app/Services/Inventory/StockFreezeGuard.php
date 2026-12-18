<?php

namespace App\Services\Inventory;

use App\Enums\InventoryCheckScope;
use App\Models\Master\Location;
use App\Models\Master\Warehouse;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Models\Stocktake\InventoryFreeze;
use Illuminate\Support\Facades\DB;

/**
 * Kiểm tra kho/vị trí có đang bị đóng băng để kiểm kê hay không (A9).
 *
 * Chỉ ĐỌC dữ liệu của module kiểm kê (inventory_freeze, inventory_check_detail);
 * không sửa nghiệp vụ Stocktake. Được StockService gọi trước mọi thao tác
 * làm thay đổi tồn kho, nên không thể đi vòng qua bằng cách gọi trực tiếp service.
 *
 * Quy tắc phạm vi:
 *  - Phiếu kiểm kê "Toàn kho" còn băng: chặn MỌI vị trí của kho đó.
 *  - Phiếu kiểm kê "Theo khu vực" còn băng: chỉ chặn các vị trí có trong
 *    chi tiết phiếu (và vị trí con cháu của chúng).
 */
class StockFreezeGuard
{
    /**
     * @param  array<int, int|null>  $locationIds  Các vị trí mà giao dịch chạm tới (nguồn + đích).
     * @throws StockFrozenException
     */
    public function assertNotFrozen(int $warehouseId, array $locationIds): void
    {
        // Khóa dòng kho trong transaction để một phiếu kiểm kê bắt đầu đồng
        // thời (nếu cũng khóa dòng kho này) phải chờ giao dịch đang chạy.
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

    /**
     * Vị trí bị băng của một phiếu "Theo khu vực": các vị trí đã đóng băng
     * (inventory_freeze_detail, gồm cả vị trí trống) cùng toàn bộ con cháu.
     * Đóng băng tạo trước khi có dữ liệu này thì dùng chi tiết phiếu kiểm kê.
     *
     * @return int[]
     */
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
