<?php

namespace Tests\Feature\Permission;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Sn;
use App\Models\Master\Warehouse;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Services\Permission\PermissionOverrideService;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use App\Services\Stocktake\InventoryCheckService;
use App\Services\Stocktake\StockAdjustmentService;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class CrossModuleUiLinkGuardTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private Account $admin;

    private Account $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->viewer = $this->memberOf('Kho', 'Nhân viên');
        (new PermissionCatalogSeeder)->run();
    }

    public function test_receipt_issue_and_movements_hide_linked_request_href_without_stock_request_view(): void
    {
        $warehouse = Warehouse::factory()->create();
        $location = Location::factory()->forWarehouse($warehouse)->create();
        $product = Product::factory()->create();
        $receiver = Employee::factory()->create();

        $inRequest = StockInRequest::create([
            'warehouse_id' => $warehouse->id,
            'code' => 'YCN-GUARD-01',
            'created_by' => $this->admin->id,
            'status' => DocumentStatus::Completed->value,
            'request_date' => now()->toDateString(),
        ]);

        $outRequest = StockOutRequest::create([
            'warehouse_id' => $warehouse->id,
            'code' => 'YCX-GUARD-01',
            'created_by' => $this->admin->id,
            'status' => DocumentStatus::Completed->value,
            'request_date' => now()->toDateString(),
        ]);

        $this->actingAs($this->admin);
        $receipt = app(StockReceiptService::class)->create([
            'warehouse_id' => $warehouse->id,
            'stock_in_request_id' => $inRequest->id,
            'receipt_date' => now()->toDateString(),
        ], [[
            'product_id' => $product->id,
            'uom_id' => $product->uom_id,
            'expected_qty' => 5,
            'actual_qty' => 5,
            'location_id' => $location->id,
            'receiver_id' => $receiver->id,
            'lot_number' => '1',
        ]]);
        app(StockReceiptService::class)->approve($receipt);

        $issue = app(StockIssueService::class)->create([
            'warehouse_id' => $warehouse->id,
            'stock_out_request_id' => $outRequest->id,
            'issue_date' => now()->toDateString(),
        ], [[
            'product_id' => $product->id,
            'uom_id' => $product->uom_id,
            'expected_qty' => 2,
            'actual_qty' => 2,
            'location_id' => $location->id,
            'receiver_id' => $receiver->id,
            'lot_number' => '1',
        ]]);

        app(PermissionOverrideService::class)->apply($this->admin, $this->viewer, [
            'stock_request.view' => 'deny',
            'receipt.view' => 'allow',
            'issue.view' => 'allow',
        ], 'Test cross-module link guard');

        $inHref = 'href="'.route('stock-in-requests.show', $inRequest).'"';
        $outHref = 'href="'.route('stock-out-requests.show', $outRequest).'"';

        $this->actingAs($this->viewer)
            ->get(route('receipts.show', $receipt))
            ->assertOk()
            ->assertSee($inRequest->code)
            ->assertDontSee($inHref, false);

        $this->actingAs($this->viewer)
            ->get(route('issues.show', $issue))
            ->assertOk()
            ->assertSee($outRequest->code)
            ->assertDontSee($outHref, false);

        $this->actingAs($this->viewer)
            ->get(route('stock-movements.index'))
            ->assertOk()
            ->assertSee($inRequest->code)
            ->assertSee($outRequest->code)
            ->assertDontSee($inHref, false)
            ->assertDontSee($outHref, false);
    }

    public function test_sn_detail_hides_receipt_and_issue_hrefs_without_movement_permissions(): void
    {
        $warehouse = Warehouse::factory()->create();
        $location = Location::factory()->forWarehouse($warehouse)->create();
        $product = Product::factory()->create();
        $receiver = Employee::factory()->create();
        $sn = Sn::factory()->create(['code' => 'PRJ_GUARD_01']);

        $this->actingAs($this->admin);
        $receipt = app(StockReceiptService::class)->create([
            'warehouse_id' => $warehouse->id,
            'receipt_date' => now()->toDateString(),
        ], [[
            'product_id' => $product->id,
            'uom_id' => $product->uom_id,
            'expected_qty' => 4,
            'actual_qty' => 4,
            'location_id' => $location->id,
            'receiver_id' => $receiver->id,
            'sn_id' => $sn->id,
            'lot_number' => '1',
        ]]);
        app(StockReceiptService::class)->approve($receipt);

        app(PermissionOverrideService::class)->apply($this->admin, $this->viewer, [
            'project.view' => 'allow',
            'receipt.view' => 'deny',
            'issue.view' => 'deny',
        ], 'Test SN link guard');

        $receiptHref = 'href="'.route('receipts.show', $receipt).'"';

        $this->actingAs($this->viewer)
            ->get(route('master.sn.show', $sn))
            ->assertOk()
            ->assertSee($receipt->code)
            ->assertDontSee($receiptHref, false);
    }

    public function test_stocktake_and_adjustment_show_hide_cross_links_without_target_permission(): void
    {
        $warehouse = Warehouse::factory()->create();
        $location = Location::factory()->forWarehouse($warehouse)->create();
        $product = Product::factory()->create();
        $lot = Lot::create(['product_id' => $product->id, 'lot_code' => 'L1', 'lot_number' => 1]);
        Stock::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'lot_id' => $lot->id,
            'current_location_id' => $location->id,
            'quantity' => 10,
            'reserved_qty' => 0,
        ]);

        $this->actingAs($this->admin);
        $checkService = app(InventoryCheckService::class);
        $check = $checkService->create([
            'warehouse_id' => $warehouse->id,
            'check_scope' => InventoryCheckScope::EntireWarehouse->value,
            'check_type' => InventoryCheckType::Quantity->value,
            'check_date' => now()->toDateString(),
        ], []);

        $kho = Department::firstOrCreate(['name' => 'Kho'], ['code' => 'BP0001', 'status' => 1]);
        $counter = Employee::factory()->create(['department_id' => $kho->id]);
        $counter->warehouses()->syncWithoutDetaching([$warehouse->id]);
        $check->details()->update(['assignment_id' => $counter->id]);

        $check = $checkService->start($check->fresh());
        $detail = $check->details()->sole();
        $checkService->updateDetails($check, [['id' => $detail->id, 'actual_qty' => 8]]);
        $check = $checkService->complete($check->fresh());

        $adjustment = app(StockAdjustmentService::class)->create(
            $check,
            ['adjustment_date' => now()->toDateString()],
            [$detail->id]
        );

        // User has stocktake.view but NOT adjustment.view
        app(PermissionOverrideService::class)->apply($this->admin, $this->viewer, [
            'stocktake.view' => 'allow',
            'adjustment.view' => 'deny',
        ], 'Deny adjustment.view');

        $adjHref = 'href="'.route('stocktakes.adjustment.show', [$check, $adjustment]).'"';
        $this->actingAs($this->viewer)
            ->get(route('stocktakes.show', $check))
            ->assertOk()
            ->assertSee($adjustment->code)
            ->assertDontSee($adjHref, false);

        // User has adjustment.view but NOT stocktake.view
        app(PermissionOverrideService::class)->apply($this->admin, $this->viewer, [
            'stocktake.view' => 'deny',
            'adjustment.view' => 'allow',
        ], 'Deny stocktake.view');

        $checkHref = 'href="'.route('stocktakes.show', $check).'"';
        $this->actingAs($this->viewer)
            ->get(route('stocktakes.adjustment.show', [$check, $adjustment]))
            ->assertOk()
            ->assertSee($check->code)
            ->assertDontSee($checkHref, false);
    }
}
