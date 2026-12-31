<?php

namespace App\Repositories\Eloquent\Inventory;

use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Enums\LocationType;
use App\Models\Inventory\StockLedger;
use App\Repositories\Contracts\Inventory\StockLedgerRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StockLedgerRepository implements StockLedgerRepositoryInterface
{
    public function record(array $data): StockLedger
    {
        return StockLedger::create($data);
    }

    private function baseQuery(array $filters): Builder
    {
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;
        $productId = $filters['product_id'] ?? null;
        $locationId = $filters['location_id'] ?? null;
        $transactionType = $filters['transaction_type'] ?? null;
        $causerId = $filters['causer_id'] ?? null;
        $search = $filters['search'] ?? null;
        $warehouseId = $filters['warehouse_id'] ?? null;

        $fromStart = null;
        if ($dateFrom) {
            try {
                $fromStart = Carbon::parse($dateFrom)->startOfDay()->format('Y-m-d H:i:s');
            } catch (\Throwable) {
                $fromStart = null;
            }
        }

        $toExclusive = null;
        if ($dateTo) {
            try {
                $toExclusive = Carbon::parse($dateTo)->addDay()->startOfDay()->format('Y-m-d H:i:s');
            } catch (\Throwable) {
                $toExclusive = null;
            }
        }

        return StockLedger::query()
            ->join('products', 'products.id', '=', 'stock_ledger.product_id')
            ->join('locations', 'locations.id', '=', 'stock_ledger.location_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'stock_ledger.warehouse_id')
            ->leftJoin('uoms', 'uoms.id', '=', 'products.uom_id')
            ->leftJoin('lots', 'lots.id', '=', 'stock_ledger.lot_id')
            ->leftJoin('serials', 'serials.id', '=', 'stock_ledger.serial_id')
            ->leftJoin('accounts', 'accounts.id', '=', 'stock_ledger.created_by')
            ->leftJoin('employees', 'employees.id', '=', 'accounts.employee_id')
            ->when($fromStart, fn ($q) => $q->where('stock_ledger.transaction_date', '>=', $fromStart))
            ->when($toExclusive, fn ($q) => $q->where('stock_ledger.transaction_date', '<', $toExclusive))
            ->when($productId, fn ($q) => $q->where('stock_ledger.product_id', $productId))
            ->when($warehouseId, fn ($q) => $q->where('stock_ledger.warehouse_id', $warehouseId))
            ->when($locationId, fn ($q) => $q->where('stock_ledger.location_id', $locationId))
            ->when($transactionType, fn ($q) => $q->where('stock_ledger.transaction_type', $transactionType))
            ->when($causerId, fn ($q) => $q->where('stock_ledger.created_by', $causerId))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($qq) use ($search) {
                    $qq->where('stock_ledger.reference_code', 'like', "%{$search}%")
                        ->orWhere('products.code', 'like', "%{$search}%")
                        ->orWhere('products.name', 'like', "%{$search}%")
                        ->orWhere('lots.lot_number', 'like', "%{$search}%")
                        ->orWhere('serials.serial_number', 'like', "%{$search}%");
                });
            });
    }

    public function listQuery(array $filters): Builder
    {
        $sortMap = [
            'transaction_date' => 'stock_ledger.transaction_date',
            'uom_name' => 'uoms.name',
            'quantity' => 'stock_ledger.quantity',
            'balance_after' => 'stock_ledger.balance_after',
        ];
        $sortCol = $sortMap[$filters['sort'] ?? ''] ?? null;
        $sortDir = ($filters['dir'] ?? '') === 'desc' ? 'desc' : 'asc';

        $query = $this->baseQuery($filters)
            ->select([
                'stock_ledger.id',
                'stock_ledger.stock_id',
                'stock_ledger.serial_id',
                'stock_ledger.location_id',
                'stock_ledger.transaction_date',
                'stock_ledger.transaction_type',
                'stock_ledger.direction',
                'stock_ledger.reference_id',
                'stock_ledger.reference_type',
                'stock_ledger.reference_code',
                'stock_ledger.transfer_group',
                'stock_ledger.quantity',
                'stock_ledger.balance_after',
                'stock_ledger.note',
                'warehouses.name as warehouse_name',
                'products.code as product_code',
                'products.name as product_name',
                'locations.code as location_code',
                'locations.name as location_name',
                'uoms.name as uom_name',
                'lots.lot_number',
                'serials.serial_number',
                'employees.code as created_by_code',
                'employees.name as created_by_full_name',
                'employees.unique_name as created_by_name',
            ]);

        if ($sortCol) {
            return $query->orderBy($sortCol, $sortDir)->orderByDesc('stock_ledger.id');
        }

        return $query
            ->orderByDesc('stock_ledger.transaction_date')
            ->orderByDesc('stock_ledger.id');
    }

    public function search(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->groupedListQuery($filters)->paginate($perPage)->withQueryString();
    }

    public function exportQuery(array $filters): Builder
    {
        return $this->groupedListQuery($filters, withSerialList: true);
    }

    private function groupedListQuery(array $filters, bool $withSerialList = false): Builder
    {
        $sortMap = [
            'transaction_date' => 'transaction_date',
            'uom_name' => 'uom_name',
            'quantity' => 'quantity',
            'balance_after' => 'balance_after',
        ];
        $sortCol = $sortMap[$filters['sort'] ?? ''] ?? null;
        $sortDir = ($filters['dir'] ?? '') === 'desc' ? 'desc' : 'asc';

        $serialSelect = '';
        if ($withSerialList) {
            $serialAgg = match (DB::getDriverName()) {
                'sqlsrv' => "STRING_AGG(CAST(serials.serial_number AS NVARCHAR(MAX)), ', ') WITHIN GROUP (ORDER BY serials.serial_number)",
                'mysql', 'mariadb' => "GROUP_CONCAT(serials.serial_number ORDER BY serials.serial_number SEPARATOR ', ')",
                'pgsql' => "STRING_AGG(serials.serial_number, ', ' ORDER BY serials.serial_number)",
                default => "GROUP_CONCAT(serials.serial_number, ', ')",
            };
            $serialSelect = ",\n                 {$serialAgg} as serial_numbers";
        }

        $query = $this->baseQuery($filters)
            ->selectRaw(
                'MAX(stock_ledger.id) as id,
                 MAX(stock_ledger.stock_id) as stock_id,
                 MAX(stock_ledger.serial_id) as serial_id,
                 stock_ledger.location_id,
                 MAX(stock_ledger.transaction_date) as transaction_date,
                 stock_ledger.transaction_type,
                 stock_ledger.direction,
                 stock_ledger.reference_id,
                 stock_ledger.reference_type,
                 stock_ledger.reference_code,
                 stock_ledger.transfer_group,
                 SUM(stock_ledger.quantity) as quantity,
                 SUM(stock_ledger.balance_after) as balance_after,
                 stock_ledger.note,
                 COUNT(stock_ledger.serial_id) as serial_count,
                 MAX(warehouses.name) as warehouse_name,
                 MAX(products.code) as product_code,
                 MAX(products.name) as product_name,
                 MAX(locations.code) as location_code,
                 MAX(locations.name) as location_name,
                 MAX(uoms.name) as uom_name,
                 MAX(lots.lot_number) as lot_number,
                 MAX(serials.serial_number) as serial_number,
                 MAX(employees.code) as created_by_code,
                 MAX(employees.name) as created_by_full_name,
                 MAX(employees.unique_name) as created_by_name,
                 MAX(accounts.username) as created_by_username'.$serialSelect
            )
            ->groupByRaw('CASE WHEN stock_ledger.serial_id IS NULL THEN stock_ledger.id ELSE 0 END')
            ->groupBy([
                'stock_ledger.transaction_type',
                'stock_ledger.direction',
                'stock_ledger.reference_id',
                'stock_ledger.reference_type',
                'stock_ledger.reference_code',
                'stock_ledger.transfer_group',
                'stock_ledger.warehouse_id',
                'stock_ledger.product_id',
                'stock_ledger.location_id',
                'stock_ledger.lot_id',
                'stock_ledger.created_by',
                'stock_ledger.note',
            ]);

        if ($sortCol) {
            return $query->orderBy($sortCol, $sortDir)->orderByRaw('MAX(stock_ledger.id) desc');
        }

        return $query
            ->orderByRaw('MAX(stock_ledger.transaction_date) desc')
            ->orderByRaw('MAX(stock_ledger.id) desc');
    }

    public function groupSerials(int $ledgerId): array
    {
        $ledger = StockLedger::with(['product', 'location', 'lot'])->findOrFail($ledgerId);

        $query = DB::table('stock_ledger')
            ->join('serials', 'serials.id', '=', 'stock_ledger.serial_id')
            ->whereNotNull('stock_ledger.serial_id')
            ->where('stock_ledger.transaction_type', $ledger->transaction_type->value)
            ->where('stock_ledger.direction', $ledger->direction->value)
            ->where('stock_ledger.warehouse_id', $ledger->warehouse_id)
            ->where('stock_ledger.product_id', $ledger->product_id)
            ->where('stock_ledger.location_id', $ledger->location_id);

        foreach ([
            'reference_id' => $ledger->reference_id,
            'reference_type' => $ledger->reference_type,
            'reference_code' => $ledger->reference_code,
            'transfer_group' => $ledger->transfer_group,
            'lot_id' => $ledger->lot_id,
            'created_by' => $ledger->created_by,
            'note' => $ledger->note,
        ] as $col => $val) {
            if ($val === null) {
                $query->whereNull("stock_ledger.{$col}");
            } else {
                $query->where("stock_ledger.{$col}", $val);
            }
        }

        $serials = $query
            ->select(['serials.serial_number', 'stock_ledger.quantity'])
            ->orderBy('serials.serial_number')
            ->get();

        return [
            'ledger' => $ledger,
            'serials' => $serials,
        ];
    }

    public function adjustmentCheckIds(array $adjustmentIds): array
    {
        if ($adjustmentIds === []) {
            return [];
        }

        return DB::table('stock_adjustment')
            ->whereIn('id', $adjustmentIds)
            ->whereNotNull('check_id')
            ->pluck('check_id', 'id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    public function totalsForFilters(array $filters): array
    {
        $totals = $this->baseQuery($filters)
            ->where('stock_ledger.transaction_type', '!=', LedgerTransactionType::Transfer->value)
            ->selectRaw(
                'SUM(CASE WHEN stock_ledger.direction = ? THEN stock_ledger.quantity ELSE 0 END) as total_in,
                 SUM(CASE WHEN stock_ledger.direction = ? THEN stock_ledger.quantity ELSE 0 END) as total_out',
                [LedgerDirection::In->value, LedgerDirection::Out->value]
            )
            ->first();

        return [
            'in' => (float) ($totals->total_in ?? 0),
            'out' => (float) ($totals->total_out ?? 0),
        ];
    }

    public function distinctCausers(): Collection
    {
        return StockLedger::query()
            ->join('accounts', 'accounts.id', '=', 'stock_ledger.created_by')
            ->leftJoin('employees', 'employees.id', '=', 'accounts.employee_id')
            ->selectRaw('accounts.id, COALESCE(employees.unique_name, accounts.username) as name')
            ->distinct()
            ->orderBy('name')
            ->get();
    }

    public function periodSummary(
        string $from,
        string $toExclusive,
        ?int $warehouseId = null,
        ?int $productId = null,
        ?array $categoryIds = null,
        bool $onlyWithLedger = false,
    ): Collection {
        $in = LedgerDirection::In->value;
        $out = LedgerDirection::Out->value;

        $transfer = LedgerTransactionType::Transfer->value;

        $ledger = DB::table('stock_ledger')
            ->join('locations', 'locations.id', '=', 'stock_ledger.location_id')
            ->where('locations.type', LocationType::Internal->value)
            ->where('stock_ledger.transaction_date', '<', $toExclusive)
            ->when($warehouseId, fn ($q) => $q->where('stock_ledger.warehouse_id', $warehouseId))
            ->when($productId, fn ($q) => $q->where('stock_ledger.product_id', $productId))
            ->groupBy('stock_ledger.warehouse_id', 'stock_ledger.product_id')
            ->selectRaw(
                'stock_ledger.warehouse_id, stock_ledger.product_id,
                 SUM(CASE WHEN stock_ledger.transaction_date < ?
                          THEN (CASE WHEN stock_ledger.direction = ? THEN stock_ledger.quantity ELSE -stock_ledger.quantity END)
                          ELSE 0 END) AS opening_qty,
                 SUM(CASE WHEN stock_ledger.transaction_date >= ? AND stock_ledger.direction = ? AND stock_ledger.transaction_type <> ? THEN stock_ledger.quantity ELSE 0 END) AS in_qty,
                 SUM(CASE WHEN stock_ledger.transaction_date >= ? AND stock_ledger.direction = ? AND stock_ledger.transaction_type <> ? THEN stock_ledger.quantity ELSE 0 END) AS out_qty',
                [$from, $in, $from, $in, $transfer, $from, $out, $transfer]
            );

        $query = $onlyWithLedger
            ? DB::query()->fromSub($ledger, 'l')
                ->join('products', 'products.id', '=', 'l.product_id')
                ->join('warehouses', 'warehouses.id', '=', 'l.warehouse_id')
            : DB::table('products')
                ->crossJoin('warehouses')
                ->leftJoinSub($ledger, 'l', function ($join) {
                    $join->on('l.product_id', '=', 'products.id')
                        ->on('l.warehouse_id', '=', 'warehouses.id');
                });

        return $query
            ->leftJoin('uoms', 'uoms.id', '=', 'products.uom_id')
            ->when($warehouseId, fn ($q) => $q->where('warehouses.id', $warehouseId))
            ->when($productId, fn ($q) => $q->where('products.id', $productId))
            ->when($categoryIds, fn ($q) => $q->whereIn('products.category_id', $categoryIds))
            ->selectRaw(
                'warehouses.id AS warehouse_id, products.id AS product_id,
                 products.code AS product_code, products.name AS product_name,
                 products.category_id, uoms.name AS uom_name,
                 COALESCE(l.opening_qty, 0) AS opening_qty,
                 COALESCE(l.in_qty, 0) AS in_qty,
                 COALESCE(l.out_qty, 0) AS out_qty'
            )
            ->orderBy('warehouses.id')
            ->orderBy('products.code')
            ->get();
    }
}
