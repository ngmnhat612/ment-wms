<?php

namespace App\Repositories\Contracts\Stocktake;

use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryFreeze;

interface InventoryFreezeRepositoryInterface
{
    public function create(array $headerData): InventoryFreeze;

    public function unfreeze(InventoryFreeze $freeze): InventoryFreeze;

    public function hasActiveFreeze(InventoryCheck $inventoryCheck): bool;

    /**
     * Lấy toàn bộ ID vị trí đang bị đóng băng (do BẤT KỲ phiếu kiểm kê nào
     * còn hiệu lực) trong phạm vi 1 kho — dùng để chặn nhập/xuất kho.
     * - Đóng băng "Toàn kho" (EntireWarehouse): trả về TOÀN BỘ vị trí của
     *   phiếu kiểm kê đó (suy ra từ inventory_check_detail.system_location_id).
     * - Đóng băng "Theo khu vực" (ByArea): chỉ trả về các vị trí đã được
     *   chọn khi tạo phiếu (cũng suy ra từ inventory_check_detail).
     *
     * @return int[]
     */
    public function frozenLocationIds(int $warehouseId): array;
}