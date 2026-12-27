<?php

namespace Tests\Feature\Stocktake\Concerns;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\Stocktake\InventoryCheck;
use App\Services\Stocktake\InventoryCheckService;

/**
 * Dữ liệu dùng chung cho test B10: 1 kho, 3 vị trí cùng kho (A, B, C), 1 vị
 * trí của kho khác, 1 vật tư theo Lô có tồn 10 tại vị trí A.
 */
trait BuildsStocktakeFixtures
{
    protected Warehouse $warehouse;
    protected Location $locA;
    protected Location $locB;
    protected Location $locC;
    protected Location $locOtherWarehouse;
    protected Product $product;
    protected Lot $lot;

    protected function buildFixtures(): void
    {
        $this->actingAs(Account::factory()->create());

        $this->warehouse = Warehouse::factory()->create();
        $other           = Warehouse::factory()->create();

        $this->locA = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->locB = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->locC = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->locOtherWarehouse = Location::factory()->create(['warehouse_id' => $other->id]);

        $this->product = Product::factory()->create();
        $this->lot     = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'L1', 'lot_number' => 1]);

        Stock::create([
            'warehouse_id'        => $this->warehouse->id,
            'product_id'          => $this->product->id,
            'lot_id'              => $this->lot->id,
            'current_location_id' => $this->locA->id,
            'quantity'            => 10,
            'reserved_qty'        => 0,
        ]);
    }

    /** Tạo phiếu kiểm kê Toàn kho rồi gán đủ người kiểm và bắt đầu (InProgress, đã đóng băng). */
    protected function makeStartedCheck(InventoryCheckType $type): InventoryCheck
    {
        $service = app(InventoryCheckService::class);

        $check = $service->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => InventoryCheckScope::EntireWarehouse->value,
            'check_type'   => $type->value,
            'check_date'   => now()->toDateString(),
        ], []);

        $this->assignDefaultCounter($check);

        return $service->start($check);
    }

    protected function assignDefaultCounter(InventoryCheck $check): Employee
    {
        $kho = Department::firstOrCreate(['name' => 'Kho'], ['code' => 'BP0001', 'status' => 1]);
        $counter = Employee::factory()->create(['department_id' => $kho->id]);
        $counter->warehouses()->syncWithoutDetaching([$check->warehouse_id]);
        $check->details()->whereNull('assignment_id')->update(['assignment_id' => $counter->id]);

        return $counter;
    }
}
