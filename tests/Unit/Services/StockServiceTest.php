<?php

namespace Tests\Unit\Services;

use App\Enums\LotSerialStatus;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Services\Inventory\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A7 — StockService: increase / decrease / reserve / release / availableQty
 * và gợi ý xuất kho FEFO → FIFO (suggestStockForIssue).
 *
 * Dùng service và DB thật (SQLite in-memory), không mock.
 */
class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;
    private Location $locA;
    private Location $locB;
    private Product $product;
    private StockService $stock;
    private int $lotSeq = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Account::factory()->create());

        $this->warehouse = Warehouse::factory()->create();
        $this->locA      = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->locB      = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->product   = Product::factory()->create();
        $this->stock     = app(StockService::class);
    }

    // ───────────── increase ─────────────

    public function test_increase_creates_new_stock_row(): void
    {
        $lot = $this->makeLot();

        $this->stock->increase($this->params($this->locA, $lot, 10));

        $row = $this->stockRow($this->locA, $lot);
        $this->assertEqualsWithDelta(10, (float) $row->quantity, 0.0001);
        $this->assertEqualsWithDelta(0, (float) $row->reserved_qty, 0.0001);
        $this->assertSame(LotSerialStatus::InStock, $row->status);
    }

    public function test_increase_adds_to_existing_row_without_duplicating(): void
    {
        $lot = $this->makeLot();

        $this->stock->increase($this->params($this->locA, $lot, 10));
        $this->stock->increase($this->params($this->locA, $lot, 5));

        $this->assertSame(1, Stock::query()->where('lot_id', $lot->id)->count());
        $this->assertEqualsWithDelta(15, (float) $this->stockRow($this->locA, $lot)->quantity, 0.0001);
    }

    public function test_increase_rejects_location_of_another_warehouse(): void
    {
        $lot   = $this->makeLot();
        $other = Warehouse::factory()->create();
        $far   = Location::factory()->create(['warehouse_id' => $other->id]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Vị trí nhập không thuộc kho của giao dịch.');

        $this->stock->increase($this->params($far, $lot, 5));
    }

    public function test_increase_with_reference_writes_ledger_entry(): void
    {
        $lot = $this->makeLot();

        $this->stock->increase(array_merge($this->params($this->locA, $lot, 10), $this->reference('PN-T1')));

        $entry = DB::table('stock_ledger')->where('reference_code', 'PN-T1')->first();
        $this->assertNotNull($entry);
        $this->assertSame(1, (int) $entry->direction);        // 1 = Vào
        $this->assertSame(1, (int) $entry->transaction_type); // 1 = Nhập
        $this->assertEqualsWithDelta(10, (float) $entry->quantity, 0.0001);
        $this->assertEqualsWithDelta(10, (float) $entry->balance_after, 0.0001);
    }

    public function test_increase_without_reference_is_rejected_and_rolled_back(): void
    {
        $lot = $this->makeLot();

        try {
            $this->stock->increase(array_merge($this->params($this->locA, $lot, 10), ['reference_code' => null]));
            $this->fail('Phải ném DomainException');
        } catch (\DomainException) {
        }

        $this->assertSame(0, Stock::query()->count());
        $this->assertSame(0, DB::table('stock_ledger')->count());
    }

    // ───────────── decrease ─────────────

    public function test_decrease_reduces_quantity_and_stays_in_stock(): void
    {
        $lot = $this->seedStock($this->locA, 10);

        $this->stock->decrease($this->params($this->locA, $lot, 4));

        $row = $this->stockRow($this->locA, $lot);
        $this->assertEqualsWithDelta(6, (float) $row->quantity, 0.0001);
        $this->assertSame(LotSerialStatus::InStock, $row->status);
    }

    public function test_decrease_to_zero_marks_stock_and_lot_consumed(): void
    {
        $lot = $this->seedStock($this->locA, 10);

        $this->stock->decrease($this->params($this->locA, $lot, 10));

        $this->assertSame(LotSerialStatus::Consumed, $this->stockRow($this->locA, $lot)->status);
        $this->assertSame(LotSerialStatus::Consumed, $lot->fresh()->status);
    }

    public function test_decrease_more_than_stock_throws_and_keeps_quantity(): void
    {
        $lot = $this->seedStock($this->locA, 10);

        try {
            $this->stock->decrease($this->params($this->locA, $lot, 11));
            $this->fail('Phải ném DomainException khi trừ quá tồn.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Không đủ tồn kho thật', $e->getMessage());
        }

        $this->assertEqualsWithDelta(10, (float) $this->stockRow($this->locA, $lot)->quantity, 0.0001);
    }

    public function test_decrease_unknown_row_throws(): void
    {
        $lot = $this->seedStock($this->locA, 10);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Không tìm thấy dòng tồn kho');

        $this->stock->decrease($this->params($this->locB, $lot, 1));
    }

    public function test_decrease_with_reference_writes_out_ledger_entry(): void
    {
        $lot = $this->seedStock($this->locA, 10);

        $this->stock->decrease(array_merge($this->params($this->locA, $lot, 4), $this->reference('PX-T1', 2, 'stock_issue')));

        $entry = DB::table('stock_ledger')->where('reference_code', 'PX-T1')->first();
        $this->assertNotNull($entry);
        $this->assertSame(2, (int) $entry->direction);        // 2 = Ra
        $this->assertSame(2, (int) $entry->transaction_type); // 2 = Xuất
        $this->assertEqualsWithDelta(4, (float) $entry->quantity, 0.0001);
        $this->assertEqualsWithDelta(6, (float) $entry->balance_after, 0.0001);
    }

    // ───────────── reserve / release / availableQty ─────────────

    public function test_reserve_increases_reserved_and_reduces_available(): void
    {
        $lot = $this->seedStock($this->locA, 10);

        $this->stock->reserve($this->params($this->locA, $lot, 4));

        $row = $this->stockRow($this->locA, $lot);
        $this->assertEqualsWithDelta(10, (float) $row->quantity, 0.0001, 'Giữ chỗ không đổi tồn thật.');
        $this->assertEqualsWithDelta(4, (float) $row->reserved_qty, 0.0001);
        $this->assertEqualsWithDelta(6, $this->stock->availableQty($this->product->id, $this->warehouse->id), 0.0001);
    }

    public function test_reserve_more_than_available_throws(): void
    {
        $lot = $this->seedStock($this->locA, 10);

        try {
            $this->stock->reserve($this->params($this->locA, $lot, 11));
            $this->fail('Phải ném DomainException khi giữ chỗ quá tồn.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Không đủ tồn khả dụng', $e->getMessage());
        }

        $this->assertEqualsWithDelta(0, (float) $this->stockRow($this->locA, $lot)->reserved_qty, 0.0001);
    }

    public function test_reserve_counts_previous_reservations(): void
    {
        $lot = $this->seedStock($this->locA, 10);
        $this->stock->reserve($this->params($this->locA, $lot, 8));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Không đủ tồn khả dụng');

        $this->stock->reserve($this->params($this->locA, $lot, 3)); // chỉ còn 2
    }

    public function test_release_reduces_reserved_quantity(): void
    {
        $lot = $this->seedStock($this->locA, 10);
        $this->stock->reserve($this->params($this->locA, $lot, 6));

        $this->stock->release($this->params($this->locA, $lot, 4));

        $this->assertEqualsWithDelta(2, (float) $this->stockRow($this->locA, $lot)->reserved_qty, 0.0001);
    }

    public function test_release_never_goes_below_zero(): void
    {
        $lot = $this->seedStock($this->locA, 10);
        $this->stock->reserve($this->params($this->locA, $lot, 3));

        $this->stock->release($this->params($this->locA, $lot, 99));

        $this->assertEqualsWithDelta(0, (float) $this->stockRow($this->locA, $lot)->reserved_qty, 0.0001);
    }

    public function test_available_qty_sums_all_rows_of_product_in_warehouse(): void
    {
        $lot1 = $this->seedStock($this->locA, 10);
        $this->seedStock($this->locB, 5);
        $this->stock->reserve($this->params($this->locA, $lot1, 3));

        $this->assertEqualsWithDelta(12, $this->stock->availableQty($this->product->id, $this->warehouse->id), 0.0001);
    }

    public function test_available_qty_ignores_other_warehouse(): void
    {
        $this->seedStock($this->locA, 10);

        $other = Warehouse::factory()->create();

        $this->assertEqualsWithDelta(0, $this->stock->availableQty($this->product->id, $other->id), 0.0001);
    }

    // ───────────── suggestStockForIssue: FEFO → FIFO ─────────────

    public function test_suggest_uses_fefo_earliest_expiry_first_and_no_expiry_last(): void
    {
        $noExpiry = $this->seedStock($this->locA, 5, []);
        $late     = $this->seedStock($this->locA, 5, ['expiry_date' => '2027-12-31']);
        $soon     = $this->seedStock($this->locA, 5, ['expiry_date' => '2027-01-31']);

        $result = $this->stock->suggestStockForIssue($this->product->id, 12);

        $this->assertSame([$soon->id, $late->id, $noExpiry->id], array_column($result, 'lot_id'));
        $this->assertEqualsWithDelta([5, 5, 2], array_map('floatval', array_column($result, 'qty_suggest')), 0.0001);
    }

    public function test_suggest_falls_back_to_fifo_by_received_date(): void
    {
        // Tạo lô nhận muộn trước để chứng minh thứ tự không phụ thuộc thứ tự tạo.
        $newer = $this->seedStock($this->locA, 5, ['received_date' => '2026-12-10']);
        $older = $this->seedStock($this->locA, 5, ['received_date' => '2026-12-01']);

        $result = $this->stock->suggestStockForIssue($this->product->id, 7);

        $this->assertSame([$older->id, $newer->id], array_column($result, 'lot_id'));
        $this->assertEqualsWithDelta([5, 2], array_map('floatval', array_column($result, 'qty_suggest')), 0.0001);
    }

    public function test_suggest_skips_fully_reserved_and_takes_only_available_part(): void
    {
        $full    = $this->seedStock($this->locA, 5, ['expiry_date' => '2027-01-01']);
        $partial = $this->seedStock($this->locA, 5, ['expiry_date' => '2027-02-01']);
        $free    = $this->seedStock($this->locA, 5, ['expiry_date' => '2027-03-01']);

        $this->stock->reserve($this->params($this->locA, $full, 5));
        $this->stock->reserve($this->params($this->locA, $partial, 3));

        $result = $this->stock->suggestStockForIssue($this->product->id, 6);

        $this->assertSame([$partial->id, $free->id], array_column($result, 'lot_id'));
        $this->assertEqualsWithDelta([2, 4], array_map('floatval', array_column($result, 'qty_suggest')), 0.0001);
    }

    public function test_suggest_skips_consumed_stock(): void
    {
        $gone = $this->seedStock($this->locA, 5, ['expiry_date' => '2027-01-01']);
        $kept = $this->seedStock($this->locA, 5, ['expiry_date' => '2027-02-01']);
        $this->stock->decrease($this->params($this->locA, $gone, 5));

        $result = $this->stock->suggestStockForIssue($this->product->id, 3);

        $this->assertSame([$kept->id], array_column($result, 'lot_id'));
    }

    public function test_suggest_can_filter_by_location(): void
    {
        $this->seedStock($this->locA, 5, ['expiry_date' => '2027-01-01']);
        $inB = $this->seedStock($this->locB, 5, ['expiry_date' => '2027-06-01']);

        $result = $this->stock->suggestStockForIssue($this->product->id, 3, $this->locB->id);

        $this->assertSame([$inB->id], array_column($result, 'lot_id'));
        $this->assertSame([$this->locB->id], array_column($result, 'location_id'));
    }

    public function test_suggest_returns_only_what_exists_when_stock_is_insufficient(): void
    {
        $this->seedStock($this->locA, 5);
        $this->seedStock($this->locB, 3);

        $result = $this->stock->suggestStockForIssue($this->product->id, 100);

        $this->assertEqualsWithDelta(8, array_sum(array_map('floatval', array_column($result, 'qty_suggest'))), 0.0001);
    }

    // ───────────── đóng băng ─────────────

    public function test_assert_not_frozen_passes_when_no_stocktake_is_running(): void
    {
        $this->stock->assertNotFrozen($this->warehouse->id, [$this->locA->id]);

        $this->addToAssertionCount(1);
    }

    // ───────────── helpers ─────────────

    private function makeLot(array $attrs = []): Lot
    {
        $this->lotSeq++;

        return Lot::create(array_merge([
            'product_id' => $this->product->id,
            'lot_code'   => 'L' . $this->lotSeq,
            'lot_number' => $this->lotSeq,
        ], $attrs));
    }

    /** Tạo lô mới và nhập sẵn $qty vào $location. */
    private function seedStock(Location $location, float $qty, array $lotAttrs = []): Lot
    {
        $lot = $this->makeLot($lotAttrs);
        $this->stock->increase($this->params($location, $lot, $qty));

        return $lot;
    }

    private function params(Location $location, Lot $lot, float $qty): array
    {
        return [
            'warehouse_id' => $this->warehouse->id,
            'product_id'   => $this->product->id,
            'location_id'  => $location->id,
            'lot_id'       => $lot->id,
            'serial_id'    => null,
            'quantity'     => $qty,
            // Mọi biến động tồn đều phải có chứng từ.
            'transaction_type' => StockService::TYPE_RECEIPT,
            'reference_id'     => 1,
            'reference_type'   => 'stock_receipt',
            'reference_code'   => 'PN-FIXTURE',
        ];
    }

    /** Khóa tham chiếu để StockService ghi stock_ledger. */
    private function reference(string $code, int $id = 1, string $type = 'stock_receipt'): array
    {
        return [
            'transaction_type' => $type === 'stock_issue' ? StockService::TYPE_ISSUE : StockService::TYPE_RECEIPT,
            'reference_id'     => $id,
            'reference_type'   => $type,
            'reference_code'   => $code,
        ];
    }

    private function stockRow(Location $location, Lot $lot): Stock
    {
        return Stock::query()
            ->where('current_location_id', $location->id)
            ->where('lot_id', $lot->id)
            ->firstOrFail();
    }
}
