<?php

namespace Tests\Feature\Stocktake;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckType;
use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use App\Services\Inventory\StockService;
use App\Services\Stocktake\InventoryCheckService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

/**
 * B8 — Phiếu điều chỉnh tồn qua HTTP: tạo/duyệt/hủy, bút toán ledger do
 * StockService ghi, điều chỉnh vị trí, chặn điều chỉnh trùng, phân quyền và
 * validation. Kiểm tra cả bảng `stocks`, `stock_ledger` lẫn phản hồi (session).
 *
 * Phần logic service chi tiết (khóa dòng, relocate Lô+Sê-ri, chiếm dòng có
 * điều kiện) đã có ở StockAdjustmentDuplicateTest (B10) — không lặp lại.
 */
class StockAdjustmentTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;
    use BuildsStocktakeFixtures;

    private Account $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->buildFixtures();

        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** Phiếu kiểm kê Hoàn thành (1 dòng: vật tư theo Lô, tồn hệ thống 10 ở vị trí A). */
    private function completedCheck(InventoryCheckType $type, ?float $qty, ?int $locationId = null): InventoryCheck
    {
        $service = app(InventoryCheckService::class);
        $check   = $this->makeStartedCheck($type);

        $row = ['id' => $check->details()->firstOrFail()->id];
        if ($qty !== null) {
            $row['actual_qty'] = $qty;
        }
        if ($locationId !== null) {
            $row['actual_location_id'] = $locationId;
        }

        $service->updateDetails($check, [$row]);

        return $service->complete($check);
    }

    private function storePayload(InventoryCheck $check, array $override = []): array
    {
        return array_replace([
            'adjustment_date' => now()->toDateString(),
            'note'            => 'Điều chỉnh test',
            'detail_ids'      => $check->details()->pluck('id')->all(),
        ], $override);
    }

    private function makeAdjustment(InventoryCheck $check, array $override = []): StockAdjustment
    {
        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check, $override))
            ->assertSessionHasNoErrors();

        return StockAdjustment::query()->latest('id')->firstOrFail();
    }

    private function stockQty(): float
    {
        return (float) Stock::query()->where('product_id', $this->product->id)->sum('quantity');
    }

    private function ledgerRows()
    {
        return StockLedger::query()->where('reference_type', 'stock_adjustment')->get();
    }

    private function actingAsManager(string $department): Account
    {
        $dept     = Department::create(['code' => 'D' . (Department::query()->count() + 1), 'name' => $department, 'status' => 1]);
        $employee = Employee::factory()->create(['department_id' => $dept->id]);
        $account  = Account::factory()->create(['employee_id' => $employee->id]);
        $account->assignRole('Quản lý');
        $this->actingAs($account);

        return $account;
    }

    // ── Tạo phiếu: Nháp chưa đụng tồn ────────────────────────────────────

    public function test_store_creates_draft_that_neither_changes_stock_nor_writes_ledger(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7);

        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $adjustment = StockAdjustment::query()->firstOrFail();
        $this->assertSame(DocumentStatus::Draft, $adjustment->status);
        $this->assertSame(1, $adjustment->details()->count());
        $this->assertEquals(-3, $adjustment->details()->first()->diff_qty);
        $this->assertEquals(10, $this->stockQty());
        $this->assertSame(0, StockLedger::query()->count());
    }

    // ── Duyệt: tồn + ledger qua StockService ─────────────────────────────

    public function test_complete_decrease_updates_stock_and_writes_out_ledger_entry(): void
    {
        $check      = $this->completedCheck(InventoryCheckType::Quantity, 7);
        $adjustment = $this->makeAdjustment($check);

        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), ['lock_version' => $adjustment->lock_version])
            ->assertRedirect(route('stocktakes.adjustment.show', [$check, $adjustment]))
            ->assertSessionHas('success');

        $this->assertSame(DocumentStatus::Completed, $adjustment->fresh()->status);
        $this->assertEquals(7, $this->stockQty());

        $ledger = $this->ledgerRows();
        $this->assertCount(1, $ledger);
        $row = $ledger->first();
        $this->assertSame(LedgerTransactionType::Adjust, $row->transaction_type);
        $this->assertSame(LedgerDirection::Out, $row->direction);
        $this->assertEquals(3, $row->quantity);
        $this->assertEquals(7, $row->balance_after, 'Số dư sau giao dịch phải khớp tồn kho.');
        $this->assertSame($adjustment->id, (int) $row->reference_id);
        $this->assertSame($adjustment->code, $row->reference_code);
        $this->assertSame($this->product->id, (int) $row->product_id);
        $this->assertSame($this->warehouse->id, (int) $row->warehouse_id);
        $this->assertSame($this->admin->id, (int) $row->created_by);
    }

    public function test_complete_increase_updates_stock_and_writes_in_ledger_entry(): void
    {
        $check      = $this->completedCheck(InventoryCheckType::Quantity, 13);
        $adjustment = $this->makeAdjustment($check);

        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), ['lock_version' => $adjustment->lock_version])->assertSessionHas('success');

        $this->assertEquals(13, $this->stockQty());
        $row = $this->ledgerRows()->sole();
        $this->assertSame(LedgerDirection::In, $row->direction);
        $this->assertEquals(3, $row->quantity);
        $this->assertEquals(13, $row->balance_after);
    }

    public function test_complete_with_no_difference_changes_nothing_and_writes_no_ledger(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 10);

        // Không có chênh lệch thật sự: không có dòng hợp lệ để điều chỉnh.
        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check))
            ->assertRedirect(route('stocktakes.adjustment.create', $check))
            ->assertSessionHas('error', 'Không có dòng chênh lệch hợp lệ nào được chọn để điều chỉnh.');

        $this->assertSame(0, StockAdjustment::query()->count());
        $this->assertSame(0, StockLedger::query()->count());
        $this->assertEquals(10, $this->stockQty());
    }

    public function test_complete_twice_does_not_apply_stock_or_ledger_twice(): void
    {
        $check      = $this->completedCheck(InventoryCheckType::Quantity, 7);
        $adjustment = $this->makeAdjustment($check);

        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), ['lock_version' => $adjustment->lock_version]);
        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), ['lock_version' => $adjustment->fresh()->lock_version])
            ->assertSessionHas('error', 'Chỉ có thể thao tác trên phiếu điều chỉnh ở trạng thái Nháp.');

        $this->assertEquals(7, $this->stockQty());
        $this->assertCount(1, $this->ledgerRows());
    }

    public function test_complete_fails_atomically_when_stock_is_no_longer_enough(): void
    {
        $check      = $this->completedCheck(InventoryCheckType::Quantity, 0);
        $adjustment = $this->makeAdjustment($check);

        // Sau kiểm kê, hàng được xuất bớt 8 qua StockService (kho đã mở băng).
        app(StockService::class)->decrease([
            'warehouse_id'     => $this->warehouse->id,
            'product_id'       => $this->product->id,
            'location_id'      => $this->locA->id,
            'lot_id'           => $this->lot->id,
            'quantity'         => 8,
            'transaction_type' => StockService::TYPE_ISSUE,
            'reference_id'     => 1,
            'reference_type'   => 'stock_issue',
            'reference_code'   => 'PX-TEST',
            'created_by'       => $this->admin->id,
        ]);
        $ledgerBefore = StockLedger::query()->count();

        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), ['lock_version' => $adjustment->lock_version])->assertSessionHas('error');

        $this->assertSame(DocumentStatus::Draft, $adjustment->fresh()->status, 'Phiếu phải còn Nháp để xử lý lại.');
        $this->assertEquals(2, $this->stockQty());
        $this->assertSame($ledgerBefore, StockLedger::query()->count(), 'Không được ghi ledger một phần.');
    }

    // ── Điều chỉnh vị trí ────────────────────────────────────────────────

    public function test_location_check_moves_stock_to_actual_location_without_ledger_or_quantity_change(): void
    {
        $check      = $this->completedCheck(InventoryCheckType::Location, null, $this->locB->id);
        $adjustment = $this->makeAdjustment($check);

        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), ['lock_version' => $adjustment->lock_version])->assertSessionHas('success');

        $stock = Stock::query()->where('product_id', $this->product->id)->sole();
        $this->assertSame($this->locB->id, (int) $stock->current_location_id);
        $this->assertEquals(10, $stock->quantity);
        $legs = StockLedger::query()->where('transaction_type', \App\Enums\LedgerTransactionType::Transfer->value)->get();
        $this->assertSame(2, $legs->count(), 'Chuyển vị trí ghi một cặp Ra/Vào.');
        $this->assertSame([$adjustment->code], $legs->pluck('reference_code')->unique()->values()->all());
        $this->assertSame(2, StockLedger::query()->count());
    }

    public function test_both_check_applies_location_then_quantity_at_actual_location(): void
    {
        $check      = $this->completedCheck(InventoryCheckType::Both, 12, $this->locC->id);
        $adjustment = $this->makeAdjustment($check);

        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), ['lock_version' => $adjustment->lock_version])->assertSessionHas('success');

        $stock = Stock::query()->where('product_id', $this->product->id)->sole();
        $this->assertSame($this->locC->id, (int) $stock->current_location_id);
        $this->assertEquals(12, $stock->quantity);
        $row = $this->ledgerRows()
            ->reject(fn ($l) => $l->transaction_type === \App\Enums\LedgerTransactionType::Transfer)
            ->sole();
        $this->assertSame($this->locC->id, (int) $row->location_id);
        $this->assertSame(LedgerDirection::In, $row->direction);
        $this->assertEquals(12, $row->balance_after);
    }

    public function test_actual_location_override_in_another_warehouse_is_rejected_and_nothing_is_created(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Both, 10, $this->locB->id);
        $line  = $check->details()->firstOrFail();

        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check, [
            'actual_location_id' => [$line->id => $this->locOtherWarehouse->id],
        ]))->assertSessionHas('error', 'Vị trí thực tế phải là vị trí thực thuộc kho của phiếu kiểm kê.');

        $this->assertSame(0, StockAdjustment::query()->count());
        $this->assertNull($line->fresh()->locked_by_adjustment_id);
    }

    // ── Chặn trùng / hủy → tạo lại ───────────────────────────────────────

    public function test_second_adjustment_for_same_line_is_rejected_with_existing_code_in_message(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7);
        $first = $this->makeAdjustment($check);

        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check))
            ->assertRedirect(route('stocktakes.adjustment.create', $check))
            ->assertSessionHas('error');

        $this->assertStringContainsString($first->code, session('error'));
        $this->assertSame(1, StockAdjustment::query()->count());
    }

    public function test_cancel_leaves_stock_untouched_and_frees_line_for_new_adjustment(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7);
        $first = $this->makeAdjustment($check);

        $this->post(route('stocktakes.adjustment.cancel', [$check, $first]), ['lock_version' => $first->lock_version])->assertSessionHas('success');

        $this->assertSame(DocumentStatus::Cancelled, $first->fresh()->status);
        $this->assertEquals(10, $this->stockQty());
        $this->assertSame(0, StockLedger::query()->count());
        $this->assertNull($check->details()->first()->locked_by_adjustment_id);

        $second = $this->makeAdjustment($check);
        $this->assertNotSame($first->id, $second->id);
        $this->post(route('stocktakes.adjustment.complete', [$check, $second]), ['lock_version' => $second->lock_version])->assertSessionHas('success');
        $this->assertEquals(7, $this->stockQty());
        $this->assertCount(1, $this->ledgerRows(), 'Chỉ phiếu thứ hai được ghi sổ.');
    }

    public function test_completed_adjustment_cannot_be_cancelled_and_still_blocks_new_one(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7);
        $adj   = $this->makeAdjustment($check);
        $this->post(route('stocktakes.adjustment.complete', [$check, $adj]), ['lock_version' => $adj->lock_version]);

        $this->post(route('stocktakes.adjustment.cancel', [$check, $adj]), ['lock_version' => $adj->fresh()->lock_version])
            ->assertSessionHas('error', 'Chỉ có thể thao tác trên phiếu điều chỉnh ở trạng thái Nháp.');
        $this->assertSame(DocumentStatus::Completed, $adj->fresh()->status);

        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check))->assertSessionHas('error');
        $this->assertSame(1, StockAdjustment::query()->count());
        $this->assertEquals(7, $this->stockQty());
    }

    // ── Điều kiện phiếu kiểm kê gốc ──────────────────────────────────────

    public function test_cannot_adjust_a_check_that_is_not_completed(): void
    {
        $check = $this->makeStartedCheck(InventoryCheckType::Quantity);
        app(InventoryCheckService::class)->updateDetails($check, [['id' => $check->details()->first()->id, 'actual_qty' => 7]]);

        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check))
            ->assertSessionHas('error', 'Chỉ có thể tạo phiếu điều chỉnh từ phiếu kiểm kê đã chốt số liệu.');

        $this->assertSame(0, StockAdjustment::query()->count());
    }

    public function test_check_moves_from_adjusting_to_completed_only_when_all_discrepancies_adjusted(): void
    {
        $product2 = \App\Models\Master\Product::factory()->create();
        $lot2     = \App\Models\Inventory\Lot::create(['product_id' => $product2->id, 'lot_code' => 'L2', 'lot_number' => 2]);
        Stock::create([
            'warehouse_id'        => $this->warehouse->id,
            'product_id'          => $product2->id,
            'lot_id'              => $lot2->id,
            'current_location_id' => $this->locB->id,
            'quantity'            => 5,
            'reserved_qty'        => 0,
        ]);

        $check = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $lines = $check->details()->orderBy('id')->get();
        $this->assertCount(2, $lines);

        app(InventoryCheckService::class)->updateDetails($check, [
            ['id' => $lines[0]->id, 'actual_qty' => 8],
            ['id' => $lines[1]->id, 'actual_qty' => 3],
        ]);
        $check = app(InventoryCheckService::class)->complete($check);
        $this->assertSame(\App\Enums\InventoryCheckStatus::Adjusting, $check->status);

        // Điều chỉnh dòng 1 và duyệt -> còn dòng 2 chưa điều chỉnh nên phiếu kiểm kê vẫn là Adjusting
        $adj1 = app(\App\Services\Stocktake\StockAdjustmentService::class)->create($check, ['adjustment_date' => now()->toDateString()], [$lines[0]->id]);
        app(\App\Services\Stocktake\StockAdjustmentService::class)->complete($adj1);
        $this->assertSame(\App\Enums\InventoryCheckStatus::Adjusting, $check->fresh()->status);

        // Điều chỉnh dòng 2 và duyệt -> hết dòng lệch, phiếu kiểm kê tự chuyển sang Completed
        $adj2 = app(\App\Services\Stocktake\StockAdjustmentService::class)->create($check->fresh(), ['adjustment_date' => now()->toDateString()], [$lines[1]->id]);
        app(\App\Services\Stocktake\StockAdjustmentService::class)->complete($adj2);
        $this->assertSame(\App\Enums\InventoryCheckStatus::Completed, $check->fresh()->status);
    }

    public function test_adjustment_must_belong_to_the_stocktake_in_the_url(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7);
        $adjustment = $this->makeAdjustment($check);
        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), ['lock_version' => $adjustment->lock_version])->assertSessionHas('success');
        $other = $this->completedCheck(InventoryCheckType::Quantity, 7);

        foreach ([
            ['get', 'stocktakes.adjustment.show'], ['get', 'stocktakes.adjustment.edit'],
            ['post', 'stocktakes.adjustment.complete'], ['post', 'stocktakes.adjustment.cancel'],
        ] as [$method, $route]) {
            $this->$method(route($route, [$other, $adjustment]))->assertNotFound();
        }

        $this->get(route('stocktakes.adjustment.show', [$check, $adjustment]))->assertOk();
    }

    // ── Validation ───────────────────────────────────────────────────────

    public function test_store_validation_errors(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7);
        $line  = $check->details()->firstOrFail();

        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check, ['detail_ids' => []]))
            ->assertSessionHasErrors('detail_ids');
        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check, ['adjustment_date' => '']))
            ->assertSessionHasErrors('adjustment_date');
        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check, ['detail_ids' => [999999]]))
            ->assertSessionHasErrors('detail_ids.0');
        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check, ['actual_qty' => [$line->id => -1]]))
            ->assertSessionHasErrors('actual_qty.' . $line->id);
        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check, ['actual_location_id' => [$line->id => 999999]]))
            ->assertSessionHasErrors('actual_location_id.' . $line->id);

        $this->assertSame(0, StockAdjustment::query()->count());
    }

    // ── Phân quyền ───────────────────────────────────────────────────────

    public function test_guest_is_redirected_to_login(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7);
        auth()->logout();

        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check))->assertRedirect(route('login'));
        $this->assertSame(0, StockAdjustment::query()->count());
    }

    public function test_staff_can_view_but_cannot_create_complete_or_cancel(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7);
        $adj   = $this->makeAdjustment($check);

        $staff = $this->memberOf('Kho');
        $this->actingAs($staff);

        $this->get(route('stocktakes.adjustment.show', [$check, $adj]))->assertOk();
        $this->get(route('stocktakes.adjustment.create', $check))->assertForbidden();
        $this->post(route('stocktakes.adjustment.store', $check), $this->storePayload($check))->assertForbidden();
        $this->put(route('stocktakes.adjustment.update', [$check, $adj]), $this->storePayload($check))->assertForbidden();
        $this->post(route('stocktakes.adjustment.complete', [$check, $adj]))->assertForbidden();
        $this->post(route('stocktakes.adjustment.cancel', [$check, $adj]))->assertForbidden();

        $this->assertSame(DocumentStatus::Draft, $adj->fresh()->status);
        $this->assertEquals(10, $this->stockQty());
        $this->assertSame(0, StockLedger::query()->count());
    }

    public function test_warehouse_manager_can_complete_but_other_department_manager_cannot(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7);
        $adj   = $this->makeAdjustment($check);

        $this->actingAsManager('Kế toán');
        $this->post(route('stocktakes.adjustment.complete', [$check, $adj]))->assertForbidden();
        $this->assertSame(DocumentStatus::Draft, $adj->fresh()->status);

        $this->actingAsManager('Kho');
        $this->post(route('stocktakes.adjustment.complete', [$check, $adj]), ['lock_version' => $adj->lock_version])->assertSessionHas('success');
        $this->assertSame(DocumentStatus::Completed, $adj->fresh()->status);
        $this->assertEquals(7, $this->stockQty());
    }

    public function test_completed_adjustment_cannot_be_edited(): void
    {
        $check = $this->completedCheck(InventoryCheckType::Quantity, 7);
        $adj   = $this->makeAdjustment($check);
        $this->post(route('stocktakes.adjustment.complete', [$check, $adj]), ['lock_version' => $adj->lock_version]);

        $this->put(route('stocktakes.adjustment.update', [$check, $adj]), $this->storePayload($check, [
            'lock_version' => $adj->fresh()->lock_version,
            'note'         => 'Sửa lén',
        ]))
            ->assertForbidden();

        $this->assertSame('Điều chỉnh test', $adj->fresh()->note);
    }
}
