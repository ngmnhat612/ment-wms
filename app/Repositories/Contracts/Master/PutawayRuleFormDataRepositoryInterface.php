<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Warehouse;
use Illuminate\Database\Eloquent\Collection;

interface PutawayRuleFormDataRepositoryInterface
{
    public function activeProducts(): Collection;

    public function allProducts(): Collection;

    public function activeCategories(): Collection;

    public function allCategories(): Collection;

    public function activeInternalLocations(): Collection;

    public function allInternalLocations(): Collection;

    public function defaultWarehouse(): ?Warehouse;
}
