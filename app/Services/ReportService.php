<?php

namespace App\Services;

use App\Repositories\Contracts\Master\ProductRepositoryInterface;
use App\Repositories\Contracts\Report\AlertReportRepositoryInterface;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Báo cáo Tổng hợp Nhập–Xuất–Tồn (B5).
 *
 * Số liệu lấy từ StockLedgerService::getPeriodSummary (A2); service này chỉ
 * chuẩn hóa bộ lọc, ẩn dòng không có số, gắn tên kho/danh mục và dựng dữ liệu
 * dùng chung cho màn hình, PDF và Excel.
 */
class ReportService
{
    public const EXPORT_HEADINGS = [
        'Mã vật tư', 'Tên vật tư', 'Danh mục', 'Kho', 'ĐVT', 'Tồn đầu', 'Nhập', 'Xuất', 'Tồn cuối',
    ];

    public function __construct(
        private readonly StockLedgerService $ledgerService,
        private readonly AlertReportRepositoryInterface $repository,
        private readonly ProductRepositoryInterface $products,
    ) {}

    /**
     * @param  array{date_from?:?string, date_to?:?string, warehouse_id?:?int, category_id?:?int, product_id?:?int}  $filters
     * @return array{filters: array, rows: Collection}
     *
     * @throws \DomainException khi kỳ báo cáo không hợp lệ (ném từ getPeriodSummary)
     */
    public function stockSummary(array $filters = []): array
    {
        $filters = $this->normalizeFilters($filters);
        $warehouses = $this->repository->warehouses()->keyBy('id');
        $categories = $this->repository->categories()->keyBy('id');

        $rows = $this->ledgerService
            ->getPeriodSummary(
                $filters['date_from'],
                $filters['date_to'],
                $filters['warehouse_id'],
                $filters['product_id'],
                $this->categoryIds($filters['category_id']) ?: null,
                onlyWithLedger: true,
            )
            // Cặp có bút toán vẫn có thể bằng 0 hết (đã xuất sạch trước kỳ); ẩn đi.
            ->reject(fn ($r) => $r->opening_qty == 0 && $r->in_qty == 0 && $r->out_qty == 0 && $r->closing_qty == 0)
            ->map(function ($row) use ($warehouses, $categories) {
                $row->warehouse_name = $warehouses->get($row->warehouse_id)->name ?? '-';
                $row->category_code = $categories->get($row->category_id)->code ?? null;
                $row->category_name = $categories->get($row->category_id)->name ?? null;

                return $row;
            })
            ->values();

        return ['filters' => $filters, 'rows' => $rows];
    }

    /** Kỳ mặc định: từ đầu tháng của "đến ngày" (mặc định hôm nay) đến "đến ngày". */
    public function normalizeFilters(array $filters): array
    {
        $to = filled($filters['date_to'] ?? null)
            ? (string) $filters['date_to']
            : Carbon::today()->format('Y-m-d');

        $from = filled($filters['date_from'] ?? null)
            ? (string) $filters['date_from']
            : Carbon::createFromFormat('Y-m-d', $to)->startOfMonth()->format('Y-m-d');

        return [
            'date_from' => $from,
            'date_to' => $to,
            'warehouse_id' => filled($filters['warehouse_id'] ?? null) ? (int) $filters['warehouse_id'] : null,
            'category_id' => filled($filters['category_id'] ?? null) ? (int) $filters['category_id'] : null,
            'product_id' => filled($filters['product_id'] ?? null) ? (int) $filters['product_id'] : null,
        ];
    }

    public function filterOptions(): array
    {
        return [
            'warehouses' => $this->repository->warehouses(),
            'categories' => $this->repository->categories(),
            'products' => $this->products->allOrdered(),
        ];
    }

    /** Nhãn bộ lọc để in trên PDF. */
    public function filterLabels(array $filters): array
    {
        return [
            'warehouse' => $filters['warehouse_id']
                ? ($this->repository->warehouses()->firstWhere('id', $filters['warehouse_id'])->name ?? '-')
                : 'Tất cả kho',
            'category' => $filters['category_id']
                ? ($this->repository->categories()->firstWhere('id', $filters['category_id'])->name ?? '-')
                : 'Tất cả danh mục',
            'product' => $filters['product_id']
                ? ($this->products->allOrdered()->firstWhere('id', $filters['product_id'])->name ?? '-')
                : 'Tất cả vật tư',
        ];
    }

    /** Dòng cho file Excel: cùng thứ tự cột và cùng dữ liệu với bảng trên màn hình. */
    public function exportRows(Collection $rows): array
    {
        return $rows->map(fn ($r) => [
            $r->product_code,
            $r->product_name,
            $r->category_name,
            $r->warehouse_name,
            $r->uom_name,
            (float) $r->opening_qty,
            (float) $r->in_qty,
            (float) $r->out_qty,
            (float) $r->closing_qty,
        ])->all();
    }

    /** Danh mục được chọn cùng toàn bộ danh mục con. */
    private function categoryIds(?int $categoryId): array
    {
        if (! $categoryId) {
            return [];
        }

        $children = $this->repository->categories()->groupBy('parent_id');
        $ids = [];
        $queue = [$categoryId];

        while ($queue) {
            $id = array_shift($queue);

            if (in_array($id, $ids, true)) {
                continue;
            }

            $ids[] = $id;

            foreach ($children->get($id, []) as $child) {
                $queue[] = (int) $child->id;
            }
        }

        return $ids;
    }
}
