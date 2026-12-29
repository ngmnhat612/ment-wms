<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Warehouse;
use Illuminate\Database\Eloquent\Collection;

interface ReorderRuleFormDataRepositoryInterface
{
    public function activeProducts(): Collection;

    public function allProducts(): Collection;

    public function activeNonAdminEmployees(): Collection;

    public function allNonAdminEmployees(): Collection;

    public function defaultWarehouse(): ?Warehouse;
}
