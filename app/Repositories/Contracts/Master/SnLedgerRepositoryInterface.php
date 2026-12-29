<?php

namespace App\Repositories\Contracts\Master;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface SnLedgerRepositoryInterface
{
    public function searchBySn(int $snId, array $filters, int $perPage = 20): LengthAwarePaginator;

    public function getLineSerials(int $snId, string $direction, int $lineId): array;
}
