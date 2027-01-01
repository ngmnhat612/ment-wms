<?php

namespace Tests\Feature;

use App\Enums\ActiveStatus;
use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Enums\LotSerialStatus;
use App\Enums\StockRotation;
use App\Enums\TrackingType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\PutawayRule;
use App\Models\Master\Sn;
use App\Models\Master\Warehouse;
use App\Policies\Master\AccountPolicy;
use App\Rules\ReservedWarehouseDepartmentName;
use App\Services\Master\AccountService;
use App\Services\Master\DepartmentService;
use App\Services\Master\PutawayRuleService;
use App\Services\Master\WarehouseService;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use App\Services\Stocktake\InventoryCheckService;
use App\Services\Stocktake\StockAdjustmentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class AuditRegressionFixesTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    private function actingAsAdmin(): Account
    {
        $account = Account::factory()->create();
        $account->assignRole('Admin');
        $this->actingAs($account);

        return $account;
    }

    public function test_stock_adjustment_both_lot_and_serial_location_only_change_relocates_without_dropping_detail(): void
    {
        $admin = $this->actingAsAdmin();
        $kho = Department::firstOrCreate(
            ['name' => ReservedWarehouseDepartmentName::NAME],
            ['code' => 'KHO', 'status' => 1]
        );
        $counter = Employee::factory()->create(['department_id' => $kho->id]);
        $warehouse = Warehouse::factory()->create();
        $warehouse->employees()->attach($counter->id);
        $locA = Location::factory()->forWarehouse($warehouse)->create(['code' => 'VTA01']);
        $locB = Location::factory()->forWarehouse($warehouse)->create(['code' => 'VTB01']);
        $product = Product::factory()->create(['tracking_type' => TrackingType::LotAndSerial->value]);

        // Receive 2 serialized units into locA
        $receipt = app(StockReceiptService::class)->create([
            'warehouse_id' => $warehouse->id,
            'receipt_date' => now()->toDateString(),
            'created_by' => $admin->id,
        ], [[
            'product_id' => $product->id,
            'uom_id' => $product->uom_id,
            'location_id' => $locA->id,
            'expected_qty' => 2,
            'actual_qty' => 2,
            'lot_number' => '1',
            'serial_numbers' => 'SER-BOTH-01 SER-BOTH-02',
        ]]);
        app(StockReceiptService::class)->approve($receipt);

        // Start a Both (Quantity + Location) stocktake
        $checkService = app(InventoryCheckService::class);
        $check = $checkService->create([
            'warehouse_id' => $warehouse->id,
            'check_scope' => InventoryCheckScope::EntireWarehouse->value,
            'check_type' => InventoryCheckType::Both->value,
            'check_date' => now()->toDateString(),
        ]);
        $detail = $check->details()->sole();
        $checkService->assignCounter($check, [$detail->id], $counter->id);
        $checkService->start($check->fresh());

        // Same qty (diff_qty = 0), but moved from locA -> locB
        $checkService->updateDetails($check->fresh(), [[
            'id' => $detail->id,
            'actual_qty' => 2,
            'actual_location_id' => $locB->id,
        ]]);
        $checkService->complete($check->fresh());
        $this->assertSame(InventoryCheckStatus::Adjusting, $check->fresh()->status);

        // Create & approve adjustment -> must NOT drop detail row!
        $adjService = app(StockAdjustmentService::class);
        $adjustment = $adjService->create(
            $check->fresh(),
            ['adjustment_date' => now()->toDateString(), 'note' => 'Chuyển vị trí cả lô sê-ri'],
            [$detail->id],
        );

        $this->assertSame(1, $adjustment->details()->count(), 'Không được rớt dòng khi LotAndSerial chỉ đổi vị trí (diff_qty = 0).');
        $adjService->complete($adjustment);

        $this->assertSame(DocumentStatus::Completed, $adjustment->fresh()->status);
        $this->assertSame(InventoryCheckStatus::Completed, $check->fresh()->status);
        $this->assertSame(0.0, (float) Stock::where('product_id', $product->id)->where('current_location_id', $locA->id)->sum('quantity'));
        $this->assertSame(2.0, (float) Stock::where('product_id', $product->id)->where('current_location_id', $locB->id)->sum('quantity'));
    }

    public function test_stock_issue_lot_and_serial_end_to_end_reserve_conflict_cancel_and_complete(): void
    {
        $admin = $this->actingAsAdmin();
        $warehouse = Warehouse::factory()->create();
        $loc = Location::factory()->forWarehouse($warehouse)->create();
        $product = Product::factory()->create(['tracking_type' => TrackingType::LotAndSerial->value]);

        $receipt = app(StockReceiptService::class)->create([
            'warehouse_id' => $warehouse->id,
            'receipt_date' => now()->toDateString(),
            'created_by' => $admin->id,
        ], [[
            'product_id' => $product->id,
            'uom_id' => $product->uom_id,
            'location_id' => $loc->id,
            'expected_qty' => 2,
            'actual_qty' => 2,
            'lot_number' => '1',
            'serial_numbers' => 'SER-ISS-01 SER-ISS-02',
        ]]);
        app(StockReceiptService::class)->approve($receipt);

        $lot = Lot::where('product_id', $product->id)->firstOrFail();
        $issueService = app(StockIssueService::class);

        $draft1 = $issueService->create([
            'warehouse_id' => $warehouse->id,
            'issue_date' => now()->toDateString(),
            'created_by' => $admin->id,
        ], [[
            'product_id' => $product->id,
            'uom_id' => $product->uom_id,
            'location_id' => $loc->id,
            'lot_id' => $lot->id,
            'expected_qty' => 1,
            'actual_qty' => 1,
            'serial_numbers' => 'SER-ISS-01',
        ]]);

        // Competing draft on same serial must be rejected
        try {
            $issueService->create([
                'warehouse_id' => $warehouse->id,
                'issue_date' => now()->toDateString(),
                'created_by' => $admin->id,
            ], [[
                'product_id' => $product->id,
                'uom_id' => $product->uom_id,
                'location_id' => $loc->id,
                'lot_id' => $lot->id,
                'expected_qty' => 1,
                'actual_qty' => 1,
                'serial_numbers' => 'SER-ISS-01',
            ]]);
            $this->fail('Phải chặn giữ chỗ trùng sê-ri SER-ISS-01.');
        } catch (\DomainException) {
            // Expected
        }

        // Cancel draft1 -> frees SER-ISS-01
        $issueService->cancel($draft1->fresh());

        // New draft on SER-ISS-01 succeeds & completes cleanly
        $draft2 = $issueService->create([
            'warehouse_id' => $warehouse->id,
            'issue_date' => now()->toDateString(),
            'created_by' => $admin->id,
        ], [[
            'product_id' => $product->id,
            'uom_id' => $product->uom_id,
            'location_id' => $loc->id,
            'lot_id' => $lot->id,
            'expected_qty' => 1,
            'actual_qty' => 1,
            'serial_numbers' => 'SER-ISS-01',
        ]]);
        $issueService->complete($draft2->fresh());

        $this->assertSame(LotSerialStatus::Consumed, Serial::where('serial_number', 'SER-ISS-01')->firstOrFail()->status);
        $this->assertSame(LotSerialStatus::InStock, Serial::where('serial_number', 'SER-ISS-02')->firstOrFail()->status);
        $this->assertSame(1.0, (float) Stock::where('product_id', $product->id)->sum('quantity'));
    }

    public function test_newly_created_empty_warehouse_can_be_deleted_with_its_root_location(): void
    {
        $this->actingAsAdmin();
        $manager = Employee::factory()->create();
        $service = app(WarehouseService::class);

        $warehouse = $service->create([
            'code' => 'KTEMP01',
            'name' => 'Kho Tạm Xóa',
            'manager_id' => $manager->id,
            'status' => 1,
        ]);
        $rootLocationId = $warehouse->root_location_id;
        $this->assertNotNull($rootLocationId);

        $service->delete($warehouse);

        $this->assertDatabaseMissing('warehouses', ['id' => $warehouse->id]);
        $this->assertDatabaseMissing('locations', ['id' => $rootLocationId]);
    }

    public function test_reserved_kho_department_cannot_be_deleted(): void
    {
        $this->actingAsAdmin();
        $kho = Department::create([
            'code' => 'KHO',
            'name' => ReservedWarehouseDepartmentName::NAME,
            'status' => 1,
        ]);

        $this->expectException(\RuntimeException::class);
        app(DepartmentService::class)->delete($kho);
    }

    public function test_putaway_sync_does_not_create_null_location_junk_rows(): void
    {
        $this->actingAsAdmin();
        $warehouse = Warehouse::factory()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create();

        $service = app(PutawayRuleService::class);
        $service->syncForCategory($category->id, $warehouse->id, null);
        $service->syncForProduct($product->id, $warehouse->id, null);

        $this->assertSame(0, PutawayRule::count());
    }

    public function test_sn_with_underscore_can_be_updated_and_show_validates_query_params(): void
    {
        $this->actingAsAdmin();
        $sn = Sn::create(['code' => 'DA_2026', 'name' => 'Dự án 2026', 'status' => 1]);

        $this->put(route('master.sn.update', $sn), [
            'code' => 'DA_2026',
            'name' => 'Dự án 2026 Cập nhật',
            'status' => 1,
        ])->assertRedirect(route('master.sn.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('sns', ['id' => $sn->id, 'code' => 'DA_2026', 'name' => 'Dự án 2026 Cập nhật']);

        $this->get(route('master.sn.show', ['sn' => $sn, 'date_from' => 'not-a-date']))
            ->assertSessionHasErrors('date_from');

        $this->get(route('master.sn.show', ['sn' => $sn, 'page' => 0]))
            ->assertOk();
    }

    public function test_stock_fefo_and_fifo_scopes_preserve_stock_id(): void
    {
        $warehouse = Warehouse::factory()->create();
        $loc = Location::factory()->forWarehouse($warehouse)->create();
        $product = Product::factory()->create(['stock_rotation' => StockRotation::FEFO->value]);

        // Create multiple lots so lot.id != stock.id
        Lot::create(['product_id' => $product->id, 'lot_code' => 'LO1', 'lot_number' => 1, 'status' => 1]);
        Lot::create(['product_id' => $product->id, 'lot_code' => 'LO2', 'lot_number' => 2, 'status' => 1]);
        $lot3 = Lot::create([
            'product_id' => $product->id,
            'lot_code' => 'LO3',
            'lot_number' => 3,
            'received_date' => now()->subDays(5),
            'expiry_date' => now()->addDays(10),
            'status' => 1,
        ]);

        $stock = Stock::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'current_location_id' => $loc->id,
            'lot_id' => $lot3->id,
            'quantity' => 5,
            'reserved_qty' => 0,
            'status' => 1,
        ]);

        $this->assertNotSame($stock->id, $lot3->id);
        $this->assertSame($stock->id, Stock::query()->forProduct($product->id)->fefo()->firstOrFail()->id);
        $this->assertSame($stock->id, Stock::query()->forProduct($product->id)->fifo()->firstOrFail()->id);
    }

    public function test_account_security_invariants_inactive_employee_is_protected_and_session_invalidation(): void
    {
        $this->actingAsAdmin();
        $service = app(AccountService::class);

        // 1. is_protected cannot be mass-assigned
        $emp = Employee::factory()->create();
        $massAssigned = Account::create([
            'employee_id' => $emp->id,
            'username' => 'mass_test_user',
            'password' => 'Password123',
            'status' => 1,
            'is_protected' => true,
        ]);
        $this->assertFalse((bool) $massAssigned->fresh()->is_protected);

        // 2. Inactive employee cannot receive a new account
        $inactiveEmp = Employee::factory()->create(['status' => ActiveStatus::Inactive->value]);
        try {
            $service->create($inactiveEmp, [
                'username' => 'inactive_emp_user',
                'password' => 'Password123',
                'role' => 'Nhân viên',
                'account_status' => 1,
            ]);
            $this->fail('Phải chặn tạo tài khoản cho nhân viên đã ngưng hoạt động.');
        } catch (\RuntimeException) {
            // Expected
        }

        // 3. Password reset rotates remember_token and clears DB sessions
        $massAssigned->assignRole('Nhân viên');
        $massAssigned->forceFill(['remember_token' => 'old_token_value'])->save();
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert([
            'id' => 'stale-session-id-123',
            'user_id' => $massAssigned->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        $service->update($massAssigned, [
            'role' => 'Nhân viên',
            'account_status' => 1,
            'new_password' => 'NewPassword123!',
        ]);

        $this->assertNotSame('old_token_value', $massAssigned->fresh()->remember_token);
        $this->assertDatabaseMissing('sessions', ['id' => 'stale-session-id-123']);

        // 4. AccountPolicy::delete blocks deleting last active Admin even if an inactive Admin exists
        $inactiveAdmin = Account::factory()->inactive()->create();
        $inactiveAdmin->assignRole('Admin');
        $activeAdmin = Account::role('Admin')->active()->firstOrFail();
        $otherActor = Account::factory()->create();
        $otherActor->assignRole('Admin');
        $otherActor->update(['status' => ActiveStatus::Inactive->value]);

        $this->assertFalse(
            (new AccountPolicy)->delete($inactiveAdmin, $activeAdmin)
        );
    }
}
