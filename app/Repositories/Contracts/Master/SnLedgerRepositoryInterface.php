<?php

namespace App\Repositories\Contracts\Master;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface SnLedgerRepositoryInterface
{
    /**
     * Danh sách các dòng Nhập/Xuất vật tư (đã Hoàn thành) thuộc 1 Dự án
     * (sns.id), gộp từ stock_receipt_detail (Nhập) và stock_issue_detail
     * (Xuất) — dùng cho màn "Chi tiết dự án" (SnController::show).
     */
    public function searchBySn(int $snId, array $filters, int $perPage = 20): LengthAwarePaginator;

    /**
     * Danh sách Sê-ri thuộc 1 dòng phiếu Nhập/Xuất (đã Hoàn thành) của Dự án —
     * dùng cho modal "Xem chi tiết Sê-ri" ở màn Chi tiết dự án.
     *
     * @return array{product_code: ?string, product_name: ?string, lot_number: mixed, serials: array<int, array{serial_number: string}>}
     */
    public function getLineSerials(int $snId, string $direction, int $lineId): array;
}