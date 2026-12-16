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
}