<?php

namespace App\Repositories\Eloquent\Inventory;

use App\Models\Inventory\Lot;
use App\Repositories\Contracts\Inventory\LotRepositoryInterface;

class LotRepository implements LotRepositoryInterface
{
    public function firstOrCreate(int $productId, string $lotCode, array $attributes): Lot
    {
        return Lot::firstOrCreate(
            ['lot_code' => $lotCode, 'product_id' => $productId],
            array_merge(
                ['lot_number' => $this->extractLotNumber($lotCode)],
                $attributes,
                ['product_id' => $productId]
            )
        );
    }

    public function maxLotNumber(int $productId): int
    {
        return (int) (Lot::where('product_id', $productId)->max('lot_number') ?? 0);
    }

    private function extractLotNumber(string $lotCode): int
    {
        return preg_match('/(\d+)$/', $lotCode, $m) ? (int) $m[1] : 0;
    }

    public function findByLotNumber(int $lotNumber, int $productId): ?Lot
    {

        return Lot::where('lot_number', $lotNumber)
            ->where('product_id', $productId)
            ->first();
    }
}
