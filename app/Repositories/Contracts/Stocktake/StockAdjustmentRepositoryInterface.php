<?php

namespace App\Repositories\Contracts\Stocktake;

use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Models\Stocktake\StockAdjustment;

interface StockAdjustmentRepositoryInterface
{
    public function findWithDetails(int $id): ?StockAdjustment;

    public function create(array $headerData): StockAdjustment;

    public function createDetailsFromCheckDetails(StockAdjustment $adjustment, $checkDetails): void;

    /**
     * Xóa toàn bộ StockAdjustmentDetail hiện có của phiếu, dùng khi
     * cập nhật lại danh sách dòng chênh lệch (edit).
     */
    public function deleteDetails(StockAdjustment $adjustment): void;

    public function generateCode(): string;

    // ===== B10: khóa dữ liệu chống điều chỉnh trùng (gọi trong DB::transaction) =====

    /** Khóa dòng phiếu điều chỉnh (lockForUpdate) và trả về bản đọc mới nhất. */
    public function lockAdjustment(int $id): ?StockAdjustment;

    /** Khóa dòng phiếu kiểm kê (lockForUpdate) và trả về bản đọc mới nhất. */
    public function lockInventoryCheck(int $id): ?InventoryCheck;

    /**
     * Khóa (lockForUpdate) và trả về các dòng kiểm kê được chọn thuộc phiếu,
     * chỉ gồm dòng có chênh lệch số lượng hoặc vị trí.
     *
     * @param  array<int>  $detailIds
     * @return \Illuminate\Support\Collection<int, InventoryCheckDetail>
     */
    public function lockDifferenceDetails(InventoryCheck $inventoryCheck, array $detailIds): \Illuminate\Support\Collection;

    /**
     * Chiếm các dòng kiểm kê cho phiếu điều chỉnh bằng một câu UPDATE có
     * điều kiện (locked_by_adjustment_id IS NULL).
     *
     * @param  array<int>  $checkDetailIds
     * @return int Số dòng chiếm được; khác count($checkDetailIds) nghĩa là có dòng đã bị phiếu khác giữ.
     */
    public function claimCheckDetails(array $checkDetailIds, int $adjustmentId): int;

    /** Trả khóa mọi dòng kiểm kê đang bị phiếu điều chỉnh này giữ. */
    public function releaseCheckDetails(int $adjustmentId): void;

    public function findLocation(int $id): ?\App\Models\Master\Location;
}
