<?php

namespace Tests\Feature\Outbound;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckType;
use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockIssue;
use App\Services\Stocktake\InventoryCheckService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * B8 — Phiếu xuất kho qua HTTP (Controller/Service/Request thuộc A, chỉ gọi,
 * không sửa): giữ chỗ khi lưu Nháp, trừ tồn + ledger khi hoàn thành, hủy trả
 * giữ chỗ, chặn khi kho đóng băng, validation và phân quyền. Kiểm tra cả
 * `stocks`, `stock_ledger` lẫn phản hồi (session).
 */
class StockIssueTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;

    private Account $admin;
    private Warehouse $warehouse;
    private Location $location;
    private Product $product;
    private Lot $lot;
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
        $this->location  = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->product   = Product::factory()->create();
        $this->lot       = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'L1', 'lot_number' => 1]);
        $this->receiver  = Employee::factory()->create();

        Stock::create([
            'warehouse_id'        => $this->warehouse->id,
            'product_id'          => $this->product->id,
            'lot_id'              => $this->lot->id,
            'current_location_id' => $this->location->id,
            'quantity'            => 10,
            'reserved_qty'        => 0,
        ]);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function line(float $qty = 4, array $override = []): array
    {
        return array_replace([
            'product_id'   => $this->product->id,
            'uom_id'       => $this->product->uom_id,
            'expected_qty' => $qty,
            'actual_qty'   => 0,
            'location_id'  => $this->location->id,
            'receiver_id'  => $this->receiver->id,
            'lot_number'   => '1',
        ], $override);
    }

    private function payload(array $override = []): array
    {
        // Form xuất kho luôn gửi ô `code` (rỗng = tự sinh mã); service đọc
        // thẳng $header['code'] nên phải có key này (xem BA-016).
        return array_replace([
            'warehouse_id' => $this->warehouse->id,
            'code'         => '',
            'issue_date'   => now()->toDateString(),
            'note'         => 'Xuất test',
            'lines'        => [$this->line()],
        ], $override);
    }

    private function makeIssue(float $qty = 4): StockIssue
    {
        $this->post(route('issues.store'), $this->payload(['lines' => [$this->line($qty)]]))->assertSessionHasNoErrors();

        return StockIssue::query()->latest('id')->firstOrFail();
    }

    private function stock(): Stock
    {
        return Stock::query()->where('product_id', $this->product->id)->sole();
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

    // ── Lưu Nháp: giữ chỗ, chưa trừ tồn ─────────────────────────────────

    public function test_store_creates_draft_and_reserves_stock_without_deducting(): void
    {
        $this->post(route('issues.store'), $this->payload())->assertSessionHasNoErrors()->assertRedirect();

        $issue = StockIssue::query()->firstOrFail();
        $this->assertSame(DocumentStatus::Draft, $issue->status);
        $this->assertNotEmpty($issue->code);
        $this->assertSame(1, $issue->lines()->count());
        $this->assertEquals(4, $issue->lines()->first()->expected_qty);

        $detail = $issue->lines()->first()->details()->sole();
        $this->assertSame($this->lot->id, (int) $detail->lot_id);
        $this->assertSame($this->location->id, (int) $detail->location_id);

        $this->assertEquals(10, $this->stock()->quantity, 'Nháp chưa trừ tồn.');
        $this->assertEquals(4, $this->stock()->reserved_qty, 'Nháp giữ chỗ đúng số lượng dự kiến.');
        $this->assertSame(0, StockLedger::query()->count());
    }

    public function test_update_re_reserves_with_new_quantity(): void
    {
        $issue = $this->makeIssue(4);

        $this->put(route('issues.update', $issue), $this->payload([
            'lock_version' => $issue->lock_version,
            'lines'        => [$this->line(7)],
        ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertEquals(7, $this->stock()->reserved_qty, 'Giữ chỗ cũ được trả rồi giữ lại theo số mới.');
        $this->assertEquals(10, $this->stock()->quantity);
        $this->assertEquals(7, $issue->fresh()->lines()->first()->expected_qty);
    }

    public function test_cannot_reserve_more_than_available_stock_including_other_drafts(): void
    {
        $this->makeIssue(8);

        $this->post(route('issues.store'), $this->payload(['lines' => [$this->line(5)]]))
            ->assertSessionHasErrors();

        $this->assertSame(1, StockIssue::query()->count());
        $this->assertEquals(8, $this->stock()->reserved_qty);
    }

    // ── Hoàn thành: trừ tồn + ledger ─────────────────────────────────────

    public function test_complete_deducts_stock_releases_reservation_and_writes_out_ledger(): void
    {
        $issue = $this->makeIssue(4);

        $this->post(route('issues.complete', $issue), ['lock_version' => $issue->lock_version])
            ->assertRedirect()
            ->assertSessionHas('success');

        $issue->refresh();
        $this->assertSame(DocumentStatus::Completed, $issue->status);
        $this->assertSame($this->admin->id, (int) $issue->approved_by);
        $this->assertEquals(6, $this->stock()->quantity);
        $this->assertEquals(0, $this->stock()->reserved_qty);

        $row = StockLedger::query()->sole();
        $this->assertSame(LedgerTransactionType::Issue, $row->transaction_type);
        $this->assertSame(LedgerDirection::Out, $row->direction);
        $this->assertEquals(4, $row->quantity);
        $this->assertEquals(6, $row->balance_after);
        $this->assertSame('stock_issue', $row->reference_type);
        $this->assertSame($issue->id, (int) $row->reference_id);
        $this->assertSame($issue->code, $row->reference_code);
    }

    public function test_complete_twice_does_not_deduct_twice(): void
    {
        $issue      = $this->makeIssue(4);
        $staleIssue = StockIssue::findOrFail($issue->id);

        $this->post(route('issues.complete', $issue), ['lock_version' => $issue->lock_version]);

        $this->post(route('issues.complete', $issue), ['lock_version' => $issue->fresh()->lock_version])
            ->assertSessionHas('error', 'Chỉ có thể duyệt phiếu đang ở trạng thái Nháp.');

        try {
            app(\App\Services\StockMovement\StockIssueService::class)->complete($staleIssue);
            $this->fail('Phải chặn duyệt đúp ngay cả khi cầm bản ghi Nháp cũ trong bộ nhớ.');
        } catch (\App\Exceptions\DocumentConflictException $e) {
            $this->assertStringContainsString('Phiếu đã được người khác thay đổi', $e->getMessage());
        }

        $this->assertEquals(6, $this->stock()->quantity);
        $this->assertSame(1, StockLedger::query()->count());
    }

    public function test_complete_is_blocked_while_warehouse_is_frozen_and_works_after_unfreeze(): void
    {
        $issue  = $this->makeIssue(4);
        $checks = app(InventoryCheckService::class);
        $draft  = $checks->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => InventoryCheckScope::EntireWarehouse->value,
            'check_type'   => InventoryCheckType::Quantity->value,
            'check_date'   => now()->toDateString(),
        ], []);
        $counter = Employee::factory()->create();
        $draft->details()->update(['assignment_id' => $counter->id]);
        $check  = $checks->start($draft);

        $this->post(route('issues.complete', $issue), ['lock_version' => $issue->lock_version])->assertSessionHas('error');
        $this->assertStringContainsString('Không thể duyệt phiếu xuất ' . $issue->code, session('error'));
        $this->assertStringContainsString($check->code, session('error'));

        $this->assertSame(DocumentStatus::Draft, $issue->fresh()->status, 'Phiếu phải còn Nháp.');
        $this->assertEquals(10, $this->stock()->quantity);
        $this->assertEquals(4, $this->stock()->reserved_qty, 'Giữ chỗ không bị mất khi bị chặn.');
        $this->assertSame(0, StockLedger::query()->count());

        $checks->cancel($check);

        $this->post(route('issues.complete', $issue), ['lock_version' => $issue->fresh()->lock_version])->assertSessionHas('success');
        $this->assertEquals(6, $this->stock()->quantity);
    }

    // ── Hủy ──────────────────────────────────────────────────────────────

    public function test_cancel_draft_releases_reservation_and_leaves_quantity(): void
    {
        $issue = $this->makeIssue(4);

        $this->post(route('issues.cancel', $issue), ['lock_version' => $issue->lock_version])->assertSessionHas('success');

        $this->assertSame(DocumentStatus::Cancelled, $issue->fresh()->status);
        $this->assertEquals(0, $this->stock()->reserved_qty);
        $this->assertEquals(10, $this->stock()->quantity);
        $this->assertSame(0, StockLedger::query()->count());

        $this->post(route('issues.cancel', $issue), ['lock_version' => $issue->fresh()->lock_version])->assertSessionHas('error', 'Phiếu đã được hủy trước đó.');
        $this->post(route('issues.complete', $issue), ['lock_version' => $issue->fresh()->lock_version])->assertSessionHas('error');
        $this->assertEquals(10, $this->stock()->quantity);
    }

    public function test_completed_issue_cannot_be_cancelled_or_edited(): void
    {
        $issue = $this->makeIssue(4);
        $this->post(route('issues.complete', $issue), ['lock_version' => $issue->lock_version]);

        $this->post(route('issues.cancel', $issue), ['lock_version' => $issue->fresh()->lock_version])
            ->assertSessionHas('error', 'Không thể hủy phiếu đã hoàn thành. Vui lòng tạo phiếu điều chỉnh.');

        $this->put(route('issues.update', $issue), $this->payload([
            'lock_version' => $issue->fresh()->lock_version,
            'lines'        => [$this->line(1)],
        ]))
            ->assertSessionHas('error');

        $this->assertSame(DocumentStatus::Completed, $issue->fresh()->status);
        $this->assertEquals(6, $this->stock()->quantity);
        $this->assertEquals(4, $issue->fresh()->lines()->first()->expected_qty);
    }

    // ── Validation ───────────────────────────────────────────────────────

    public function test_store_validation_errors(): void
    {
        $cases = [
            'warehouse_id'            => $this->payload(['warehouse_id' => null]),
            'issue_date'              => $this->payload(['issue_date' => '']),
            'lines'                   => $this->payload(['lines' => []]),
            'lines.0.product_id'      => $this->payload(['lines' => [$this->line(4, ['product_id' => null])]]),
            'lines.0.expected_qty'    => $this->payload(['lines' => [$this->line(0)]]),
            'lines.0.location_id'     => $this->payload(['lines' => [$this->line(4, ['location_id' => null])]]),
            'lines.0.receiver_id'     => $this->payload(['lines' => [$this->line(4, ['receiver_id' => null])]]),
            'lines.0.lot_number'      => $this->payload(['lines' => [$this->line(4, ['lot_number' => null])]]),
        ];

        foreach ($cases as $field => $data) {
            $this->post(route('issues.store'), $data)->assertSessionHasErrors($field);
        }

        $this->assertSame(0, StockIssue::query()->count());
        $this->assertEquals(0, $this->stock()->reserved_qty);
    }

    public function test_store_rejects_duplicate_code_and_unknown_lot(): void
    {
        $this->post(route('issues.store'), $this->payload(['code' => 'PX-TRUNG']))->assertSessionHasNoErrors();

        $this->post(route('issues.store'), $this->payload(['code' => 'PX-TRUNG', 'lines' => [$this->line(1)]]))
            ->assertSessionHasErrors(['code' => 'Mã phiếu đã tồn tại.']);

        $this->post(route('issues.store'), $this->payload(['lines' => [$this->line(1, ['lot_number' => '99'])]]))
            ->assertSessionHasErrors();

        $this->assertSame(1, StockIssue::query()->count());
    }

    // ── Phân quyền ───────────────────────────────────────────────────────

    public function test_guest_is_redirected_to_login(): void
    {
        auth()->logout();

        $this->get(route('issues.create'))->assertRedirect(route('login'));
        $this->post(route('issues.store'), $this->payload())->assertRedirect(route('login'));
        $this->assertSame(0, StockIssue::query()->count());
    }

    public function test_staff_can_view_but_not_write(): void
    {
        $issue = $this->makeIssue(4);

        $staff = $this->memberOf('Kế toán');
        $this->actingAs($staff);

        $this->get(route('issues.show', $issue))->assertOk();
        $this->get(route('issues.create'))->assertForbidden();
        $this->post(route('issues.store'), $this->payload())->assertForbidden();
        $this->put(route('issues.update', $issue), $this->payload())->assertForbidden();
        $this->post(route('issues.complete', $issue))->assertForbidden();
        $this->post(route('issues.cancel', $issue))->assertForbidden();
        $this->get(route('issues.stock-locations', $this->product))->assertForbidden();

        $this->assertSame(DocumentStatus::Draft, $issue->fresh()->status);
        $this->assertEquals(10, $this->stock()->quantity);
        $this->assertEquals(4, $this->stock()->reserved_qty);
        $this->assertSame(1, StockIssue::query()->count());
    }

    public function test_manager_of_other_department_is_forbidden_but_warehouse_manager_can_complete(): void
    {
        $issue = $this->makeIssue(4);

        $this->actingAsManager('Kế toán');
        $this->post(route('issues.complete', $issue))->assertForbidden();
        $this->post(route('issues.store'), $this->payload())->assertForbidden();
        $this->assertSame(DocumentStatus::Draft, $issue->fresh()->status);

        $this->actingAsManager('Kho');
        $this->post(route('issues.complete', $issue), ['lock_version' => $issue->lock_version])->assertSessionHas('success');
        $this->assertEquals(6, $this->stock()->quantity);
    }
}
