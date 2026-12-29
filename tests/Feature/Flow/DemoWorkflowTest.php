<?php

namespace Tests\Feature\Flow;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckStatus;
use App\Models\Master\Account;
use App\Models\Master\Product;
use App\Models\Master\PutawayRule;
use App\Models\Master\Sn;
use App\Models\Master\Uom;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoWorkflowSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private Account $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
        $this->admin = Account::where('username', 'admin@warehouse.local')->firstOrFail();
    }

    public function test_demo_workflow_seeder_is_idempotent(): void
    {
        $tables = [
            'putaway_rules', 'stock_in_request', 'stock_out_request',
            'stock_receipt', 'stock_issue', 'inventory_check', 'stock_adjustment',
        ];
        $before = collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()]);

        $this->seed(DatabaseSeeder::class);

        foreach ($before as $table => $count) {
            $this->assertSame($count, DB::table($table)->count(), "Bảng {$table} bị nhân bản khi seed lại");
        }
    }

    public function test_putaway_priority_and_fifo_fefo_lot_ordering_on_demo_data(): void
    {
        $this->actingAs($this->admin);

        $this->assertGreaterThanOrEqual(3, PutawayRule::count());

        $receiptForm = $this->get(route('receipts.create'))->assertOk();
        $productsJson = collect($receiptForm->viewData('productsJson'))->keyBy('code');
        $vt1 = DB::table('locations')->where('code', 'VT0001')->value('id');
        $vt2 = DB::table('locations')->where('code', 'VT0002')->value('id');

        $this->assertSame((int) $vt1, (int) $productsJson['DEMO-DUOIMIN']['suggested_location_id']);
        $this->assertSame((int) $vt2, (int) $productsJson['DEMO-SERIAL']['suggested_location_id']);

        $pFifo = Product::where('code', 'DEMO-FIFO')->firstOrFail();
        $fifoLots = $this->getJson(route('stock-out-requests.stock-lots', $pFifo))->assertOk()->json();
        $this->assertSame(1, (int) $fifoLots[0]['lot_number']);
        $this->assertSame(2, (int) $fifoLots[1]['lot_number']);
        $this->assertNotEmpty($fifoLots[0]['received_date']);

        $pCandate = Product::where('code', 'DEMO-CANDATE')->firstOrFail();
        $fefoLots = $this->getJson(route('stock-out-requests.stock-lots', $pCandate))->assertOk()->json();
        $expiries = array_column($fefoLots, 'expiry_date');
        $sorted = $expiries;
        sort($sorted);
        $this->assertSame($sorted, $expiries);
    }

    public function test_stock_in_request_draft_with_new_product_completes_and_creates_product_and_uom(): void
    {
        $this->actingAs($this->admin);

        $draftIn = StockInRequest::where('note', 'like', DemoWorkflowSeeder::MARKER.'%')
            ->where('status', DocumentStatus::Draft)
            ->firstOrFail();

        $this->assertNull(Product::where('code', 'DEMO-NEW-01')->first());

        $this->post(route('stock-in-requests.complete', $draftIn), ['lock_version' => $draftIn->lock_version])
            ->assertRedirect(route('stock-in-requests.show', $draftIn));

        $this->assertSame(DocumentStatus::Completed, $draftIn->fresh()->status);

        $newProduct = Product::where('code', 'DEMO-NEW-01')->first();
        $this->assertNotNull($newProduct);
        $this->assertNull($newProduct->category_id);
        $this->assertNotNull(Uom::where('name', 'Bộ')->first());
    }

    public function test_stock_out_request_completed_prefills_issue_form_with_lot_serial_and_project(): void
    {
        $this->actingAs($this->admin);

        $completedOut = StockOutRequest::where('note', 'like', DemoWorkflowSeeder::MARKER.'%')
            ->where('status', DocumentStatus::Completed)
            ->firstOrFail();

        $response = $this->get(route('issues.create', ['stock_out_request_id' => $completedOut->id]))->assertOk();
        $prefill = $response->viewData('prefillLines');

        $this->assertCount(2, $prefill);
        $this->assertSame('DEMO-SN001', $prefill[0]['serial_numbers']);
        $this->assertNotEmpty($prefill[0]['lot_number']);
        $this->assertNotEmpty($prefill[0]['location_id']);
        $this->assertNotEmpty($prefill[0]['sn_id']);
    }

    public function test_project_detail_ledger_print_slips_and_stocktake_adjustment_exist(): void
    {
        $this->actingAs($this->admin);

        $snCk = Sn::where('code', 'Kho_CK')->firstOrFail();
        $this->get(route('master.sn.show', $snCk))
            ->assertOk()
            ->assertSee('DEMO-FIFO')
            ->assertSee('DEMO-SERIAL');

        $draftReceipt = StockReceipt::where('note', 'like', DemoWorkflowSeeder::MARKER.'%')
            ->where('status', DocumentStatus::Draft)
            ->firstOrFail();
        $draftIssue = StockIssue::where('note', 'like', DemoWorkflowSeeder::MARKER.'%')
            ->where('status', DocumentStatus::Draft)
            ->firstOrFail();

        $this->get(route('receipts.print', $draftReceipt))->assertOk()->assertSee($draftReceipt->code);
        $this->get(route('issues.print', $draftIssue))->assertOk()->assertSee($draftIssue->code);

        $this->assertTrue(InventoryCheck::where('status', InventoryCheckStatus::Adjusting)->exists());
        $this->assertTrue(InventoryCheck::where('status', InventoryCheckStatus::Completed)->exists());
        $this->assertTrue(StockAdjustment::where('status', DocumentStatus::Completed)->exists());

        // NV Kho được in phiếu kiểm kê; NV bộ phận khác bị chặn 403
        $check = InventoryCheck::firstOrFail();
        $khoStaff = Account::where('username', 'employee@warehouse.local')->firstOrFail();
        $electricStaff = Account::where('username', 'electricemployee@warehouse.local')->firstOrFail();

        $this->actingAs($khoStaff)->get(route('stocktakes.print', $check))
            ->assertOk()
            ->assertSee('Phiếu kiểm kê')
            ->assertSee($check->code);
        $this->actingAs($electricStaff)->get(route('stocktakes.print', $check))->assertForbidden();
    }

    public function test_non_warehouse_staff_can_view_inventory_and_admin_can_export_all_reports(): void
    {

        $electricStaff = Account::where('username', 'electricemployee@warehouse.local')->firstOrFail();
        $this->actingAs($electricStaff)->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('DEMO-FIFO')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $this->actingAs($this->admin);
        $this->get(route('inventory.ledger.export'))->assertOk();
        $this->get(route('reports.export'))->assertOk();
        $this->get(route('reports.pdf'))->assertOk();

        foreach (['below_min', 'slow_moving', 'near_expiry'] as $alert) {
            $this->get(route("reports.alerts.{$alert}.export"))->assertOk();
            $this->get(route("reports.alerts.{$alert}.pdf"))->assertOk();
        }
    }
}
