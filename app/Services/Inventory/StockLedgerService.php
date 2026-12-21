<?php

namespace App\Services\Inventory;

use App\Enums\LedgerDirection;
use App\Exports\StockLedgerExport;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Location;
use App\Models\Master\Warehouse;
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

    /** File Excel theo đúng bộ lọc của màn hình. */
    public function makeExport(array $filters): StockLedgerExport
    {
        return new StockLedgerExport($this->ledgerRepository->listQuery($filters));
    }

    /** Dữ liệu trang chi tiết: bút toán, vị trí nguồn/đích, link chứng từ. */
    public function getDetail(int $id): array
    {
        $ledger = $this->ledgerRepository->findWithRelations($id);
        $legs   = $ledger->transfer_group ? $this->ledgerRepository->transferLegs($ledger) : collect();

        return [
            'ledger'        => $ledger,
            'balanceBefore' => StockLedger::balanceBefore((float) $ledger->balance_after, (float) $ledger->quantity, $ledger->direction),
            'fromLeg'       => $legs->first(fn ($l) => $l->direction === LedgerDirection::Out),
            'toLeg'         => $legs->first(fn ($l) => $l->direction === LedgerDirection::In),
            'documentUrl'   => $this->documentUrl($ledger),
        ];
    }

    private function documentUrl(StockLedger $ledger): ?string
    {
        if (! $ledger->reference_id) {
            return null;
        }

        return match ($ledger->reference_type) {
            'stock_receipt'    => route('receipts.show', $ledger->reference_id),
            'stock_issue'      => route('issues.show', $ledger->reference_id),
            'stock_adjustment' => ($checkId = $this->ledgerRepository->adjustmentCheckId((int) $ledger->reference_id))
                ? route('stocktakes.adjustment.show', [$checkId, $ledger->reference_id])
                : null,
            default            => null,
        };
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
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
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
