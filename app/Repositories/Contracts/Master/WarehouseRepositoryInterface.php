<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Warehouse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface WarehouseRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function totalCount(): int;

    public function activeCount(): int;

    public function allActive(): Collection;

    public function create(array $data): Warehouse;

    public function update(Warehouse $warehouse, array $data): bool;

    public function delete(Warehouse $warehouse): bool;

    public function codeExists(string $code, ?int $excludeId = null): bool;
}
