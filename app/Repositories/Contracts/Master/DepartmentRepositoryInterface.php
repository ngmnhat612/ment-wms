<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Department;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface DepartmentRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function allActive(): Collection;

    public function allOrdered(): Collection;

    public function create(array $data): Department;

    public function update(Department $department, array $data): bool;

    public function delete(Department $department): bool;

    public function codeExists(string $code, ?int $excludeId = null): bool;
}
