<?php

namespace App\Services;

use App\Enums\ActiveStatus;
use App\Enums\DocumentStatus;
use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Enums\LocationType;
use App\Models\Master\Product;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** A5: số liệu cho trang Dashboard. Mỗi lần gọi chạy đúng 7 truy vấn, không N+1. */
class DashboardService
{
    public const CHART_DAYS   = 30;
    public const RECENT_LIMIT = 5;

    public function __construct(private readonly ReorderAlertService $alerts) {}

    public function getSummary(): array
    {
        $receipts = $this->statusCounts('stock_receipt');
        $issues   = $this->statusCounts('stock_issue');
        $draft    = DocumentStatus::Draft->value;

        return [
            'cards' => [
                'products'  => Product::query()->where('status', ActiveStatus::Active)->count(),
                'total_qty' => $this->totalQuantity(),
                'pending'   => ($receipts[$draft] ?? 0) + ($issues[$draft] ?? 0),
                'below_min' => $this->alerts->belowMin()->count(),
            ],
            'movement' => $this->movement(),
            'statuses' => $this->statusChart($receipts, $issues),
            'recent'   => $this->recent(),
        ];
    }

    private function totalQuantity(): float
    {
        return (float) DB::table('stocks')
            ->join('locations', 'locations.id', '=', 'stocks.current_location_id')
            ->where('locations.type', LocationType::Internal->value)
            ->sum('stocks.quantity');
    }

    /** @return array<int,int> status => số phiếu */
    private function statusCounts(string $table): array
    {
        return DB::table($table)
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    private function statusChart(array $receipts, array $issues): array
    {
        $cases = DocumentStatus::cases();

        return [
            'labels'   => array_map(fn ($c) => $c->label(), $cases),
            'receipts' => array_map(fn ($c) => $receipts[$c->value] ?? 0, $cases),
            'issues'   => array_map(fn ($c) => $issues[$c->value] ?? 0, $cases),
        ];
    }

    /** Nhập/xuất theo ngày trong CHART_DAYS ngày gần nhất (vị trí nội bộ, theo direction). */
    private function movement(): array
    {
        $from = Carbon::today()->subDays(self::CHART_DAYS - 1);
        $day  = $this->dayExpression('stock_ledger.transaction_date');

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
            $date     = $from->copy()->addDays($i);
            $labels[] = $date->format('d/m');
            $key      = $date->toDateString();

            $in[]  = (float) $rows->first(fn ($r) => $r->day === $key && (int) $r->direction === LedgerDirection::In->value)?->qty;
            $out[] = (float) $rows->first(fn ($r) => $r->day === $key && (int) $r->direction === LedgerDirection::Out->value)?->qty;
        }

        return ['labels' => $labels, 'in' => $in, 'out' => $out];
    }

    /** Biểu thức lấy ngày (chuỗi Y-m-d) theo từng loại DB. */
    private function dayExpression(string $column): string
    {
        return DB::getDriverName() === 'sqlsrv'
            ? "CONVERT(varchar(10), {$column}, 23)"
            : "DATE({$column})";
    }

    private function recent(): Collection
    {
        return DB::table('stock_ledger as l')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->join('warehouses as w', 'w.id', '=', 'l.warehouse_id')
            ->select(
                'l.transaction_date', 'l.transaction_type', 'l.direction', 'l.quantity', 'l.reference_code',
                'p.code as product_code', 'p.name as product_name', 'w.name as warehouse_name'
            )
            ->orderByDesc('l.transaction_date')
            ->orderByDesc('l.id')
            ->limit(self::RECENT_LIMIT)
            ->get();
    }
}
