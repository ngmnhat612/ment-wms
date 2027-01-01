<?php

namespace App\Repositories\Eloquent\Master;

use App\Enums\DocumentStatus;
use App\Repositories\Contracts\Master\SnLedgerRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SnLedgerRepository implements SnLedgerRepositoryInterface
{
    private function receiptQuery(int $snId, ?string $search = null, ?string $dateFrom = null, ?string $dateTo = null): Builder
    {
        $fromStart = $dateFrom ? Carbon::parse($dateFrom)->startOfDay()->format('Y-m-d H:i:s') : null;
        $toNextDay = $dateTo ? Carbon::parse($dateTo)->addDay()->startOfDay()->format('Y-m-d H:i:s') : null;

        return DB::table('stock_receipt_detail as d')
            ->join('stock_receipt_line as l', 'l.id', '=', 'd.stock_receipt_line_id')
            ->join('stock_receipt as h', 'h.id', '=', 'l.stock_receipt_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->join('uoms as u', 'u.id', '=', 'l.uom_id')
            ->leftJoin('employees as e', 'e.id', '=', 'd.receiver_id')
            ->leftJoin('lots as lot', 'lot.id', '=', 'd.lot_id')
            ->leftJoin('serials as ser', 'ser.id', '=', 'd.serial_id')
            ->where('l.sn_id', $snId)
            ->where('h.status', DocumentStatus::Completed->value)
            ->when($fromStart, fn ($q) => $q->where('h.receipt_date', '>=', $fromStart))
            ->when($toNextDay, fn ($q) => $q->where('h.receipt_date', '<', $toNextDay))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($qq) use ($search) {
                    $qq->where('h.code', 'like', "%{$search}%")
                        ->orWhere('p.code', 'like', "%{$search}%")
                        ->orWhere('p.name', 'like', "%{$search}%")
                        ->orWhereExists(function ($sub) use ($search) {
                            $sub->select(DB::raw(1))
                                ->from('stock_receipt_detail as sd')
                                ->leftJoin('serials as ss', 'ss.id', '=', 'sd.serial_id')
                                ->whereColumn('sd.stock_receipt_line_id', 'l.id')
                                ->whereRaw('COALESCE(sd.serial_number_snapshot, ss.serial_number) like ?', ["%{$search}%"]);
                        });
                });
            })
            ->groupBy([
                'l.id',
                'h.id',
                'h.receipt_date',
                'h.code',
                'p.code',
                'p.name',
                'p.specification',
                'u.name',
                'e.id',
                'e.name',
                'e.code',
            ])
            ->select([
                DB::raw("'in' as direction"),
                'l.id as line_id',
                'h.id as document_id',
                'h.receipt_date as transaction_date',
                'h.code as reference_code',
                'p.code as product_code',
                'p.name as product_name',
                'p.specification as specification',
                'u.name as uom_name',
                'e.name as receiver_name',
                'e.code as receiver_code',
                DB::raw('MAX(COALESCE(d.lot_number_snapshot, lot.lot_number)) as lot_number'),
                DB::raw('SUM(d.actual_qty) as quantity'),
                DB::raw('MAX(COALESCE(d.note, l.note)) as purpose'),
                DB::raw('COUNT(COALESCE(d.serial_number_snapshot, ser.serial_number)) as serial_count'),
                DB::raw('MAX(d.id) as detail_id'),
            ]);
    }

    private function issueQuery(int $snId, ?string $search = null, ?string $dateFrom = null, ?string $dateTo = null): Builder
    {
        $fromStart = $dateFrom ? Carbon::parse($dateFrom)->startOfDay()->format('Y-m-d H:i:s') : null;
        $toNextDay = $dateTo ? Carbon::parse($dateTo)->addDay()->startOfDay()->format('Y-m-d H:i:s') : null;

        return DB::table('stock_issue_detail as d')
            ->join('stock_issue_line as l', 'l.id', '=', 'd.stock_issue_line_id')
            ->join('stock_issue as h', 'h.id', '=', 'l.stock_issue_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->join('uoms as u', 'u.id', '=', 'l.uom_id')
            ->leftJoin('employees as e', 'e.id', '=', 'd.receiver_id')
            ->leftJoin('lots as lot', 'lot.id', '=', 'd.lot_id')
            ->leftJoin('serials as ser', 'ser.id', '=', 'd.serial_id')
            ->where('l.sn_id', $snId)
            ->where('h.status', DocumentStatus::Completed->value)
            ->when($fromStart, fn ($q) => $q->where('h.issue_date', '>=', $fromStart))
            ->when($toNextDay, fn ($q) => $q->where('h.issue_date', '<', $toNextDay))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($qq) use ($search) {
                    $qq->where('h.code', 'like', "%{$search}%")
                        ->orWhere('p.code', 'like', "%{$search}%")
                        ->orWhere('p.name', 'like', "%{$search}%")
                        ->orWhereExists(function ($sub) use ($search) {
                            $sub->select(DB::raw(1))
                                ->from('stock_issue_detail as sd')
                                ->leftJoin('serials as ss', 'ss.id', '=', 'sd.serial_id')
                                ->whereColumn('sd.stock_issue_line_id', 'l.id')
                                ->whereRaw('COALESCE(sd.serial_number_snapshot, ss.serial_number) like ?', ["%{$search}%"]);
                        });
                });
            })
            ->groupBy([
                'l.id',
                'h.id',
                'h.issue_date',
                'h.code',
                'p.code',
                'p.name',
                'p.specification',
                'u.name',
                'e.id',
                'e.name',
                'e.code',
            ])
            ->select([
                DB::raw("'out' as direction"),
                'l.id as line_id',
                'h.id as document_id',
                'h.issue_date as transaction_date',
                'h.code as reference_code',
                'p.code as product_code',
                'p.name as product_name',
                'p.specification as specification',
                'u.name as uom_name',
                'e.name as receiver_name',
                'e.code as receiver_code',
                DB::raw('MAX(COALESCE(d.lot_number_snapshot, lot.lot_number)) as lot_number'),
                DB::raw('SUM(d.actual_qty) as quantity'),
                DB::raw('MAX(COALESCE(d.note, l.note)) as purpose'),
                DB::raw('COUNT(COALESCE(d.serial_number_snapshot, ser.serial_number)) as serial_count'),
                DB::raw('MAX(d.id) as detail_id'),
            ]);
    }

    public function searchBySn(int $snId, array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $direction = $filters['direction'] ?? null;
        $search = $filters['search'] ?? null;
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;

        $receipt = $this->receiptQuery($snId, $search, $dateFrom, $dateTo);
        $issue = $this->issueQuery($snId, $search, $dateFrom, $dateTo);

        if ($direction === 'in') {
            $union = $receipt;
        } elseif ($direction === 'out') {
            $union = $issue;
        } else {
            $union = $receipt->unionAll($issue);
        }

        $sortReq = $filters['sort'] ?? '';
        $sortDir = in_array($filters['dir'] ?? '', ['asc', 'desc'], true) ? $filters['dir'] : 'desc';
        $sortable = [
            'transaction_date' => 'ledger.transaction_date',
            'reference_code' => 'ledger.reference_code',
            'product_code' => 'ledger.product_code',
            'product_name' => 'ledger.product_name',
            'specification' => 'ledger.specification',
            'uom_name' => 'ledger.uom_name',
            'quantity' => 'ledger.quantity',
            'receiver_name' => 'ledger.receiver_name',
            'lot_number' => 'ledger.lot_number',
            'purpose' => 'ledger.purpose',
        ];

        $query = DB::query()->fromSub($union, 'ledger');

        if (isset($sortable[$sortReq])) {
            $query->orderBy($sortable[$sortReq], $sortDir)
                ->orderByDesc('ledger.detail_id');
        } else {
            $query->orderByDesc('ledger.transaction_date')
                ->orderByDesc('ledger.detail_id');
        }

        $page = max(1, request()->integer('page', 1));
        $total = (clone $query)->count();
        $results = $query->forPage($page, $perPage)->get();

        return new Paginator(
            $results,
            $total,
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );
    }

    public function getLineSerials(int $snId, string $direction, int $lineId): array
    {
        $isIn = $direction === 'in';
        $detailTable = $isIn ? 'stock_receipt_detail' : 'stock_issue_detail';
        $lineTable = $isIn ? 'stock_receipt_line' : 'stock_issue_line';
        $headerTable = $isIn ? 'stock_receipt' : 'stock_issue';
        $lineFk = $isIn ? 'stock_receipt_line_id' : 'stock_issue_line_id';
        $headerFk = $isIn ? 'stock_receipt_id' : 'stock_issue_id';

        $rows = DB::table("{$detailTable} as d")
            ->join("{$lineTable} as l", 'l.id', '=', "d.{$lineFk}")
            ->join("{$headerTable} as h", 'h.id', '=', "l.{$headerFk}")
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('lots as lot', 'lot.id', '=', 'd.lot_id')
            ->leftJoin('serials as ser', 'ser.id', '=', 'd.serial_id')
            ->where('l.sn_id', $snId)
            ->where('l.id', $lineId)
            ->where('h.status', DocumentStatus::Completed->value)
            ->orderBy('d.id')
            ->select([
                'p.code as product_code',
                'p.name as product_name',
                DB::raw('COALESCE(d.lot_number_snapshot, lot.lot_number) as lot_number'),
                DB::raw('COALESCE(d.serial_number_snapshot, ser.serial_number) as serial_number'),
            ])
            ->get();

        $first = $rows->first();

        return [
            'product_code' => $first?->product_code,
            'product_name' => $first?->product_name,
            'lot_number' => $first?->lot_number,
            'serials' => $rows
                ->pluck('serial_number')
                ->filter(fn ($s) => filled($s))
                ->values()
                ->map(fn ($s) => ['serial_number' => (string) $s])
                ->all(),
        ];
    }
}
