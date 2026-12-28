<?php

namespace Tests\Feature\StockMovement;

use App\Enums\TrackingType;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Sn;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SnAutocompleteAndProjectLedgerTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;

    private Account $admin;
    private Warehouse $warehouse;
    private Location $location;
    private Employee $receiver;
    private Sn $sn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);

        $this->warehouse = Warehouse::factory()->create();
        $this->location  = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->receiver  = Employee::factory()->create();
        $this->sn        = Sn::factory()->create([
            'code'   => 'DA0099',
            'name'   => 'Dự án Tự động hóa',
            'status' => 1,
        ]);
    }

    public function test_receipt_and_issue_create_forms_render_sn_autocomplete(): void
    {
        $receiptRes = $this->get(route('receipts.create'))
            ->assertOk()
            ->assertSee('data-wms-autocomplete', false)
            ->assertSee('DA0099', false);

        $receiptSns = collect($receiptRes->viewData('snsJson'));
        $this->assertTrue(
            $receiptSns->contains(fn ($s) => $s['code'] === 'DA0099' && $s['name'] === 'Dự án Tự động hóa')
        );

        $issueRes = $this->get(route('issues.create'))
            ->assertOk()
            ->assertSee('data-wms-autocomplete', false)
            ->assertSee('DA0099', false);

        $issueSns = collect($issueRes->viewData('snsJson'));
        $this->assertTrue(
            $issueSns->contains(fn ($s) => $s['code'] === 'DA0099' && $s['name'] === 'Dự án Tự động hóa')
        );
    }

    public function test_project_detail_records_receipt_and_issue_only_after_approval(): void
    {
        $product = Product::factory()->create([
            'code'          => 'VT-SN-01',
            'name'          => 'Cảm biến áp suất',
            'specification' => '24VDC',
            'tracking_type' => TrackingType::Lot,
        ]);

        // 1. Tạo phiếu nhập (Draft) gắn SN -> chưa hiển thị ở Chi tiết dự án
        $this->post(route('receipts.store'), [
            'warehouse_id' => $this->warehouse->id,
            'code'         => '',
            'receipt_date' => '2026-12-20',
            'note'         => 'Nhập cho dự án',
            'lines'        => [[
                'product_id'   => $product->id,
                'uom_id'       => $product->uom_id,
                'expected_qty' => 10,
                'actual_qty'   => 10,
                'location_id'  => $this->location->id,
                'receiver_id'  => $this->receiver->id,
                'sn_id'        => $this->sn->id,
                'lot_number'   => '5',
                'note'         => 'Nhập lắp tủ điện',
            ]],
        ])->assertSessionHasNoErrors();

        $receipt = StockReceipt::query()->latest('id')->firstOrFail();

        $this->get(route('master.sn.show', $this->sn))
            ->assertOk()
            ->assertDontSee('VT-SN-01')
            ->assertSee('Chưa có vật tư Nhập/Xuất nào cho dự án này.');

        // 2. Duyệt phiếu nhập -> hiển thị ở Chi tiết dự án
        $this->post(route('receipts.approve', $receipt), [
            'lock_version' => $receipt->lock_version,
        ])->assertSessionHasNoErrors();

        $this->get(route('master.sn.show', $this->sn))
            ->assertOk()
            ->assertDontSee('Thông tin dự án')
            ->assertSee($receipt->code)
            ->assertSee('VT-SN-01')
            ->assertSee('Cảm biến áp suất')
            ->assertSee('24VDC')
            ->assertSee($this->receiver->name)
            ->assertSee($this->receiver->code)
            ->assertSee('Nhập lắp tủ điện')
            ->assertSee('Nhập');

        // 3. Tạo phiếu xuất (Draft) gắn SN -> chưa hiển thị dòng Xuất ở Chi tiết dự án
        $this->post(route('issues.store'), [
            'warehouse_id' => $this->warehouse->id,
            'code'         => '',
            'issue_date'   => '2026-12-22',
            'note'         => 'Xuất cho dự án',
            'lines'        => [[
                'product_id'   => $product->id,
                'uom_id'       => $product->uom_id,
                'expected_qty' => 4,
                'actual_qty'   => 4,
                'location_id'  => $this->location->id,
                'receiver_id'  => $this->receiver->id,
                'sn_id'        => $this->sn->id,
                'lot_number'   => '5',
                'note'         => 'Xuất chạy thử nghiệm',
            ]],
        ])->assertSessionHasNoErrors();

        $issue = StockIssue::query()->latest('id')->firstOrFail();

        $this->get(route('master.sn.show', $this->sn))
            ->assertOk()
            ->assertDontSee('Xuất chạy thử nghiệm');

        // 4. Duyệt phiếu xuất -> hiển thị cả Nhập và Xuất cùng số Lô ở Chi tiết dự án
        $this->post(route('issues.complete', $issue), [
            'lock_version' => $issue->lock_version,
        ])->assertSessionHasNoErrors();

        $issueDetail = $issue->details()->firstOrFail();
        $this->assertSame(5, (int) $issueDetail->lot_number_snapshot);

        $response = $this->get(route('master.sn.show', $this->sn));
        $response->assertOk()
            ->assertSee('Nhập lắp tủ điện')
            ->assertSee('Xuất chạy thử nghiệm');

        $ledgers = $response->viewData('ledgers');
        $this->assertCount(2, $ledgers);

        $issueRow = collect($ledgers->items())->firstWhere('direction', 'out');
        $this->assertNotNull($issueRow);
        $this->assertSame('5', (string) $issueRow->lot_number);
        $this->assertSame('Xuất chạy thử nghiệm', $issueRow->purpose);
    }

    public function test_project_detail_records_serial_numbers_and_supports_union_filters(): void
    {
        $product = Product::factory()->create([
            'code'          => 'VT-SER-02',
            'name'          => 'Bộ điều khiển PLC',
            'tracking_type' => TrackingType::LotAndSerial,
        ]);

        // Nhập 2 serial
        $this->post(route('receipts.store'), [
            'warehouse_id' => $this->warehouse->id,
            'code'         => '',
            'receipt_date' => '2026-12-10',
            'lines'        => [[
                'product_id'     => $product->id,
                'uom_id'         => $product->uom_id,
                'expected_qty'   => 2,
                'actual_qty'     => 2,
                'location_id'    => $this->location->id,
                'receiver_id'    => $this->receiver->id,
                'sn_id'          => $this->sn->id,
                'lot_number'     => '7',
                'serial_numbers' => 'PLC-001 PLC-002',
                'note'           => 'Nhập PLC',
            ]],
        ])->assertSessionHasNoErrors();

        $receipt = StockReceipt::query()->latest('id')->firstOrFail();
        $this->post(route('receipts.approve', $receipt), [
            'lock_version' => $receipt->lock_version,
        ])->assertSessionHasNoErrors();

        // Xuất 1 serial
        $this->post(route('issues.store'), [
            'warehouse_id' => $this->warehouse->id,
            'code'         => '',
            'issue_date'   => '2026-12-15',
            'lines'        => [[
                'product_id'     => $product->id,
                'uom_id'         => $product->uom_id,
                'expected_qty'   => 1,
                'actual_qty'     => 1,
                'location_id'    => $this->location->id,
                'receiver_id'    => $this->receiver->id,
                'sn_id'          => $this->sn->id,
                'lot_number'     => '7',
                'serial_numbers' => 'PLC-001',
                'note'           => 'Xuất PLC lắp máy',
            ]],
        ])->assertSessionHasNoErrors();

        $issue = StockIssue::query()->latest('id')->firstOrFail();
        $this->post(route('issues.complete', $issue), [
            'lock_version' => $issue->lock_version,
        ])->assertSessionHasNoErrors();

        // Lọc theo search + date range trên cả 2 nhánh UNION (kiểm chứng fromSub binding order)
        $filtered = $this->get(route('master.sn.show', [
            'sn'        => $this->sn,
            'search'    => 'PLC-001',
            'date_from' => '2026-12-12',
            'date_to'   => '2026-12-20',
        ]));

        $filtered->assertOk()
            ->assertSee('Xem chi tiết Sê-ri')
            ->assertSee('Xuất PLC lắp máy')
            ->assertDontSee('Nhập PLC');

        $rows = $filtered->viewData('ledgers');
        $this->assertCount(1, $rows);
        $this->assertSame('out', $rows->first()->direction);
        $this->assertSame('7', (string) $rows->first()->lot_number);
        $this->assertSame(1, (int) $rows->first()->serial_count);

        // Kiểm tra AJAX endpoint Xem chi tiết Sê-ri cho dòng nhập (2 serial) và dòng xuất (1 serial)
        $receiptLineId = $receipt->lines()->firstOrFail()->id;
        $this->getJson(route('master.sn.serials', [
            'sn'        => $this->sn,
            'direction' => 'in',
            'line_id'   => $receiptLineId,
        ]))
            ->assertOk()
            ->assertJsonPath('product_code', 'VT-SER-02')
            ->assertJsonPath('lot_number', 7)
            ->assertJsonCount(2, 'serials')
            ->assertJsonPath('serials.0.serial_number', 'PLC-001')
            ->assertJsonPath('serials.1.serial_number', 'PLC-002');

        $issueLineId = $issue->lines()->firstOrFail()->id;
        $this->getJson(route('master.sn.serials', [
            'sn'        => $this->sn,
            'direction' => 'out',
            'line_id'   => $issueLineId,
        ]))
            ->assertOk()
            ->assertJsonPath('product_code', 'VT-SER-02')
            ->assertJsonPath('lot_number', 7)
            ->assertJsonCount(1, 'serials')
            ->assertJsonPath('serials.0.serial_number', 'PLC-001');
    }

    public function test_cancelled_receipt_and_issue_do_not_appear_in_project_detail(): void
    {
        $product = Product::factory()->create([
            'code'          => 'VT-CANCEL-03',
            'tracking_type' => TrackingType::Lot,
        ]);

        $this->post(route('receipts.store'), [
            'warehouse_id' => $this->warehouse->id,
            'code'         => '',
            'receipt_date' => '2026-12-18',
            'lines'        => [[
                'product_id'   => $product->id,
                'uom_id'       => $product->uom_id,
                'expected_qty' => 5,
                'actual_qty'   => 5,
                'location_id'  => $this->location->id,
                'receiver_id'  => $this->receiver->id,
                'sn_id'        => $this->sn->id,
                'lot_number'   => '9',
                'note'         => 'Phiếu sẽ hủy',
            ]],
        ])->assertSessionHasNoErrors();

        $receipt = StockReceipt::query()->latest('id')->firstOrFail();
        $this->post(route('receipts.cancel', $receipt), [
            'lock_version' => $receipt->lock_version,
        ])->assertSessionHasNoErrors();

        $this->get(route('master.sn.show', $this->sn))
            ->assertOk()
            ->assertDontSee('VT-CANCEL-03')
            ->assertDontSee('Phiếu sẽ hủy');
    }
}
