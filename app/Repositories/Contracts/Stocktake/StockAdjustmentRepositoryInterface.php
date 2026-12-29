<?php

namespace App\Repositories\Contracts\Stocktake;

use App\Models\Master\Location;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use Illuminate\Support\Collection;

interface StockAdjustmentRepositoryInterface
{
    public function findWithDetails(int $id): ?StockAdjustment;

    public function create(array $headerData): StockAdjustment;

    public function createDetailsFromCheckDetails(StockAdjustment $adjustment, $checkDetails): void;

    public function deleteDetails(StockAdjustment $adjustment): void;

    public function generateCode(): string;

    public function lockAdjustment(int $id): ?StockAdjustment;

    public function lockInventoryCheck(int $id): ?InventoryCheck;

    public function lockDifferenceDetails(InventoryCheck $inventoryCheck, array $detailIds): Collection;

    public function claimCheckDetails(array $checkDetailIds, int $adjustmentId): int;

    public function releaseCheckDetails(int $adjustmentId): void;

    public function findLocation(int $id): ?Location;
}
