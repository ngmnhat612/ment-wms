<?php

namespace Tests\Unit\Services;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Product;
use App\Models\Stocktake\InventoryCheck;
use App\Services\Inventory\StockFrozenException;
use App\Services\Inventory\StockService;
use App\Services\Stocktake\InventoryCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

/**
 * B8 — InventoryCheckService chạy trên SQLite in-memory với repository và
 * StockService thật (không mock): tạo phiếu, đóng băng/mở băng khi bắt đầu,
 * hoàn thành, hủy, ghi số liệu đếm. Các quy tắc "dòng chưa đếm" chi tiết
 * nằm ở InventoryCheckCompleteTest (B10), không lặp lại ở đây.
 */
class InventoryCheckServiceTest extends TestCase
{
    use RefreshDatabase;
    use BuildsStocktakeFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    private function service(): InventoryCheckService
    {
        return app(InventoryCheckService::class);
    }

    private function header(InventoryCheckScope $scope = InventoryCheckScope::EntireWarehouse, InventoryCheckType $type = InventoryCheckType::Quantity): array
    {
        return [
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => $scope->value,
            'check_type'   => $type->value,
            'check_date'   => now()->toDateString(),
        ];
    }

    /** Thêm một vật tư có tồn ở vị trí $locationId của kho test. */
    private function addStock(int $locationId, float $qty = 4): Stock
    {
        $product = Product::factory()->create();
        $lot     = Lot::create(['product_id' => $product->id, 'lot_code' => 'LX' . $product->id, 'lot_number' => 1]);

        return Stock::create([
            'warehouse_id'        => $this->warehouse->id,
            'product_id'          => $product->id,
            'lot_id'              => $lot->id,
            'current_location_id' => $locationId,
            'quantity'            => $qty,
            'reserved_qty'        => 0,
        ]);
    }

    private function activeFreeze(InventoryCheck $check)
    {
        return $check->freezes()->whereNull('unfrozen_at')->first();
    }

    // ── create ───────────────────────────────────────────────────────────

    public function test_create_entire_warehouse_makes_draft_with_lines_from_stock_and_no_freeze(): void
    {
        $this->addStock($this->locB->id, 4);

        $check = $this->service()->create($this->header(), []);

        $this->assertSame(InventoryCheckStatus::Draft, $check->status);
        $this->assertNotEmpty($check->code);
        $this->assertSame(2, $check->details()->count());

        $line = $check->details()->where('product_id', $this->product->id)->firstOrFail();
        $this->assertEquals(10, $line->system_qty);
        $this->assertSame($this->locA->id, (int) $line->system_location_id);
        $this->assertNull($line->actual_qty);
        $this->assertNull($this->activeFreeze($check), 'Phiếu Nháp chưa được đóng băng.');
    }

    public function test_create_by_area_only_generates_lines_inside_selected_locations_and_keeps_selection(): void
    {
        $this->addStock($this->locB->id, 4);

        $check = $this->service()->create($this->header(InventoryCheckScope::ByArea), [$this->locA->id, $this->locC->id]);

        $this->assertSame(1, $check->details()->count());
        $this->assertSame($this->product->id, (int) $check->details()->first()->product_id);

        // Vị trí trống (C) vẫn được lưu để đóng băng.
        $selected = app(\App\Repositories\Contracts\Stocktake\InventoryCheckRepositoryInterface::class)->selectedLocationIds($check);
        $this->assertEqualsCanonicalizing([$this->locA->id, $this->locC->id], $selected);
    }

    public function test_create_is_rejected_when_another_active_check_overlaps(): void
    {
        $first = $this->service()->create($this->header(), []);

        try {
            $this->service()->create($this->header(), []);
            $this->fail('Phải chặn phiếu trùng phạm vi.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString($first->code, $e->getMessage());
            $this->assertStringContainsString('trùng', $e->getMessage());
        }

        $this->assertSame(1, InventoryCheck::query()->count());
    }

    public function test_create_is_allowed_again_after_the_overlapping_check_is_cancelled(): void
    {
        $first = $this->service()->create($this->header(), []);
        $this->service()->cancel($first);

        $second = $this->service()->create($this->header(), []);

        $this->assertSame(InventoryCheckStatus::Draft, $second->status);
        $this->assertSame(2, InventoryCheck::query()->count());
    }

    public function test_create_is_rejected_while_a_completed_check_still_has_unresolved_discrepancy(): void
    {
        $check = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $this->service()->updateDetails($check, [['id' => $check->details()->first()->id, 'actual_qty' => 7]]);
        $done = $this->service()->complete($check);

        try {
            $this->service()->create($this->header(), []);
            $this->fail('Phải chặn khi còn chênh lệch chưa điều chỉnh.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString($done->code, $e->getMessage());
            $this->assertStringContainsString('CHƯA được điều chỉnh', $e->getMessage());
        }
    }

    // ── start: đóng băng ─────────────────────────────────────────────────

    public function test_start_moves_to_in_progress_and_freezes_the_whole_warehouse(): void
    {
        $check = $this->service()->create($this->header(), []);
        $this->assignDefaultCounter($check);

        $started = $this->service()->start($check);

        $this->assertSame(InventoryCheckStatus::InProgress, $started->status);
        $freeze = $this->activeFreeze($started);
        $this->assertNotNull($freeze);
        $this->assertSame($this->warehouse->id, (int) $freeze->warehouse_id);
        $this->assertSame(1, $freeze->details()->count());
        $this->assertNull($freeze->details()->first()->location_id, 'Toàn kho: một dòng location_id rỗng.');

        // Hệ quả thực tế: tồn kho không còn ghi được.
        $this->expectException(StockFrozenException::class);
        app(StockService::class)->assertNotFrozen($this->warehouse->id, [$this->locA->id]);
    }

    public function test_start_by_area_freezes_only_selected_locations_including_empty_ones(): void
    {
        $check = $this->service()->create($this->header(InventoryCheckScope::ByArea), [$this->locA->id, $this->locC->id]);
        $this->assignDefaultCounter($check);

        $started = $this->service()->start($check);

        $freeze = $this->activeFreeze($started);
        $this->assertEqualsCanonicalizing(
            [$this->locA->id, $this->locC->id],
            $freeze->details()->pluck('location_id')->map(fn ($v) => (int) $v)->all()
        );

        $guard = app(StockService::class);
        $this->expectException(StockFrozenException::class);
        try {
            $guard->assertNotFrozen($this->warehouse->id, [$this->locC->id]);
        } finally {
            // Vị trí B không nằm trong khu vực nên không bị chặn.
            $guard->assertNotFrozen($this->warehouse->id, [$this->locB->id]);
        }
    }

    public function test_start_twice_is_rejected_and_does_not_create_a_second_freeze(): void
    {
        $draft = $this->service()->create($this->header(), []);
        $this->assignDefaultCounter($draft);
        $check = $this->service()->start($draft);

        try {
            $this->service()->start($check);
            $this->fail('Chỉ được bắt đầu khi phiếu đang Nháp.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('bắt đầu kiểm kê', $e->getMessage());
        }

        $this->assertSame(1, $check->freezes()->count());
    }

    // ── updateDetails ────────────────────────────────────────────────────

    public function test_update_details_is_rejected_for_draft_check(): void
    {
        $check  = $this->service()->create($this->header(), []);
        $detail = $check->details()->firstOrFail();

        try {
            $this->service()->updateDetails($check, [['id' => $detail->id, 'actual_qty' => 5]]);
            $this->fail('Chỉ ghi số liệu đếm khi đang kiểm kê.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('cập nhật số liệu đếm', $e->getMessage());
        }

        $this->assertNull($detail->fresh()->actual_qty);
    }

    public function test_update_details_saves_clears_and_keeps_values_and_ignores_foreign_lines(): void
    {
        $check  = $this->makeStartedCheck(InventoryCheckType::Both);
        $detail = $check->details()->firstOrFail();

        $this->service()->updateDetails($check, [
            ['id' => $detail->id, 'actual_qty' => 8, 'actual_location_id' => $this->locB->id],
            ['id' => 987654, 'actual_qty' => 99],
        ]);
        $detail->refresh();
        $this->assertEquals(8, $detail->actual_qty);
        $this->assertSame($this->locB->id, (int) $detail->actual_location_id);
        $this->assertEquals(-2, $detail->diff_qty);

        // Không gửi key actual_qty: giữ nguyên số lượng, vẫn đổi vị trí.
        $this->service()->updateDetails($check, [['id' => $detail->id, 'actual_location_id' => $this->locC->id]]);
        $detail->refresh();
        $this->assertEquals(8, $detail->actual_qty);
        $this->assertSame($this->locC->id, (int) $detail->actual_location_id);

        // Gửi chuỗi rỗng: xóa số lượng đã đếm.
        $this->service()->updateDetails($check, [['id' => $detail->id, 'actual_qty' => '']]);
        $this->assertNull($detail->fresh()->actual_qty);
    }

    // ── complete / cancel: mở băng ───────────────────────────────────────

    public function test_complete_requires_in_progress_status(): void
    {
        $draft = $this->service()->create($this->header(), []);

        try {
            $this->service()->complete($draft);
            $this->fail('Phiếu Nháp không được hoàn thành.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('hoàn thành kiểm kê', $e->getMessage());
        }

        $this->assertSame(InventoryCheckStatus::Draft, $draft->fresh()->status);
    }

    public function test_complete_unfreezes_and_stock_can_move_again(): void
    {
        $check = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $this->service()->updateDetails($check, [['id' => $check->details()->first()->id, 'actual_qty' => 10]]);

        $done = $this->service()->complete($check);

        $this->assertSame(InventoryCheckStatus::Completed, $done->status);
        $this->assertNull($this->activeFreeze($done));
        $this->assertNotNull($done->freezes()->first()->unfrozen_at);
        app(StockService::class)->assertNotFrozen($this->warehouse->id, [$this->locA->id]);
        $this->addToAssertionCount(1);
    }

    public function test_complete_does_not_change_stock_quantities(): void
    {
        $check = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $this->service()->updateDetails($check, [['id' => $check->details()->first()->id, 'actual_qty' => 3]]);

        $this->service()->complete($check);

        $this->assertEquals(10, Stock::query()->where('product_id', $this->product->id)->value('quantity'), 'Chỉ phiếu điều chỉnh mới đổi tồn.');
    }

    public function test_cancel_draft_has_nothing_to_unfreeze(): void
    {
        $check = $this->service()->create($this->header(), []);

        $cancelled = $this->service()->cancel($check);

        $this->assertSame(InventoryCheckStatus::Cancelled, $cancelled->status);
        $this->assertSame(0, $check->freezes()->count());
    }

    public function test_cancel_in_progress_unfreezes_warehouse(): void
    {
        $check = $this->makeStartedCheck(InventoryCheckType::Quantity);

        $cancelled = $this->service()->cancel($check);

        $this->assertSame(InventoryCheckStatus::Cancelled, $cancelled->status);
        $this->assertNull($this->activeFreeze($cancelled));
        app(StockService::class)->assertNotFrozen($this->warehouse->id, [$this->locA->id]);
        $this->addToAssertionCount(1);
    }

    public function test_cancel_is_rejected_for_completed_and_cancelled_checks(): void
    {
        $check = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $this->service()->updateDetails($check, [['id' => $check->details()->first()->id, 'actual_qty' => 10]]);
        $done = $this->service()->complete($check);

        foreach ([$done, $this->service()->cancel($this->service()->create($this->header(), []))] as $closed) {
            try {
                $this->service()->cancel($closed);
                $this->fail('Phiếu đã đóng không được hủy.');
            } catch (\DomainException $e) {
                $this->assertStringContainsString('Nháp hoặc Đang kiểm kê', $e->getMessage());
            }
        }

        $this->assertSame(InventoryCheckStatus::Completed, $done->fresh()->status);
    }
}
