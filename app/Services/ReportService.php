<?php

namespace App\Services;

use App\Repositories\Contracts\Master\ProductRepositoryInterface;
use App\Repositories\Contracts\Report\AlertReportRepositoryInterface;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ReportService
{
    public function __construct(
        private readonly StockLedgerService $ledgerService,
        private readonly AlertReportRepositoryInterface $repository,
        private readonly ProductRepositoryInterface $products,
    ) {}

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

    public function exportHeadings(bool $showWarehouse = false): array
    {
        $cols = ['STT', 'Mã MenT', 'Tên vật tư', 'Danh mục'];
        if ($showWarehouse) {
            $cols[] = 'Kho';
        }

        return array_merge($cols, ['ĐVT', 'Tồn đầu', 'Nhập', 'Xuất', 'Tồn cuối']);
    }

    public function exportRows(Collection $rows, bool $showWarehouse = false): array
    {
        return $rows->values()->map(function ($r, int $i) use ($showWarehouse) {
            $cols = [
                $i + 1,
                $r->product_code,
                $r->product_name,
                $r->category_name ?? '-',
            ];

            if ($showWarehouse) {
                $cols[] = $r->warehouse_name;
            }

            return array_merge($cols, [
                $r->uom_name ?? '-',
                (float) $r->opening_qty,
                (float) $r->in_qty,
                (float) $r->out_qty,
                (float) $r->closing_qty,
            ]);
        })->all();
    }

    public function exportTotals(Collection $rows): array
    {
        return [
            'opening' => round((float) $rows->sum('opening_qty'), 3),
            'in' => round((float) $rows->sum('in_qty'), 3),
            'out' => round((float) $rows->sum('out_qty'), 3),
            'closing' => round((float) $rows->sum('closing_qty'), 3),
        ];
    }

    public function hasMultipleWarehouses(): bool
    {
        return $this->repository->warehouses()->count() > 1;
    }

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
