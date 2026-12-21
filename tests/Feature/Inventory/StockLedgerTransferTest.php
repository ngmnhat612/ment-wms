<?php

namespace Tests\Feature\Inventory;

use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Services\Inventory\StockLedgerService;
use App\Services\Inventory\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockLedgerTransferTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;

    private Warehouse $warehouse;
    private Product $product;
    private Location $a;
    private Location $b;
    private Lot $lot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->memberOf('Kho', 'Quản lý'));
        $this->warehouse = Warehouse::factory()->create();
        $this->product   = Product::factory()->create();
        $this->a         = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->b         = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->lot       = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'L1', 'lot_number' => 1]);
    }

    private function receive(Location $to, float $qty, array $extra = []): void
    {
        app(StockService::class)->increase($extra + [
            'warehouse_id' => $this->warehouse->id, 'product_id' => $this->product->id,
            'location_id' => $to->id, 'lot_id' => $this->lot->id, 'serial_id' => null, 'quantity' => $qty,
            'transaction_type' => StockService::TYPE_RECEIPT,
            'reference_id' => 1, 'reference_type' => 'stock_receipt', 'reference_code' => 'PN1',
        ]);
    }

    private function relocate(): void
    {
        app(StockService::class)->relocate([
            'product_id' => $this->product->id, 'lot_id' => $this->lot->id,
            'from_location_id' => $this->a->id, 'to_location_id' => $this->b->id,
        ]);
    }

    private function transfers()
    {
        return StockLedger::where('transaction_type', LedgerTransactionType::Transfer->value)->orderBy('id')->get();
    }

    public function test_relocate_writes_two_linked_legs(): void
    {
        $this->receive($this->a, 1.5);
        $this->relocate();

        [$out, $in] = $this->transfers()->all();
        $this->assertSame([$this->a->id, $this->b->id], [(int) $out->location_id, (int) $in->location_id]);
        $this->assertSame([LedgerDirection::Out, LedgerDirection::In], [$out->direction, $in->direction]);
        $this->assertEquals([0, 1.5], [(float) $out->balance_after, (float) $in->balance_after]);
        $this->assertSame($out->transfer_group, $in->transfer_group);
        $this->assertNull($out->reference_id);
    }

    public function test_transfer_does_not_count_as_in_or_out(): void
    {
        $this->receive($this->a, 10);
        $this->relocate();

        $today = now()->toDateString();
        $row   = app(StockLedgerService::class)->getPeriodSummary($today, $today, $this->warehouse->id, $this->product->id)->first();

        $this->assertSame([10.0, 0.0, 10.0], [$row->in_qty, $row->out_qty, $row->closing_qty]);
        $totals = app(StockLedgerService::class)->getLedgerList(['warehouse_id' => $this->warehouse->id]);
        $this->assertSame([10.0, 0.0], [$totals['totalIn'], $totals['totalOut']]);
    }

    public function test_receiving_into_another_location_logs_the_lot_move(): void
    {
        $this->receive($this->a, 5);
        $this->receive($this->b, 2);

        $this->assertCount(2, $this->transfers());
        $this->assertSame(['PN1', 'PN1'], $this->transfers()->pluck('reference_code')->all());
        $this->assertEquals(7, Stock::where('current_location_id', $this->b->id)->sum('quantity'));
    }

    public function test_missing_document_rolls_back_stock(): void
    {
        try {
            $this->receive($this->a, 5, ['reference_code' => null]);
            $this->fail('Phải ném DomainException');
        } catch (\DomainException) {
        }

        $this->assertSame(0, Stock::count());
        $this->assertSame(0, StockLedger::count());
    }

    public function test_detail_and_list_pages(): void
    {
        $this->withoutVite();
        $this->receive($this->a, 1.5);
        $this->relocate();

        $this->get(route('inventory.ledger', ['warehouse_id' => $this->warehouse->id]))
            ->assertOk()->assertSee('Chuyển vị trí')->assertSee('1.5');
        $this->get(route('inventory.ledger.show', $this->transfers()->first()->id))
            ->assertOk()->assertSee('Vị trí đích')->assertSee($this->b->code);
    }
}
