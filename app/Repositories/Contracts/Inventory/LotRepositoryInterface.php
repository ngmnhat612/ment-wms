<?php

namespace App\Repositories\Contracts\Inventory;

use App\Models\Inventory\Lot;

interface LotRepositoryInterface
{
    public function firstOrCreate(int $productId, string $lotCode, array $attributes): Lot;

    public function maxLotNumber(int $productId): int;

    public function findByLotNumber(int $lotNumber, int $productId): ?Lot;
}
