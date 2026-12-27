<?php

namespace App\Repositories\Eloquent\Master;

use App\Enums\DocumentStatus;
use App\Repositories\Contracts\Master\SnLedgerRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\DB;

class SnLedgerRepository implements SnLedgerRepositoryInterface
{
    /**
     * Trạng thái phiếu được coi là giao dịch THẬT đã xảy ra (Nhập/Xuất kho
     * thực tế) — chỉ lấy phiếu Completed, bỏ qua Draft/Cancelled.
     */
    private const COMPLETED_STATUS = 2;

    /**
     * Query nền cho nhánh NHẬP — join stock_receipt_detail -> line -> header,
     * chuẩn hoá về đúng bộ cột dùng chung với nhánh XUẤT để UNION ALL được.
     */
    private function receiptQuery(int $snId): Builder
    {
        return DB::table('stock_receipt_detail as d')
            ->join('stock_receipt_line as l', 'l.id', '=', 'd.stock_receipt_line_id')
            ->join('stock_receipt as h', 'h.id', '=', 'l.stock_receipt_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->join('uoms as u', 'u.id', '=', 'l.uom_id')
            ->leftJoin('employees as e', 'e.id', '=', 'd.receiver_id')
            ->where('l.sn_id', $snId)
            ->where('h.status', self::COMPLETED_STATUS)
            ->select([
                DB::raw("'in' as direction"),
                'h.receipt_date as transaction_date',
                'h.code as reference_code',
                'p.code as product_code',
                'p.name as product_name',
                'p.specification as specification',
                'u.name as uom_name',
                'e.unique_name as receiver_name',
                DB::raw('COALESCE(d.lot_number_snapshot, NULL) as lot_number'),
                DB::raw('COALESCE(d.serial_number_snapshot, NULL) as serial_number'),
                'd.actual_qty as quantity',
                'd.note as purpose',
                'd.id as detail_id',
            ]);
    }

    /**
     * Query nền cho nhánh XUẤT — join stock_issue_detail -> line -> header.
     */
    private function issueQuery(int $snId): Builder
    {
        return DB::table('stock_issue_detail as d')
            ->join('stock_issue_line as l', 'l.id', '=', 'd.stock_issue_line_id')
            ->join('stock_issue as h', 'h.id', '=', 'l.stock_issue_id')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->join('uoms as u', 'u.id', '=', 'l.uom_id')
            ->leftJoin('employees as e', 'e.id', '=', 'd.receiver_id')
            ->where('l.sn_id', $snId)
            ->where('h.status', self::COMPLETED_STATUS)
            ->select([
                DB::raw("'out' as direction"),
                'h.issue_date as transaction_date',
                'h.code as reference_code',
                'p.code as product_code',
                'p.name as product_name',
                'p.specification as specification',
                'u.name as uom_name',
                'e.unique_name as receiver_name',
                DB::raw('COALESCE(d.lot_number_snapshot, NULL) as lot_number'),
                DB::raw('COALESCE(d.serial_number_snapshot, NULL) as serial_number'),
                'd.actual_qty as quantity',
                'd.note as purpose',
                'd.id as detail_id',
            ]);
    }

    public function searchBySn(int $snId, array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $direction = $filters['direction'] ?? null; // 'in' | 'out' | null
        $search    = $filters['search'] ?? null;
        $dateFrom  = $filters['date_from'] ?? null;
        $dateTo    = $filters['date_to'] ?? null;

        $receipt = $this->receiptQuery($snId);
        $issue   = $this->issueQuery($snId);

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
            'product_code'     => 'ledger.product_code',
            'product_name'     => 'ledger.product_name',
            'specification'    => 'ledger.specification',
            'uom_name'         => 'ledger.uom_name',
            'receiver_name'    => 'ledger.receiver_name',
            'lot_number'       => 'ledger.lot_number',
            'purpose'          => 'ledger.purpose',
            'serial_number'    => 'ledger.serial_number',
        ];

        // Bọc UNION làm subquery để filter/sort/paginate trên toàn bộ tập kết quả.
        $query = DB::table(DB::raw("({$union->toSql()}) as ledger"))
            ->mergeBindings($union)
            ->when($dateFrom, fn ($q) => $q->whereDate('ledger.transaction_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('ledger.transaction_date', '<=', $dateTo))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($qq) use ($search) {
                    $qq->where('ledger.reference_code', 'like', "%{$search}%")
                        ->orWhere('ledger.product_code', 'like', "%{$search}%")
                        ->orWhere('ledger.product_name', 'like', "%{$search}%")
                        ->orWhere('ledger.serial_number', 'like', "%{$search}%");
                });
            });

        if (isset($sortable[$sortReq])) {
            $query->orderBy($sortable[$sortReq], $sortDir)
                ->orderByDesc('ledger.detail_id');
        } else {
            $query->orderByDesc('ledger.transaction_date')
                ->orderByDesc('ledger.detail_id');
        }

        $page    = request()->integer('page', 1);
        $total   = (clone $query)->count();
        $results = $query->forPage($page, $perPage)->get();

        return new Paginator(
            $results,
            $total,
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );
    }
}