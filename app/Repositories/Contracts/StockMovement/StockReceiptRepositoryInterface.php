<?php

namespace App\Repositories\Contracts\StockMovement;

use App\Models\StockMovement\StockReceipt;
use App\Models\StockMovement\StockReceiptDetail;
use Illuminate\Support\Collection;

interface StockReceiptRepositoryInterface
{
    public function findWithDetails(int $id): ?StockReceipt;

    public function lockForUpdate(int $id): ?StockReceipt;

    public function create(array $headerData): StockReceipt;

    public function update(StockReceipt $receipt, array $headerData): StockReceipt;

    public function replaceDetails(StockReceipt $receipt, array $detailRows): void;

    public function countByStatus(int $status): int;

    public function generateCode(): string;

    public function allForMovementList(array $filters): Collection;

    public function updateDetailActualQty(StockReceiptDetail $detail, float $qty): void;
}
