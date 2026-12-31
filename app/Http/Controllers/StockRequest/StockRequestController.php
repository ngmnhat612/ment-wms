<?php

namespace App\Http\Controllers\StockRequest;

use App\Enums\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StockRequestController extends Controller
{
    private const PER_PAGE = 20;

    private const ALLOWED_SORTS = [
        'code',
        'created_by',
        'doc_date',
        'created_at',
        'note',
    ];

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', StockInRequest::class);
        Gate::authorize('viewAny', StockOutRequest::class);

        $type = $request->input('request_type');
        $filters = $request->only(['search', 'status', 'date_from', 'date_to']);

        $includeIn = $type !== 'out';
        $includeOut = $type !== 'in';

        $baseQuery = $this->buildUnionQuery($includeIn, $includeOut, $filters);

        $counts = DB::query()
            ->fromSub(clone $baseQuery, 'r')
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $sort = (string) $request->input('sort', '');
        $dir = $request->input('dir', '');

        $listQuery = DB::query()->fromSub($baseQuery, 'r');

        if ($sort !== '' && in_array($sort, self::ALLOWED_SORTS, true) && in_array($dir, ['asc', 'desc'], true)) {
            $listQuery->orderBy($sort, $dir)->orderByDesc('created_at')->orderByDesc('id');
        } else {
            $listQuery->orderByDesc('created_at')->orderByDesc('id');
        }

        $requests = $listQuery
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

        return view('stock-request.index', [
            'requests' => $requests,
            'totalCount' => (int) $counts->sum(),
            'draftCount' => (int) ($counts[DocumentStatus::Draft->value] ?? 0),
            'completedCount' => (int) ($counts[DocumentStatus::Completed->value] ?? 0),
            'cancelledCount' => (int) ($counts[DocumentStatus::Cancelled->value] ?? 0),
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
