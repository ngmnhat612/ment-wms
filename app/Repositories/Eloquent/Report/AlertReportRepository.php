<?php

namespace App\Repositories\Eloquent\Report;

use App\Enums\ActiveStatus;
use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Enums\LocationType;
use App\Repositories\Contracts\Report\AlertReportRepositoryInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AlertReportRepository implements AlertReportRepositoryInterface
{
    public function belowMin(?int $warehouseId, array $categoryIds): Collection
    {
        $stock = $this->internalStock()
            ->select('stocks.product_id', 'stocks.warehouse_id')
            ->selectRaw('SUM(stocks.available_qty) AS qty')
            ->groupBy('stocks.product_id', 'stocks.warehouse_id');

        $query = DB::table('reorder_rules as r')
            ->leftJoinSub($stock, 's', fn ($join) => $join
                ->on('s.product_id', '=', 'r.product_id')
                ->on('s.warehouse_id', '=', 'r.warehouse_id'))
            ->where('r.status', ActiveStatus::Active->value)
            ->whereRaw('COALESCE(s.qty, 0) < r.min_qty')
            ->select('r.min_qty', 'r.max_qty')
            ->selectRaw('COALESCE(s.qty, 0) AS qty');

        return $this->describe($query, 'r.product_id', 'r.warehouse_id', $warehouseId, $categoryIds)->get();
    }

    public function stockedProducts(?int $warehouseId, array $categoryIds): Collection
    {
        $stock = $this->internalStock()
            ->select('stocks.product_id', 'stocks.warehouse_id')
            ->selectRaw('SUM(stocks.quantity) AS qty, MIN(stocks.created_at) AS stocked_at')
            ->groupBy('stocks.product_id', 'stocks.warehouse_id')
            ->havingRaw('SUM(stocks.quantity) > 0');

        $query = DB::query()
            ->fromSub($stock, 's')
            ->leftJoinSub(
                $this->ledgerDates(LedgerTransactionType::Issue, LedgerDirection::Out, 'MAX'),
                'i',
                fn ($join) => $join->on('i.product_id', '=', 's.product_id')->on('i.warehouse_id', '=', 's.warehouse_id')
            )
            ->leftJoinSub(
                $this->ledgerDates(LedgerTransactionType::Receipt, LedgerDirection::In, 'MIN'),
                'n',
                fn ($join) => $join->on('n.product_id', '=', 's.product_id')->on('n.warehouse_id', '=', 's.warehouse_id')
            )
            ->select('s.qty', 's.stocked_at', 'i.moved_at as last_issue_at', 'n.moved_at as first_receipt_at');

        return $this->describe($query, 's.product_id', 's.warehouse_id', $warehouseId, $categoryIds)->get();
    }

    public function stockedLotsExpiringBy(string $date, ?int $warehouseId, array $categoryIds): Collection
    {
        $stock = $this->internalStock()
            ->select('stocks.product_id', 'stocks.warehouse_id', 'stocks.lot_id')
            ->selectRaw('SUM(stocks.quantity) AS qty')
            ->groupBy('stocks.product_id', 'stocks.warehouse_id', 'stocks.lot_id')
            ->havingRaw('SUM(stocks.quantity) > 0');

        $nextDay = Carbon::parse($date)->addDay()->toDateString();

        $query = DB::query()
            ->fromSub($stock, 's')
            ->join('lots as l', 'l.id', '=', 's.lot_id')
            ->whereNotNull('l.expiry_date')
            ->where('l.expiry_date', '<', $nextDay)
            ->select('s.qty', 'l.lot_code', 'l.lot_number', 'l.expiry_date', 'p.alert_before_expiry');

        return $this->describe($query, 's.product_id', 's.warehouse_id', $warehouseId, $categoryIds)->get();
    }

    public function maxProductAlertDays(): int
    {
        return (int) DB::table('products')->max('alert_before_expiry');
    }

    public function warehouses(): Collection
    {
        return DB::table('warehouses')->orderBy('name')->get(['id', 'name']);
    }

    public function categories(): Collection
    {
        return DB::table('categories')->orderBy('name')->get(['id', 'code', 'name', 'parent_id']);
    }

    public function categoryTreeIds(?int $categoryId): array
    {
        if (! $categoryId) {
            return [];
        }

        $children = $this->categories()->groupBy('parent_id');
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

    private function internalStock(): Builder
    {
        return DB::table('stocks')
            ->join('locations', 'locations.id', '=', 'stocks.current_location_id')
            ->where('locations.type', LocationType::Internal->value);
    }

    private function ledgerDates(LedgerTransactionType $type, LedgerDirection $direction, string $aggregate): Builder
    {
        return DB::table('stock_ledger')
            ->where('transaction_type', $type->value)
            ->where('direction', $direction->value)
            ->select('product_id', 'warehouse_id')
            ->selectRaw("{$aggregate}(transaction_date) AS moved_at")
            ->groupBy('product_id', 'warehouse_id');
    }

    private function describe(Builder $query, string $productColumn, string $warehouseColumn, ?int $warehouseId, array $categoryIds): Builder
    {
        return $query
            ->join('products as p', 'p.id', '=', $productColumn)
            ->join('warehouses as w', 'w.id', '=', $warehouseColumn)
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('uoms as u', 'u.id', '=', 'p.uom_id')
            ->when($warehouseId, fn ($q) => $q->where($warehouseColumn, $warehouseId))
            ->when($categoryIds, fn ($q) => $q->whereIn('p.category_id', $categoryIds))
            ->addSelect('p.code as product_code', 'p.name as product_name', 'c.code as category_code', 'c.name as category_name', 'u.name as uom_name', 'w.name as warehouse_name')
            ->orderBy('p.code')
            ->orderBy('w.name');
    }
}
