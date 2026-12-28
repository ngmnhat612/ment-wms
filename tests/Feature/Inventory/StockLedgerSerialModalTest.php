<?php

namespace Tests\Feature\Inventory;

use App\Enums\TrackingType;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Services\StockMovement\StockReceiptService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

/**
 * Luồng gộp dòng sê-ri trên trang Nhật ký giao dịch và modal AJAX xem danh sách sê-ri.
 */
class StockLedgerSerialModalTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private Account $admin;
    private Warehouse $warehouse;
    private Location $locA;
    private Employee $employee;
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
        $this->serialProduct = Product::factory()->create(['tracking_type' => TrackingType::LotAndSerial->value]);
    }

    public function test_ledger_groups_serial_rows_and_serials_modal_endpoint_returns_all_serials(): void
    {
        $receipt = app(StockReceiptService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'receipt_date' => now()->toDateString(),
            'note'         => 'Nhập 3 sê-ri',
        ], [[
            'product_id'     => $this->serialProduct->id,
            'uom_id'         => $this->serialProduct->uom_id,
            'expected_qty'   => 3,
            'actual_qty'     => 3,
            'location_id'    => $this->locA->id,
            'receiver_id'    => $this->employee->id,
            'lot_number'     => '1',
            'serial_numbers' => 'SN-L1 SN-L2 SN-L3',
        ]]);
        app(StockReceiptService::class)->approve($receipt);

        // DB có 3 dòng ledger gốc (1 dòng/sê-ri)
        $this->assertSame(3, StockLedger::count());
        $repLedger = StockLedger::orderByDesc('id')->firstOrFail();

        // Trang Nhật ký gộp thành 1 dòng với nút xem sê-ri
        $this->get(route('inventory.ledger'))
            ->assertOk()
            ->assertSee($receipt->code)
            ->assertSee(route('inventory.ledger.serials', $repLedger));

        // Modal AJAX trả đủ cả 3 sê-ri
        $this->getJson(route('inventory.ledger.serials', $repLedger))
            ->assertOk()
            ->assertJsonCount(3, 'serials')
            ->assertJsonFragment(['serial_number' => 'SN-L1'])
            ->assertJsonFragment(['serial_number' => 'SN-L2'])
            ->assertJsonFragment(['serial_number' => 'SN-L3']);
    }
}
