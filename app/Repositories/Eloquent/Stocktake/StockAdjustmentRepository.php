<?php

namespace App\Repositories\Eloquent\Stocktake;

use App\Models\Master\Location;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Models\Stocktake\StockAdjustment;
use App\Models\Stocktake\StockAdjustmentDetail;
use Illuminate\Support\Collection;
use App\Repositories\Contracts\Stocktake\StockAdjustmentRepositoryInterface;

class StockAdjustmentRepository implements StockAdjustmentRepositoryInterface
{
    public function findWithDetails(int $id): ?StockAdjustment
    {
        return StockAdjustment::with([
            'inventoryCheck', 'createdBy.employee', 'approvedBy.employee',
            'details.product', 'details.lot', 'details.uom',
            'details.systemLocation', 'details.actualLocation',
        ])->find($id);
    }

    public function create(array $headerData): StockAdjustment
    {
        return StockAdjustment::create($headerData);
    }

    public function createDetailsFromCheckDetails(StockAdjustment $adjustment, $checkDetails): void
    {
        $now = now();

        $inserts = $checkDetails->map(fn ($detail) => [
            'stock_adjustment_id' => $adjustment->id,
            'check_detail_id'     => $detail->id,
            'product_id'          => $detail->product_id,
            'system_location_id'  => $detail->system_location_id,
            'actual_location_id'  => $detail->actual_location_id,
            'lot_id'              => $detail->lot_id,
            'serial_id'           => $detail->serial_id,
            'uom_id'              => $detail->uom_id,
            'system_qty'          => $detail->system_qty,
            // Với kiểm kê "Theo vị trí" (check_type=Location), actual_qty không
            // được nhập (NULL) vì chỉ kiểm tra vị trí, không đếm số lượng.
            // Trường hợp này coi actual_qty = system_qty (không lệch số lượng).
            'actual_qty'          => $detail->actual_qty ?? $detail->system_qty,
            'note'                => null,
            'created_at'          => $now,
            'updated_at'          => $now,
        ])->all();

        if (! empty($inserts)) {
            StockAdjustmentDetail::insert($inserts);
        }
    }

    public function generateCode(): string
    {
        $prefix = 'DC-' . now()->format('Ym') . '-';
        $last = StockAdjustment::where('code', 'like', $prefix . '%')
            ->orderByDesc('code')
            ->value('code');

        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function deleteDetails(StockAdjustment $adjustment): void
    {
        StockAdjustmentDetail::where('stock_adjustment_id', $adjustment->id)->delete();
    }

    public function lockAdjustment(int $id): ?StockAdjustment
    {
        return StockAdjustment::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function lockInventoryCheck(int $id): ?InventoryCheck
    {
        return InventoryCheck::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function lockDifferenceDetails(InventoryCheck $inventoryCheck, array $detailIds): Collection
    {
        return InventoryCheckDetail::query()
            ->where('inventory_check_id', $inventoryCheck->id)
            ->whereIn('id', $detailIds)
            ->where(function ($q) {
                $q->whereRaw('diff_qty != 0')
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('actual_location_id')
                            ->whereColumn('actual_location_id', '!=', 'system_location_id');
                    });
            })
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    public function claimCheckDetails(array $checkDetailIds, int $adjustmentId): int
    {
        if (empty($checkDetailIds)) {
            return 0;
        }

        return InventoryCheckDetail::query()
            ->whereIn('id', $checkDetailIds)
            ->whereNull('locked_by_adjustment_id')
            ->update(['locked_by_adjustment_id' => $adjustmentId]);
    }

    public function releaseCheckDetails(int $adjustmentId): void
    {
        InventoryCheckDetail::query()
            ->where('locked_by_adjustment_id', $adjustmentId)
            ->update(['locked_by_adjustment_id' => null]);
    }

    public function findLocation(int $id): ?Location
    {
        return Location::query()->find($id);
    }
}
