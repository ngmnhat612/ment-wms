<?php

namespace App\Services\Concurrency;

use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

/**
 * Single source of truth for the project-wide 5-tier lock hierarchy:
 *   Tier 1: Master / Scope (warehouses -> locations -> employees -> accounts -> products/categories/departments/roles)
 *   Tier 2: Documents (stock_in_request / stock_out_request / stock_receipt / stock_issue / inventory_check -> detail / stock_adjustment / inventory_freeze)
 *   Tier 3: Lots -> Serials -> Stocks (id ASC) -> StockLedger (append-only)
 *   Tier 4: Permissions (parent locked in Tier 1, then permission_id ASC)
 *   Tier 5: Leaf / Auxiliary (code_sequences; post-commit lot/serial cleanup, file I/O, notifications)
 */
class LockManager
{
    public function lockWarehouses(array $warehouseIds): void
    {
        $ids = $this->normalizeIds($warehouseIds);
        if ($ids === []) {
            return;
        }

        Warehouse::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function lockWarehouse(int $warehouseId): void
    {
        $this->lockWarehouses([$warehouseId]);
    }

    public function lockLocations(array $locationIds): void
    {
        $ids = $this->normalizeIds($locationIds);
        if ($ids === []) {
            return;
        }

        Location::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function lockEmployees(array $employeeIds): void
    {
        $ids = $this->normalizeIds($employeeIds);
        if ($ids === []) {
            return;
        }

        Employee::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function lockAccounts(array $accountIds): void
    {
        $ids = $this->normalizeIds($accountIds);
        if ($ids === []) {
            return;
        }

        Account::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function lockAdminAccounts(): array
    {
        return Account::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'Admin'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'status', 'is_protected'])
            ->all();
    }

    public function lockProducts(array $productIds): void
    {
        $ids = $this->normalizeIds($productIds);
        if ($ids === []) {
            return;
        }

        Product::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function lockCategories(array $categoryIds): void
    {
        $ids = $this->normalizeIds($categoryIds);
        if ($ids === []) {
            return;
        }

        Category::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function lockDepartments(array $departmentIds): void
    {
        $ids = $this->normalizeIds($departmentIds);
        if ($ids === []) {
            return;
        }

        Department::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function lockRoles(array $roleIds): void
    {
        $ids = $this->normalizeIds($roleIds);
        if ($ids === []) {
            return;
        }

        Role::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function lockLots(array $lotIds): void
    {
        $ids = $this->normalizeIds($lotIds);
        if ($ids === []) {
            return;
        }

        Lot::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function lockSerials(array $serialIds): void
    {
        $ids = $this->normalizeIds($serialIds);
        if ($ids === []) {
            return;
        }

        Serial::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function lockRow(string $table, int $id): ?object
    {
        return DB::table($table)->where('id', $id)->lockForUpdate()->first();
    }

    private function normalizeIds(array $ids): array
    {
        $clean = array_values(array_unique(array_filter(
            array_map(fn ($v) => is_numeric($v) ? (int) $v : 0, $ids),
            fn (int $v) => $v > 0
        )));
        sort($clean, SORT_NUMERIC);

        return $clean;
    }
}
