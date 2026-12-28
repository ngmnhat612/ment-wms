<?php

namespace Tests\Feature\Inventory;

use App\Enums\LedgerTransactionType;
use App\Enums\LotSerialStatus;
use App\Enums\TrackingType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

/**
 * Luồng màn hình Tồn kho hiện tại: danh sách gộp & lọc, modal Chi tiết sê-ri,
 * và cập nhật nhanh vị trí kho qua HTTP.
 */
class InventoryScreenTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private Account $admin;
    private Warehouse $warehouse;
    private Location $locA;
    private Location $locB;
    private Category $catA;
    private Category $catB;
    private Product $lotProduct;
    private Product $serialProduct;
    private Lot $lotA;
    private Lot $lotSerial;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);

        $this->warehouse = Warehouse::factory()->create();
        $this->locA      = Location::factory()->create(['warehouse_id' => $this->warehouse->id, 'name' => 'Khu A']);
        $this->locB      = Location::factory()->create(['warehouse_id' => $this->warehouse->id, 'name' => 'Khu B']);

        $this->catA = Category::factory()->create(['name' => 'Nhóm Cơ khí']);
        $this->catB = Category::factory()->create(['name' => 'Nhóm Điện']);

        $this->lotProduct = Product::factory()->create([
            'code'          => 'VT-LOT-01',
            'name'          => 'Bulong M8',
            'category_id'   => $this->catA->id,
            'tracking_type' => TrackingType::Lot->value,
        ]);

        $this->serialProduct = Product::factory()->create([
            'code'          => 'VT-SER-01',
            'name'          => 'Cảm biến áp suất',
            'category_id'   => $this->catB->id,
            'tracking_type' => TrackingType::LotAndSerial->value,
        ]);

        $this->lotA      = Lot::create(['product_id' => $this->lotProduct->id, 'lot_code' => 'LO1', 'lot_number' => 1]);
        $this->lotSerial = Lot::create(['product_id' => $this->serialProduct->id, 'lot_code' => 'LO2', 'lot_number' => 2]);

        Stock::create([
            'warehouse_id'        => $this->warehouse->id,
            'product_id'          => $this->lotProduct->id,
            'lot_id'              => $this->lotA->id,
            'current_location_id' => $this->locA->id,
            'quantity'            => 15,
            'reserved_qty'        => 3,
            'status'              => LotSerialStatus::InStock->value,
        ]);

        foreach (['SN-A01', 'SN-A02'] as $snCode) {
            $sn = Serial::create([
                'product_id'    => $this->serialProduct->id,
                'lot_id'        => $this->lotSerial->id,
                'serial_number' => $snCode,
                'status'        => LotSerialStatus::InStock->value,
            ]);

            Stock::create([
                'warehouse_id'        => $this->warehouse->id,
                'product_id'          => $this->serialProduct->id,
                'lot_id'              => $this->lotSerial->id,
                'serial_id'           => $sn->id,
                'current_location_id' => $this->locB->id,
                'quantity'            => 1,
                'reserved_qty'        => 0,
                'status'              => LotSerialStatus::InStock->value,
            ]);
        }
    }

    public function test_index_lists_grouped_stocks_and_supports_filters(): void
    {
        $this->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('VT-LOT-01')
            ->assertSee('VT-SER-01');

        // Lọc theo danh mục
        $this->get(route('inventory.index', ['category_id' => $this->catA->id]))
            ->assertOk()
            ->assertSee('VT-LOT-01')
            ->assertDontSee('VT-SER-01');

        // Lọc theo vị trí
        $this->get(route('inventory.index', ['location_id' => $this->locB->id]))
            ->assertOk()
            ->assertSee('VT-SER-01')
            ->assertDontSee('VT-LOT-01');

        // Tìm theo mã sê-ri
        $this->get(route('inventory.index', ['search' => 'SN-A02']))
            ->assertOk()
            ->assertSee('VT-SER-01')
            ->assertDontSee('VT-LOT-01');
    }

    public function test_lot_serials_endpoint_returns_serials_of_lot_at_location(): void
    {
        $this->getJson(route('inventory.lotSerials', [
            'product_id'  => $this->serialProduct->id,
            'location_id' => $this->locB->id,
            'lot_id'      => $this->lotSerial->id,
        ]))
            ->assertOk()
            ->assertJsonCount(2, 'serials')
            ->assertJsonFragment(['serial_number' => 'SN-A01'])
            ->assertJsonFragment(['serial_number' => 'SN-A02']);

        // Thiếu tham số bắt buộc -> 422
        $this->getJson(route('inventory.lotSerials'))->assertStatus(422);
    }

    public function test_update_location_relocates_stock_and_writes_cn_transfer_ledger(): void
    {
        // Chuyển sang cùng vị trí -> validation error
        $this->post(route('inventory.updateLocation'), [
            'product_id'       => $this->serialProduct->id,
            'lot_id'           => $this->lotSerial->id,
            'from_location_id' => $this->locB->id,
            'to_location_id'   => $this->locB->id,
        ])->assertSessionHasErrors('to_location_id');

        // Chuyển toàn bộ lô sê-ri từ Khu B sang Khu A
        $this->post(route('inventory.updateLocation'), [
            'product_id'       => $this->serialProduct->id,
            'lot_id'           => $this->lotSerial->id,
            'from_location_id' => $this->locB->id,
            'to_location_id'   => $this->locA->id,
        ])
            ->assertRedirect(route('inventory.index'))
            ->assertSessionHas('success', 'Đã cập nhật vị trí kho.');

        $stocks = Stock::where('product_id', $this->serialProduct->id)->get();
        $this->assertCount(2, $stocks);
        foreach ($stocks as $s) {
            $this->assertSame($this->locA->id, (int) $s->current_location_id);
            $this->assertSame($this->locB->id, (int) $s->previous_location_id);
        }

        $transfers = StockLedger::where('transaction_type', LedgerTransactionType::Transfer->value)->get();
        $this->assertCount(4, $transfers, '2 sê-ri × (1 dòng Ra + 1 dòng Vào) = 4 bút toán.');
        $this->assertTrue($transfers->every(fn ($l) => str_starts_with($l->reference_code, 'CN-')));
    }
}
