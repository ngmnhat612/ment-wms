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
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StockService
{
    use TranslatesDatabaseExceptions;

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
        private readonly ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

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
            if ($warehouseId === null) {
                throw new \DomainException('Không xác định được kho của vị trí xuất.');
            }

            // Tier 1.1: warehouses before Tier 3 (lots -> serials -> stocks)
            $this->assertNotFrozen($warehouseId, [$params['location_id']]);
            $this->locks()->lockLots([$params['lot_id'] ?? null]);
            $this->locks()->lockSerials([$params['serial_id'] ?? null]);

            $stock = $this->lockStockRow($params, $warehouseId);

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
            $warehouseId = $this->resolveWarehouseId($params);
            if ($warehouseId !== null) {
                // Tier 1.1: lock warehouse without rejecting frozen state (cancelling draft releases reservation)
                $this->locks()->lockWarehouse($warehouseId);
            }

            $this->locks()->lockLots([$params['lot_id'] ?? null]);
            $this->locks()->lockSerials([$params['serial_id'] ?? null]);

            $stock = $this->lockStockRow($params, $warehouseId);

            $newReserved = max(0, (float) $stock->reserved_qty - (float) $params['quantity']);
            $stock->update(['reserved_qty' => $newReserved]);
        }, 3);
    }

    public function decrease(array $params): void
    {
        DB::transaction(function () use ($params) {
            $warehouseId = $this->resolveWarehouseId($params);
            if ($warehouseId === null) {
                throw new \DomainException('Không xác định được kho của vị trí xuất.');
            }

            // Tier 1.1: warehouses -> Tier 3.1: lots -> Tier 3.2: serials -> Tier 3.3: stocks
            $this->assertNotFrozen($warehouseId, [$params['location_id']]);
            $this->locks()->lockLots([$params['lot_id'] ?? null]);
            $this->locks()->lockSerials([$params['serial_id'] ?? null]);

            $stock = $this->lockStockRow($params, $warehouseId);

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

            if (! empty($params['lot_id'])) {
                $this->syncLotStatus((int) $params['lot_id']);
            }

            $this->recordLedger($params, $stock, LedgerDirection::Out, $newQuantity);
        }, 3);
    }

    private function syncLotStatus(int $lotId): void
    {
        $totalQty = (float) Stock::query()
            ->where('lot_id', $lotId)
            ->sum('quantity');

        Lot::whereKey($lotId)->update([
            'status' => $totalQty <= 0.0001
                ? LotSerialStatus::Consumed->value
                : LotSerialStatus::InStock->value,
        ]);
    }

    public function increase(array $params): void
    {
        DB::transaction(function () use ($params) {
            $warehouseId = (int) $params['warehouse_id'];
            $targetLocationId = (int) $params['location_id'];

            $target = Location::query()->find($targetLocationId);
            if ($target && (int) $target->warehouse_id !== $warehouseId) {
                throw new \DomainException('Vị trí nhập không thuộc kho của giao dịch.');
            }

            // Tier 1.1: warehouses -> Tier 3.1: lots -> Tier 3.2: serials -> Tier 3.3: stocks
            $this->assertNotFrozen($warehouseId, [$targetLocationId]);
            $this->locks()->lockLots([$params['lot_id'] ?? null]);
            $this->locks()->lockSerials([$params['serial_id'] ?? null]);

            $lotStocks = Stock::query()
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $params['product_id'])
                ->where('lot_id', $params['lot_id'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $otherLocationStocks = $lotStocks->filter(
                fn (Stock $s) => (int) $s->current_location_id !== $targetLocationId
            );

            $didRelocate = false;
            $relocatedFromId = null;

            if ($otherLocationStocks->isNotEmpty()) {
                if ($otherLocationStocks->sum(fn (Stock $s) => (float) $s->reserved_qty) > 0.0001) {
                    throw new \DomainException(
                        "Lô hàng của vật tư {$this->productLabel($params['product_id'])} đang được giữ chỗ tại vị trí khác. "
                        .'Hãy duyệt hoặc hủy phiếu xuất nháp liên quan trước, hoặc nhập đúng vào vị trí hiện tại của lô.'
                    );
                }

                $sourceLocationIds = $otherLocationStocks->pluck('current_location_id')->unique()->all();
                $this->assertNotFrozen($warehouseId, array_merge([$targetLocationId], $sourceLocationIds));

                $relocatedFromId = (int) $otherLocationStocks->first()->current_location_id;
                $targetBySerial = $lotStocks
                    ->filter(fn (Stock $s) => (int) $s->current_location_id === $targetLocationId)
                    ->keyBy(fn (Stock $s) => $s->serial_id === null ? 'null' : (string) $s->serial_id);

                $movedForLedger = collect();

                foreach ($otherLocationStocks as $movingRow) {
                    $serialKey = $movingRow->serial_id === null ? 'null' : (string) $movingRow->serial_id;
                    $existingAtTarget = $targetBySerial->get($serialKey);

                    if ($existingAtTarget) {
                        $movedQty = (float) $movingRow->quantity;
                        $mergedQty = (float) $existingAtTarget->quantity + $movedQty;
                        $mergedReserved = (float) $existingAtTarget->reserved_qty + (float) $movingRow->reserved_qty;

                        if ($movedQty > 0.0001) {
                            $this->recordSingleTransfer(
                                $existingAtTarget,
                                (int) $movingRow->current_location_id,
                                $targetLocationId,
                                $movedQty,
                                $mergedQty,
                                [...$params, 'note' => 'Dời lô sang vị trí nhập mới']
                            );
                        }

                        $existingAtTarget->update([
                            'previous_location_id' => $movingRow->current_location_id,
                            'quantity' => $mergedQty,
                            'reserved_qty' => $mergedReserved,
                            'status' => $mergedQty > 0.0001 ? LotSerialStatus::InStock->value : LotSerialStatus::Consumed->value,
                            'updated_at' => now(),
                        ]);

                        $movingRow->delete();
                    } else {
                        $movedForLedger->push($movingRow);
                        $movingRow->update([
                            'previous_location_id' => $movingRow->current_location_id,
                            'current_location_id' => $targetLocationId,
                            'updated_at' => now(),
                        ]);
                        $targetBySerial->put($serialKey, $movingRow);
                    }
                }

                if ($movedForLedger->isNotEmpty()) {
                    // Use original location before update for transfer ledger
                    foreach ($movedForLedger as $row) {
                        $qty = (float) $row->quantity;
                        if ($qty > 0.0001) {
                            $this->recordSingleTransfer(
                                $row,
                                (int) $row->previous_location_id,
                                $targetLocationId,
                                $qty,
                                $qty,
                                [...$params, 'note' => 'Dời lô sang vị trí nhập mới']
                            );
                        }
                    }
                }

                $didRelocate = true;
            }

            $stock = Stock::query()
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $params['product_id'])
                ->where('current_location_id', $targetLocationId)
                ->where('lot_id', $params['lot_id'])
                ->when(
                    $params['serial_id'] ?? null,
                    fn ($q) => $q->where('serial_id', $params['serial_id']),
                    fn ($q) => $q->whereNull('serial_id'),
                )
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($stock) {
                $newQuantity = (float) $stock->quantity + (float) $params['quantity'];

                $stock->update([
                    'quantity' => $newQuantity,
                    'status' => LotSerialStatus::InStock->value,
                    'updated_at' => now(),
                ]);
            } else {
                $stock = Stock::create([
                    'warehouse_id' => $warehouseId,
                    'product_id' => $params['product_id'],
                    'previous_location_id' => $didRelocate ? $relocatedFromId : null,
                    'current_location_id' => $targetLocationId,
                    'lot_id' => $params['lot_id'],
                    'serial_id' => $params['serial_id'] ?? null,
                    'quantity' => $params['quantity'],
                    'reserved_qty' => 0,
                    'updated_at' => now(),
                    'status' => LotSerialStatus::InStock->value,
                ]);
                $newQuantity = (float) $stock->quantity;
            }

            if (! empty($params['serial_id'])) {
                Serial::whereKey($params['serial_id'])
                    ->update(['status' => LotSerialStatus::InStock->value]);
            }

            if (! empty($params['lot_id'])) {
                $this->syncLotStatus((int) $params['lot_id']);
            }

            $this->recordLedger($params, $stock, LedgerDirection::In, $newQuantity);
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

    private function recordSingleTransfer(
        Stock $stock,
        int $fromLocationId,
        int $toLocationId,
        float $quantity,
        float $balanceAfterIn,
        array $ref,
        ?string $group = null,
    ): void {
        if ($quantity <= 0.0001 || $fromLocationId === $toLocationId) {
            return;
        }

        $group ??= (string) Str::uuid();
        $now = now();
        $code = $ref['reference_code'] ?? 'CN-'.$now->format('ymdHis').'-'.strtoupper(substr($group, 0, 4));

        $legs = [
            [$fromLocationId, LedgerDirection::Out, 0.0],
            [$toLocationId, LedgerDirection::In, $balanceAfterIn],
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

    public function relocate(array $params): int
    {
        return DB::transaction(function () use ($params) {
            $fromLocationId = (int) $params['from_location_id'];
            $toLocationId = (int) $params['to_location_id'];

            if ($fromLocationId === $toLocationId) {
                throw new \DomainException('Vị trí mới phải khác vị trí hiện tại.');
            }

            $fromLocation = Location::query()->find($fromLocationId);
            $toLocation = Location::query()->find($toLocationId);

            if (! $fromLocation) {
                throw new \DomainException('Không tìm thấy vị trí nguồn.');
            }

            if (! $toLocation || ! $toLocation->isInternal() || (int) $toLocation->warehouse_id !== (int) $fromLocation->warehouse_id) {
                throw new \DomainException('Không thể chuyển tồn sang vị trí của kho khác.');
            }

            $warehouseId = (int) $fromLocation->warehouse_id;

            // Tier 1.1: warehouses -> Tier 1.2: locations (id ASC) -> Tier 3.1: lots -> Tier 3.3: stocks (id ASC)
            $this->assertNotFrozen($warehouseId, [$fromLocationId, $toLocationId]);
            $this->locks()->lockLocations([$fromLocationId, $toLocationId]);

            // Re-verify toLocation after locking it (protects against concurrent LocationService::update)
            $lockedTo = Location::query()->find($toLocationId);
            if (! $lockedTo || ! $lockedTo->isInternal() || (int) $lockedTo->warehouse_id !== $warehouseId) {
                throw new \DomainException('Không thể chuyển tồn sang vị trí của kho khác.');
            }

            $this->locks()->lockLots([$params['lot_id'] ?? null]);

            // Lock ALL stock rows at BOTH from_location_id and to_location_id in ascending ID order
            $bothStocks = Stock::query()
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $params['product_id'])
                ->where('lot_id', $params['lot_id'])
                ->whereIn('current_location_id', [$fromLocationId, $toLocationId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $fromStocks = $bothStocks->filter(fn (Stock $s) => (int) $s->current_location_id === $fromLocationId)->values();
            $toStocksBySerial = $bothStocks
                ->filter(fn (Stock $s) => (int) $s->current_location_id === $toLocationId)
                ->keyBy(fn (Stock $s) => $s->serial_id === null ? 'null' : (string) $s->serial_id);

            if ($fromStocks->isEmpty()) {
                throw new \DomainException(
                    "Không tìm thấy tồn kho tương ứng cho vật tư {$this->productLabel($params['product_id'])} tại vị trí hiện tại."
                );
            }

            if ($fromStocks->sum(fn ($s) => (float) $s->reserved_qty) > 0.0001) {
                throw new \DomainException(
                    "Vật tư {$this->productLabel($params['product_id'])} đang được giữ chỗ tại vị trí này. "
                    .'Hãy hoàn thành hoặc hủy phiếu xuất nháp liên quan trước khi chuyển.'
                );
            }

            $group = (string) Str::uuid();

            foreach ($fromStocks as $stock) {
                $serialKey = $stock->serial_id === null ? 'null' : (string) $stock->serial_id;
                $existingAtTarget = $toStocksBySerial->get($serialKey);
                $movedQty = (float) $stock->quantity;

                if ($existingAtTarget) {
                    $targetQty = (float) $existingAtTarget->quantity;
                    $targetReserved = (float) $existingAtTarget->reserved_qty;

                    if ($targetQty <= 0.0001 && $targetReserved <= 0.0001) {
                        // Target has only a dead zero-qty Consumed row: remove it so we preserve $stock->id cleanly
                        $existingAtTarget->delete();

                        $this->recordSingleTransfer($stock, $fromLocationId, $toLocationId, $movedQty, $movedQty, $params, $group);

                        $stock->update([
                            'previous_location_id' => $fromLocationId,
                            'current_location_id' => $toLocationId,
                            'updated_at' => now(),
                        ]);
                    } else {
                        // Target already holds active stock for same bucket: merge into target & delete source row
                        $mergedQty = $targetQty + $movedQty;

                        $existingAtTarget->update([
                            'previous_location_id' => $fromLocationId,
                            'quantity' => $mergedQty,
                            'status' => $mergedQty > 0.0001 ? LotSerialStatus::InStock->value : LotSerialStatus::Consumed->value,
                            'updated_at' => now(),
                        ]);

                        $this->recordSingleTransfer($existingAtTarget, $fromLocationId, $toLocationId, $movedQty, $mergedQty, $params, $group);

                        $stock->delete();
                    }
                } else {
                    $this->recordSingleTransfer($stock, $fromLocationId, $toLocationId, $movedQty, $movedQty, $params, $group);

                    $stock->update([
                        'previous_location_id' => $fromLocationId,
                        'current_location_id' => $toLocationId,
                        'updated_at' => now(),
                    ]);
                }
            }

            return $fromStocks->count();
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

        $hasNullLot = false;
        $lotIds = [];
        $serialIds = [];

        foreach ($items as $item) {
            if (isset($item['lot_id']) && $item['lot_id'] !== null) {
                $lotIds[] = (int) $item['lot_id'];
            } else {
                $hasNullLot = true;
            }

            if (isset($item['serial_id']) && $item['serial_id'] !== null) {
                $serialIds[] = (int) $item['serial_id'];
            }
        }

        $lotIds = array_values(array_unique($lotIds));

        // Tier 3.1: lots (id ASC) -> Tier 3.2: serials (id ASC) -> Tier 3.3: stocks (id ASC)
        $this->locks()->lockLots($lotIds);
        $this->locks()->lockSerials($serialIds);

        $query = Stock::query()
            ->where('warehouse_id', $warehouseId)
            ->whereIn('product_id', $productIds);

        if ($lotIds !== []) {
            if ($hasNullLot) {
                $query->where(fn ($q) => $q->whereIn('lot_id', $lotIds)->orWhereNull('lot_id'));
            } else {
                $query->whereIn('lot_id', $lotIds);
            }
        }

        $query->orderBy('id')->lockForUpdate()->get(['id']);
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

    private function lockStockRow(array $params, ?int $warehouseId = null): Stock
    {
        $stock = Stock::query()
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->where('product_id', $params['product_id'])
            ->where('current_location_id', $params['location_id'])
            ->where('lot_id', $params['lot_id'])
            ->when(
                $params['serial_id'] ?? null,
                fn ($q) => $q->where('serial_id', $params['serial_id']),
                fn ($q) => $q->whereNull('serial_id'),
            )
            ->orderBy('id')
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
