<?php

namespace Tests\Feature\Inventory;

use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Services\Inventory\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** BA-008 / AB-003: tồn chỉ được chuyển trong cùng một kho. */
class StockRelocateWarehouseTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $wh1;
    private Warehouse $wh2;
    private Location $loc1a;
    private Location $loc1b;
    private Location $loc2;
    private Product $product;
    private Lot $lot;
    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Account::factory()->create());

        $this->wh1   = Warehouse::factory()->create();
        $this->wh2   = Warehouse::factory()->create();
        $this->loc1a = Location::factory()->create(['warehouse_id' => $this->wh1->id]);
        $this->loc1b = Location::factory()->create(['warehouse_id' => $this->wh1->id]);
        $this->loc2  = Location::factory()->create(['warehouse_id' => $this->wh2->id]);
        $this->product = Product::factory()->create();
        $this->lot = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'L1', 'lot_number' => 1]);

        $this->stock = app(StockService::class);
        $this->stock->increase($this->params($this->wh1, $this->loc1a, 10));
    }

    public function test_relocate_to_location_of_another_warehouse_is_rejected(): void
    {
        try {
            $this->stock->relocate($this->relocateParams($this->loc1a, $this->loc2));
            $this->fail('Chuyển sang kho khác phải bị từ chối.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('kho khác', $e->getMessage());
        }

        $stock = Stock::query()->where('lot_id', $this->lot->id)->firstOrFail();
        $this->assertSame($this->loc1a->id, (int) $stock->current_location_id);
        $this->assertSame($this->wh1->id, (int) $stock->warehouse_id);
    }

    public function test_relocate_within_same_warehouse_still_works(): void
    {
        $count = $this->stock->relocate($this->relocateParams($this->loc1a, $this->loc1b));

        $this->assertSame(1, $count);
        $this->assertSame(
            $this->loc1b->id,
            (int) Stock::query()->where('lot_id', $this->lot->id)->value('current_location_id')
        );
    }

    public function test_increase_into_location_of_another_warehouse_is_rejected(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('không thuộc kho');

        $this->stock->increase($this->params($this->wh1, $this->loc2, 1));
    }

    private function params(Warehouse $warehouse, Location $location, float $qty): array
    {
        return [
            'warehouse_id' => $warehouse->id,
            'product_id'   => $this->product->id,
            'location_id'  => $location->id,
            'lot_id'       => $this->lot->id,
            'serial_id'    => null,
            'quantity'     => $qty,
            // Mọi biến động tồn đều phải có chứng từ.
            'transaction_type' => StockService::TYPE_RECEIPT,
            'reference_id'     => 1,
            'reference_type'   => 'stock_receipt',
            'reference_code'   => 'PN-FIXTURE',
        ];
    }

    private function relocateParams(Location $from, Location $to): array
    {
        return [
            'product_id'       => $this->product->id,
            'lot_id'           => $this->lot->id,
            'from_location_id' => $from->id,
            'to_location_id'   => $to->id,
        ];
    }
}
