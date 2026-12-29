<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Location;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface LocationRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function totalCount(): int;

    public function activeCount(): int;

    public function internalCount(): int;

    public function getParentOptions(): Collection;

    public function getActiveWarehouses(): Collection;

    public function allForTree(): Collection;

    public function allOrdered(): Collection;

    public function allInternalOrdered(): Collection;

    public function internalByWarehouse(int $warehouseId): Collection;

    public function create(array $data): Location;

    public function update(Location $location, array $data): bool;

    public function delete(Location $location): bool;

    public function hasChildren(Location $location): bool;

    public function isRootLocation(Location $location): bool;

    public function getDescendantIds(Location $location): array;

    public function codeExists(string $code, ?int $excludeId = null): bool;
}
