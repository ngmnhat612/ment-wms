<?php

namespace Tests\Feature\Inventory;

use App\Enums\DocumentStatus;
use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Services\Inventory\StockLedgerService;
use App\Services\Inventory\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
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
        $this->assertMatchesRegularExpression('/^CN-\d{12}-[A-F0-9]{4}$/', $out->reference_code);
        $this->assertSame($out->reference_code, $in->reference_code);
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

    public function test_list_page_shows_transfers_without_counterpart_arrow_and_detail_route_removed(): void
    {
        $this->withoutVite();
        $this->receive($this->a, 1.5);
        $this->relocate();

        $out = $this->transfers()->firstWhere('direction', LedgerDirection::Out);

        // Trang chi tiết /inventory/ledger/{id} đã bị gỡ bỏ.
        $this->get('/inventory/ledger/' . $out->id)->assertNotFound();

        $this->get(route('inventory.ledger', [
            'warehouse_id'     => $this->warehouse->id,
            'transaction_type' => LedgerTransactionType::Transfer->value,
        ]))
            ->assertOk()
            ->assertSee('Chuyển vị trí')
            ->assertSee('Ghi chú')
            ->assertDontSee('Lý do / ghi chú')
            ->assertDontSee("→ {$this->b->name} ({$this->b->code})")
            ->assertDontSee("← {$this->a->name} ({$this->a->code})");
    }

    public function test_document_links_permissions_relocate_plain_text_and_direction_ignored(): void
    {
        $this->withoutVite();
        $now = now()->format('Y-m-d H:i:s');

        $checkId = DB::table('inventory_check')->insertGetId([
            'code'         => 'KK-TEST-01',
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => 1,
            'check_type'   => 1,
            'check_date'   => now()->toDateString(),
            'status'       => 3,
            'created_by'   => auth()->id(),
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        $adjustmentId = DB::table('stock_adjustment')->insertGetId([
            'code'            => 'DC-TEST-01',
            'warehouse_id'    => $this->warehouse->id,
            'check_id'        => $checkId,
            'adjustment_date' => now()->toDateString(),
            'status'          => DocumentStatus::Completed->value,
            'created_by'      => auth()->id(),
            'created_at'      => $now,
            'updated_at'      => $now,
        ]);

        // 1) Phiếu nhập, 2) Phiếu xuất, 3) Phiếu điều chỉnh, 4) Chuyển nhanh mới CN-, 5) Chuyển nhanh cũ CV-
        $entries = [
            ['type' => LedgerTransactionType::Receipt->value, 'dir' => 1, 'ref_id' => 101, 'ref_type' => 'stock_receipt', 'code' => 'PN-0001', 'note' => 'Ghi chú phiếu nhập dài'],
            ['type' => LedgerTransactionType::Issue->value, 'dir' => 2, 'ref_id' => 202, 'ref_type' => 'stock_issue', 'code' => 'PX-0001', 'note' => null],
            ['type' => LedgerTransactionType::Adjust->value, 'dir' => 1, 'ref_id' => $adjustmentId, 'ref_type' => 'stock_adjustment', 'code' => 'DC-TEST-01', 'note' => null],
            ['type' => LedgerTransactionType::Transfer->value, 'dir' => 2, 'ref_id' => null, 'ref_type' => 'stock_relocate', 'code' => 'CN-261226120000-ABCD', 'note' => null],
            ['type' => LedgerTransactionType::Transfer->value, 'dir' => 2, 'ref_id' => null, 'ref_type' => 'stock_relocate', 'code' => 'CV-261220120000-EF12', 'note' => null],
        ];

        foreach ($entries as $e) {
            StockLedger::create([
                'warehouse_id'     => $this->warehouse->id,
                'product_id'       => $this->product->id,
                'location_id'      => $this->a->id,
                'transaction_type' => $e['type'],
                'direction'        => $e['dir'],
                'quantity'         => 1,
                'balance_after'    => 1,
                'reference_id'     => $e['ref_id'],
                'reference_type'   => $e['ref_type'],
                'reference_code'   => $e['code'],
                'transaction_date' => $now,
                'note'             => $e['note'],
            ]);
        }

        $receiptUrl    = route('receipts.show', 101);
        $issueUrl      = route('issues.show', 202);
        $adjustmentUrl = route('stocktakes.adjustment.show', [$checkId, $adjustmentId]);

        // Người có đủ quyền xem phiếu gốc: thấy link cho cả 3 loại phiếu, còn CN- và CV- không có link.
        // Tham số direction trên URL không gây lỗi và không lọc bỏ dòng nào.
        $response = $this->get(route('inventory.ledger', ['direction' => 2]))
            ->assertOk()
            ->assertSee('href="' . $receiptUrl . '"', false)
            ->assertSee('href="' . $issueUrl . '"', false)
            ->assertSee('href="' . $adjustmentUrl . '"', false)
            ->assertSee('PN-0001')
            ->assertSee('PX-0001')
            ->assertSee('DC-TEST-01')
            ->assertSee('CN-261226120000-ABCD')
            ->assertSee('CV-261220120000-EF12')
            ->assertSee('Ghi chú phiếu nhập dài')
            ->assertDontSee('name="direction"', false)
            ->assertDontSee('Mã GD');

        $html = $response->getContent();
        $this->assertDoesNotMatchRegularExpression('/<a[^>]+>[^<]*<code[^>]*>CN-261226120000-ABCD<\/code>/s', $html);
        $this->assertDoesNotMatchRegularExpression('/<a[^>]+>[^<]*<code[^>]*>CV-261220120000-EF12<\/code>/s', $html);

        // Chỉ có 1 kho → cột Kho ẩn.
        $this->assertStringNotContainsString('<th class="col-md">Kho</th>', $html);

        // Thêm kho thứ 2 → cột Kho hiện.
        Warehouse::factory()->create();
        $this->get(route('inventory.ledger'))
            ->assertOk()
            ->assertSee('<th class="col-md">Kho</th>', false);

        // Tài khoản chỉ có ledger.view, bị từ chối quyền xem phiếu đích → cả 3 mã phiếu đều hiện chữ thường, không có link.
        $viewerOnly = $this->memberOf('Kinh doanh', 'Nhân viên');
        DB::table('account_permission_overrides')->insert([
            ['account_id' => $viewerOnly->id, 'permission_id' => Permission::findByName('ledger.view')->id, 'effect' => 'allow'],
            ['account_id' => $viewerOnly->id, 'permission_id' => Permission::findByName('receipt.view')->id, 'effect' => 'deny'],
            ['account_id' => $viewerOnly->id, 'permission_id' => Permission::findByName('issue.view')->id, 'effect' => 'deny'],
            ['account_id' => $viewerOnly->id, 'permission_id' => Permission::findByName('adjustment.view')->id, 'effect' => 'deny'],
        ]);

        $this->actingAs($viewerOnly)
            ->get(route('inventory.ledger'))
            ->assertOk()
            ->assertSee('PN-0001')
            ->assertSee('PX-0001')
            ->assertSee('DC-TEST-01')
            ->assertDontSee('href="' . $receiptUrl . '"', false)
            ->assertDontSee('href="' . $issueUrl . '"', false)
            ->assertDontSee('href="' . $adjustmentUrl . '"', false);
    }

    public function test_serial_entries_are_grouped_on_screen_and_modal_endpoint_returns_all_serials(): void
    {
        $this->withoutVite();

        $serials = collect(['SN-001', 'SN-002', 'SN-003'])->map(fn ($sn) => Serial::create([
            'product_id'    => $this->product->id,
            'lot_id'        => $this->lot->id,
            'serial_number' => $sn,
            'status'        => 1,
        ]));

        foreach ($serials as $serial) {
            app(StockService::class)->increase([
                'warehouse_id'     => $this->warehouse->id,
                'product_id'       => $this->product->id,
                'location_id'      => $this->a->id,
                'lot_id'           => $this->lot->id,
                'serial_id'        => $serial->id,
                'quantity'         => 1,
                'transaction_type' => StockService::TYPE_RECEIPT,
                'reference_id'     => 77,
                'reference_type'   => 'stock_receipt',
                'reference_code'   => 'PN-SERIAL-01',
            ]);
        }

        // Chuyển nhanh cả lô 3 sê-ri sang vị trí b → 6 dòng gốc nhưng gộp còn 2 dòng chuyển + 1 dòng nhập = 3 dòng hiển thị.
        $this->relocate();

        $list = app(StockLedgerService::class)->getLedgerList(['warehouse_id' => $this->warehouse->id]);
        $this->assertSame(3, $list['ledgers']->total());

        $receiptRow = $list['ledgers']->getCollection()->firstWhere('reference_code', 'PN-SERIAL-01');
        $this->assertNotNull($receiptRow);
        $this->assertSame(3, (int) $receiptRow->serial_count);
        $this->assertEquals(3.0, (float) $receiptRow->quantity);
        $this->assertEquals(3.0, (float) $receiptRow->balance_after);

        // Màn hình hiển thị nút Xem chi tiết Sê-ri ở cột Thao tác với đường dẫn AJAX mở modal.
        $this->get(route('inventory.ledger', ['warehouse_id' => $this->warehouse->id]))
            ->assertOk()
            ->assertSee('title="Xem chi tiết Sê-ri"', false)
            ->assertSee(route('inventory.ledger.serials', $receiptRow->id), false);

        // Endpoint AJAX trả đủ 3 sê-ri theo thứ tự.
        $this->getJson(route('inventory.ledger.serials', $receiptRow->id))
            ->assertOk()
            ->assertJsonPath('reference_code', 'PN-SERIAL-01')
            ->assertJsonPath('total', 3)
            ->assertJsonPath('serials.0.serial_number', 'SN-001')
            ->assertJsonPath('serials.1.serial_number', 'SN-002')
            ->assertJsonPath('serials.2.serial_number', 'SN-003');

        // File xuất Excel vẫn giữ nguyên chi tiết từng sê-ri (9 dòng: 3 nhập + 3 ra + 3 vào).
        $export = app(StockLedgerService::class)->makeExport(['warehouse_id' => $this->warehouse->id]);
        $this->assertSame(9, $export->query()->count());

        // Thiếu quyền ledger.view bị chặn 403 khi gọi endpoint serials.
        $noPerm = $this->memberOf('Kinh doanh', 'Nhân viên');
        $this->actingAs($noPerm)
            ->getJson(route('inventory.ledger.serials', $receiptRow->id))
            ->assertForbidden();
    }
}
