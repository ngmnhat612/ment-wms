<?php

namespace App\Services\StockRequest;

use App\Enums\DocumentStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StockRequestQueryService
{
    private const PER_PAGE = 20;

    private const ALLOWED_SORTS = [
        'code',
        'created_by',
        'doc_date',
        'created_at',
        'note',
    ];

    public function paginate(
        bool $includeIn,
        bool $includeOut,
        array $filters,
        string $sort = '',
        string $dir = '',
    ): LengthAwarePaginator {
        $baseQuery = $this->buildUnionQuery($includeIn, $includeOut, $filters);
        $listQuery = DB::query()->fromSub($baseQuery, 'r');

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
                'request_type' => $row->request_type,
                'code' => $row->code,
                'warehouse_name' => $row->warehouse_name,
                'created_by' => $row->created_by,
                'created_by_code' => $row->created_by_code,
                'doc_date' => $row->doc_date,
                'note' => $row->note,
                'status' => DocumentStatus::from((int) $row->status),
                'created_at' => $row->created_at,
            ]);
    }

    private function buildUnionQuery(bool $includeIn, bool $includeOut, array $filters): Builder
    {
        $inQuery = $includeIn ? $this->requestQuery('stock_in_request', 'in', $filters) : null;
        $outQuery = $includeOut ? $this->requestQuery('stock_out_request', 'out', $filters) : null;

        if ($inQuery && $outQuery) {
            return $inQuery->unionAll($outQuery);
        }

        return $inQuery ?? $outQuery;
    }

    private function requestQuery(string $table, string $requestType, array $filters): Builder
    {
        $query = DB::table("{$table} as req")
            ->leftJoin('warehouses as w', 'w.id', '=', 'req.warehouse_id')
            ->leftJoin('accounts as cb', 'cb.id', '=', 'req.created_by')
            ->leftJoin('employees as cbe', 'cbe.id', '=', 'cb.employee_id')
            ->selectRaw(
                "req.id,
                 '{$requestType}' as request_type,
                 req.code,
                 w.name as warehouse_name,
                 COALESCE(cbe.name, cb.username) as created_by,
                 cbe.code as created_by_code,
                 req.request_date as doc_date,
                 req.note,
                 req.status,
                 req.created_at"
            );

        if (! empty($filters['search'])) {
            $query->where('req.code', 'like', "%{$filters['search']}%");
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('req.status', (int) $filters['status']);
        }

        if (! empty($filters['date_from'])) {
            try {
                $query->where('req.created_at', '>=', Carbon::parse($filters['date_from'])->startOfDay()->format('Y-m-d H:i:s'));
            } catch (\Throwable) {
            }
        }

        if (! empty($filters['date_to'])) {
            try {
                $query->where('req.created_at', '<', Carbon::parse($filters['date_to'])->addDay()->startOfDay()->format('Y-m-d H:i:s'));
            } catch (\Throwable) {
            }
        }

        return $query;
    }
}
