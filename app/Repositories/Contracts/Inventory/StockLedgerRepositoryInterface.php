<?php

namespace App\Repositories\Contracts\Inventory;

use App\Models\Inventory\StockLedger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface StockLedgerRepositoryInterface
{
    /**
     * Ghi 1 dòng nhật ký giao dịch (append-only). Gọi từ StockService ngay
     * sau khi increase()/decrease() cập nhật thành công bảng `stocks`.
     */
    public function record(array $data): StockLedger;

    /**
     * Tìm kiếm + lọc danh sách nhật ký giao dịch (có phân trang), dùng cho
     * màn "Nhật ký giao dịch" (InventoryLedgerController::index).
     */
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    /** Truy vấn danh sách theo bộ lọc (chưa phân trang), dùng để xuất Excel theo chunk. */
    public function listQuery(array $filters): \Illuminate\Database\Eloquent\Builder;

    /**
     * Danh sách sê-ri thuộc cùng một nhóm giao dịch với bút toán đại diện $ledgerId.
     *
     * @return array{ledger: StockLedger, serials: Collection}
     */
    public function groupSerials(int $ledgerId): array;

    /**
     * Map [adjustment_id => check_id] theo danh sách phiếu điều chỉnh trên trang (tránh N+1).
     *
     * @param  int[]  $adjustmentIds
     * @return array<int, int>
     */
    public function adjustmentCheckIds(array $adjustmentIds): array;

    /**
     * Tổng số lượng Nhập / Xuất trong kỳ đang lọc (KPI cards).
     *
     * @return array{in: float, out: float}
     */
    public function totalsForFilters(array $filters): array;

    /**
     * Danh sách người thực hiện (id + tên hiển thị) đã từng phát sinh ít
     * nhất 1 giao dịch — dùng cho dropdown filter "Người thực hiện".
     */
    public function distinctCausers(): Collection;

    /**
     * Tổng hợp nhập–xuất–tồn theo kỳ, mỗi dòng 1 cặp (kho, vật tư); giữ cả vật
     * tư không phát sinh. Chỉ tính bút toán ở vị trí nội bộ, theo `direction`.
     * $from tính từ 00:00 của ngày đầu kỳ; $toExclusive là mốc LOẠI TRỪ
     * (00:00 ngày sau ngày cuối kỳ). Giá trị số lượng có thể là chuỗi tùy driver.
     * $onlyWithLedger = true: chỉ trả cặp đã có bút toán trước $toExclusive.
     */
    public function periodSummary(
        string $from,
        string $toExclusive,
        ?int $warehouseId = null,
        ?int $productId = null,
        ?array $categoryIds = null,
        bool $onlyWithLedger = false,
    ): Collection;
}
