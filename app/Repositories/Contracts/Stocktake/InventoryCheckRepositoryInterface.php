<?php

namespace App\Repositories\Contracts\Stocktake;

use App\Enums\InventoryCheckScope;
use App\Models\Master\Location;
use App\Models\Stocktake\InventoryCheck;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface InventoryCheckRepositoryInterface
{
    public function paginateForList(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function findWithDetails(int $id): ?InventoryCheck;

    public function create(array $headerData): InventoryCheck;

    public function update(InventoryCheck $inventoryCheck, array $headerData): InventoryCheck;

    public function generateDetailsFromStock(InventoryCheck $inventoryCheck, array $locationIds = []): int;

    public function deleteAllDetails(InventoryCheck $inventoryCheck): void;

    public function detailLocationIds(InventoryCheck $inventoryCheck): array;

    public function syncSelectedLocations(InventoryCheck $inventoryCheck, array $locationIds): void;

    public function selectedLocationIds(InventoryCheck $inventoryCheck): array;

    public function generateCode(): string;

    public function countByStatus(int $status): int;

    public function unresolvedShortages(array $lines): Collection;

    public function findUnresolvedDiscrepancyCheck(
        int $warehouseId,
        InventoryCheckScope $scope,
        array $locationIds = []
    ): ?InventoryCheck;

    public function lockForUpdate(int $id): ?InventoryCheck;

    public function uncountedDetails(InventoryCheck $inventoryCheck, ?int $limit = null): Collection;

    public function countUncountedDetails(InventoryCheck $inventoryCheck): int;

    public function assignCounter(InventoryCheck $inventoryCheck, array $detailIds, ?int $employeeId): int;

    public function discrepancyDetails(InventoryCheck $inventoryCheck, string $type = 'all'): Collection;

    public function isActiveEmployeeInWarehouse(int $employeeId, int $warehouseId): bool;

    public function findLocation(int $id): ?Location;
}
