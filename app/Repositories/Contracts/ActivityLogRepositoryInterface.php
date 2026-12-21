<?php

namespace App\Repositories\Contracts;

use App\Models\ActivityLog;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface ActivityLogRepositoryInterface
{
    public function paginate(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function find(int $id): ActivityLog;

    public function distinctValues(string $column): Collection;
}
