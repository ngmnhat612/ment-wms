<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Employee;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface EmployeeRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function allActive(): Collection;

    public function countAll(): int;

    public function countActive(): int;

    public function countWithAccount(): int;

    public function create(array $data): Employee;

    public function update(Employee $employee, array $data): bool;

    public function delete(Employee $employee): bool;

    public function codeExists(string $code, ?int $excludeId = null): bool;

    public function activeByWarehouse(int $warehouseId): Collection;
}
