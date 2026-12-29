<?php

namespace Tests\Feature\StockMovement;

use App\Enums\DocumentStatus;
use App\Enums\LotSerialStatus;
use App\Enums\StockRotation;
use App\Enums\TrackingType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Sn;
use App\Models\Master\Warehouse;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use App\Services\StockRequest\StockInRequestService;
use App\Services\StockRequest\StockOutRequestService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class StockMovementListAndPrefillTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private Account $admin;

    private Warehouse $warehouse;

    private Location $locA;

    private Employee $employee;

    private Product $lotProduct;

    private Product $serialProduct;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);

        $this->warehouse = Warehouse::factory()->create();
        $this->locA = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->employee = Employee::factory()->create();
        $this->lotProduct = Product::factory()->create(['code' => 'VT-A1', 'tracking_type' => TrackingType::Lot->value]);
        $this->serialProduct = Product::factory()->create(['code' => 'VT-S1', 'tracking_type' => TrackingType::LotAndSerial->value]);
    }

    public function test_stock_movements_index_filters_by_type_status_search_and_sorts(): void
    {
        $lot = Lot::create(['product_id' => $this->lotProduct->id, 'lot_code' => 'LO1', 'lot_number' => 1]);
        Stock::create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->lotProduct->id,
            'lot_id' => $lot->id,
            'current_location_id' => $this->locA->id,
            'quantity' => 50,
            'reserved_qty' => 0,
        ]);

        $receipt = app(StockReceiptService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'code' => 'NK-TEST-0001',
            'receipt_date' => now()->toDateString(),
            'note' => 'Nhập đầu kỳ',
        ], [[
            'product_id' => $this->lotProduct->id,
            'uom_id' => $this->lotProduct->uom_id,
            'expected_qty' => 10,
            'actual_qty' => 10,
            'location_id' => $this->locA->id,
            'receiver_id' => $this->employee->id,
            'lot_number' => '1',
        ]]);
        app(StockReceiptService::class)->approve($receipt);

        $issue = app(StockIssueService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'code' => 'XK-TEST-0001',
            'issue_date' => now()->toDateString(),
            'note' => 'Xuất sản xuất',
        ], [[
            'product_id' => $this->lotProduct->id,
            'uom_id' => $this->lotProduct->uom_id,
            'expected_qty' => 5,
            'actual_qty' => 5,
            'location_id' => $this->locA->id,
            'receiver_id' => $this->employee->id,
            'lot_number' => '1',
        ]]);

        $this->get(route('stock-movements.index'))
            ->assertOk()
            ->assertSee($receipt->code)
            ->assertSee($issue->code);

        $this->get(route('stock-movements.index', ['movement_type' => 'receipt']))
            ->assertOk()
            ->assertSee($receipt->code)
            ->assertDontSee($issue->code);

        $this->get(route('stock-movements.index', ['movement_type' => 'issue']))
            ->assertOk()
            ->assertSee($issue->code)
            ->assertDontSee($receipt->code);

        $this->get(route('stock-movements.index', ['status' => DocumentStatus::Draft->value]))
            ->assertOk()
            ->assertSee($issue->code)
            ->assertDontSee($receipt->code);

        $this->get(route('stock-movements.index', ['search' => 'NK-TEST', 'sort' => 'code', 'dir' => 'asc']))
            ->assertOk()
            ->assertSee($receipt->code)
            ->assertDontSee($issue->code);
    }

    public function test_receipt_create_prefills_matched_products_from_stock_in_request(): void
    {
        $inReq = app(StockInRequestService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'note' => 'YCN prefill',
        ], [
            [
                'product_code' => $this->lotProduct->code,
                'product_name' => $this->lotProduct->name,
                'quantity' => 12,
                'lot_number' => '5',
                'received_date' => now()->toDateString(),
            ],
            [
                'product_code' => 'VT-CHUA-TON-TAI',
                'product_name' => 'Vật tư mới',
                'quantity' => 3,
                'received_date' => now()->toDateString(),
            ],
        ]);
        app(StockInRequestService::class)->complete($inReq);

        $this->get(route('receipts.create', ['stock_in_request_id' => $inReq->id]))
            ->assertOk()
            ->assertViewHas('prefillStockInRequestId', $inReq->id)
            ->assertViewHas('prefillLines', function (array $lines) {
                return count($lines) === 1
                    && $lines[0]['product_id'] === $this->lotProduct->id
                    && (float) $lines[0]['expected_qty'] === 12.0
                    && (int) $lines[0]['lot_number'] === 5;
            });
    }

    public function test_issue_stock_locations_ajax_handles_serial_own_reserved_without_multiplying(): void
    {
        $lot = Lot::create(['product_id' => $this->serialProduct->id, 'lot_code' => 'LO10', 'lot_number' => 10]);

        foreach (['S01', 'S02', 'S03'] as $snCode) {
            $sn = Serial::create([
                'product_id' => $this->serialProduct->id,
                'lot_id' => $lot->id,
                'serial_number' => $snCode,
                'status' => LotSerialStatus::InStock->value,
            ]);

            Stock::create([
                'warehouse_id' => $this->warehouse->id,
                'product_id' => $this->serialProduct->id,
                'lot_id' => $lot->id,
                'serial_id' => $sn->id,
                'current_location_id' => $this->locA->id,
                'quantity' => 1,
                'reserved_qty' => 0,
                'status' => LotSerialStatus::InStock->value,
            ]);
        }

        $draftIssue = app(StockIssueService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'issue_date' => now()->toDateString(),
        ], [[
            'product_id' => $this->serialProduct->id,
            'uom_id' => $this->serialProduct->uom_id,
            'expected_qty' => 1,
            'actual_qty' => 1,
            'location_id' => $this->locA->id,
            'receiver_id' => $this->employee->id,
            'lot_number' => '10',
            'serial_numbers' => 'S01',
        ]]);

        $forNew = $this->getJson(route('issues.stock-locations', $this->serialProduct))
            ->assertOk()
            ->json();
        $this->assertNotEmpty($forNew);
        $this->assertEquals(2.0, (float) $forNew[0]['available_qty']);

        $forEdit = $this->getJson(route('issues.stock-locations', ['product' => $this->serialProduct->id, 'issue_id' => $draftIssue->id]))
            ->assertOk()
            ->json();
        $this->assertNotEmpty($forEdit);
        $this->assertEquals(3.0, (float) $forEdit[0]['available_qty']);
    }

    public function test_issue_create_prefills_lot_serial_location_and_sn_from_stock_out_request(): void
    {
        $sn = Sn::factory()->create(['code' => 'DA-PREFILL', 'name' => 'Dự án Prefill']);
        $lot = Lot::create(['product_id' => $this->serialProduct->id, 'lot_code' => 'LO12', 'lot_number' => 12]);

        foreach (['SER-A', 'SER-B'] as $code) {
            $serial = Serial::create([
                'product_id' => $this->serialProduct->id,
                'lot_id' => $lot->id,
                'serial_number' => $code,
                'status' => LotSerialStatus::InStock->value,
            ]);

            Stock::create([
                'warehouse_id' => $this->warehouse->id,
                'product_id' => $this->serialProduct->id,
                'lot_id' => $lot->id,
                'serial_id' => $serial->id,
                'current_location_id' => $this->locA->id,
                'quantity' => 1,
                'reserved_qty' => 0,
                'status' => LotSerialStatus::InStock->value,
            ]);
        }

        $outReq = app(StockOutRequestService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'request_date' => now()->toDateString(),
            'note' => 'YCX prefill',
        ], [[
            'issue_date' => now()->toDateString(),
            'product_code' => $this->serialProduct->code,
            'product_name' => $this->serialProduct->name,
            'uom_name' => $this->serialProduct->uom->name,
            'quantity' => 2,
            'actual_qty' => 2,
            'receiver_id' => $this->employee->id,
            'sn_code' => $sn->code,
            'lot_number' => 12,
            'serial_number' => 'SER-A SER-B',
            'note' => 'Xuất lắp ráp',
        ]]);
        app(StockOutRequestService::class)->complete($outReq);

        $this->get(route('issues.create', ['stock_out_request_id' => $outReq->id]))
            ->assertOk()
            ->assertViewHas('prefillLines', function (array $lines) use ($lot, $sn) {
                return count($lines) === 1
                    && $lines[0]['product_id'] === $this->serialProduct->id
                    && (float) $lines[0]['expected_qty'] === 2.0
                    && (float) $lines[0]['actual_qty'] === 2.0
                    && $lines[0]['location_id'] === $this->locA->id
                    && $lines[0]['receiver_id'] === $this->employee->id
                    && $lines[0]['sn_id'] === $sn->id
                    && $lines[0]['lot_id'] === $lot->id
                    && $lines[0]['lot_number'] === '12'
                    && $lines[0]['serial_numbers'] === 'SER-A SER-B'
                    && $lines[0]['note'] === 'Xuất lắp ráp';
            });
    }

    public function test_issue_stock_locations_sorts_lots_by_fifo_fefo_and_designated(): void
    {

        $fifoProduct = Product::factory()->create([
            'code' => 'VT-FIFO',
            'tracking_type' => TrackingType::Lot->value,
            'stock_rotation' => StockRotation::FIFO->value,
        ]);
        $lotNew = Lot::create(['product_id' => $fifoProduct->id, 'lot_code' => 'LO1', 'lot_number' => 1, 'received_date' => '2026-12-20']);
        $lotOld = Lot::create(['product_id' => $fifoProduct->id, 'lot_code' => 'LO2', 'lot_number' => 2, 'received_date' => '2026-12-05']);
        foreach ([$lotNew, $lotOld] as $l) {
            Stock::create([
                'warehouse_id' => $this->warehouse->id, 'product_id' => $fifoProduct->id,
                'lot_id' => $l->id, 'current_location_id' => $this->locA->id, 'quantity' => 5, 'reserved_qty' => 0,
            ]);
        }

        $fifoRows = $this->getJson(route('issues.stock-locations', $fifoProduct))->assertOk()->json();
        $this->assertSame([2, 1], array_column($fifoRows, 'lot_number'));
        $this->assertSame('2026-12-05', $fifoRows[0]['received_date']);
        $this->assertSame(StockRotation::FIFO->value, $fifoRows[0]['stock_rotation']);

        $fefoProduct = Product::factory()->create([
            'code' => 'VT-FEFO',
            'tracking_type' => TrackingType::Lot->value,
            'stock_rotation' => StockRotation::FEFO->value,
        ]);
        $lotLater = Lot::create(['product_id' => $fefoProduct->id, 'lot_code' => 'LO1', 'lot_number' => 1, 'expiry_date' => '2027-06-01']);
        $lotSoon = Lot::create(['product_id' => $fefoProduct->id, 'lot_code' => 'LO2', 'lot_number' => 2, 'expiry_date' => '2027-01-15']);
        foreach ([$lotLater, $lotSoon] as $l) {
            Stock::create([
                'warehouse_id' => $this->warehouse->id, 'product_id' => $fefoProduct->id,
                'lot_id' => $l->id, 'current_location_id' => $this->locA->id, 'quantity' => 5, 'reserved_qty' => 0,
            ]);
        }

        $fefoRows = $this->getJson(route('issues.stock-locations', $fefoProduct))->assertOk()->json();
        $this->assertSame([2, 1], array_column($fefoRows, 'lot_number'));
        $this->assertSame('2027-01-15', $fefoRows[0]['expiry_date']);
        $this->assertSame(StockRotation::FEFO->value, $fefoRows[0]['stock_rotation']);
    }
}
