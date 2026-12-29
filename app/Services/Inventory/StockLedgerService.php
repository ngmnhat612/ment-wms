<?php

namespace App\Services\Inventory;

use App\Exports\StockLedgerExport;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Inventory\StockLedgerRepositoryInterface;
use App\Repositories\Contracts\Master\LocationRepositoryInterface;
use App\Repositories\Contracts\Master\ProductRepositoryInterface;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class StockLedgerService
{
    public function __construct(
        private readonly StockLedgerRepositoryInterface $ledgerRepository,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly LocationRepositoryInterface $locationRepository,
    ) {}

    public function getLedgerList(array $filters): array
    {
        $ledgers = $this->ledgerRepository->search($filters);
        $totals = $this->ledgerRepository->totalsForFilters($filters);

        $rows = $ledgers->getCollection();

        $adjustmentIds = $rows
            ->filter(fn ($row) => $row->reference_type === 'stock_adjustment' && $row->reference_id)
            ->pluck('reference_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $adjustmentCheckIds = $this->ledgerRepository->adjustmentCheckIds($adjustmentIds);

        $canView = [
            'stock_receipt' => Gate::allows('receipt.view'),
            'stock_issue' => Gate::allows('issue.view'),
            'stock_adjustment' => Gate::allows('adjustment.view'),
        ];

        $rows->each(function (StockLedger $row) use ($adjustmentCheckIds, $canView) {
            $row->document_url = $this->documentUrl($row, $adjustmentCheckIds, $canView);
        });

        return [
            'ledgers' => $ledgers,
            'totalIn' => $totals['in'],
            'totalOut' => $totals['out'],
        ];
    }

    public function makeExport(array $filters): StockLedgerExport
    {
        $totals = $this->ledgerRepository->totalsForFilters($filters);
        $showWarehouse = Warehouse::count() > 1;

        return new StockLedgerExport(
            query: $this->ledgerRepository->exportQuery($filters),
            dateFrom: $filters['date_from'] ?? null,
            dateTo: $filters['date_to'] ?? null,
            totalIn: $totals['in'],
            totalOut: $totals['out'],
            showWarehouse: $showWarehouse,
        );
    }

    public function getGroupSerials(int $ledgerId): array
    {
        ['ledger' => $ledger, 'serials' => $serials] = $this->ledgerRepository->groupSerials($ledgerId);

        $locationLabel = $ledger->location
            ? ($ledger->location->name ? "{$ledger->location->name} ({$ledger->location->code})" : $ledger->location->code)
            : '-';

        return [
            'reference_code' => $ledger->reference_code ?? '-',
            'product_code' => $ledger->product?->code ?? '',
            'product_name' => $ledger->product?->name ?? '-',
            'lot_number' => $ledger->lot?->lot_number,
            'location_label' => $locationLabel,
            'total' => $serials->count(),
            'serials' => $serials->map(fn ($s) => [
                'serial_number' => $s->serial_number,
                'quantity' => (float) $s->quantity,
            ])->values()->all(),
        ];
    }

    private function documentUrl(StockLedger $ledger, array $adjustmentCheckIds = [], array $canView = []): ?string
    {
        if (! $ledger->reference_id) {
            return null;
        }

        return match ($ledger->reference_type) {
            'stock_receipt' => ($canView['stock_receipt'] ?? false)
                ? route('receipts.show', $ledger->reference_id)
                : null,
            'stock_issue' => ($canView['stock_issue'] ?? false)
                ? route('issues.show', $ledger->reference_id)
                : null,
            'stock_adjustment' => ($canView['stock_adjustment'] ?? false)
                && ($checkId = $adjustmentCheckIds[(int) $ledger->reference_id] ?? null)
                ? route('stocktakes.adjustment.show', [$checkId, $ledger->reference_id])
                : null,
            default => null,
        };
    }

    public function getFilterOptions(): array
    {
        return [
            'products' => $this->productRepository->allOrdered(),
            'locations' => $this->locationRepository->allInternalOrdered(),
            'users' => $this->ledgerRepository->distinctCausers(),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
        ];
    }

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
            $to = Carbon::createFromFormat('Y-m-d', $dateTo)->startOfDay();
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
                $row->in_qty = round((float) $row->in_qty, 3);
                $row->out_qty = round((float) $row->out_qty, 3);
                $row->closing_qty = round($row->opening_qty + $row->in_qty - $row->out_qty, 3);

                return $row;
            });
    }
}
