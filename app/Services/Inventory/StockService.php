<?php

namespace App\Services\Inventory;

use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Enums\LotSerialStatus;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Repositories\Contracts\Inventory\StockLedgerRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StockService
{
    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_ISSUE = 'issue';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_TRANSFER = 'transfer';

    private const LEDGER_TYPE_MAP = [
        self::TYPE_RECEIPT => LedgerTransactionType::Receipt,
        self::TYPE_ISSUE => LedgerTransactionType::Issue,
        self::TYPE_ADJUSTMENT => LedgerTransactionType::Adjust,
        self::TYPE_TRANSFER => LedgerTransactionType::Transfer,
    ];

    public function __construct(
        private readonly StockLedgerRepositoryInterface $ledgerRepository,
        private readonly ?StockFreezeGuard $freezeGuard = null,
    ) {}

    public function assertNotFrozen(int $warehouseId, array $locationIds): void
    {
        ($this->freezeGuard ?? app(StockFreezeGuard::class))->assertNotFrozen($warehouseId, $locationIds);
    }

    public function suggestStockForIssue(int $productId, float $quantity, ?int $locationId = null): array
    {
        $query = Stock::query()
            ->join('lots', 'stocks.lot_id', '=', 'lots.id')
            ->where('stocks.product_id', $productId)
            ->where('stocks.status', LotSerialStatus::InStock->value)
            ->whereRaw('(stocks.quantity - stocks.reserved_qty) > 0')
            ->when($locationId, fn ($q) => $q->where('stocks.current_location_id', $locationId))
            ->orderByRaw('CASE WHEN lots.expiry_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('lots.expiry_date')
            ->orderBy('lots.received_date')
            ->orderBy('stocks.id')
            ->select('stocks.*');

        $remaining = $quantity;
        $suggestions = [];

        foreach ($query->get() as $stock) {
            if ($remaining <= 0.0001) {
                break;
            }

            $available = (float) $stock->quantity - (float) $stock->reserved_qty;
            if ($available <= 0) {
                continue;
            }

            $take = min($available, $remaining);

            $suggestions[] = [
                'location_id' => $stock->current_location_id,
                'qty_suggest' => $take,
                'lot_id' => $stock->lot_id,
                'serial_id' => $stock->serial_id,
            ];

            $remaining -= $take;
        }

        return $suggestions;
    }

    public function reserve(array $params): void
    {
        DB::transaction(function () use ($params) {
            $warehouseId = $this->resolveWarehouseId($params);
            if ($warehouseId !== null) {
                $this->assertNotFrozen($warehouseId, [$params['location_id']]);
            }

            $stock = $this->lockStockRow($params);

            if ($warehouseId === null || $warehouseId !== (int) $stock->warehouse_id) {
                $this->assertNotFrozen((int) $stock->warehouse_id, [$stock->current_location_id]);
            }

            $available = (float) $stock->quantity - (float) $stock->reserved_qty;

            if ($available < (float) $params['quantity']) {
                throw new \DomainException(
                    "Không đủ tồn khả dụng để giữ chỗ cho vật tư {$this->productLabel($params['product_id'])}."
                );
            }

            $stock->increment('reserved_qty', $params['quantity']);
        }, 3);
    }

    public function release(array $params): void
    {
        DB::transaction(function () use ($params) {
            $stock = $this->lockStockRow($params);

            $newReserved = max(0, (float) $stock->reserved_qty - (float) $params['quantity']);
            $stock->update(['reserved_qty' => $newReserved]);
        }, 3);
    }

    public function decrease(array $params): void
    {
        DB::transaction(function () use ($params) {
            $warehouseId = $this->resolveWarehouseId($params);
            if ($warehouseId !== null) {
                $this->assertNotFrozen($warehouseId, [$params['location_id']]);
            }

            $stock = $this->lockStockRow($params);

            if ($warehouseId === null || $warehouseId !== (int) $stock->warehouse_id) {
                $this->assertNotFrozen((int) $stock->warehouse_id, [$stock->current_location_id]);
            }

            if ((float) $stock->quantity < (float) $params['quantity']) {
                throw new \DomainException(
                    "Không đủ tồn kho thật để trừ cho vật tư {$this->productLabel($params['product_id'])}."
                );
            }

            $newQuantity = (float) $stock->quantity - (float) $params['quantity'];

            $reserved = (float) $stock->reserved_qty;
            if ($newQuantity < $reserved - 0.0001) {
                throw new \DomainException(
                    "Vật tư {$this->productLabel($params['product_id'])} đang được giữ chỗ {$reserved}, "
                    ."không thể giảm tồn còn {$newQuantity}. Hãy sửa hoặc hủy phiếu xuất nháp liên quan trước."
                );
            }

            $stock->update([
                'quantity' => $newQuantity,
                'status' => $newQuantity <= 0.0001
                    ? LotSerialStatus::Consumed->value
                    : LotSerialStatus::InStock->value,
                'updated_at' => now(),
            ]);

            if (! empty($params['serial_id']) && $newQuantity <= 0.0001) {
                Serial::whereKey($params['serial_id'])
                    ->update(['status' => LotSerialStatus::Consumed->value]);
            }

            $this->syncLotStatus($params['lot_id']);

            $this->recordLedger($params, $stock, LedgerDirection::Out, $newQuantity);
        }, 3);
    }

    private function syncLotStatus(int $lotId): void
    {
        $totalQty = (float) Stock::query()
            ->where('lot_id', $lotId)
            ->sum('quantity');

        if ($totalQty <= 0.0001) {
            Lot::whereKey($lotId)->update(['status' => LotSerialStatus::Consumed->value]);
        }
    }

    public function increase(array $params): void
    {
        DB::transaction(function () use ($params) {

            $target = Location::query()->find($params['location_id']);
            if ($target && (int) $target->warehouse_id !== (int) $params['warehouse_id']) {
                throw new \DomainException('Vị trí nhập không thuộc kho của giao dịch.');
            }

            $this->assertNotFrozen((int) $params['warehouse_id'], [$params['location_id']]);

            $existingLotStock = Stock::query()
                ->where('warehouse_id', $params['warehouse_id'])
                ->where('product_id', $params['product_id'])
                ->where('lot_id', $params['lot_id'])
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($existingLotStock && (int) $existingLotStock->current_location_id !== (int) $params['location_id']) {
                $this->assertNotFrozen(
                    (int) $params['warehouse_id'],
                    [$params['location_id'], $existingLotStock->current_location_id]
                );
            }

            $didRelocate = false;

            if ($existingLotStock && (int) $existingLotStock->current_location_id !== (int) $params['location_id']) {

                $moving = Stock::query()
                    ->where('warehouse_id', $params['warehouse_id'])
                    ->where('product_id', $params['product_id'])
                    ->where('lot_id', $params['lot_id'])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                Stock::query()
                    ->where('warehouse_id', $params['warehouse_id'])
                    ->where('product_id', $params['product_id'])
                    ->where('lot_id', $params['lot_id'])
                    ->update([
                        'previous_location_id' => $existingLotStock->current_location_id,
                        'current_location_id' => $params['location_id'],
                        'updated_at' => now(),
                    ]);

                $this->recordTransfer($moving, (int) $params['location_id'], [
                    ...$params,
                    'note' => 'Dời lô sang vị trí nhập mới',
                ]);

                $didRelocate = true;
            }

            $stock = Stock::query()
                ->where('warehouse_id', $params['warehouse_id'])
                ->where('product_id', $params['product_id'])
                ->where('current_location_id', $params['location_id'])
                ->where('lot_id', $params['lot_id'])
                ->when(
                    $params['serial_id'] ?? null,
                    fn ($q) => $q->where('serial_id', $params['serial_id']),
                    fn ($q) => $q->whereNull('serial_id'),
                )
                ->lockForUpdate()
                ->first();

            if ($stock) {
                $newQuantity = (float) $stock->quantity + (float) $params['quantity'];

                $stock->update([
                    'quantity' => $newQuantity,
                    'status' => LotSerialStatus::InStock->value,
                    'updated_at' => now(),
                ]);

                $this->recordLedger($params, $stock, LedgerDirection::In, $newQuantity);

                return;
            }

            $stock = Stock::create([
                'warehouse_id' => $params['warehouse_id'],
                'product_id' => $params['product_id'],

                'previous_location_id' => $didRelocate ? $existingLotStock->current_location_id : null,
                'current_location_id' => $params['location_id'],
                'lot_id' => $params['lot_id'],
                'serial_id' => $params['serial_id'] ?? null,
                'quantity' => $params['quantity'],
                'reserved_qty' => 0,
                'updated_at' => now(),
                'status' => LotSerialStatus::InStock->value,
            ]);

            $this->recordLedger($params, $stock, LedgerDirection::In, (float) $stock->quantity);
        }, 3);
    }

    private function recordLedger(array $params, Stock $stock, LedgerDirection $direction, float $balanceAfter): void
    {
        $type = self::LEDGER_TYPE_MAP[$params['transaction_type'] ?? null] ?? null;

        if (! $type || empty($params['reference_id']) || empty($params['reference_type']) || empty($params['reference_code'])) {
            throw new \DomainException('Thiếu thông tin chứng từ nên không thể cập nhật tồn kho.');
        }

        $this->ledgerRepository->record([
            'warehouse_id' => $params['warehouse_id'],
            'product_id' => $params['product_id'],
            'stock_id' => $stock->id,
            'lot_id' => $params['lot_id'] ?? null,
            'serial_id' => $params['serial_id'] ?? null,
            'location_id' => $params['location_id'],
            'transaction_type' => $type->value,
            'reference_id' => $params['reference_id'],
            'reference_type' => $params['reference_type'],
            'reference_code' => $params['reference_code'],
            'direction' => $direction->value,
            'quantity' => $params['quantity'],
            'balance_after' => $balanceAfter,
            'transaction_date' => now(),
            'created_by' => $params['created_by'] ?? Auth::id(),
            'note' => $params['note'] ?? null,
        ]);
    }

    private function recordTransfer(Collection $stocks, int $toLocationId, array $ref): void
    {
        $group = (string) Str::uuid();
        $now = now();
        $code = $ref['reference_code'] ?? 'CN-'.$now->format('ymdHis').'-'.strtoupper(substr($group, 0, 4));

        foreach ($stocks as $stock) {
            $quantity = (float) $stock->quantity;

            if ($quantity <= 0.0001 || (int) $stock->current_location_id === $toLocationId) {
                continue;
            }

            $legs = [
                [$stock->current_location_id, LedgerDirection::Out, 0],
                [$toLocationId, LedgerDirection::In, $quantity],
            ];

            foreach ($legs as [$locationId, $direction, $after]) {
                $this->ledgerRepository->record([
                    'warehouse_id' => $stock->warehouse_id,
                    'product_id' => $stock->product_id,
                    'stock_id' => $stock->id,
                    'lot_id' => $stock->lot_id,
                    'serial_id' => $stock->serial_id,
                    'location_id' => $locationId,
                    'transaction_type' => LedgerTransactionType::Transfer->value,
                    'reference_id' => $ref['reference_id'] ?? null,
                    'reference_type' => $ref['reference_type'] ?? 'stock_relocate',
                    'reference_code' => $code,
                    'direction' => $direction->value,
                    'quantity' => $quantity,
                    'balance_after' => $after,
                    'transaction_date' => $now,
                    'created_by' => $ref['created_by'] ?? Auth::id(),
                    'note' => $ref['note'] ?? null,
                    'transfer_group' => $group,
                ]);
            }
        }
    }

    public function relocate(array $params): int
    {
        return DB::transaction(function () use ($params) {
            $fromLocation = Location::query()->find($params['from_location_id']);
            if ($fromLocation) {
                $this->assertNotFrozen(
                    (int) $fromLocation->warehouse_id,
                    [$params['from_location_id'], $params['to_location_id']]
                );
            }

            $stocks = Stock::query()
                ->where('product_id', $params['product_id'])
                ->where('current_location_id', $params['from_location_id'])
                ->where('lot_id', $params['lot_id'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($stocks->isEmpty()) {
                throw new \DomainException(
                    "Không tìm thấy tồn kho tương ứng cho vật tư {$this->productLabel($params['product_id'])} tại vị trí hiện tại."
                );
            }

            if (! $fromLocation || (int) $fromLocation->warehouse_id !== (int) $stocks->first()->warehouse_id) {
                $this->assertNotFrozen(
                    (int) $stocks->first()->warehouse_id,
                    [$params['from_location_id'], $params['to_location_id']]
                );
            }

            $to = Location::query()->find($params['to_location_id']);
            if (! $to || ! $to->isInternal() || (int) $to->warehouse_id !== (int) $stocks->first()->warehouse_id) {
                throw new \DomainException('Không thể chuyển tồn sang vị trí của kho khác.');
            }

            if ($stocks->sum(fn ($s) => (float) $s->reserved_qty) > 0.0001) {
                throw new \DomainException(
                    "Vật tư {$this->productLabel($params['product_id'])} đang được giữ chỗ tại vị trí này. "
                    .'Hãy hoàn thành hoặc hủy phiếu xuất nháp liên quan trước khi chuyển.'
                );
            }

            $this->recordTransfer($stocks, (int) $params['to_location_id'], $params);

            foreach ($stocks as $stock) {
                $stock->update([
                    'previous_location_id' => $params['from_location_id'],
                    'current_location_id' => $params['to_location_id'],
                    'updated_at' => now(),
                ]);
            }

            return $stocks->count();
        }, 3);
    }

    public function lockStocksInOrder(int $warehouseId, array $items): void
    {
        $productIds = array_values(array_unique(array_filter(array_map(
            fn (array $item) => isset($item['product_id']) ? (int) $item['product_id'] : null,
            $items
        ))));

        if ($productIds === []) {
            return;
        }

        $lotIds = array_values(array_unique(array_filter(array_map(
            fn (array $item) => isset($item['lot_id']) && $item['lot_id'] !== null ? (int) $item['lot_id'] : null,
            $items
        ))));

        $ids = Stock::query()
            ->where('warehouse_id', $warehouseId)
            ->whereIn('product_id', $productIds)
            ->when($lotIds !== [], fn ($q) => $q->whereIn('lot_id', $lotIds))
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($ids !== []) {
            Stock::query()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);
        }
    }

    private function resolveWarehouseId(array $params): ?int
    {
        if (! empty($params['warehouse_id'])) {
            return (int) $params['warehouse_id'];
        }

        if (! empty($params['location_id'])) {
            $wid = Location::query()->whereKey($params['location_id'])->value('warehouse_id');

            return $wid !== null ? (int) $wid : null;
        }

        return null;
    }

    private function lockStockRow(array $params): Stock
    {
        $stock = Stock::query()
            ->where('product_id', $params['product_id'])
            ->where('current_location_id', $params['location_id'])
            ->where('lot_id', $params['lot_id'])
            ->when(
                $params['serial_id'] ?? null,
                fn ($q) => $q->where('serial_id', $params['serial_id']),
                fn ($q) => $q->whereNull('serial_id'),
            )
            ->lockForUpdate()
            ->first();

        if (! $stock) {
            throw new \DomainException(
                "Không tìm thấy dòng tồn kho tương ứng cho vật tư {$this->productLabel($params['product_id'])}."
            );
        }

        return $stock;
    }

    public function availableQty(int $productId, int $warehouseId): float
    {
        return (float) Stock::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->selectRaw('COALESCE(SUM(quantity - reserved_qty), 0) as total')
            ->value('total');
    }

    private function productLabel(int $productId): string
    {
        $product = Product::find($productId);

        return $product
            ? "{$product->code} - {$product->name}"
            : "ID {$productId}";
    }
}
