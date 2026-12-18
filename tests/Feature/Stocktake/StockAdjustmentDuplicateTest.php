<?php

namespace Tests\Feature\Stocktake;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckType;
use App\Enums\TrackingType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\Master\Product;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Models\Stocktake\StockAdjustment;
use App\Repositories\Contracts\Stocktake\StockAdjustmentRepositoryInterface;
use App\Services\Stocktake\InventoryCheckService;
use App\Services\Stocktake\StockAdjustmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

/**
 * B10 — điều chỉnh vị trí qua StockService::relocate, chống điều chỉnh trùng,
 * tạo lại sau khi hủy.
 */
class StockAdjustmentDuplicateTest extends TestCase
{
    use RefreshDatabase;
    use BuildsStocktakeFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    private function adjustments(): StockAdjustmentService
    {
        return app(StockAdjustmentService::class);
    }

    /** Phiếu kiểm kê Hoàn thành, 1 dòng, đếm thực tế $qty / vị trí $locationId. */
    private function completedCheck(InventoryCheckType $type, ?float $qty, ?int $locationId): InventoryCheck
    {
        $checks = app(InventoryCheckService::class);
        $check  = $this->makeStartedCheck($type);

        $row = ['id' => $check->details()->firstOrFail()->id];
        if ($qty !== null) {
            $row['actual_qty'] = $qty;
        }
        if ($locationId !== null) {
            $row['actual_location_id'] = $locationId;
        }

        $checks->updateDetails($check, [$row]);

        return $checks->complete($check);
    }

    private function createAdjustment(InventoryCheck $check, array $locationOverrides = []): StockAdjustment
    {
        return $this->adjustments()->create(
            $check,
            ['adjustment_date' => now()->toDateString()],
            $check->details()->pluck('id')->all(),
            [],
            [],
            [],
            $locationOverrides,
        );
    }

    public function test_relocation_moves_stock_to_actual_location_without_changing_quantity(): void
    {
        $check      = $this->completedCheck(InventoryCheckType::Location, null, $this->locB->id);
        $adjustment = $this->createAdjustment($check);

        $this->adjustments()->complete($adjustment);

        $stock = Stock::query()->where('product_id', $this->product->id)->firstOrFail();
        $this->assertSame($this->locB->id, (int) $stock->current_location_id);
        $this->assertSame($this->locA->id, (int) $stock->previous_location_id);
        $this->assertEquals(10, (float) $stock->quantity);
        $this->assertSame(DocumentStatus::Completed, $adjustment->fresh()->status);
    }

    public function test_location_override_does_not_turn_uncounted_quantity_into_zero(): void
    {
        $check  = $this->completedCheck(InventoryCheckType::Location, null, $this->locB->id);
        $detail = $check->details()->firstOrFail();

        $adjustment = $this->createAdjustment($check, [$detail->id => $this->locC->id]);

        $detail->refresh();
        $this->assertNull($detail->actual_qty, 'Phiếu Theo vị trí không đếm số lượng, actual_qty phải giữ NULL.');
        $this->assertSame($this->locC->id, (int) $detail->actual_location_id);

        $this->adjustments()->complete($adjustment);

        $stock = Stock::query()->where('product_id', $this->product->id)->firstOrFail();
        $this->assertSame($this->locC->id, (int) $stock->current_location_id);
        $this->assertEquals(10, (float) $stock->quantity);
    }

    public function test_location_override_to_another_warehouse_is_rejected_and_leaves_line_free(): void
    {
        $check  = $this->completedCheck(InventoryCheckType::Location, null, $this->locB->id);
        $detail = $check->details()->firstOrFail();

        try {
            $this->createAdjustment($check, [$detail->id => $this->locOtherWarehouse->id]);
            $this->fail('Phải từ chối vị trí của kho khác.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('thuộc kho của phiếu kiểm kê', $e->getMessage());
        }

        $detail->refresh();
        $this->assertNull($detail->locked_by_adjustment_id);
        $this->assertSame($this->locB->id, (int) $detail->actual_location_id, 'Rollback: vị trí thực tế cũ giữ nguyên.');
        $this->assertSame(0, StockAdjustment::query()->count());
    }

    public function test_second_adjustment_for_same_line_is_rejected_with_clear_message(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7, null);
        $first = $this->createAdjustment($check);

        try {
            $this->createAdjustment($check);
            $this->fail('Dòng đã thuộc phiếu điều chỉnh còn hiệu lực phải bị từ chối.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('đã được điều chỉnh ở phiếu khác', $e->getMessage());
            $this->assertStringContainsString($first->code, $e->getMessage());
        }

        $this->assertSame(1, StockAdjustment::query()->count());
        $this->assertSame($first->id, (int) $check->details()->firstOrFail()->locked_by_adjustment_id);
    }

    public function test_completed_adjustment_still_blocks_a_new_one(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7, null);
        $this->adjustments()->complete($this->createAdjustment($check));

        $this->expectException(\DomainException::class);

        $this->createAdjustment($check);
    }

    public function test_line_can_be_adjusted_again_after_adjustment_is_cancelled(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7, null);
        $first = $this->createAdjustment($check);

        $this->adjustments()->cancel($first);

        $this->assertNull($check->details()->firstOrFail()->locked_by_adjustment_id);

        $second = $this->createAdjustment($check);

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(DocumentStatus::Cancelled, $first->fresh()->status);
        $this->assertSame($second->id, (int) $check->details()->firstOrFail()->locked_by_adjustment_id);
    }

    public function test_claim_is_conditional_so_a_lost_race_cannot_take_the_line(): void
    {
        $check  = $this->completedCheck(InventoryCheckType::Quantity, 7, null);
        $first  = $this->createAdjustment($check);
        $detail = $check->details()->firstOrFail();

        // Mô phỏng request thua cuộc: đã đọc "chưa khóa" nhưng khi UPDATE thì dòng đã bị giữ.
        $claimed = app(StockAdjustmentRepositoryInterface::class)
            ->claimCheckDetails([$detail->id], $first->id + 1000);

        $this->assertSame(0, $claimed);
        $this->assertSame($first->id, (int) $detail->fresh()->locked_by_adjustment_id);
    }

    public function test_failed_update_keeps_existing_lock(): void
    {
        $check      = $this->completedCheck(InventoryCheckType::Quantity, 7, null);
        $adjustment = $this->createAdjustment($check);
        $detail     = $check->details()->firstOrFail();

        try {
            // Không chọn dòng nào -> lỗi kiểm tra; trước đây khóa cũ đã bị mở trước khi lỗi.
            $this->adjustments()->update($adjustment, ['adjustment_date' => now()->toDateString()], []);
            $this->fail('Phải ném DomainException.');
        } catch (\DomainException) {
            // đúng kỳ vọng
        }

        $this->assertSame($adjustment->id, (int) $detail->fresh()->locked_by_adjustment_id);
    }

    public function test_complete_twice_does_not_apply_stock_twice(): void
    {
        $check      = $this->completedCheck(InventoryCheckType::Quantity, 7, null);
        $adjustment = $this->createAdjustment($check);

        $this->adjustments()->complete($adjustment);

        try {
            $this->adjustments()->complete($adjustment); // model cũ vẫn mang status Draft
            $this->fail('Lần duyệt thứ hai phải bị từ chối.');
        } catch (\DomainException) {
            // đúng kỳ vọng
        }

        $stock = Stock::query()->where('product_id', $this->product->id)->firstOrFail();
        $this->assertEquals(7, (float) $stock->quantity);
    }

    public function test_serial_group_with_location_difference_relocates_once(): void
    {
        $product = Product::factory()->create(['tracking_type' => TrackingType::LotAndSerial->value]);
        $lot     = Lot::create(['product_id' => $product->id, 'lot_code' => 'L2', 'lot_number' => 2]);
        $s1      = Serial::create(['product_id' => $product->id, 'lot_id' => $lot->id, 'serial_number' => 'S1']);
        $s2      = Serial::create(['product_id' => $product->id, 'lot_id' => $lot->id, 'serial_number' => 'S2']);

        foreach ([$s1, $s2] as $serial) {
            Stock::create([
                'warehouse_id'        => $this->warehouse->id,
                'product_id'          => $product->id,
                'lot_id'              => $lot->id,
                'serial_id'           => $serial->id,
                'current_location_id' => $this->locA->id,
                'quantity'            => 1,
                'reserved_qty'        => 0,
            ]);
        }

        $checks = app(InventoryCheckService::class);
        $check  = $this->makeStartedCheck(InventoryCheckType::Both);

        $serialDetail = $check->details()->where('product_id', $product->id)->firstOrFail();
        $lotDetail    = $check->details()->where('product_id', $this->product->id)->firstOrFail();

        $checks->updateDetails($check, [
            ['id' => $lotDetail->id, 'actual_qty' => 10, 'actual_location_id' => $this->locA->id],
            ['id' => $serialDetail->id, 'actual_qty' => 0, 'actual_location_id' => $this->locB->id],
        ]);
        $check = $checks->complete($check);

        // Thiếu cả 2 sê-ri VÀ lệch vị trí -> bung thành 2 dòng điều chỉnh cùng (vật tư, lô, nguồn, đích).
        $adjustment = $this->adjustments()->create(
            $check,
            ['adjustment_date' => now()->toDateString()],
            [$serialDetail->id],
            [$serialDetail->id => [$s1->id, $s2->id]],
        );
        $this->assertSame(2, $adjustment->details()->count());

        $this->adjustments()->complete($adjustment);

        $rows = Stock::query()->where('product_id', $product->id)->get();
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame($this->locB->id, (int) $row->current_location_id);
            $this->assertEquals(0, (float) $row->quantity);
        }
    }

    public function test_detail_not_selected_by_difference_filter_is_rejected(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 10, null); // đếm đúng, không chênh lệch

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Không có dòng chênh lệch hợp lệ');

        $this->createAdjustment($check);
    }
}
