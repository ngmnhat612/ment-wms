<?php

namespace App\Services\Stocktake;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryFreeze;
use App\Repositories\Contracts\Stocktake\InventoryFreezeRepositoryInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InventoryFreezeService
{
    public function __construct(
        private InventoryFreezeRepositoryInterface $freezeRepository,
    ) {}

    /**
     * Đóng băng kho (hoặc khu vực) để kiểm kê. Chỉ cho phép khi phiếu đang
     * InProgress và chưa có đóng băng nào còn hiệu lực.
     *
     * Phạm vi được ghi vào `inventory_freeze_detail`:
     *  - Toàn kho: 1 dòng (freeze_scope = Toàn kho, location_id = null).
     *  - Theo khu vực: mỗi vị trí trong $locationIds 1 dòng (chưa bung vị trí
     *    con cháu — nơi đọc tự bung khi cần).
     *
     * @param array<int> $locationIds Vị trí đã chọn khi tạo phiếu (chỉ dùng khi Theo khu vực).
     */
    public function freeze(InventoryCheck $inventoryCheck, int $freezeScope, array $locationIds = []): InventoryFreeze
    {
        if ($inventoryCheck->status !== InventoryCheckStatus::InProgress) {
            throw new \DomainException('Chỉ có thể đóng băng kho khi phiếu đang ở trạng thái Đang kiểm kê.');
        }

        if ($this->freezeRepository->hasActiveFreeze($inventoryCheck)) {
            throw new \DomainException('Phiếu kiểm kê này đang có một đóng băng còn hiệu lực.');
        }

        return DB::transaction(function () use ($inventoryCheck, $freezeScope, $locationIds) {
            $freeze = $this->freezeRepository->create([
                'check_id'     => $inventoryCheck->id,
                'warehouse_id' => $inventoryCheck->warehouse_id,
                'check_type'   => $freezeScope,
                'frozen_by'    => Auth::id(),
                'frozen_at'    => now(),
                'unfrozen_at'  => null,
            ]);

            $this->freezeRepository->createDetails($freeze, $this->buildDetailRows($freezeScope, $locationIds));

            return $freeze;
        });
    }

    /**
     * @param array<int> $locationIds
     * @return array<int, array{freeze_scope: int, location_id: ?int}>
     */
    private function buildDetailRows(int $freezeScope, array $locationIds): array
    {
        if ($freezeScope === InventoryCheckScope::EntireWarehouse->value) {
            return [['freeze_scope' => $freezeScope, 'location_id' => null]];
        }

        $ids = array_values(array_unique(array_map('intval', array_filter($locationIds))));

        return array_map(
            fn (int $id) => ['freeze_scope' => $freezeScope, 'location_id' => $id],
            $ids
        );
    }

    /**
     * Mở đóng băng — cho phép giao dịch nhập/xuất trở lại trên phạm vi tương ứng.
     */
    public function unfreeze(InventoryFreeze $freeze): InventoryFreeze
    {
        if (! $freeze->isActive()) {
            throw new \DomainException('Đóng băng này đã được mở trước đó.');
        }

        return $this->freezeRepository->unfreeze($freeze);
    }
}
