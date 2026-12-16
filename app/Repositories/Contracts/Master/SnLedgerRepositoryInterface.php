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
}