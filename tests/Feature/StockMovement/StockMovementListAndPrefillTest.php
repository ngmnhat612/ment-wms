<?php

namespace Tests\Feature\StockMovement;

use App\Enums\DocumentStatus;
use App\Enums\LotSerialStatus;
use App\Enums\TrackingType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use App\Services\StockRequest\StockInRequestService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

/**
 * Luồng danh sách gộp Nhập/Xuất (lọc & sắp xếp), prefill Phiếu nhập từ Yêu cầu nhập,
 * và AJAX gợi ý tồn khả dụng khi tạo/sửa Phiếu xuất (gồm cả hàng Lô+Sê-ri & own_reserved).
 */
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

        $this->warehouse     = Warehouse::factory()->create();
        $this->locA          = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->employee      = Employee::factory()->create();
        $this->lotProduct    = Product::factory()->create(['code' => 'VT-A1', 'tracking_type' => TrackingType::Lot->value]);
        $this->serialProduct = Product::factory()->create(['code' => 'VT-S1', 'tracking_type' => TrackingType::LotAndSerial->value]);
    }

    public function test_stock_movements_index_filters_by_type_status_search_and_sorts(): void
    {
        $lot = Lot::create(['product_id' => $this->lotProduct->id, 'lot_code' => 'LO1', 'lot_number' => 1]);
        Stock::create([
            'warehouse_id'        => $this->warehouse->id,
            'product_id'          => $this->lotProduct->id,
            'lot_id'              => $lot->id,
            'current_location_id' => $this->locA->id,
            'quantity'            => 50,
            'reserved_qty'        => 0,
        ]);

        $receipt = app(StockReceiptService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'code'         => 'NK-TEST-0001',
            'receipt_date' => now()->toDateString(),
            'note'         => 'Nhập đầu kỳ',
        ], [[
            'product_id'   => $this->lotProduct->id,
            'uom_id'       => $this->lotProduct->uom_id,
            'expected_qty' => 10,
            'actual_qty'   => 10,
            'location_id'  => $this->locA->id,
            'receiver_id'  => $this->employee->id,
            'lot_number'   => '1',
        ]]);
        app(StockReceiptService::class)->approve($receipt);

        $issue = app(StockIssueService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'code'         => 'XK-TEST-0001',
            'issue_date'   => now()->toDateString(),
            'note'         => 'Xuất sản xuất',
        ], [[
            'product_id'   => $this->lotProduct->id,
            'uom_id'       => $this->lotProduct->uom_id,
            'expected_qty' => 5,
            'actual_qty'   => 5,
            'location_id'  => $this->locA->id,
            'receiver_id'  => $this->employee->id,
            'lot_number'   => '1',
        ]]);

        // Mặc định hiển thị cả 2
        $this->get(route('stock-movements.index'))
            ->assertOk()
            ->assertSee($receipt->code)
            ->assertSee($issue->code);

        // Lọc chỉ phiếu nhập
        $this->get(route('stock-movements.index', ['movement_type' => 'receipt']))
            ->assertOk()
            ->assertSee($receipt->code)
            ->assertDontSee($issue->code);

        // Lọc chỉ phiếu xuất
        $this->get(route('stock-movements.index', ['movement_type' => 'issue']))
            ->assertOk()
            ->assertSee($issue->code)
            ->assertDontSee($receipt->code);

        // Lọc theo trạng thái Nháp -> chỉ thấy phiếu xuất
        $this->get(route('stock-movements.index', ['status' => DocumentStatus::Draft->value]))
            ->assertOk()
            ->assertSee($issue->code)
            ->assertDontSee($receipt->code);

        // Tìm theo mã phiếu + sort
        $this->get(route('stock-movements.index', ['search' => 'NK-TEST', 'sort' => 'code', 'dir' => 'asc']))
            ->assertOk()
            ->assertSee($receipt->code)
            ->assertDontSee($issue->code);
    }

    public function test_receipt_create_prefills_matched_products_from_stock_in_request(): void
    {
        $inReq = app(StockInRequestService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'note'         => 'YCN prefill',
        ], [
            [
                'product_code'  => $this->lotProduct->code,
                'product_name'  => $this->lotProduct->name,
                'quantity'      => 12,
                'lot_number'    => '5',
                'received_date' => now()->toDateString(),
            ],
            [
                'product_code'  => 'VT-CHUA-TON-TAI',
                'product_name'  => 'Vật tư mới',
                'quantity'      => 3,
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
                'product_id'    => $this->serialProduct->id,
                'lot_id'        => $lot->id,
                'serial_number' => $snCode,
                'status'        => LotSerialStatus::InStock->value,
            ]);

            Stock::create([
                'warehouse_id'        => $this->warehouse->id,
                'product_id'          => $this->serialProduct->id,
                'lot_id'              => $lot->id,
                'serial_id'           => $sn->id,
                'current_location_id' => $this->locA->id,
                'quantity'            => 1,
                'reserved_qty'        => 0,
                'status'              => LotSerialStatus::InStock->value,
            ]);
        }

        // Tạo 1 phiếu xuất nháp giữ 1 serial (S01) -> tồn khả dụng cho phiếu khác còn 2
        $draftIssue = app(StockIssueService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'issue_date'   => now()->toDateString(),
        ], [[
            'product_id'     => $this->serialProduct->id,
            'uom_id'         => $this->serialProduct->uom_id,
            'expected_qty'   => 1,
            'actual_qty'     => 1,
            'location_id'    => $this->locA->id,
            'receiver_id'    => $this->employee->id,
            'lot_number'     => '10',
            'serial_numbers' => 'S01',
        ]]);

        // Không truyền issue_id (phiếu mới): nhóm lô có available_qty = 2 (tổng 3 - đang giữ 1)
        $forNew = $this->getJson(route('issues.stock-locations', $this->serialProduct))
            ->assertOk()
            ->json();
        $this->assertNotEmpty($forNew);
        $this->assertEquals(2.0, (float) $forNew[0]['available_qty']);

        // Truyền issue_id (đang sửa chính phiếu nháp): own_reserved=1 chỉ cộng ĐÚNG 1 LẦN -> available_qty = 3 (không phải 5)
        $forEdit = $this->getJson(route('issues.stock-locations', ['product' => $this->serialProduct->id, 'issue_id' => $draftIssue->id]))
            ->assertOk()
            ->json();
        $this->assertNotEmpty($forEdit);
        $this->assertEquals(3.0, (float) $forEdit[0]['available_qty']);
    }
}
