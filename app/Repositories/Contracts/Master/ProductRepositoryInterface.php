<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface ProductRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function totalCount(): int;

    public function activeCount(): int;

    public function findById(int $id, array $with = []): ?Product;

    public function findManyByIds(array $ids): Collection;

    public function create(array $data): Product;

    public function update(Product $product, array $data): bool;

    public function delete(Product $product): bool;

    public function barcodeExists(string $barcode, ?int $excludeId = null): bool;

    public function allRootActive(): Collection;

    public function allOrdered(): Collection;

    public function codeExists(string $code, ?int $excludeId = null): bool;

    public function findRootByCode(string $code): ?Product;
}
