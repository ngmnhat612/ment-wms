<?php

namespace Tests\Feature\Inbound;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\TrackingType;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockReceipt;
use App\Models\Stocktake\InventoryCheck;
use App\Services\Stocktake\InventoryCheckService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class StockReceiptTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private Account $admin;

    private Warehouse $warehouse;

    private Location $location;

    private Product $product;

    private Employee $receiver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);

        $this->warehouse = Warehouse::factory()->create();
        $this->location = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->product = Product::factory()->create();
        $this->receiver = Employee::factory()->create();
    }

    public function test_store_creates_draft_without_touching_stock(): void
    {
        $response = $this->post(route('receipts.store'), $this->payload());

        $response->assertSessionHasNoErrors();
        $receipt = StockReceipt::query()->latest('id')->firstOrFail();

        $response->assertRedirect(route('receipts.show', $receipt));
        $response->assertSessionHas('success', 'Đã tạo phiếu nhập thành công.');
        $this->assertSame(DocumentStatus::Draft, $receipt->status);
        $this->assertMatchesRegularExpression('/^NK-\d{6}-0001$/', $receipt->code);
        $this->assertSame(0, Stock::count(), 'Phiếu Nháp chưa ghi tồn kho.');
    }

    public function test_store_with_save_and_new_redirects_back_to_create_form(): void
    {
        $this->post(route('receipts.store'), $this->payload(['action' => 'save_and_new']))
            ->assertRedirect(route('receipts.create'))
            ->assertSessionHas('success');

        $this->assertSame(1, StockReceipt::count());
    }

    public function test_update_changes_draft_receipt(): void
    {
        $receipt = $this->makeReceipt(10);

        $this->put(route('receipts.update', $receipt), $this->payload([
            'lock_version' => $receipt->lock_version,
            'note' => 'Đã sửa',
            'lines' => [$this->line(3)],
        ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('receipts.show', $receipt))
            ->assertSessionHas('success', "Đã cập nhật phiếu {$receipt->code} thành công.");

        $this->assertSame('Đã sửa', $receipt->fresh()->note);
        $this->assertEquals(3, $receipt->details()->first()->actual_qty);
    }

    public function test_approve_adds_stock_completes_receipt_and_writes_ledger(): void
    {
        $receipt = $this->makeReceipt(10);

        $this->post(route('receipts.approve', $receipt), ['lock_version' => $receipt->lock_version])
            ->assertRedirect(route('receipts.show', $receipt))
            ->assertSessionHas('success', "Phiếu {$receipt->code} đã được duyệt. Tồn kho đã được cập nhật.");

        $fresh = $receipt->fresh();
        $this->assertSame(DocumentStatus::Completed, $fresh->status);
        $this->assertSame($this->admin->id, (int) $fresh->approved_by);
        $this->assertEqualsWithDelta(10, $this->stockQty(), 0.0001);

        $entry = DB::table('stock_ledger')->where('reference_code', $receipt->code)->first();
        $this->assertNotNull($entry);
        $this->assertSame(1, (int) $entry->direction);
    }

    public function test_approve_twice_shows_error_and_does_not_double_stock(): void
    {
        $receipt = $this->makeReceipt(10);
        $this->post(route('receipts.approve', $receipt), ['lock_version' => $receipt->lock_version]);

        $this->post(route('receipts.approve', $receipt), ['lock_version' => $receipt->fresh()->lock_version])
            ->assertSessionHas('error', 'Chỉ có thể duyệt phiếu đang ở trạng thái Nháp.');

        $this->assertEqualsWithDelta(10, $this->stockQty(), 0.0001);
    }

    public function test_cancel_draft_marks_receipt_cancelled(): void
    {
        $receipt = $this->makeReceipt(10);

        $this->post(route('receipts.cancel', $receipt), ['lock_version' => $receipt->lock_version])
            ->assertRedirect(route('receipts.show', $receipt))
            ->assertSessionHas('success', "Đã hủy phiếu {$receipt->code}.");

        $this->assertSame(DocumentStatus::Cancelled, $receipt->fresh()->status);
        $this->assertSame(0, Stock::count());
    }

    public function test_completed_receipt_cannot_be_cancelled_or_edited(): void
    {
        $receipt = $this->makeReceipt(10);
        $this->post(route('receipts.approve', $receipt), ['lock_version' => $receipt->lock_version]);

        $this->post(route('receipts.cancel', $receipt), ['lock_version' => $receipt->fresh()->lock_version])
            ->assertSessionHas('error', 'Không thể hủy phiếu đã hoàn thành. Vui lòng tạo phiếu điều chỉnh.');

        $this->get(route('receipts.edit', $receipt))
            ->assertRedirect(route('receipts.show', $receipt))
            ->assertSessionHas('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');

        $this->put(route('receipts.update', $receipt), $this->payload([
            'lock_version' => $receipt->fresh()->lock_version,
            'lines' => [$this->line(1)],
        ]))
            ->assertRedirect(route('receipts.edit', $receipt))
            ->assertSessionHas('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');

        $this->assertSame(DocumentStatus::Completed, $receipt->fresh()->status);
        $this->assertEqualsWithDelta(10, $this->stockQty(), 0.0001);
    }

    public function test_cancelled_receipt_cannot_be_approved(): void
    {
        $receipt = $this->makeReceipt(10);
        $this->post(route('receipts.cancel', $receipt), ['lock_version' => $receipt->lock_version]);

        $this->post(route('receipts.approve', $receipt), ['lock_version' => $receipt->fresh()->lock_version])
            ->assertSessionHas('error', 'Chỉ có thể duyệt phiếu đang ở trạng thái Nháp.');

        $this->assertSame(0, Stock::count());
    }

    public function test_approve_is_blocked_while_warehouse_is_frozen_and_works_after_stocktake_ends(): void
    {
        $first = $this->makeReceipt(10);
        $this->post(route('receipts.approve', $first), ['lock_version' => $first->lock_version]);

        $second = $this->makeReceipt(5);
        $check = $this->startCheck();

        $this->post(route('receipts.approve', $second), ['lock_version' => $second->lock_version])
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, $second->code) && str_contains($msg, $check->code));

        $this->assertSame(DocumentStatus::Draft, $second->fresh()->status);
        $this->assertEqualsWithDelta(10, $this->stockQty(), 0.0001);
    }

    public function test_store_is_rejected_when_location_is_frozen(): void
    {
        $first = $this->makeReceipt(10);
        $this->post(route('receipts.approve', $first), ['lock_version' => $first->lock_version]);
        $this->startCheck();

        $this->post(route('receipts.store'), $this->payload())
            ->assertSessionHasErrors('lines.0.location_id');

        $this->assertSame(1, StockReceipt::count());
    }

    public function test_store_validation_errors(): void
    {
        $cases = [
            'warehouse_id' => $this->payload(['warehouse_id' => null]),
            'receipt_date' => $this->payload(['receipt_date' => '']),
            'lines' => $this->payload(['lines' => []]),
            'lines.0.product_id' => $this->payload(['lines' => [$this->line(4, ['product_id' => null])]]),
            'lines.0.expected_qty' => $this->payload(['lines' => [$this->line(0)]]),
            'lines.0.location_id' => $this->payload(['lines' => [$this->line(4, ['location_id' => null])]]),
            'lines.0.receiver_id' => $this->payload(['lines' => [$this->line(4, ['receiver_id' => null])]]),
        ];

        foreach ($cases as $field => $data) {
            $this->post(route('receipts.store'), $data)->assertSessionHasErrors($field);
        }

        $this->assertSame(0, StockReceipt::count());
    }

    public function test_store_rejects_duplicate_code(): void
    {
        $this->post(route('receipts.store'), $this->payload(['code' => 'NK-TRUNG']))->assertSessionHasNoErrors();

        $this->post(route('receipts.store'), $this->payload(['code' => 'NK-TRUNG']))
            ->assertSessionHasErrors(['code' => 'Mã phiếu đã tồn tại.']);

        $this->assertSame(1, StockReceipt::count());
    }

    public function test_serial_tracked_product_requires_serials_matching_actual_qty(): void
    {
        $serialProduct = Product::factory()->create(['tracking_type' => TrackingType::LotAndSerial->value]);
        $override = ['product_id' => $serialProduct->id, 'uom_id' => $serialProduct->uom_id];

        $this->post(route('receipts.store'), $this->payload([
            'lines' => [$this->line(2, $override + ['serial_numbers' => ''])],
        ]))->assertSessionHasErrors('lines.0.serial_numbers');

        $this->post(route('receipts.store'), $this->payload([
            'lines' => [$this->line(2, $override + ['actual_qty' => 3, 'serial_numbers' => 'S1 S2'])],
        ]))->assertSessionHasErrors('lines.0.actual_qty');

        $this->assertSame(0, StockReceipt::count());
    }

    public function test_admin_can_open_receipt_pages(): void
    {
        $receipt = $this->makeReceipt(10);

        $this->get(route('receipts.create'))->assertOk();
        $this->get(route('receipts.show', $receipt))->assertOk();
        $this->get(route('receipts.edit', $receipt))->assertOk();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        auth()->logout();

        $this->get(route('receipts.create'))->assertRedirect(route('login'));
        $this->post(route('receipts.store'), $this->payload())->assertRedirect(route('login'));
        $this->assertSame(0, StockReceipt::count());
    }

    public function test_staff_can_view_but_not_write(): void
    {
        $receipt = $this->makeReceipt(10);

        $staff = $this->memberOf('Kế toán');
        $this->actingAs($staff);

        $this->get(route('receipts.show', $receipt))->assertOk();
        $this->get(route('receipts.create'))->assertForbidden();
        $this->post(route('receipts.store'), $this->payload())->assertForbidden();
        $this->put(route('receipts.update', $receipt), $this->payload())->assertForbidden();
        $this->post(route('receipts.approve', $receipt))->assertForbidden();
        $this->post(route('receipts.cancel', $receipt))->assertForbidden();

        $this->assertSame(DocumentStatus::Draft, $receipt->fresh()->status);
        $this->assertSame(0, Stock::count());
        $this->assertSame(1, StockReceipt::count());
    }

    public function test_warehouse_staff_can_edit_draft_but_not_approve(): void
    {
        $receipt = $this->makeReceipt(10);
        $this->actingAs($this->memberOf('Kho'));

        $this->get(route('receipts.show', $receipt))->assertOk()
            ->assertSee(route('receipts.edit', $receipt))
            ->assertDontSee('data-coreui-target="#confirmModal"', false);
        $this->post(route('receipts.approve', $receipt), ['lock_version' => $receipt->lock_version])->assertForbidden();
        $this->post(route('receipts.cancel', $receipt), ['lock_version' => $receipt->lock_version])->assertForbidden();
    }

    public function test_manager_of_other_department_is_forbidden_but_warehouse_manager_can_approve(): void
    {
        $receipt = $this->makeReceipt(10);

        $this->actingAsManager('Kế toán');
        $this->post(route('receipts.approve', $receipt), ['lock_version' => $receipt->lock_version])->assertForbidden();
        $this->post(route('receipts.store'), $this->payload())->assertForbidden();
        $this->assertSame(DocumentStatus::Draft, $receipt->fresh()->status);

        $this->actingAsManager('Kho');
        $this->post(route('receipts.approve', $receipt), ['lock_version' => $receipt->lock_version])->assertSessionHas('success');
        $this->assertEqualsWithDelta(10, $this->stockQty(), 0.0001);
    }

    private function line(float $qty = 10, array $override = []): array
    {
        return array_replace([
            'product_id' => $this->product->id,
            'uom_id' => $this->product->uom_id,
            'expected_qty' => $qty,
            'actual_qty' => $qty,
            'location_id' => $this->location->id,
            'receiver_id' => $this->receiver->id,
            'lot_number' => '',
        ], $override);
    }

    private function payload(array $override = []): array
    {

        return array_replace([
            'warehouse_id' => $this->warehouse->id,
            'code' => '',
            'receipt_date' => now()->toDateString(),
            'note' => 'Nhập test',
            'lines' => [$this->line()],
        ], $override);
    }

    private function makeReceipt(float $qty = 10): StockReceipt
    {
        $this->post(route('receipts.store'), $this->payload(['lines' => [$this->line($qty)]]))
            ->assertSessionHasNoErrors();

        return StockReceipt::query()->latest('id')->firstOrFail();
    }

    private function stockQty(): float
    {
        return (float) Stock::query()->where('product_id', $this->product->id)->sum('quantity');
    }

    private function startCheck(): InventoryCheck
    {
        $service = app(InventoryCheckService::class);

        $check = $service->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope' => InventoryCheckScope::EntireWarehouse->value,
            'check_type' => 1,
            'check_date' => now()->toDateString(),
        ]);
        $counter = Employee::factory()->create();
        $check->details()->update(['assignment_id' => $counter->id]);

        return $service->start($check);
    }

    private function actingAsManager(string $department): Account
    {
        $dept = Department::create(['code' => 'D'.(Department::query()->count() + 1), 'name' => $department, 'status' => 1]);
        $employee = Employee::factory()->create(['department_id' => $dept->id]);
        $account = Account::factory()->create(['employee_id' => $employee->id]);
        $account->assignRole('Quản lý');
        $this->actingAs($account);

        return $account;
    }

    public function test_approve_rejects_auto_relocating_lot_with_active_reservation(): void
    {
        $locationB = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);

        $firstReceipt = $this->makeReceipt(10);
        $this->post(route('receipts.approve', $firstReceipt), ['lock_version' => $firstReceipt->lock_version])
            ->assertSessionHas('success');

        $lot = $firstReceipt->details()->firstOrFail()->lot;
        $this->assertNotNull($lot);

        // Create a draft StockIssue reserving 5 units at the original location
        $this->post(route('issues.store'), [
            'warehouse_id' => $this->warehouse->id,
            'issue_date' => now()->toDateString(),
            'note' => 'Giữ chỗ tại vị trí cũ',
            'lines' => [[
                'product_id' => $this->product->id,
                'uom_id' => $this->product->uom_id,
                'expected_qty' => 5,
                'actual_qty' => 5,
                'location_id' => $this->location->id,
                'receiver_id' => $this->receiver->id,
                'lot_number' => (string) $lot->lot_number,
            ]],
        ])->assertSessionHasNoErrors();

        $stockBefore = Stock::query()
            ->where('product_id', $this->product->id)
            ->where('lot_id', $lot->id)
            ->where('current_location_id', $this->location->id)
            ->firstOrFail();
        $this->assertEqualsWithDelta(5, (float) $stockBefore->reserved_qty, 0.0001);

        // Create a second receipt for the SAME lot into locationB and try to approve
        $this->post(route('receipts.store'), $this->payload([
            'lines' => [$this->line(4, [
                'location_id' => $locationB->id,
                'lot_number' => (string) $lot->lot_number,
            ])],
        ]))->assertSessionHasNoErrors();

        $secondReceipt = StockReceipt::query()->latest('id')->firstOrFail();

        $this->post(route('receipts.approve', $secondReceipt), ['lock_version' => $secondReceipt->lock_version])
            ->assertRedirect(route('receipts.show', $secondReceipt))
            ->assertSessionHas('error');

        // Must remain Draft and original reserved stock must remain untouched at original location
        $this->assertSame(DocumentStatus::Draft, $secondReceipt->fresh()->status);
        $stockAfter = $stockBefore->fresh();
        $this->assertNotNull($stockAfter);
        $this->assertSame($this->location->id, (int) $stockAfter->current_location_id);
        $this->assertEqualsWithDelta(10, (float) $stockAfter->quantity, 0.0001);
        $this->assertEqualsWithDelta(5, (float) $stockAfter->reserved_qty, 0.0001);
    }
}
