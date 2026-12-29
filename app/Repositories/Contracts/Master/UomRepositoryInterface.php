<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Uom;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface UomRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function totalCount(): int;

    public function activeCount(): int;

    public function allActive(): Collection;

    public function allOrdered(): Collection;

    public function create(array $data): Uom;

    public function update(Uom $uom, array $data): bool;

    public function delete(Uom $uom): bool;

    public function codeExists(string $code, ?int $excludeId = null): bool;

    public function findOrCreateByName(string $name): Uom;
}
