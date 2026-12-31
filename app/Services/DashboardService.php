<?php

namespace App\Services;

use App\Enums\ActiveStatus;
use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckStatus;
use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Enums\LocationType;
use App\Models\Master\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public const CHART_DAYS = 30;

    public const RECENT_LIMIT = 20;

    public const RECENT_DAYS = 30;

    public const CACHE_KEY = 'wms:dashboard:summary';

    public const TASK_LIST_LIMIT = 5;

    public const ALERT_LIST_LIMIT = 5;

    public function __construct(private readonly ReorderAlertService $alerts) {}

    public function getSummary(bool $fresh = false): array
    {
        $ttl = (int) config('reports.dashboard_cache_ttl', 45);

        if ($fresh || $ttl <= 0) {
            return $this->computeSummary();
        }

        return Cache::remember(self::CACHE_KEY, now()->addSeconds($ttl), fn () => $this->computeSummary());
    }

    private function computeSummary(): array
    {
        $now = Carbon::now();
        $monthStart = $now->copy()->startOfMonth()->toDateString();
        $prevMonthStart = $now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $prevMonthEnd = $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString();
        $today = $now->toDateString();

        $receiptStats = $this->documentStats('stock_receipt', 'receipt_date', $monthStart, $today, $prevMonthStart, $prevMonthEnd);
        $issueStats = $this->documentStats('stock_issue', 'issue_date', $monthStart, $today, $prevMonthStart, $prevMonthEnd);
        $inReqDraft = $this->draftCount('stock_in_request');
        $outReqDraft = $this->draftCount('stock_out_request');
        $checkStats = $this->stocktakeStats();

        $belowMinAll = $this->alerts->belowMin();
        $nearExpiryAll = $this->alerts->nearExpiry();
        $slowMovingAll = $this->alerts->slowMoving();

        $belowMinSorted = $belowMinAll
            ->sortBy([
                fn ($a, $b) => ((float) $a->qty <= 0 ? 0 : 1) <=> ((float) $b->qty <= 0 ? 0 : 1),
                fn ($a, $b) => (float) $b->shortage <=> (float) $a->shortage,
            ])
            ->values();

        $activeProducts = Product::query()->where('status', ActiveStatus::Active)->count();

        return [
            'generated_at' => $now,
            'period' => [
                'month_from' => $monthStart,
                'today' => $today,
                'chart_days' => self::CHART_DAYS,
                'slow_days' => (int) config('reports.slow_moving_days'),
            ],
            'tasks' => [
                'receipts_draft' => $receiptStats['draft'],
                'issues_draft' => $issueStats['draft'],
                'requests_draft' => $inReqDraft + $outReqDraft,
                'stocktakes_open' => $checkStats['draft'] + $checkStats['adjusting'],
                'stocktakes_draft' => $checkStats['draft'],
                'stocktakes_progress' => $checkStats['in_progress'],
                'stocktakes_adjusting' => $checkStats['adjusting'],
                'receipt_items' => $this->draftDocuments('stock_receipt', 'receipt_date'),
                'issue_items' => $this->draftDocuments('stock_issue', 'issue_date'),
                'request_items' => $this->draftRequests(),
                'stocktake_items' => $this->pendingStocktakes(),
            ],
            'alerts' => [
                'below_min_count' => $belowMinAll->count(),
                'out_of_stock_count' => $belowMinAll->filter(fn ($r) => (float) $r->qty <= 0)->count(),
                'near_expiry_count' => $nearExpiryAll->count(),
                'expired_count' => $nearExpiryAll->filter(fn ($r) => (int) $r->days_left < 0)->count(),
                'slow_moving_count' => $slowMovingAll->count(),
                'below_min_items' => $belowMinSorted->take(self::ALERT_LIST_LIMIT)->values(),
                'near_expiry_items' => $nearExpiryAll->take(self::ALERT_LIST_LIMIT)->values(),
                'slow_moving_items' => $slowMovingAll->take(self::ALERT_LIST_LIMIT)->values(),
            ],
            'cards' => [
                'products' => $activeProducts,
                'pending' => $receiptStats['draft'] + $issueStats['draft'],
                'below_min' => $belowMinAll->count(),
            ],
            'movement' => $this->movement(),
            'recent' => $this->recent(),
        ];
    }

    private function documentStats(
        string $table,
        string $dateColumn,
        string $monthStart,
        string $today,
        string $prevMonthStart,
        string $prevMonthEnd,
    ): array {
        $draft = DocumentStatus::Draft->value;
        $completed = DocumentStatus::Completed->value;

        $row = DB::table($table)
            ->selectRaw(
                "SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS draft_cnt,
                 SUM(CASE WHEN status = ? AND {$dateColumn} BETWEEN ? AND ? THEN 1 ELSE 0 END) AS month_cnt,
                 SUM(CASE WHEN status = ? AND {$dateColumn} BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_cnt",
                [$draft, $completed, $monthStart, $today, $completed, $prevMonthStart, $prevMonthEnd]
            )
            ->first();

        return [
            'draft' => (int) ($row->draft_cnt ?? 0),
            'this_month' => (int) ($row->month_cnt ?? 0),
            'prev_month' => (int) ($row->prev_cnt ?? 0),
        ];
    }

    private function draftCount(string $table): int
    {
        return (int) DB::table($table)
            ->where('status', DocumentStatus::Draft->value)
            ->count();
    }

    private function stocktakeStats(): array
    {
        $row = DB::table('inventory_check')
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS draft_cnt,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS progress_cnt,
                 SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS adjusting_cnt',
                [
                    InventoryCheckStatus::Draft->value,
                    InventoryCheckStatus::InProgress->value,
                    InventoryCheckStatus::Adjusting->value,
                ]
            )
            ->first();

        return [
            'draft' => (int) ($row->draft_cnt ?? 0),
            'in_progress' => (int) ($row->progress_cnt ?? 0),
            'adjusting' => (int) ($row->adjusting_cnt ?? 0),
        ];
    }

    private function draftDocuments(string $table, string $dateColumn): Collection
    {
        return DB::table($table)
            ->where('status', DocumentStatus::Draft->value)
            ->select(['id', 'code', "{$dateColumn} as doc_date"])
            ->orderByDesc($dateColumn)
            ->orderByDesc('id')
            ->limit(self::TASK_LIST_LIMIT)
            ->get();
    }

    private function draftRequests(): Collection
    {
        $in = DB::table('stock_in_request')
            ->where('status', DocumentStatus::Draft->value)
            ->selectRaw("id, code, request_date as doc_date, 'in' as req_type")
            ->orderByDesc('request_date')
            ->orderByDesc('id')
            ->limit(self::TASK_LIST_LIMIT)
            ->get();

        $out = DB::table('stock_out_request')
            ->where('status', DocumentStatus::Draft->value)
            ->selectRaw("id, code, request_date as doc_date, 'out' as req_type")
            ->orderByDesc('request_date')
            ->orderByDesc('id')
            ->limit(self::TASK_LIST_LIMIT)
            ->get();

        return $in->concat($out)
            ->sortByDesc('doc_date')
            ->take(self::TASK_LIST_LIMIT)
            ->values();
    }

    private function pendingStocktakes(): Collection
    {
        return DB::table('inventory_check')
            ->whereIn('status', [InventoryCheckStatus::Draft->value, InventoryCheckStatus::Adjusting->value])
            ->select(['id', 'code', 'check_date', 'status'])
            ->orderByDesc('check_date')
            ->orderByDesc('id')
            ->limit(self::TASK_LIST_LIMIT)
            ->get();
    }

    private function movement(): array
    {
        $from = Carbon::today()->subDays(self::CHART_DAYS - 1);
        $day = $this->dayExpression('stock_ledger.transaction_date');

        $rows = DB::table('stock_ledger')
            ->join('locations', 'locations.id', '=', 'stock_ledger.location_id')
            ->where('locations.type', LocationType::Internal->value)
            ->where('stock_ledger.transaction_date', '>=', $from)
            ->where('stock_ledger.transaction_type', '!=', LedgerTransactionType::Transfer->value)
            ->selectRaw("{$day} AS day, stock_ledger.direction AS direction, SUM(stock_ledger.quantity) AS qty")
            ->groupByRaw("{$day}, stock_ledger.direction")
            ->get();

        $labels = $in = $out = [];
        for ($i = 0; $i < self::CHART_DAYS; $i++) {
            $date = $from->copy()->addDays($i);
            $labels[] = $date->format('d/m');
            $key = $date->toDateString();

            $in[] = (float) $rows->first(fn ($r) => $r->day === $key && (int) $r->direction === LedgerDirection::In->value)?->qty;
            $out[] = (float) $rows->first(fn ($r) => $r->day === $key && (int) $r->direction === LedgerDirection::Out->value)?->qty;
        }

        return ['labels' => $labels, 'in' => $in, 'out' => $out];
    }

    private function dayExpression(string $column): string
    {
        return DB::getDriverName() === 'sqlsrv'
            ? "CONVERT(varchar(10), {$column}, 23)"
            : "DATE({$column})";
    }

    private function recent(): Collection
    {
        $cutoff = Carbon::now()->subDays(self::RECENT_DAYS)->format('Y-m-d H:i:s');
        $rows = $this->recentQuery($cutoff)->get();

        if ($rows->count() >= self::RECENT_LIMIT) {
            return $rows;
        }

        return $this->recentQuery(null)->get();
    }

    private function recentQuery(?string $since)
    {
        return DB::table('stock_ledger as l')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('uoms as u', 'u.id', '=', 'p.uom_id')
            ->leftJoin('accounts as a', 'a.id', '=', 'l.created_by')
            ->leftJoin('employees as e', 'e.id', '=', 'a.employee_id')
            ->when($since !== null, fn ($q) => $q->where('l.transaction_date', '>=', $since))
            ->selectRaw(
                'MAX(l.id) as id,
                 MAX(l.transaction_date) as transaction_date,
                 l.transaction_type,
                 l.direction,
                 l.reference_code,
                 SUM(l.quantity) as quantity,
                 COUNT(l.serial_id) as serial_count,
                 MAX(p.code) as product_code,
                 MAX(p.name) as product_name,
                 MAX(u.name) as uom_name,
                 MAX(e.name) as created_by_name,
                 MAX(e.code) as created_by_code,
                 MAX(a.username) as created_by_username'
            )
            ->groupByRaw('CASE WHEN l.serial_id IS NULL THEN l.id ELSE 0 END')
            ->groupBy([
                'l.transaction_type',
                'l.direction',
                'l.reference_id',
                'l.reference_type',
                'l.reference_code',
                'l.transfer_group',
                'l.warehouse_id',
                'l.product_id',
                'l.location_id',
                'l.lot_id',
                'l.created_by',
                'l.note',
            ])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(self::RECENT_LIMIT);
    }
}
