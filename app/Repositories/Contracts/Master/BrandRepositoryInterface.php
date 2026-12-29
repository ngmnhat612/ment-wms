<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Brand;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface BrandRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function allActive(): Collection;

    public function create(array $data): Brand;

    public function update(Brand $brand, array $data): bool;

    public function delete(Brand $brand): bool;

    public function codeExists(string $code, ?int $excludeId = null): bool;
}
