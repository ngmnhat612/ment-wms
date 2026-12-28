<?php

namespace App\Services\Inventory;

use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Enums\LotSerialStatus;
use App\Models\Inventory\Stock;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Repositories\Contracts\Inventory\StockLedgerRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\Master\Product;
use App\Models\Master\Location;

/**
 * Service DUY NHẤT được phép ghi/đọc trực tiếp lên bảng `stocks`.
 * Mọi thao tác tăng/giảm/giữ chỗ tồn kho từ các module khác (StockReceiptService,
 * StockIssueService, StockAdjustmentService...) đều phải đi qua đây (Rule #4).
 *
 * Quy tắc dữ liệu (theo schema `stocks`):
 * - lot_id: luôn có giá trị (NOT NULL) — không tồn tại hàng "không theo dõi lô".
 * - serial_id: có thể NULL.
 *      + Hàng theo lô:            lot_id có, serial_id NULL
 *      + Hàng theo lô + sê-ri:    lot_id có, serial_id có
 * - available_qty là cột computed (quantity - reserved_qty), không được ghi trực tiếp.
 */
class StockService
{
    public const TYPE_RECEIPT    = 'receipt';
    public const TYPE_ISSUE      = 'issue';
    public const TYPE_ADJUSTMENT = 'adjustment';
    public const TYPE_TRANSFER   = 'transfer';

    /**
     * Map TYPE_* (dùng nội bộ StockService/các Service khác truyền vào params)
     * sang LedgerTransactionType — dùng khi ghi nhật ký giao dịch.
     */
    private const LEDGER_TYPE_MAP = [
        self::TYPE_RECEIPT    => LedgerTransactionType::Receipt,
        self::TYPE_ISSUE      => LedgerTransactionType::Issue,
        self::TYPE_ADJUSTMENT => LedgerTransactionType::Adjust,
        self::TYPE_TRANSFER   => LedgerTransactionType::Transfer,
    ];

    public function __construct(
        private readonly StockLedgerRepositoryInterface $ledgerRepository,
        private readonly ?StockFreezeGuard $freezeGuard = null,
    ) {}

    /**
     * A9 — Kiểm tra đóng băng kiểm kê. Public để StockReceiptService/
     * StockIssueService kiểm tra TRƯỚC khi hoàn thành phiếu (nhờ vậy không
     * cập nhật tồn một phần và báo được mã phiếu liên quan).
     *
     * @param  array<int, int|null>  $locationIds
     * @throws StockFrozenException
     */
    public function assertNotFrozen(int $warehouseId, array $locationIds): void
    {
        ($this->freezeGuard ?? app(StockFreezeGuard::class))->assertNotFrozen($warehouseId, $locationIds);
    }

    /**
     * Gợi ý các dòng tồn kho khả dụng để xuất cho 1 sản phẩm, theo FEFO
     * (ưu tiên hạn dùng gần nhất) — fallback FIFO khi không có expiry_date.
     * Dùng ở bước Approve của phiếu xuất, TRƯỚC khi trừ tồn thật.
     *
     * @return array<int, array{location_id:int, qty_suggest:float, lot_id:int, serial_id:?int}>
     */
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

        $remaining     = $quantity;
        $suggestions   = [];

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
                'location_id'  => $stock->current_location_id,
                'qty_suggest'  => $take,
                'lot_id'       => $stock->lot_id,
                'serial_id'    => $stock->serial_id,
            ];

            $remaining -= $take;
        }

        return $suggestions;
    }

    /**
     * Giữ chỗ (reserved_qty += quantity) trên dòng stock khớp
     * product_id + current_location_id + lot_id + serial_id.
     *
     * @throws \DomainException nếu không đủ tồn khả dụng để giữ chỗ.
     */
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

    /**
     * Bỏ giữ chỗ (reserved_qty -= quantity) — dùng khi Complete (trước khi decrease)
     * hoặc khi Cancel một phiếu đã Approved.
     */
    public function release(array $params): void
    {
        DB::transaction(function () use ($params) {
            $stock = $this->lockStockRow($params);

            $newReserved = max(0, (float) $stock->reserved_qty - (float) $params['quantity']);
            $stock->update(['reserved_qty' => $newReserved]);
        }, 3);
    }

    /**
     * Trừ tồn thật (quantity -= quantity) — bước DUY NHẤT trừ tồn kho khi
     * phiếu xuất chuyển Approved → Completed, hoặc khi phiếu điều chỉnh
     * ghi nhận chênh lệch âm.
     *
     * Nếu $params có đủ 'transaction_type'/'reference_id'/'reference_type'/
     * 'reference_code', một dòng App\Models\Inventory\StockLedger sẽ được
     * ghi lại NGAY SAU khi trừ tồn thành công (append-only, cùng transaction
     * DB với thao tác trừ, đảm bảo nhất quán) — xem recordLedger().
     *
     * @throws \DomainException nếu không đủ tồn thật.
     */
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

            // Không để tồn thấp hơn lượng phiếu xuất nháp đang giữ (A13-L2).
            $reserved = (float) $stock->reserved_qty;
            if ($newQuantity < $reserved - 0.0001) {
                throw new \DomainException(
                    "Vật tư {$this->productLabel($params['product_id'])} đang được giữ chỗ {$reserved}, "
                    . "không thể giảm tồn còn {$newQuantity}. Hãy sửa hoặc hủy phiếu xuất nháp liên quan trước."
                );
            }

            $stock->update([
                'quantity'   => $newQuantity,
                'status'     => $newQuantity <= 0.0001
                    ? LotSerialStatus::Consumed->value
                    : LotSerialStatus::InStock->value,
                'updated_at' => now(),
            ]);

            // Sê-ri hết hàng ngay khi bị xuất hết (mỗi serial_id ứng với 1 dòng stock, qty=1)
            if (! empty($params['serial_id']) && $newQuantity <= 0.0001) {
                Serial::whereKey($params['serial_id'])
                    ->update(['status' => LotSerialStatus::Consumed->value]);
            }

            $this->syncLotStatus($params['lot_id']);

            $this->recordLedger($params, $stock, LedgerDirection::Out, $newQuantity);
        }, 3);
    }

    /**
     * Đồng bộ status của Lot dựa trên tổng tồn thật (quantity) của TẤT CẢ dòng
     * stock thuộc lot_id đó, trên toàn hệ thống (mọi kho/vị trí).
     * Tổng = 0 → Lot chuyển Consumed (Hết hàng).
     */
    private function syncLotStatus(int $lotId): void
    {
        $totalQty = (float) Stock::query()
            ->where('lot_id', $lotId)
            ->sum('quantity');

        if ($totalQty <= 0.0001) {
            Lot::whereKey($lotId)->update(['status' => LotSerialStatus::Consumed->value]);
        }
    }

    /**
     * Cộng tồn thật (quantity += quantity) — bước DUY NHẤT cộng tồn kho khi
     * phiếu nhập chuyển Draft → Completed, hoặc khi phiếu điều chỉnh ghi
     * nhận chênh lệch dương. Tự tạo dòng `stocks` mới nếu chưa tồn tại tổ
     * hợp product_id+lot_id+serial_id+current_location_id.
     *
     * Nếu $params có đủ 'transaction_type'/'reference_id'/'reference_type'/
     * 'reference_code', một dòng App\Models\Inventory\StockLedger sẽ được
     * ghi lại NGAY SAU khi cộng tồn thành công — xem recordLedger().
     */
    public function increase(array $params): void
    {
        DB::transaction(function () use ($params) {
            // Vị trí nhập phải thuộc đúng kho của giao dịch.
            $target = Location::query()->find($params['location_id']);
            if ($target && (int) $target->warehouse_id !== (int) $params['warehouse_id']) {
                throw new \DomainException('Vị trí nhập không thuộc kho của giao dịch.');
            }

            // Thứ tự khóa thống nhất: kho (assertNotFrozen khóa warehouses) → tồn (theo id tăng dần).
            $this->assertNotFrozen((int) $params['warehouse_id'], [$params['location_id']]);

            // Mỗi Lô chỉ nằm ở đúng 1 Vị trí (theo lot_id, không phân biệt
            // serial_id — sản phẩm theo Lô+Sê-ri có nhiều dòng serial nhưng
            // cùng chung 1 vị trí của Lô). Tìm dòng Stock hiện tại của Lô
            // (nếu có) để biết Lô đang ở đâu, BẤT KỂ vị trí đó có khớp với
            // $params['location_id'] hay không.
            $existingLotStock = Stock::query()
                ->where('warehouse_id', $params['warehouse_id'])
                ->where('product_id', $params['product_id'])
                ->where('lot_id', $params['lot_id'])
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            // A9: kiểm tra thêm vị trí hiện tại của Lô (nếu khác vị trí nhập,
            // kho đã được khóa ở trên nên không đảo thứ tự khóa).
            if ($existingLotStock && (int) $existingLotStock->current_location_id !== (int) $params['location_id']) {
                $this->assertNotFrozen(
                    (int) $params['warehouse_id'],
                    [$params['location_id'], $existingLotStock->current_location_id]
                );
            }

            // Chỉ thực sự "relocate" khi Lô ĐÃ có tồn kho từ trước VÀ vị trí
            // đó KHÁC vị trí nhập lần này. Cờ này dùng để quyết định
            // previous_location_id khi tạo dòng Stock mới bên dưới — tránh
            // gán previous_location_id sai cho các serial MỚI được tạo liên
            // tiếp trong CÙNG 1 lần approve (cùng lot, cùng location đích):
            // serial đầu tạo dòng trước → serial sau nhìn thấy dòng đó như
            // "đã tồn tại", dù vị trí chưa từng thay đổi thật sự.
            $didRelocate = false;

            if ($existingLotStock && (int) $existingLotStock->current_location_id !== (int) $params['location_id']) {
                // Lô đã có tồn kho nhưng đang ở vị trí KHÁC vị trí nhập lần này
                // -> chuyển toàn bộ dòng stock của Lô đó sang vị trí mới trước,
                // giống hệt thao tác "Chỉnh sửa vị trí" (relocate) ở màn Tồn kho:
                // previous_location_id = vị trí cũ, current_location_id = vị trí mới.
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
                        'current_location_id'  => $params['location_id'],
                        'updated_at'            => now(),
                    ]);

                $this->recordTransfer($moving, (int) $params['location_id'], [
                    ...$params,
                    'note' => 'Dời lô sang vị trí nhập mới',
                ]);

                $didRelocate = true;
            }

            // Sau khi (nếu cần) đã chuyển vị trí, khóa lại đúng dòng khớp
            // product+location(mới)+lot+serial để cộng dồn số lượng.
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
                    'quantity'   => $newQuantity,
                    'status'     => LotSerialStatus::InStock->value,
                    'updated_at' => now(),
                ]);

                $this->recordLedger($params, $stock, LedgerDirection::In, $newQuantity);

                return;
            }

            $stock = Stock::create([
                'warehouse_id'          => $params['warehouse_id'],
                'product_id'            => $params['product_id'],
                // Chỉ ghi previous_location_id khi THỰC SỰ vừa relocate ở trên.
                // Nếu không relocate (Lô mới hoàn toàn, hoặc vị trí không đổi),
                // dòng mới không có "vị trí trước" — để null, đồng nhất với
                // các dòng serial khác được tạo trong cùng lần nhập này.
                'previous_location_id'  => $didRelocate ? $existingLotStock->current_location_id : null,
                'current_location_id'   => $params['location_id'],
                'lot_id'                => $params['lot_id'],
                'serial_id'             => $params['serial_id'] ?? null,
                'quantity'              => $params['quantity'],
                'reserved_qty'          => 0,
                'updated_at'            => now(),
                'status'                => LotSerialStatus::InStock->value,
            ]);

            $this->recordLedger($params, $stock, LedgerDirection::In, (float) $stock->quantity);
        }, 3);
    }

    /**
     * Ghi 1 dòng nhật ký cho increase()/decrease(), trong CÙNG transaction.
     * Bắt buộc có loại giao dịch và chứng từ gốc: thiếu thì ném lỗi để tồn kho
     * rollback, không để tồn đổi mà không có lịch sử.
     */
    private function recordLedger(array $params, Stock $stock, LedgerDirection $direction, float $balanceAfter): void
    {
        $type = self::LEDGER_TYPE_MAP[$params['transaction_type'] ?? null] ?? null;

        if (! $type || empty($params['reference_id']) || empty($params['reference_type']) || empty($params['reference_code'])) {
            throw new \DomainException('Thiếu thông tin chứng từ nên không thể cập nhật tồn kho.');
        }

        $this->ledgerRepository->record([
            'warehouse_id'      => $params['warehouse_id'],
            'product_id'        => $params['product_id'],
            'stock_id'          => $stock->id,
            'lot_id'            => $params['lot_id'] ?? null,
            'serial_id'         => $params['serial_id'] ?? null,
            'location_id'       => $params['location_id'],
            'transaction_type'  => $type->value,
            'reference_id'      => $params['reference_id'],
            'reference_type'    => $params['reference_type'],
            'reference_code'    => $params['reference_code'],
            'direction'         => $direction->value,
            'quantity'          => $params['quantity'],
            'balance_after'     => $balanceAfter,
            'transaction_date'  => now(),
            'created_by'        => $params['created_by'] ?? Auth::id(),
            'note'              => $params['note'] ?? null,
        ]);
    }

    /**
     * Ghi chuyển vị trí: mỗi dòng tồn còn hàng tạo 1 bút toán Ra (vị trí cũ) và
     * 1 bút toán Vào (vị trí mới), cùng transfer_group. Tổng tồn kho không đổi.
     *
     * @param  Collection<int, Stock>  $stocks  dòng tồn TRƯỚC khi đổi vị trí
     * @param  array  $ref  reference_id/type/code của phiếu gây ra; bỏ trống khi chuyển nhanh
     */
    private function recordTransfer(Collection $stocks, int $toLocationId, array $ref): void
    {
        $group = (string) Str::uuid();
        $now   = now();
        $code  = $ref['reference_code'] ?? 'CN-' . $now->format('ymdHis') . '-' . strtoupper(substr($group, 0, 4));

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
                    'warehouse_id'     => $stock->warehouse_id,
                    'product_id'       => $stock->product_id,
                    'stock_id'         => $stock->id,
                    'lot_id'           => $stock->lot_id,
                    'serial_id'        => $stock->serial_id,
                    'location_id'      => $locationId,
                    'transaction_type' => LedgerTransactionType::Transfer->value,
                    'reference_id'     => $ref['reference_id'] ?? null,
                    'reference_type'   => $ref['reference_type'] ?? 'stock_relocate',
                    'reference_code'   => $code,
                    'direction'        => $direction->value,
                    'quantity'         => $quantity,
                    'balance_after'    => $after,
                    'transaction_date' => $now,
                    'created_by'       => $ref['created_by'] ?? Auth::id(),
                    'note'             => $ref['note'] ?? null,
                    'transfer_group'   => $group,
                ]);
            }
        }
    }

    /**
     * Chuyển vị trí kho cho TẤT CẢ dòng stock khớp product_id + lot_id + vị trí cũ,
     * KHÔNG qua phiếu chuyển kho (dùng cho "Chỉnh sửa vị trí nhanh" ở màn Tồn kho).
     * Set previous_location_id = vị trí cũ, current_location_id = vị trí mới.
     * Không thay đổi quantity/reserved_qty — chỉ đổi vị trí vật lý.
     *
     * Lưu ý: 1 dòng hiển thị trên bảng Tồn kho (group by product+lot+location)
     * có thể ứng với NHIỀU dòng `stocks` thật nếu sản phẩm theo dõi sê-ri
     * (mỗi serial_id là 1 dòng riêng). Vì vậy phải chuyển toàn bộ, không chỉ 1 dòng.
     *
     * @return int Số dòng đã được chuyển vị trí.
     * @throws \DomainException nếu không có dòng stock nào khớp.
     */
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

            // Chỉ chuyển trong cùng kho, đích phải là vị trí nội bộ.
            // relocate() không đổi stocks.warehouse_id.
            $to = Location::query()->find($params['to_location_id']);
            if (! $to || ! $to->isInternal() || (int) $to->warehouse_id !== (int) $stocks->first()->warehouse_id) {
                throw new \DomainException('Không thể chuyển tồn sang vị trí của kho khác.');
            }

            // Phiếu xuất nháp trỏ tới vị trí cũ: chuyển đi sẽ không hoàn thành/hủy được (A13-L4).
            if ($stocks->sum(fn ($s) => (float) $s->reserved_qty) > 0.0001) {
                throw new \DomainException(
                    "Vật tư {$this->productLabel($params['product_id'])} đang được giữ chỗ tại vị trí này. "
                    . 'Hãy hoàn thành hoặc hủy phiếu xuất nháp liên quan trước khi chuyển.'
                );
            }

            // Ghi trước khi đổi vị trí để còn vị trí nguồn.
            $this->recordTransfer($stocks, (int) $params['to_location_id'], $params);

            foreach ($stocks as $stock) {
                $stock->update([
                    'previous_location_id' => $params['from_location_id'],
                    'current_location_id'  => $params['to_location_id'],
                    'updated_at'            => now(),
                ]);
            }

            return $stocks->count();
        }, 3);
    }

    /**
     * Khóa trước toàn bộ dòng tồn kho có thể bị tác động trong 1 giao dịch nhiều dòng
     * theo thứ tự id tăng dần (chống deadlock AB-BA khi hai phiếu xuất/điều chỉnh
     * cùng đụng nhiều vật tư theo thứ tự dòng ngược nhau).
     *
     * @param  array<int, array{product_id:int, lot_id?:?int, location_id?:?int, serial_id?:?int}>  $items
     */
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

    /**
     * Khóa (lockForUpdate) đúng 1 dòng stock khớp tổ hợp product+location+lot+serial.
     * Dùng chung cho reserve()/release()/decrease() — các thao tác luôn tác động
     * lên 1 dòng đã tồn tại sẵn (không tự tạo mới, khác với increase()).
     *
     * @throws \DomainException nếu không tìm thấy dòng stock tương ứng.
     */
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

    /**
     * Tổng khả dụng (quantity - reserved_qty) của 1 sản phẩm trong 1 kho.
     */
    public function availableQty(int $productId, int $warehouseId): float
    {
        return (float) Stock::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->selectRaw('COALESCE(SUM(quantity - reserved_qty), 0) as total')
            ->value('total');
    }

    /**
     * Nhãn hiển thị "Mã vật tư - Tên vật tư" cho thông báo lỗi, thay vì
     * lộ product_id kỹ thuật ra ngoài UI. Fallback về ID nếu không tìm
     * thấy sản phẩm (trường hợp hiếm, tránh crash khi báo lỗi).
     */
    private function productLabel(int $productId): string
    {
        $product = Product::find($productId);

        return $product
            ? "{$product->code} - {$product->name}"
            : "ID {$productId}";
    }
}
