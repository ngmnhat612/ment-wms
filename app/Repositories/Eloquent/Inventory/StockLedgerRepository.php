<?php

namespace App\Repositories\Eloquent\Inventory;

use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Models\Inventory\StockLedger;
use App\Repositories\Contracts\Inventory\StockLedgerRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use App\Enums\LocationType;
use Illuminate\Support\Facades\DB;

class StockLedgerRepository implements StockLedgerRepositoryInterface
{
    public function record(array $data): StockLedger
    {
        return StockLedger::create($data);
    }

    /**
     * Query nền dùng chung cho danh sách + tổng — join các bảng cần thiết
     * để hiển thị (product/location/uom/lot/serial/người thực hiện) và áp
     * mọi filter, CHƯA select/paginate.
     */
    private function baseQuery(array $filters): Builder
    {
        $dateFrom        = $filters['date_from'] ?? null;
        $dateTo          = $filters['date_to'] ?? null;
        $productId       = $filters['product_id'] ?? null;
        $locationId      = $filters['location_id'] ?? null;
        $transactionType = $filters['transaction_type'] ?? null;
        $direction       = $filters['direction'] ?? null;
        $causerId        = $filters['causer_id'] ?? null;
        $search          = $filters['search'] ?? null;
        $warehouseId     = $filters['warehouse_id'] ?? null;

        return StockLedger::query()
            ->join('products', 'products.id', '=', 'stock_ledger.product_id')
            ->join('locations', 'locations.id', '=', 'stock_ledger.location_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'stock_ledger.warehouse_id')
            ->leftJoin('uoms', 'uoms.id', '=', 'products.uom_id')
            ->leftJoin('lots', 'lots.id', '=', 'stock_ledger.lot_id')
            ->leftJoin('serials', 'serials.id', '=', 'stock_ledger.serial_id')
            ->leftJoin('accounts', 'accounts.id', '=', 'stock_ledger.created_by')
            ->leftJoin('employees', 'employees.id', '=', 'accounts.employee_id')
            ->when($dateFrom, fn ($q) => $q->whereDate('stock_ledger.transaction_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('stock_ledger.transaction_date', '<=', $dateTo))
            ->when($productId, fn ($q) => $q->where('stock_ledger.product_id', $productId))
            ->when($warehouseId, fn ($q) => $q->where('stock_ledger.warehouse_id', $warehouseId))
            ->when($locationId, fn ($q) => $q->where('stock_ledger.location_id', $locationId))
            ->when($transactionType, fn ($q) => $q->where('stock_ledger.transaction_type', $transactionType))
            ->when($direction, fn ($q) => $q->where('stock_ledger.direction', $direction))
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
        return $this->baseQuery($filters)
            ->select([
                'stock_ledger.id',
                'stock_ledger.transaction_date',
                'stock_ledger.transaction_type',
                'stock_ledger.direction',
                'stock_ledger.reference_code',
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
                'employees.unique_name as created_by_name',
            ])
            ->orderByDesc('stock_ledger.transaction_date')
            ->orderByDesc('stock_ledger.id');
    }

    public function search(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->listQuery($filters)->paginate($perPage)->withQueryString();
    }

    public function findWithRelations(int $id): StockLedger
    {
        return StockLedger::with(['warehouse', 'product.uom', 'location', 'lot', 'serial', 'createdBy.employee'])
            ->findOrFail($id);
    }

    public function transferLegs(StockLedger $ledger): Collection
    {
        return StockLedger::with('location')
            ->where('transfer_group', $ledger->transfer_group)
            ->where('stock_id', $ledger->stock_id)
            ->where('serial_id', $ledger->serial_id)
            ->orderByDesc('direction')
            ->get()
            ->toBase();
    }

    public function adjustmentCheckId(int $adjustmentId): ?int
    {
        return DB::table('stock_adjustment')->where('id', $adjustmentId)->value('check_id');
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
            'in'  => (float) ($totals->total_in ?? 0),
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
        $in  = LedgerDirection::In->value;
        $out = LedgerDirection::Out->value;
        // Chuyển vị trí không phải nhập/xuất của kho (vẫn tính vào tồn đầu, tự triệt tiêu).
        $transfer = LedgerTransactionType::Transfer->value;

        // Gộp bút toán theo (kho, vật tư): tồn đầu = vào trừ ra trước $from;
        // nhập/xuất = tổng theo direction trong [$from, $toExclusive).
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

        // Chỉ cần cặp có bút toán thì đi từ $ledger, khỏi ghép mọi vật tư × mọi kho.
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
