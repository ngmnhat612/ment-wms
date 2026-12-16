<?php

namespace App\Services\Inventory;

use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Repositories\Contracts\Inventory\StockLedgerRepositoryInterface;
use App\Repositories\Contracts\Master\LocationRepositoryInterface;
use App\Repositories\Contracts\Master\ProductRepositoryInterface;

class StockLedgerService
{
    public function __construct(
        private readonly StockLedgerRepositoryInterface $ledgerRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly LocationRepositoryInterface $locationRepository,
    ) {}

    // ===== READ =====

    /**
     * Danh sách nhật ký giao dịch (có phân trang) + KPI tổng Nhập/Xuất
     * trong kỳ đang lọc, dùng cho màn "Nhật ký giao dịch".
     */
    public function getLedgerList(array $filters): array
    {
        $ledgers = $this->ledgerRepository->search($filters);
        $totals  = $this->ledgerRepository->totalsForFilters($filters);

        return [
            'ledgers'  => $ledgers,
            'totalIn'  => $totals['in'],
            'totalOut' => $totals['out'],
        ];
    }

    /**
     * Dữ liệu filter dropdown (hàng hóa, vị trí, người thực hiện) cho màn
     * "Nhật ký giao dịch". Lấy TOÀN BỘ sản phẩm/vị trí (không lọc active)
     * vì lịch sử cũ có thể liên quan tới hàng/vị trí đã ngừng dùng.
     */
    public function getFilterOptions(): array
    {
        return [
            'products'  => $this->productRepository->allOrdered(),
            'locations' => $this->locationRepository->allInternalOrdered(),
            'users'     => $this->ledgerRepository->distinctCausers(),
        ];
    }
}