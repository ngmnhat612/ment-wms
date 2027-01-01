<?php

namespace App\Repositories\Eloquent\Stocktake;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Enums\TrackingType;
use App\Models\Inventory\Stock;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Repositories\Contracts\Stocktake\InventoryCheckRepositoryInterface;
use App\Rules\ReservedWarehouseDepartmentName;
use App\Services\Concurrency\SequenceGenerator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class InventoryCheckRepository implements InventoryCheckRepositoryInterface
{
    public function paginateForList(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = InventoryCheck::query()
            ->with(['warehouse', 'createdBy.employee', 'activeFreeze'])
            ->withCount('details');

        $this->applyFilters($query, $filters);

        $sort = $filters['sort'] ?? '';
        $dir = $filters['dir'] ?? '';

        $sortable = ['code', 'created_by', 'check_date', 'created_at', 'purpose', 'note', 'check_type'];

        if ($sort === 'created_by') {

            $query->orderByDesc('created_at');
        } elseif (in_array($sort, $sortable, true) && in_array($dir, ['asc', 'desc'], true)) {
            $query->orderBy($sort, $dir);
        } else {
            $query->orderByDesc('created_at');
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function findWithDetails(int $id): ?InventoryCheck
    {
        return InventoryCheck::with([
            'warehouse', 'createdBy.employee', 'activeFreeze',
            'freezes.frozenBy.employee',
            'adjustments.createdBy.employee',
            'adjustments.approvedBy.employee',
            'details.product', 'details.lot', 'details.serial', 'details.uom',
            'details.systemLocation', 'details.actualLocation',
            'details.assignment',
        ])->find($id);
    }

    public function create(array $headerData): InventoryCheck
    {
        return InventoryCheck::create($headerData);
    }

    public function update(InventoryCheck $inventoryCheck, array $headerData): InventoryCheck
    {
        $inventoryCheck->update($headerData);

        return $inventoryCheck->fresh();
    }

    public function generateDetailsFromStock(InventoryCheck $inventoryCheck, array $locationIds = []): int
    {
        $query = Stock::query()
            ->with('product')
            ->where('warehouse_id', $inventoryCheck->warehouse_id)
            ->where('quantity', '>', 0);

        if ($inventoryCheck->check_scope === InventoryCheckScope::ByArea && ! empty($locationIds)) {

            $expandedLocationIds = $this->expandLocationIdsWithDescendants($locationIds);
            $query->whereIn('current_location_id', $expandedLocationIds);
        }

        $rows = $query->get();

        $now = now();

        [$lotAndSerialRows, $normalRows] = $rows->partition(
            fn (Stock $stock) => $stock->product?->tracking_type === TrackingType::LotAndSerial
        );

        $inserts = $normalRows->map(fn (Stock $stock) => [
            'inventory_check_id' => $inventoryCheck->id,
            'product_id' => $stock->product_id,
            'lot_id' => $stock->lot_id,
            'serial_id' => $stock->serial_id,
            'system_location_id' => $stock->current_location_id,
            'actual_location_id' => null,
            'uom_id' => $stock->product->uom_id,
            'system_qty' => $stock->quantity,
            'actual_qty' => null,
            'assignment_id' => null,
            'note' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        $grouped = $lotAndSerialRows->groupBy(
            fn (Stock $stock) => $stock->product_id.':'.$stock->lot_id.':'.$stock->current_location_id
        );

        foreach ($grouped as $stocksInGroup) {

            $first = $stocksInGroup->first();

            $inserts[] = [
                'inventory_check_id' => $inventoryCheck->id,
                'product_id' => $first->product_id,
                'lot_id' => $first->lot_id,
                'serial_id' => null,
                'system_location_id' => $first->current_location_id,
                'actual_location_id' => null,
                'uom_id' => $first->product->uom_id,
                'system_qty' => $stocksInGroup->sum('quantity'),
                'actual_qty' => null,
                'assignment_id' => null,
                'note' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($inserts)) {
            InventoryCheckDetail::insert($inserts);
        }

        return count($inserts);
    }

    public function deleteAllDetails(InventoryCheck $inventoryCheck): void
    {
        $inventoryCheck->details()->delete();
    }

    public function detailLocationIds(InventoryCheck $inventoryCheck): array
    {
        return $inventoryCheck->details()
            ->whereNotNull('system_location_id')
            ->distinct()
            ->pluck('system_location_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function syncSelectedLocations(InventoryCheck $inventoryCheck, array $locationIds): void
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($locationIds))));

        $inventoryCheck->selectedLocations()->delete();

        foreach ($ids as $id) {
            $inventoryCheck->selectedLocations()->create(['location_id' => $id]);
        }
    }

    public function selectedLocationIds(InventoryCheck $inventoryCheck): array
    {
        return $inventoryCheck->selectedLocations()
            ->pluck('location_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function generateCode(): string
    {
        $prefix = 'KK-'.now()->format('Ym').'-';
        $seq = app(SequenceGenerator::class)->next(
            "inventory_check:{$prefix}",
            function () use ($prefix): int {
                $last = InventoryCheck::where('code', 'like', $prefix.'%')
                    ->orderByDesc('code')
                    ->value('code');

                return $last ? (int) substr((string) $last, -4) : 0;
            }
        );

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function countByStatus(int $status): int
    {
        return InventoryCheck::where('status', $status)->count();
    }

    public function unresolvedShortages(array $lines): Collection
    {
        $lines = collect($lines)->filter(fn ($l) => ! empty($l['product_id']) && ! empty($l['location_id']));

        if ($lines->isEmpty()) {
            return collect();
        }

        $productIds = $lines->pluck('product_id')->unique()->all();
        $locationIds = $lines->pluck('location_id')->unique()->all();

        $candidates = InventoryCheckDetail::query()
            ->select(['inventory_check_detail.id', 'inventory_check_detail.product_id',
                'inventory_check_detail.system_location_id', 'inventory_check_detail.lot_id',
                'inventory_check_detail.diff_qty', 'inventory_check.code as check_code'])
            ->join('inventory_check', 'inventory_check.id', '=', 'inventory_check_detail.inventory_check_id')
            ->whereIn('inventory_check_detail.product_id', $productIds)
            ->whereIn('inventory_check_detail.system_location_id', $locationIds)
            ->whereIn('inventory_check.status', [
                InventoryCheckStatus::Adjusting->value,
                InventoryCheckStatus::Completed->value,
            ])
            ->whereRaw('inventory_check_detail.diff_qty < 0')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('stock_adjustment_details')
                    ->join('stock_adjustment', 'stock_adjustment.id', '=', 'stock_adjustment_details.stock_adjustment_id')
                    ->whereColumn('stock_adjustment_details.check_detail_id', 'inventory_check_detail.id')
                    ->where('stock_adjustment.status', DocumentStatus::Completed->value);
            })
            ->get();

        $result = collect();

        foreach ($lines as $line) {
            $lotId = $line['lot_id'] ?? null;

            $match = $candidates->first(function ($c) use ($line, $lotId) {
                if ((int) $c->product_id !== (int) $line['product_id']) {
                    return false;
                }
                if ((int) $c->system_location_id !== (int) $line['location_id']) {
                    return false;
                }
                if ($lotId && $c->lot_id && (int) $c->lot_id !== (int) $lotId) {
                    return false;
                }

                return true;
            });

            if ($match) {
                $result->push([
                    'product_id' => (int) $line['product_id'],
                    'location_id' => (int) $line['location_id'],
                    'lot_id' => $lotId,
                    'check_code' => $match->check_code,
                    'diff_qty' => (float) $match->diff_qty,
                ]);
            }
        }

        return $result;
    }

    public function findUnresolvedDiscrepancyCheck(
        int $warehouseId,
        InventoryCheckScope $scope,
        array $locationIds = []
    ): ?InventoryCheck {
        $expandedLocationIds = $scope === InventoryCheckScope::ByArea && ! empty($locationIds)
            ? $this->expandLocationIdsWithDescendants(array_map('intval', $locationIds))
            : [];

        $query = InventoryCheckDetail::query()
            ->whereHas('inventoryCheck', fn ($q) => $q
                ->where('warehouse_id', $warehouseId)
                ->whereIn('status', [
                    InventoryCheckStatus::Adjusting->value,
                    InventoryCheckStatus::Completed->value,
                ]))
            ->where(function ($q) {

                $q->whereRaw('diff_qty != 0')
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('actual_location_id')
                            ->whereNotNull('system_location_id')
                            ->whereColumn('actual_location_id', '!=', 'system_location_id');
                    });
            })

            ->whereDoesntHave('adjustmentDetail', fn ($q) => $q
                ->whereHas('adjustment', fn ($q2) => $q2
                    ->where('status', DocumentStatus::Completed)));

        if (! empty($expandedLocationIds)) {
            $query->whereIn('system_location_id', $expandedLocationIds);
        }

        $detail = $query->with('inventoryCheck')->first();

        return $detail?->inventoryCheck;
    }

    public function findActiveOverlap(
        int $warehouseId,
        InventoryCheckScope $newScope,
        array $newLocationIds = [],
        ?int $excludeCheckId = null
    ): ?InventoryCheck {
        $activeChecks = InventoryCheck::query()
            ->where('warehouse_id', $warehouseId)
            ->whereIn('status', [InventoryCheckStatus::Draft->value, InventoryCheckStatus::InProgress->value])
            ->when($excludeCheckId, fn ($q) => $q->where('id', '!=', $excludeCheckId))
            ->get();

        if ($activeChecks->isEmpty()) {
            return null;
        }

        $entireWarehouseCheck = $activeChecks->first(
            fn (InventoryCheck $c) => $c->check_scope === InventoryCheckScope::EntireWarehouse
        );
        if ($entireWarehouseCheck) {
            return $entireWarehouseCheck;
        }

        if ($newScope === InventoryCheckScope::EntireWarehouse) {
            return $activeChecks->first();
        }

        $newLocationIds = array_map('intval', $newLocationIds);
        $expandedNewIds = $this->expandLocationIdsWithFamily($newLocationIds);

        foreach ($activeChecks as $check) {
            $detailLocationIds = $check->details()
                ->whereNotNull('system_location_id')
                ->distinct()
                ->pluck('system_location_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $selectedLocationIds = $check->selectedLocations()
                ->pluck('location_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $existingLocationIds = array_values(array_unique(array_merge($detailLocationIds, $selectedLocationIds)));

            if (empty($existingLocationIds)) {
                continue;
            }

            $expandedExistingIds = $this->expandLocationIdsWithFamily($existingLocationIds);

            $overlap = array_intersect($expandedNewIds, $existingLocationIds)
                ?: array_intersect($newLocationIds, $expandedExistingIds);

            if (! empty($overlap)) {
                return $check;
            }
        }

        return null;
    }

    private function expandLocationIdsWithDescendants(array $locationIds): array
    {
        if (empty($locationIds)) {
            return [];
        }

        $seedIds = array_values(array_unique(array_map('intval', $locationIds)));
        $warehouseIds = Location::whereIn('id', $seedIds)->pluck('warehouse_id')->filter()->unique()->all();

        $allLocations = Location::query()
            ->when($warehouseIds !== [], fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->whereNotNull('parent_id')
            ->get(['id', 'parent_id']);

        $childrenByParent = [];
        foreach ($allLocations as $loc) {
            $childrenByParent[(int) $loc->parent_id][] = (int) $loc->id;
        }

        $visited = [];
        $queue = $seedIds;
        while ($queue !== []) {
            $cur = array_shift($queue);
            if (isset($visited[$cur])) {
                continue;
            }
            $visited[$cur] = true;
            foreach ($childrenByParent[$cur] ?? [] as $childId) {
                if (! isset($visited[$childId])) {
                    $queue[] = $childId;
                }
            }
        }

        return array_keys($visited);
    }

    private function expandLocationIdsWithFamily(array $locationIds): array
    {
        if (empty($locationIds)) {
            return [];
        }

        $seedIds = array_values(array_unique(array_map('intval', $locationIds)));
        $warehouseIds = Location::whereIn('id', $seedIds)->pluck('warehouse_id')->filter()->unique()->all();

        $allLocations = Location::query()
            ->when($warehouseIds !== [], fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->get(['id', 'parent_id']);

        $parentById = [];
        $childrenByParent = [];
        foreach ($allLocations as $loc) {
            $id = (int) $loc->id;
            $pid = $loc->parent_id !== null ? (int) $loc->parent_id : null;
            $parentById[$id] = $pid;
            if ($pid !== null) {
                $childrenByParent[$pid][] = $id;
            }
        }

        $visited = [];

        // Descendants (BFS)
        $queue = $seedIds;
        while ($queue !== []) {
            $cur = array_shift($queue);
            if (isset($visited[$cur])) {
                continue;
            }
            $visited[$cur] = true;
            foreach ($childrenByParent[$cur] ?? [] as $childId) {
                if (! isset($visited[$childId])) {
                    $queue[] = $childId;
                }
            }
        }

        // Ancestors (cycle-safe walk)
        foreach ($seedIds as $id) {
            $seenWalk = [$id => true];
            $cur = $parentById[$id] ?? null;
            while ($cur !== null && ! isset($seenWalk[$cur])) {
                $seenWalk[$cur] = true;
                $visited[$cur] = true;
                $cur = $parentById[$cur] ?? null;
            }
        }

        return array_keys($visited);
    }

    public function lockForUpdate(int $id): ?InventoryCheck
    {
        return InventoryCheck::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function uncountedDetails(InventoryCheck $inventoryCheck, ?int $limit = null): Collection
    {
        $query = $this->uncountedQuery($inventoryCheck)->with('product')->orderBy('id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    public function countUncountedDetails(InventoryCheck $inventoryCheck): int
    {
        return $this->uncountedQuery($inventoryCheck)->count();
    }

    private function uncountedQuery(InventoryCheck $inventoryCheck)
    {
        $query = InventoryCheckDetail::query()->where('inventory_check_id', $inventoryCheck->id);

        return match ($inventoryCheck->check_type) {
            InventoryCheckType::Location => $query->whereNull('actual_location_id'),
            InventoryCheckType::Quantity => $query->whereNull('actual_qty'),
            default => $query->where(fn ($q) => $q
                ->whereNull('actual_qty')
                ->orWhereNull('actual_location_id')),
        };
    }

    public function assignCounter(InventoryCheck $inventoryCheck, array $detailIds, ?int $employeeId): int
    {
        $ids = array_values(array_unique(array_map('intval', $detailIds)));

        if (empty($ids)) {
            return 0;
        }

        return InventoryCheckDetail::query()
            ->where('inventory_check_id', $inventoryCheck->id)
            ->whereIn('id', $ids)
            ->update(['assignment_id' => $employeeId, 'updated_at' => now()]);
    }

    public function discrepancyDetails(InventoryCheck $inventoryCheck, string $type = 'all'): Collection
    {
        $quantity = fn ($q) => $q->whereNotNull('actual_qty')->whereRaw('diff_qty != 0');
        $location = fn ($q) => $q->whereNotNull('actual_location_id')
            ->whereNotNull('system_location_id')
            ->whereColumn('actual_location_id', '!=', 'system_location_id');

        $query = InventoryCheckDetail::query()
            ->with(['product', 'lot', 'serial', 'uom', 'systemLocation', 'actualLocation', 'assignment'])
            ->where('inventory_check_id', $inventoryCheck->id);

        match ($type) {
            'quantity' => $query->where($quantity),
            'location' => $query->where($location),
            default => $query->where(fn ($q) => $q
                ->where($quantity)
                ->orWhere($location)),
        };

        return $query->orderBy('id')->get();
    }

    public function isActiveEmployeeInWarehouse(int $employeeId, int $warehouseId): bool
    {
        return Employee::query()
            ->active()
            ->whereKey($employeeId)
            ->whereHas('department', fn ($q) => $q->where('name', ReservedWarehouseDepartmentName::NAME))
            ->whereHas('warehouses', fn ($q) => $q->where('warehouses.id', $warehouseId))
            ->exists();
    }

    public function findLocation(int $id): ?Location
    {
        return Location::query()->find($id);
    }

    private function applyFilters($query, array $filters): void
    {
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('purpose', 'like', "%{$search}%");
            });
        }

        if (isset($filters['check_scope']) && $filters['check_scope'] !== '') {
            $query->where('check_scope', $filters['check_scope']);
        }

        if (isset($filters['check_type']) && $filters['check_type'] !== '') {
            $query->where('check_type', $filters['check_type']);
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['date_from'])) {
            $query->where('check_date', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->where('check_date', '<=', $filters['date_to']);
        }
    }
}
