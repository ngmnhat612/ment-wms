<?php

namespace App\Repositories\Eloquent\Inventory;

use App\Enums\DocumentStatus;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\StockMovement\StockReceiptDetail;
use App\Repositories\Contracts\Inventory\SerialRepositoryInterface;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class SerialRepository implements SerialRepositoryInterface
{
    use TranslatesDatabaseExceptions;

    public function firstOrCreate(int $productId, string $serialNumber, array $attributes): Serial
    {
        return Serial::firstOrCreate(
            ['product_id' => $productId, 'serial_number' => $serialNumber],
            array_merge($attributes, ['product_id' => $productId])
        );
    }

    public function createOrAttachForLot(
        int $productId,
        int $lotId,
        string $serialNumber,
        array $attributes,
        ?int $excludeReceiptId = null,
        ?int $excludeAdjustmentId = null,
    ): Serial {
        $existing = Serial::query()
            ->where('product_id', $productId)
            ->where('serial_number', $serialNumber)
            ->lockForUpdate()
            ->first();

        if ($existing) {
            if ((int) $existing->lot_id !== $lotId) {
                throw new \DomainException(
                    "Số Serial \"{$serialNumber}\" đã tồn tại ở lô khác trong hệ thống."
                );
            }

            $usedByOtherReceipt = StockReceiptDetail::query()
                ->where('stock_receipt_detail.serial_id', $existing->id)
                ->join('stock_receipt_line', 'stock_receipt_line.id', '=', 'stock_receipt_detail.stock_receipt_line_id')
                ->join('stock_receipt', 'stock_receipt.id', '=', 'stock_receipt_line.stock_receipt_id')
                ->where('stock_receipt.status', '!=', DocumentStatus::Cancelled->value)
                ->when($excludeReceiptId !== null, fn ($q) => $q->where('stock_receipt.id', '!=', $excludeReceiptId))
                ->exists();

            $usedByOtherAdjustment = DB::table('stock_adjustment_details')
                ->where('stock_adjustment_details.serial_id', $existing->id)
                ->join('stock_adjustment', 'stock_adjustment.id', '=', 'stock_adjustment_details.stock_adjustment_id')
                ->where('stock_adjustment.status', '!=', DocumentStatus::Cancelled->value)
                ->when($excludeAdjustmentId !== null, fn ($q) => $q->where('stock_adjustment.id', '!=', $excludeAdjustmentId))
                ->exists();

            $inStock = Stock::query()
                ->where('serial_id', $existing->id)
                ->where('quantity', '>', 0)
                ->exists();

            if ($usedByOtherReceipt || $usedByOtherAdjustment || $inStock) {
                throw new \DomainException(
                    "Số Serial \"{$serialNumber}\" đã tồn tại trong hệ thống."
                );
            }

            return $existing;
        }

        try {
            return Serial::create(array_merge($attributes, [
                'product_id' => $productId,
                'lot_id' => $lotId,
                'serial_number' => $serialNumber,
            ]));
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \DomainException(
                    "Số Serial \"{$serialNumber}\" đã tồn tại trong hệ thống."
                );
            }

            throw $e;
        }
    }

    public function find(int $id): ?Serial
    {
        return Serial::find($id);
    }

    public function findExistingSerialNumbers(int $productId, array $serialNumbers, array $excludeLotIds = []): Collection
    {
        return Serial::where('product_id', $productId)
            ->whereIn('serial_number', $serialNumbers)
            ->when($excludeLotIds !== [], fn ($q) => $q->whereNotIn('lot_id', $excludeLotIds))
            ->pluck('serial_number');
    }
}
