<?php

namespace Tests\Unit\Services;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\TrackingType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockMovement\StockReceiptDetail;
use App\Models\Stocktake\InventoryCheck;
use App\Services\Inventory\StockService;
use App\Services\StockMovement\StockReceiptService;
use App\Services\Stocktake\InventoryCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A7 — StockReceiptService: create / update / approve / cancel.
 *
 * Dùng service, repository và DB thật (SQLite in-memory), không mock.
 * Phiếu nhập được tạo qua create() với dữ liệu "dòng phẳng" giống form UI.
 */
class StockReceiptServiceTest extends TestCase
{
    use RefreshDatabase;

    private Account $account;
    private Warehouse $warehouse;
    private Location $locA;
    private Location $locB;
    private Product $product;
    private StockReceiptService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = Account::factory()->create();
        $this->actingAs($this->account);

        $this->warehouse = Warehouse::factory()->create();
        $this->locA      = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->locB      = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->product   = Product::factory()->create(); // tracking = Lô
        $this->service   = app(StockReceiptService::class);
    }

    // ───────────── create ─────────────

    public function test_create_makes_draft_receipt_with_generated_code_and_lot(): void
    {
        $receipt = $this->makeReceipt([$this->line($this->locA, 10)]);

        $this->assertSame(DocumentStatus::Draft, $receipt->status);
        $this->assertMatchesRegularExpression('/^NK-\d{6}-0001$/', $receipt->code);
        $this->assertSame($this->account->id, (int) $receipt->created_by);
        $this->assertSame(1, $receipt->lines()->count());
        $this->assertSame(1, $receipt->details()->count());

        $detail = $receipt->details()->first();
        $this->assertEqualsWithDelta(10, (float) $detail->actual_qty, 0.0001);
        $this->assertSame($this->locA->id, (int) $detail->location_id);
        $this->assertSame(1, (int) $detail->lot_number_snapshot);
        $this->assertSame('LO1', Lot::findOrFail($detail->lot_id)->lot_code);

        $this->assertSame(0, Stock::count(), 'Phiếu Nháp chưa được ghi tồn kho.');
    }

    public function test_create_uses_lot_number_given_by_user(): void
    {
        $receipt = $this->makeReceipt([$this->line($this->locA, 10, ['lot_number' => '7'])]);

        $lot = Lot::findOrFail($receipt->details()->first()->lot_id);
        $this->assertSame('LO7', $lot->lot_code);
        $this->assertSame(7, (int) $lot->lot_number);
    }

    public function test_create_skips_lines_without_product_or_expected_qty(): void
    {
        $receipt = $this->makeReceipt([
            $this->line($this->locA, 10),
            $this->line($this->locA, 0),                                  // expected_qty rỗng
            $this->line($this->locA, 5, ['product_id' => null]),          // thiếu vật tư
        ]);

        $this->assertSame(1, $receipt->lines()->count());
    }

    public function test_create_splits_serial_numbers_into_one_detail_each(): void
    {
        $serialProduct = Product::factory()->create(['tracking_type' => TrackingType::LotAndSerial->value]);

        $receipt = $this->makeReceipt([
            $this->line($this->locA, 3, [
                'product_id'     => $serialProduct->id,
                'uom_id'         => $serialProduct->uom_id,
                'serial_numbers' => 'SN1 SN2 SN2 SN3', // SN2 trùng → chỉ tính 1 lần
            ]),
        ]);

        $this->assertSame(3, $receipt->details()->count());
        $this->assertSame(3, Serial::where('product_id', $serialProduct->id)->count());
        $this->assertSame(
            ['SN1', 'SN2', 'SN3'],
            $receipt->details()->pluck('serial_number_snapshot')->sort()->values()->all()
        );
        $this->assertSame(1, $receipt->details()->pluck('lot_id')->unique()->count(), 'Các serial của một dòng dùng chung 1 lô.');
        $this->assertEqualsWithDelta(3, (float) $receipt->details()->sum('actual_qty'), 0.0001);
    }

    public function test_create_rejects_lot_of_another_product_and_rolls_back(): void
    {
        $other    = Product::factory()->create();
        $otherLot = Lot::create(['product_id' => $other->id, 'lot_code' => 'LX', 'lot_number' => 1]);

        try {
            $this->makeReceipt([$this->line($this->locA, 5, ['lot_id' => $otherLot->id])]);
            $this->fail('Phải ném DomainException khi lô thuộc vật tư khác.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Lô đã chọn không thuộc vật tư', $e->getMessage());
        }

        $this->assertSame(0, StockReceipt::count(), 'Transaction phải rollback, không để lại phiếu.');
    }

    // ───────────── update ─────────────

    public function test_update_replaces_lines_of_draft_receipt(): void
    {
        $receipt = $this->makeReceipt([$this->line($this->locA, 10)]);

        $this->service->update(
            $receipt,
            ['receipt_date' => now()->toDateString(), 'note' => 'đã sửa'],
            [$this->line($this->locB, 4)]
        );

        $fresh = $receipt->fresh();
        $this->assertSame('đã sửa', $fresh->note);
        $this->assertSame(1, $fresh->lines()->count());

        $detail = $fresh->details()->first();
        $this->assertEqualsWithDelta(4, (float) $detail->actual_qty, 0.0001);
        $this->assertSame($this->locB->id, (int) $detail->location_id);
    }

    public function test_update_rejects_receipt_that_is_not_draft(): void
    {
        $receipt = $this->makeReceipt([$this->line($this->locA, 10)]);
        $this->service->approve($receipt);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');

        $this->service->update(
            $receipt->fresh(),
            ['receipt_date' => now()->toDateString()],
            [$this->line($this->locA, 1)]
        );
    }

    // ───────────── approve ─────────────

    public function test_approve_increases_stock_completes_receipt_and_writes_ledger(): void
    {
        $receipt = $this->makeReceipt([$this->line($this->locA, 10)]);

        $this->service->approve($receipt);

        $fresh = $receipt->fresh();
        $this->assertSame(DocumentStatus::Completed, $fresh->status);
        $this->assertSame($this->account->id, (int) $fresh->approved_by);

        $stock = Stock::query()->where('current_location_id', $this->locA->id)->firstOrFail();
        $this->assertEqualsWithDelta(10, (float) $stock->quantity, 0.0001);

        $entry = DB::table('stock_ledger')->where('reference_code', $receipt->code)->first();
        $this->assertNotNull($entry);
        $this->assertSame(1, (int) $entry->direction); // 1 = Vào
        $this->assertSame('stock_receipt', $entry->reference_type);
        $this->assertEqualsWithDelta(10, (float) $entry->quantity, 0.0001);
    }

    public function test_approve_receives_into_each_location_of_each_line(): void
    {
        $receipt = $this->makeReceipt([
            $this->line($this->locA, 5),
            $this->line($this->locB, 3),
        ]);

        $this->service->approve($receipt);

        $this->assertSame(2, Stock::count());
        $this->assertEqualsWithDelta(
            8,
            app(StockService::class)->availableQty($this->product->id, $this->warehouse->id),
            0.0001
        );
    }

    public function test_approve_creates_one_stock_row_per_serial(): void
    {
        $serialProduct = Product::factory()->create(['tracking_type' => TrackingType::LotAndSerial->value]);

        $receipt = $this->makeReceipt([
            $this->line($this->locA, 3, [
                'product_id'     => $serialProduct->id,
                'uom_id'         => $serialProduct->uom_id,
                'serial_numbers' => 'SN1 SN2 SN3',
            ]),
        ]);

        $this->service->approve($receipt);

        $rows = Stock::where('product_id', $serialProduct->id)->get();
        $this->assertCount(3, $rows);
        $this->assertSame(3, $rows->whereNotNull('serial_id')->count());
        $this->assertEqualsWithDelta(3, (float) $rows->sum('quantity'), 0.0001);
    }

    public function test_approve_skips_details_with_zero_actual_qty(): void
    {
        $receipt = $this->makeReceipt([$this->line($this->locA, 10, ['actual_qty' => 0])]);

        $this->service->approve($receipt);

        $this->assertSame(DocumentStatus::Completed, $receipt->fresh()->status);
        $this->assertSame(0, Stock::count());
    }

    public function test_approve_twice_throws_and_does_not_double_stock(): void
    {
        $receipt      = $this->makeReceipt([$this->line($this->locA, 10)]);
        $staleReceipt = StockReceipt::findOrFail($receipt->id);

        $this->service->approve($receipt);

        try {
            $this->service->approve($staleReceipt);
            $this->fail('Phải ném DocumentConflictException khi duyệt lại từ bản ghi Nháp cũ.');
        } catch (\App\Exceptions\DocumentConflictException $e) {
            $this->assertStringContainsString('Phiếu đã được người khác thay đổi', $e->getMessage());
        }

        try {
            $this->service->approve($receipt->fresh());
            $this->fail('Phải ném DomainException khi duyệt lại phiếu đã hoàn thành.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Chỉ có thể duyệt phiếu đang ở trạng thái Nháp.', $e->getMessage());
        }

        $this->assertEqualsWithDelta(10, (float) Stock::sum('quantity'), 0.0001);
    }

    public function test_approve_rejects_receipt_without_lines(): void
    {
        $receipt = $this->makeReceipt([]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Phiếu chưa có hàng hóa');

        $this->service->approve($receipt);
    }

    public function test_approve_is_blocked_while_warehouse_is_frozen_by_stocktake(): void
    {
        // Cần có tồn thì phiếu kiểm kê toàn kho mới bắt đầu được.
        $first = $this->makeReceipt([$this->line($this->locA, 10)]);
        $this->service->approve($first);

        $check  = $this->startCheck();
        $second = $this->makeReceipt([$this->line($this->locA, 5)]); // tạo phiếu Nháp khi đang băng vẫn được

        try {
            $this->service->approve($second);
            $this->fail('Phiếu nhập phải bị chặn khi kho đang kiểm kê.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString($second->code, $e->getMessage());
            $this->assertStringContainsString($check->code, $e->getMessage());
        }

        $this->assertSame(DocumentStatus::Draft, $second->fresh()->status, 'Phiếu vẫn ở trạng thái Nháp.');
        $this->assertEqualsWithDelta(10, (float) Stock::sum('quantity'), 0.0001, 'Tồn không đổi.');
    }

    // ───────────── cancel ─────────────

    public function test_cancel_draft_marks_cancelled_and_releases_unused_lot(): void
    {
        $receipt = $this->makeReceipt([$this->line($this->locA, 10)]);

        $this->service->cancel($receipt);

        $this->assertSame(DocumentStatus::Cancelled, $receipt->fresh()->status);
        $this->assertSame(0, Lot::count(), 'Lô chỉ do phiếu Nháp này tạo ra phải được dọn.');
        $this->assertSame(1, (int) StockReceiptDetail::firstOrFail()->lot_number_snapshot, 'Snapshot giữ lịch sử hiển thị.');
        $this->assertSame(0, Stock::count());
    }

    public function test_lot_number_can_be_reused_after_cancelling_receipt(): void
    {
        $first = $this->makeReceipt([$this->line($this->locA, 10)]);
        $this->service->cancel($first);

        $second = $this->makeReceipt([$this->line($this->locA, 5)]);

        $this->assertSame(['LO1'], Lot::pluck('lot_code')->all());
        $this->assertSame(1, (int) $second->details()->first()->lot_number_snapshot);
    }

    public function test_cancel_rejects_completed_receipt(): void
    {
        $receipt = $this->makeReceipt([$this->line($this->locA, 10)]);
        $this->service->approve($receipt);

        try {
            $this->service->cancel($receipt->fresh());
            $this->fail('Phải ném DomainException khi hủy phiếu đã hoàn thành.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Không thể hủy phiếu đã hoàn thành', $e->getMessage());
        }

        $this->assertEqualsWithDelta(10, (float) Stock::sum('quantity'), 0.0001);
    }

    public function test_cancel_rejects_already_cancelled_receipt(): void
    {
        $receipt = $this->makeReceipt([$this->line($this->locA, 10)]);
        $this->service->cancel($receipt);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Phiếu đã được hủy trước đó.');

        $this->service->cancel($receipt->fresh());
    }

    // ───────────── helpers ─────────────

    private function makeReceipt(array $lineRows): StockReceipt
    {
        return $this->service->create([
            'warehouse_id' => $this->warehouse->id,
            'code'         => '', // để service tự sinh mã NK-YYYYMM-xxxx
            'receipt_date' => now()->toDateString(),
            'note'         => null,
        ], $lineRows);
    }

    /** Một dòng phẳng giống dữ liệu form gửi lên (product_id/uom_id/expected_qty + vị trí/số lượng thực). */
    private function line(Location $location, float $qty, array $extra = []): array
    {
        return array_merge([
            'product_id'   => $this->product->id,
            'uom_id'       => $this->product->uom_id,
            'expected_qty' => $qty,
            'location_id'  => $location->id,
            'receiver_id'  => null,
            'actual_qty'   => $qty,
            'lot_number'   => '', // để trống → tự sinh LO1, LO2...
        ], $extra);
    }

    /** Bắt đầu phiếu kiểm kê toàn kho (Đang kiểm → đóng băng). */
    private function startCheck(): InventoryCheck
    {
        $service = app(InventoryCheckService::class);

        $check = $service->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => InventoryCheckScope::EntireWarehouse->value,
            'check_type'   => 1,
            'check_date'   => now()->toDateString(),
        ]);
        $counter = \App\Models\Master\Employee::factory()->create();
        $check->details()->update(['assignment_id' => $counter->id]);

        return $service->start($check);
    }
}
