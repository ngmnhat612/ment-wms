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
     * Ghi phạm vi đóng băng vào `inventory_freeze_detail`.
     * Mỗi phần tử: ['freeze_scope' => int, 'location_id' => ?int].
     *
     * @param array<int, array{freeze_scope: int, location_id: ?int}> $rows
     */
    public function createDetails(InventoryFreeze $freeze, array $rows): void;

    /**
     * Khóa dòng `warehouses` của kho (SELECT ... FOR UPDATE) trong transaction
     * đang mở. StockFreezeGuard khóa cùng dòng này, nên bắt đầu kiểm kê và
     * giao dịch tồn kho trên cùng kho phải chạy tuần tự.
     */
    public function lockWarehouse(int $warehouseId): void;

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