<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Sn;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface SnRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function allActive(): Collection;

    public function create(array $data): Sn;

    public function update(Sn $sn, array $data): bool;

    public function delete(Sn $sn): bool;

    public function codeExists(string $code, ?int $excludeId = null): bool;
}
