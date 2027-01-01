<?php

namespace App\Services\Inventory;

use App\Enums\DocumentStatus;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\StockMovement\StockIssueDetail;
use App\Models\StockMovement\StockReceiptDetail;
use App\Services\Concurrency\SequenceGenerator;
use Illuminate\Support\Facades\DB;

/**
 * Post-commit cleanup for orphaned Lots and Serials.
 * Runs in its own short transaction (NOT holding any X lock on stock_receipt or stock_adjustment)
 * and locks serials/lots in ascending ID order before checking ALL referencing tables.
 */
class LotSerialCleanupService
{
    public function cleanup(array $serialIds = [], array $lotIds = []): void
    {
        $sortedSerials = $this->normalizeIds($serialIds);
        $sortedLots = $this->normalizeIds($lotIds);

        if ($sortedSerials === [] && $sortedLots === []) {
            return;
        }

        DB::transaction(function () use ($sortedSerials, $sortedLots) {
            // Tier 3 order: ALWAYS lock lots (id ASC) before serials (id ASC)
            $lockedLots = $sortedLots !== []
                ? Lot::query()
                    ->whereIn('id', $sortedLots)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all()
                : [];

            $lockedSerials = $sortedSerials !== []
                ? Serial::query()
                    ->whereIn('id', $sortedSerials)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->pluck('id')
                    ->all()
                : [];

            foreach ($lockedSerials as $serialId) {
                if ($this->isSerialUnused((int) $serialId)) {
                    DB::table('stock_adjustment_details')
                        ->where('serial_id', $serialId)
                        ->update(['serial_id' => null]);

                    Serial::query()->whereKey($serialId)->delete();
                }
            }

            $deletedProductIds = [];

            foreach ($lockedLots as $lotId) {
                if ($this->isLotUnused((int) $lotId)) {
                    DB::table('stock_adjustment_details')
                        ->where('lot_id', $lotId)
                        ->update(['lot_id' => null]);

                    $productId = Lot::query()->whereKey($lotId)->value('product_id');
                    Lot::query()->whereKey($lotId)->delete();
                    if ($productId) {
                        $deletedProductIds[(int) $productId] = (int) $productId;
                    }
                }
            }

            if ($deletedProductIds !== []) {
                ksort($deletedProductIds, SORT_NUMERIC);
                $sequences = app(SequenceGenerator::class);
                foreach ($deletedProductIds as $productId) {
                    $sequences->sync(
                        "lot:{$productId}",
                        fn (): int => (int) (DB::table('lots')->where('product_id', $productId)->max('lot_number') ?? 0)
                    );
                }
            }
        }, 3);
    }

    private function isSerialUnused(int $serialId): bool
    {
        $usedByActiveReceipt = StockReceiptDetail::query()
            ->where('stock_receipt_detail.serial_id', $serialId)
            ->join('stock_receipt_line', 'stock_receipt_line.id', '=', 'stock_receipt_detail.stock_receipt_line_id')
            ->join('stock_receipt', 'stock_receipt.id', '=', 'stock_receipt_line.stock_receipt_id')
            ->where('stock_receipt.status', '!=', DocumentStatus::Cancelled->value)
            ->exists();

        if ($usedByActiveReceipt) {
            return false;
        }

        $usedByActiveIssue = StockIssueDetail::query()
            ->where('stock_issue_detail.serial_id', $serialId)
            ->join('stock_issue_line', 'stock_issue_line.id', '=', 'stock_issue_detail.stock_issue_line_id')
            ->join('stock_issue', 'stock_issue.id', '=', 'stock_issue_line.stock_issue_id')
            ->where('stock_issue.status', '!=', DocumentStatus::Cancelled->value)
            ->exists();

        if ($usedByActiveIssue) {
            return false;
        }

        $usedByActiveAdjustment = DB::table('stock_adjustment_details')
            ->where('stock_adjustment_details.serial_id', $serialId)
            ->join('stock_adjustment', 'stock_adjustment.id', '=', 'stock_adjustment_details.stock_adjustment_id')
            ->where('stock_adjustment.status', '!=', DocumentStatus::Cancelled->value)
            ->exists();

        if ($usedByActiveAdjustment) {
            return false;
        }

        return ! DB::table('inventory_check_detail')->where('serial_id', $serialId)->exists()
            && ! Stock::query()->where('serial_id', $serialId)->exists()
            && ! DB::table('stock_ledger')->where('serial_id', $serialId)->exists();
    }

    private function isLotUnused(int $lotId): bool
    {
        $usedByActiveReceipt = StockReceiptDetail::query()
            ->where('stock_receipt_detail.lot_id', $lotId)
            ->join('stock_receipt_line', 'stock_receipt_line.id', '=', 'stock_receipt_detail.stock_receipt_line_id')
            ->join('stock_receipt', 'stock_receipt.id', '=', 'stock_receipt_line.stock_receipt_id')
            ->where('stock_receipt.status', '!=', DocumentStatus::Cancelled->value)
            ->exists();

        if ($usedByActiveReceipt) {
            return false;
        }

        $usedByActiveIssue = StockIssueDetail::query()
            ->where('stock_issue_detail.lot_id', $lotId)
            ->join('stock_issue_line', 'stock_issue_line.id', '=', 'stock_issue_detail.stock_issue_line_id')
            ->join('stock_issue', 'stock_issue.id', '=', 'stock_issue_line.stock_issue_id')
            ->where('stock_issue.status', '!=', DocumentStatus::Cancelled->value)
            ->exists();

        if ($usedByActiveIssue) {
            return false;
        }

        $usedByActiveAdjustment = DB::table('stock_adjustment_details')
            ->where('stock_adjustment_details.lot_id', $lotId)
            ->join('stock_adjustment', 'stock_adjustment.id', '=', 'stock_adjustment_details.stock_adjustment_id')
            ->where('stock_adjustment.status', '!=', DocumentStatus::Cancelled->value)
            ->exists();

        if ($usedByActiveAdjustment) {
            return false;
        }

        return ! DB::table('inventory_check_detail')->where('lot_id', $lotId)->exists()
            && ! Stock::query()->where('lot_id', $lotId)->exists()
            && ! DB::table('stock_ledger')->where('lot_id', $lotId)->exists()
            && ! Serial::query()->where('lot_id', $lotId)->exists();
    }

    private function normalizeIds(array $ids): array
    {
        $clean = array_values(array_unique(array_filter(
            array_map(fn ($v) => is_numeric($v) ? (int) $v : 0, $ids),
            fn (int $v) => $v > 0
        )));
        sort($clean, SORT_NUMERIC);

        return $clean;
    }
}
