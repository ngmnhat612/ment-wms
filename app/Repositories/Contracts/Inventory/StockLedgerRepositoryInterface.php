<?php

namespace App\Repositories\Contracts\Inventory;

use App\Models\Inventory\StockLedger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

interface StockLedgerRepositoryInterface
{
    public function record(array $data): StockLedger;

    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function listQuery(array $filters): Builder;

    public function exportQuery(array $filters): Builder;

    public function groupSerials(int $ledgerId): array;

    public function adjustmentCheckIds(array $adjustmentIds): array;

    public function totalsForFilters(array $filters): array;

    public function distinctCausers(): Collection;

    public function periodSummary(
        string $from,
        string $toExclusive,
        ?int $warehouseId = null,
        ?int $productId = null,
        ?array $categoryIds = null,
        bool $onlyWithLedger = false,
    ): Collection;
}
