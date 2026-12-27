<?php

namespace Tests\Feature\Stocktake;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Employee;
use App\Services\Stocktake\InventoryCheckService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

/** Bắt đầu kiểm kê phải chụp lại tồn hệ thống tại thời điểm đó. */
class StartSnapshotTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;
    use BuildsStocktakeFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->buildFixtures();
    }

    public function test_start_refreshes_quantities_and_keeps_line_id_counter_and_note(): void
    {
        $check = $this->draft();
        $line  = $check->details()->firstOrFail();
        $employee = Employee::factory()->create();
        $line->update(['assignment_id' => $employee->id, 'note' => 'Kệ trên cùng']);

        Stock::query()->update(['quantity' => 40]);
        app(InventoryCheckService::class)->start($check);

        $this->assertSame(1, $check->details()->count());
        $fresh = $line->fresh();
        $this->assertEquals(40, $fresh->system_qty);
        $this->assertSame($employee->id, $fresh->assignment_id);
        $this->assertSame('Kệ trên cùng', $fresh->note);
    }

    public function test_start_adds_new_stock_and_drops_emptied_lines(): void
    {
        $check = $this->draft();
        $this->assignDefaultCounter($check);
        $oldId = $check->details()->firstOrFail()->id;

        Stock::query()->update(['quantity' => 0]);
        $lot = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'L2', 'lot_number' => 2]);
        Stock::create([
            'warehouse_id' => $this->warehouse->id, 'product_id' => $this->product->id, 'lot_id' => $lot->id,
            'current_location_id' => $this->locB->id, 'quantity' => 7, 'reserved_qty' => 0,
        ]);
        app(InventoryCheckService::class)->start($check);

        $details = $check->details()->get();
        $this->assertCount(1, $details);
        $this->assertNotSame($oldId, $details[0]->id);
        $this->assertEquals(7, $details[0]->system_qty);
    }

    private function draft()
    {
        return app(InventoryCheckService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => InventoryCheckScope::EntireWarehouse->value,
            'check_type'   => InventoryCheckType::Quantity->value,
            'check_date'   => now()->toDateString(),
        ], []);
    }
}
