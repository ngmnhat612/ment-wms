<?php

namespace App\Services\Inventory;

use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Repositories\Contracts\Inventory\StockLedgerRepositoryInterface;
use App\Repositories\Contracts\Master\LocationRepositoryInterface;
use App\Repositories\Contracts\Master\ProductRepositoryInterface;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;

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

    /** Các dòng dữ liệu cho file Excel, theo đúng bộ lọc của màn hình. */
    public function getExportRows(array $filters): array
    {
        return $this->ledgerRepository->allForExport($filters)
            ->map(fn ($r) => [
                $r->transaction_date->format('d/m/Y H:i'),
                $r->transaction_type->label(),
                $r->reference_code,
                $r->product_code,
                $r->product_name,
                $r->location_code,
                $r->lot_number,
                $r->serial_number,
                $r->uom_name,
                $r->direction->label(),
                ($r->direction === \App\Enums\LedgerDirection::In ? 1 : -1) * (float) $r->quantity,
                (float) $r->balance_after,
                $r->created_by_name,
            ])
            ->all();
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

    /**
     * Tổng hợp nhập–xuất–tồn theo kỳ cho báo cáo (B5): mỗi dòng 1 cặp kho + vật tư.
     *
     * - $dateFrom, $dateTo: 'Y-m-d'; $dateTo tính hết ngày (đến 23:59:59).
     * - $categoryIds: null hoặc [] = không lọc theo danh mục.
     * - opening_qty = (vào − ra) trước $dateFrom; in_qty/out_qty theo `direction`
     *   (phiếu điều chỉnh tính theo hướng của bút toán); closing_qty = opening + in − out.
     * - Giữ cả vật tư không phát sinh (các cột = 0). Chỉ tính vị trí nội bộ.
     * - $onlyWithLedger = true: bỏ cặp chưa từng có bút toán đến hết $dateTo
     *   (lọc ngay trong SQL, dùng khi không cần các dòng bằng 0).
     *
     * @return Collection<int, object{warehouse_id:int, product_id:int, product_code:string,
     *   product_name:string, category_id:?int, uom_name:?string,
     *   opening_qty:float, in_qty:float, out_qty:float, closing_qty:float}>
     *
     * @throws DomainException khi ngày sai định dạng hoặc $dateFrom sau $dateTo
     */
    public function getPeriodSummary(
        string $dateFrom,
        string $dateTo,
        ?int $warehouseId = null,
        ?int $productId = null,
        ?array $categoryIds = null,
        bool $onlyWithLedger = false,
    ): Collection {
        try {
            $from = Carbon::createFromFormat('Y-m-d', $dateFrom)->startOfDay();
            $to   = Carbon::createFromFormat('Y-m-d', $dateTo)->startOfDay();
        } catch (\Throwable) {
            throw new DomainException('Ngày không hợp lệ, hãy nhập theo dạng năm-tháng-ngày (ví dụ 2026-12-31).');
        }

        if ($from->gt($to)) {
            throw new DomainException('Từ ngày không được sau Đến ngày, hãy chọn lại kỳ báo cáo.');
        }

        return $this->ledgerRepository
            ->periodSummary(
                $from->format('Y-m-d H:i:s'),
                $to->addDay()->format('Y-m-d H:i:s'),
                $warehouseId,
                $productId,
                $categoryIds,
                $onlyWithLedger,
            )
            ->map(function ($row) {
                $row->opening_qty = round((float) $row->opening_qty, 3);
                $row->in_qty      = round((float) $row->in_qty, 3);
                $row->out_qty     = round((float) $row->out_qty, 3);
                $row->closing_qty = round($row->opening_qty + $row->in_qty - $row->out_qty, 3);

                return $row;
            });
    }
}
