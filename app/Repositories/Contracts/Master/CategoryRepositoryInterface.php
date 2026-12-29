<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Category;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface CategoryRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function totalCount(): int;

    public function activeCount(): int;

    public function allActive(): Collection;

    public function allOrdered(): Collection;

    public function getParentOptions(): Collection;

    public function create(array $data): Category;

    public function update(Category $category, array $data): bool;

    public function delete(Category $category): bool;

    public function hasChildren(Category $category): bool;

    public function getDescendantIds(Category $category): array;

    public function codeExists(string $code, ?int $excludeId = null): bool;
}
