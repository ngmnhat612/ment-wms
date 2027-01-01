<?php

namespace Tests\Feature\Stocktake;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Enums\LedgerDirection;
use App\Enums\LotSerialStatus;
use App\Enums\TrackingType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use App\Services\Stocktake\InventoryCheckService;
use App\Services\Stocktake\StockAdjustmentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class StockAdjustmentLotSerialTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private Account $admin;

    private Warehouse $warehouse;

    private Location $location;

    private Product $product;

    private Lot $lot;

    private Serial $serial1;

    private Serial $serial2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);

        $this->warehouse = Warehouse::factory()->create();
        $this->location = Location::factory()->forWarehouse($this->warehouse)->create();
        $this->product = Product::factory()->create([
            'tracking_type' => TrackingType::LotAndSerial,
        ]);
        $this->lot = Lot::create([
            'product_id' => $this->product->id,
            'lot_code' => 'L-SER-01',
            'lot_number' => 1,
        ]);

        $this->serial1 = Serial::create([
            'product_id' => $this->product->id,
            'lot_id' => $this->lot->id,
            'serial_number' => 'SER-INIT-01',
            'status' => LotSerialStatus::InStock,
        ]);
        $this->serial2 = Serial::create([
            'product_id' => $this->product->id,
            'lot_id' => $this->lot->id,
            'serial_number' => 'SER-INIT-02',
            'status' => LotSerialStatus::InStock,
        ]);

        foreach ([$this->serial1, $this->serial2] as $serial) {
            Stock::create([
                'warehouse_id' => $this->warehouse->id,
                'product_id' => $this->product->id,
                'lot_id' => $this->lot->id,
                'serial_id' => $serial->id,
                'current_location_id' => $this->location->id,
                'quantity' => 1,
                'reserved_qty' => 0,
            ]);
        }
    }

    private function completedCheckWithActualQty(float $actualQty): InventoryCheck
    {
        $service = app(InventoryCheckService::class);
        $check = $service->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope' => InventoryCheckScope::EntireWarehouse->value,
            'check_type' => InventoryCheckType::Quantity->value,
            'check_date' => now()->toDateString(),
        ], []);

        $kho = Department::firstOrCreate(['name' => 'Kho'], ['code' => 'BP0001', 'status' => 1]);
        $counter = Employee::factory()->create(['department_id' => $kho->id]);
        $counter->warehouses()->syncWithoutDetaching([$this->warehouse->id]);
        $check->details()->update(['assignment_id' => $counter->id]);

        $check = $service->start($check->fresh());
        $detail = $check->details()->sole();
        $service->updateDetails($check, [['id' => $detail->id, 'actual_qty' => $actualQty]]);

        return $service->complete($check->fresh());
    }

    public function test_surplus_adjustment_creates_serials_updates_stock_and_rejects_invalid_inputs(): void
    {
        $check = $this->completedCheckWithActualQty(4);
        $detail = $check->details()->sole();
        $service = app(StockAdjustmentService::class);

        // Wrong count of new serial numbers -> rejected
        try {
            $service->create($check, ['adjustment_date' => now()->toDateString()], [$detail->id], [], [
                $detail->id => ['SER-ONLY-ONE'],
            ]);
            $this->fail('Phải báo lỗi thiếu số lượng sê-ri thừa.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('cần nhập đúng 2 sê-ri thừa', $e->getMessage());
        }

        // Serial number already belonging to another lot -> rejected
        $otherLot = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'L-OTHER', 'lot_number' => 2]);
        Serial::create([
            'product_id' => $this->product->id,
            'lot_id' => $otherLot->id,
            'serial_number' => 'SER-OTHER-LOT',
            'status' => LotSerialStatus::InStock,
        ]);

        try {
            $service->create($check, ['adjustment_date' => now()->toDateString()], [$detail->id], [], [
                $detail->id => ['SER-OTHER-LOT', 'SER-NEW-04'],
            ]);
            $this->fail('Phải báo lỗi sê-ri trùng lô khác.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('SER-OTHER-LOT', $e->getMessage());
        }

        $this->assertSame(0, StockAdjustment::count());

        // Valid surplus creation & completion
        $adjustment = $service->create($check, ['adjustment_date' => now()->toDateString()], [$detail->id], [], [
            $detail->id => ['SER-NEW-03', 'SER-NEW-04'],
        ]);

        $this->assertCount(2, $adjustment->details);
        $completed = $service->complete($adjustment);

        $this->assertSame(DocumentStatus::Completed, $completed->status);
        $this->assertSame(InventoryCheckStatus::Completed, $check->fresh()->status);
        $this->assertEquals(4, (float) Stock::where('product_id', $this->product->id)->sum('quantity'));

        $ser3 = Serial::where('serial_number', 'SER-NEW-03')->firstOrFail();
        $ser4 = Serial::where('serial_number', 'SER-NEW-04')->firstOrFail();
        $this->assertSame(LotSerialStatus::InStock, $ser3->status);
        $this->assertSame(LotSerialStatus::InStock, $ser4->status);

        $ledgers = StockLedger::where('reference_type', 'stock_adjustment')
            ->where('reference_id', $completed->id)
            ->get();
        $this->assertCount(2, $ledgers);
        $this->assertTrue($ledgers->every(fn ($l) => $l->direction === LedgerDirection::In));
        $this->assertEqualsCanonicalizing([$ser3->id, $ser4->id], $ledgers->pluck('serial_id')->all());
    }

    public function test_cancelling_surplus_adjustment_cleans_up_orphaned_newly_created_serials(): void
    {
        $check = $this->completedCheckWithActualQty(4);
        $detail = $check->details()->sole();
        $service = app(StockAdjustmentService::class);

        $adjustment = $service->create($check, ['adjustment_date' => now()->toDateString()], [$detail->id], [], [
            $detail->id => ['SER-ORPHAN-A', 'SER-ORPHAN-B'],
        ]);

        $this->assertDatabaseHas('serials', ['serial_number' => 'SER-ORPHAN-A']);
        $this->assertDatabaseHas('serials', ['serial_number' => 'SER-ORPHAN-B']);

        $cancelled = $service->cancel($adjustment);

        $this->assertSame(DocumentStatus::Cancelled, $cancelled->status);
        $this->assertNull($detail->fresh()->locked_by_adjustment_id);
        $this->assertEquals(2, (float) Stock::where('product_id', $this->product->id)->sum('quantity'));
        $this->assertDatabaseMissing('serials', ['serial_number' => 'SER-ORPHAN-A']);
        $this->assertDatabaseMissing('serials', ['serial_number' => 'SER-ORPHAN-B']);
        $this->assertDatabaseHas('serials', ['serial_number' => 'SER-INIT-01']);
        $this->assertDatabaseHas('serials', ['serial_number' => 'SER-INIT-02']);

        // Cancelled adjustment show page must still render cleanly after serials were cleaned up
        $this->get(route('stocktakes.adjustment.show', [$check, $cancelled]))->assertOk();
    }

    public function test_updating_surplus_adjustment_replaces_and_cleans_up_previous_new_serials(): void
    {
        $check = $this->completedCheckWithActualQty(3);
        $detail = $check->details()->sole();
        $service = app(StockAdjustmentService::class);

        $adjustment = $service->create($check, ['adjustment_date' => now()->toDateString()], [$detail->id], [], [
            $detail->id => ['SER-TEMP-OLD'],
        ]);

        $this->assertDatabaseHas('serials', ['serial_number' => 'SER-TEMP-OLD']);

        $service->update(
            $adjustment,
            ['adjustment_date' => now()->toDateString(), 'note' => 'Đổi mã sê-ri'],
            [$detail->id],
            [],
            [$detail->id => ['SER-TEMP-NEW']],
        );

        $this->assertDatabaseMissing('serials', ['serial_number' => 'SER-TEMP-OLD']);
        $this->assertDatabaseHas('serials', ['serial_number' => 'SER-TEMP-NEW']);
    }

    public function test_shortage_adjustment_validates_serials_and_marks_consumed_on_complete(): void
    {
        $check = $this->completedCheckWithActualQty(1);
        $detail = $check->details()->sole();
        $service = app(StockAdjustmentService::class);

        // Wrong count of selected serials (0 selected when 1 needed) -> rejected
        try {
            $service->create($check, ['adjustment_date' => now()->toDateString()], [$detail->id], []);
            $this->fail('Phải báo lỗi chưa chọn đủ sê-ri bị thiếu.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('cần chọn đúng 1 sê-ri bị thiếu', $e->getMessage());
        }

        // Serial from another lot -> rejected
        $foreignLot = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'L-FOREIGN', 'lot_number' => 9]);
        $foreignSerial = Serial::create([
            'product_id' => $this->product->id,
            'lot_id' => $foreignLot->id,
            'serial_number' => 'SER-FOREIGN-99',
            'status' => LotSerialStatus::InStock,
        ]);

        try {
            $service->create($check, ['adjustment_date' => now()->toDateString()], [$detail->id], [
                $detail->id => [$foreignSerial->id],
            ]);
            $this->fail('Phải từ chối sê-ri không thuộc lô.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('không thuộc lô này', $e->getMessage());
        }

        // Valid shortage adjustment targeting serial2
        $adjustment = $service->create($check, ['adjustment_date' => now()->toDateString()], [$detail->id], [
            $detail->id => [$this->serial2->id],
        ]);

        $completed = $service->complete($adjustment);

        $this->assertSame(DocumentStatus::Completed, $completed->status);
        $this->assertSame(InventoryCheckStatus::Completed, $check->fresh()->status);
        $this->assertEquals(1, (float) Stock::where('product_id', $this->product->id)->sum('quantity'));
        $this->assertSame(LotSerialStatus::InStock, $this->serial1->fresh()->status);
        $this->assertSame(LotSerialStatus::Consumed, $this->serial2->fresh()->status);

        $ledger = StockLedger::where('reference_type', 'stock_adjustment')
            ->where('reference_id', $completed->id)
            ->sole();
        $this->assertSame(LedgerDirection::Out, $ledger->direction);
        $this->assertSame($this->serial2->id, (int) $ledger->serial_id);
        $this->assertEquals(1, (float) $ledger->quantity);
    }
}
