<?php

namespace App\Repositories\Contracts\Inventory;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface StockRepositoryInterface
{
    public function availableForIssue(int $productId): Collection;

    public function ownReservedByLotLocation(int $issueId, int $productId): array;

    public function serialsInStock(int $productId, int $lotId): Collection;

    public function searchStockList(array $filters): LengthAwarePaginator;

    public function kpiSummary(bool $showVirtual): array;

    public function filteredTotals(array $filters): array;

    public function lotSerialsAt(int $productId, int $locationId, ?int $lotId): Collection;
}
