<?php

namespace App\Services\StockMovement;

use App\Enums\DocumentStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StockMovementQueryService
{
    private const PER_PAGE = 20;

    private const ALLOWED_SORTS = [
        'code',
        'linked_code',
        'created_by',
        'approved_by',
        'doc_date',
        'created_at',
        'note',
    ];

    public function paginate(
        bool $includeReceipts,
        bool $includeIssues,
        array $filters,
        string $sort = '',
        string $dir = '',
        string $path = '',
        array $query = [],
    ): LengthAwarePaginator {
        if (! $includeReceipts && ! $includeIssues) {
            return new Paginator([], 0, self::PER_PAGE, 1, [
                'path' => $path,
                'query' => $query,
            ]);
        }

        $baseQuery = $this->buildUnionQuery($includeReceipts, $includeIssues, $filters);
        $listQuery = DB::query()->fromSub($baseQuery, 'm');

        if ($sort !== '' && in_array($sort, self::ALLOWED_SORTS, true) && in_array($dir, ['asc', 'desc'], true)) {
            $listQuery->orderBy($sort, $dir)->orderByDesc('created_at')->orderByDesc('id');
        } else {
            $listQuery->orderByDesc('created_at')->orderByDesc('id');
        }

        return $listQuery
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (object $row) => (object) [
                'id' => (int) $row->id,
                'movement_type' => $row->movement_type,
                'code' => $row->code,
                'linked_id' => $row->linked_id !== null ? (int) $row->linked_id : null,
                'linked_code' => $row->linked_code,
                'created_by' => $row->created_by,
                'created_by_code' => $row->created_by_code,
                'approved_by' => $row->approved_by,
                'approved_by_code' => $row->approved_by_code,
                'doc_date' => $row->doc_date,
                'note' => $row->note,
                'status' => DocumentStatus::from((int) $row->status),
                'created_at' => $row->created_at,
            ]);
    }

    private function buildUnionQuery(bool $includeReceipts, bool $includeIssues, array $filters): Builder
    {
        $receiptQuery = $includeReceipts ? $this->receiptQuery($filters) : null;
        $issueQuery = $includeIssues ? $this->issueQuery($filters) : null;

        if ($receiptQuery && $issueQuery) {
            return $receiptQuery->unionAll($issueQuery);
        }

        return $receiptQuery ?? $issueQuery;
    }

    private function receiptQuery(array $filters): Builder
    {
        $query = DB::table('stock_receipt as r')
            ->leftJoin('stock_in_request as req', 'req.id', '=', 'r.stock_in_request_id')
            ->leftJoin('accounts as cb', 'cb.id', '=', 'r.created_by')
            ->leftJoin('employees as cbe', 'cbe.id', '=', 'cb.employee_id')
            ->leftJoin('accounts as ab', 'ab.id', '=', 'r.approved_by')
            ->leftJoin('employees as abe', 'abe.id', '=', 'ab.employee_id')
            ->selectRaw(
                "r.id,
                 'receipt' as movement_type,
                 r.code,
                 req.id as linked_id,
                 req.code as linked_code,
                 COALESCE(cbe.name, cb.username) as created_by,
                 cbe.code as created_by_code,
                 COALESCE(abe.name, ab.username) as approved_by,
                 abe.code as approved_by_code,
                 r.receipt_date as doc_date,
                 r.note,
                 r.status,
                 r.created_at"
            );

        $this->applyMovementFilters($query, 'r', 'r.receipt_date', $filters);

        return $query;
    }

    private function issueQuery(array $filters): Builder
    {
        $query = DB::table('stock_issue as i')
            ->leftJoin('stock_out_request as req', 'req.id', '=', 'i.stock_out_request_id')
            ->leftJoin('accounts as cb', 'cb.id', '=', 'i.created_by')
            ->leftJoin('employees as cbe', 'cbe.id', '=', 'cb.employee_id')
            ->leftJoin('accounts as ab', 'ab.id', '=', 'i.approved_by')
            ->leftJoin('employees as abe', 'abe.id', '=', 'ab.employee_id')
            ->selectRaw(
                "i.id,
                 'issue' as movement_type,
                 i.code,
                 req.id as linked_id,
                 req.code as linked_code,
                 COALESCE(cbe.name, cb.username) as created_by,
                 cbe.code as created_by_code,
                 COALESCE(abe.name, ab.username) as approved_by,
                 abe.code as approved_by_code,
                 i.issue_date as doc_date,
                 i.note,
                 i.status,
                 i.created_at"
            );

        $this->applyMovementFilters($query, 'i', 'i.issue_date', $filters);

        return $query;
    }

    private function applyMovementFilters(Builder $query, string $alias, string $dateCol, array $filters): void
    {
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function (Builder $q) use ($alias, $search) {
                $q->where("{$alias}.code", 'like', "%{$search}%")
                    ->orWhere('req.code', 'like', "%{$search}%");
            });
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where("{$alias}.status", (int) $filters['status']);
        }

        if (! empty($filters['date_from'])) {
            try {
                $query->where($dateCol, '>=', Carbon::parse($filters['date_from'])->toDateString());
            } catch (\Throwable) {
            }
        }

        if (! empty($filters['date_to'])) {
            try {
                $query->where($dateCol, '<', Carbon::parse($filters['date_to'])->addDay()->toDateString());
            } catch (\Throwable) {
            }
        }
    }
}
