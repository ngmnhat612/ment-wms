<?php

namespace Tests\Feature\Stocktake;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryFreeze;
use App\Services\Stocktake\InventoryCheckService;
use App\Services\Stocktake\InventoryFreezeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AB-004 — freeze() ghi inventory_freeze_detail; start() khóa dòng kho.
 */
class InventoryFreezeDetailTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;
    private Location $locA;
    private Location $locEmpty;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Account::factory()->create());
        $this->warehouse = Warehouse::factory()->create();
        $this->locA      = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->locEmpty  = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);

        $product = Product::factory()->create();
        $lot     = Lot::create(['product_id' => $product->id, 'lot_code' => 'L1', 'lot_number' => 1]);

        Stock::create([
            'warehouse_id'        => $this->warehouse->id,
            'product_id'          => $product->id,
            'lot_id'              => $lot->id,
            'current_location_id' => $this->locA->id,
            'quantity'            => 10,
            'reserved_qty'        => 0,
        ]);
    }

    public function test_entire_warehouse_freeze_writes_single_detail_row_without_location(): void
    {
        $freeze = $this->start(InventoryCheckScope::EntireWarehouse);

        $rows = $freeze->details;
        $this->assertCount(1, $rows);
        $this->assertSame(InventoryCheckScope::EntireWarehouse, $rows[0]->freeze_scope);
        $this->assertNull($rows[0]->location_id);
    }

    public function test_by_area_freeze_writes_one_row_per_given_location_including_empty(): void
    {
        $check = $this->makeCheck(InventoryCheckScope::ByArea, [$this->locA->id]);
        $check->update(['status' => InventoryCheckStatus::InProgress->value]);

        $freeze = app(InventoryFreezeService::class)->freeze(
            $check->fresh(),
            InventoryCheckScope::ByArea->value,
            [$this->locA->id, $this->locEmpty->id, $this->locA->id]
        );

        $ids = $freeze->details()->pluck('location_id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $this->assertSame([$this->locA->id, $this->locEmpty->id], $ids);
    }

    public function test_start_by_area_freezes_selected_locations_including_empty_one(): void
    {
        $freeze = $this->start(InventoryCheckScope::ByArea, [$this->locA->id, $this->locEmpty->id]);

        $ids = $freeze->details()->pluck('location_id')->map(fn ($i) => (int) $i)->sort()->values()->all();
        $this->assertSame([$this->locA->id, $this->locEmpty->id], $ids);
    }

    public function test_update_resyncs_selected_locations_and_entire_warehouse_clears_them(): void
    {
        $service = app(InventoryCheckService::class);
        $check   = $this->makeCheck(InventoryCheckScope::ByArea, [$this->locA->id]);
        $header  = [
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => InventoryCheckScope::ByArea->value,
            'check_type'   => 1,
            'check_date'   => now()->toDateString(),
        ];

        $service->update($check, $header, [$this->locEmpty->id]);
        $this->assertSame([$this->locEmpty->id], $check->selectedLocations()->pluck('location_id')->map(fn ($i) => (int) $i)->all());

        $service->update($check->fresh(), array_merge($header, ['check_scope' => InventoryCheckScope::EntireWarehouse->value]), []);
        $this->assertSame(0, $check->selectedLocations()->count());
    }

    public function test_legacy_draft_without_selected_locations_falls_back_to_detail_locations(): void
    {
        $check = $this->makeCheck(InventoryCheckScope::ByArea, [$this->locA->id]);
        $check->selectedLocations()->delete();
        $this->assignDefaultCounter($check);

        $freeze = app(InventoryCheckService::class)->start($check)->freezes()->active()->firstOrFail();

        $this->assertSame(
            [$this->locA->id],
            $freeze->details()->pluck('location_id')->map(fn ($i) => (int) $i)->all()
        );
    }

    public function test_start_creates_active_freeze_and_moves_check_to_in_progress(): void
    {
        $freeze = $this->start(InventoryCheckScope::EntireWarehouse);

        $this->assertTrue($freeze->isActive());
        $this->assertSame(InventoryCheckStatus::InProgress, $freeze->inventoryCheck->status);
    }

    private function makeCheck(InventoryCheckScope $scope, array $locationIds = []): InventoryCheck
    {
        return app(InventoryCheckService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => $scope->value,
            'check_type'   => 1,
            'check_date'   => now()->toDateString(),
        ], $locationIds);
    }

    private function start(InventoryCheckScope $scope, array $locationIds = []): InventoryFreeze
    {
        $check = $this->makeCheck($scope, $locationIds);
        $this->assignDefaultCounter($check);
        $check = app(InventoryCheckService::class)->start($check);

        return $check->freezes()->active()->firstOrFail();
    }

    private function assignDefaultCounter(InventoryCheck $check): void
    {
        $counter = \App\Models\Master\Employee::factory()->create();
        $check->details()->update(['assignment_id' => $counter->id]);
    }
}
