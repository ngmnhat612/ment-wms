<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Supplier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface SupplierRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function totalCount(): int;

    public function activeCount(): int;

    public function create(array $data): Supplier;

    public function update(Supplier $supplier, array $data): bool;

    public function delete(Supplier $supplier): bool;

    public function codeExists(string $code, ?int $excludeId = null): bool;
}
