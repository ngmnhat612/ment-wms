<?php

namespace Tests\Feature\Stocktake;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Stocktake\InventoryCheck;
use App\Services\Inventory\StockFrozenException;
use App\Services\Inventory\StockService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

class InventoryCheckTest extends TestCase
{
    use BuildsStocktakeFixtures;
    use RefreshDatabase;
    use SeedsPermissionCatalog;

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

    private function payload(array $override = []): array
    {
        return array_replace([
            'warehouse_id' => $this->warehouse->id,
            'check_scope' => InventoryCheckScope::EntireWarehouse->value,
            'check_type' => InventoryCheckType::Quantity->value,
            'check_date' => now()->toDateString(),
            'purpose' => 'Kiểm kê cuối năm',
        ], $override);
    }

    private function createCheck(array $override = []): InventoryCheck
    {
        $this->post(route('stocktakes.store'), $this->payload($override))->assertSessionHasNoErrors();

        return InventoryCheck::query()->latest('id')->firstOrFail();
    }

    private function frozen(InventoryCheck $check): bool
    {
        return $check->freezes()->whereNull('unfrozen_at')->exists();
    }

    private function assertWarehouseLocked(int $locationId): void
    {
        try {
            app(StockService::class)->assertNotFrozen($this->warehouse->id, [$locationId]);
            $this->fail('Kho phải đang bị đóng băng.');
        } catch (StockFrozenException $e) {
            $this->addToAssertionCount(1);
        }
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

    public function test_store_creates_draft_with_lines_from_current_stock(): void
    {
        $this->post(route('stocktakes.store'), $this->payload())->assertSessionHasNoErrors()->assertRedirect();

        $check = InventoryCheck::query()->firstOrFail();
        $this->assertSame(InventoryCheckStatus::Draft, $check->status);
        $this->assertSame(InventoryCheckScope::EntireWarehouse, $check->check_scope);
        $this->assertSame($this->admin->id, (int) $check->created_by);
        $this->assertSame(1, $check->details()->count());
        $this->assertEquals(10, $check->details()->first()->system_qty);
        $this->assertFalse($this->frozen($check));
    }

    public function test_store_validation_errors(): void
    {
        $this->post(route('stocktakes.store'), $this->payload(['warehouse_id' => null]))->assertSessionHasErrors('warehouse_id');
        $this->post(route('stocktakes.store'), $this->payload(['warehouse_id' => 999999]))->assertSessionHasErrors('warehouse_id');
        $this->post(route('stocktakes.store'), $this->payload(['check_scope' => 99]))->assertSessionHasErrors('check_scope');
        $this->post(route('stocktakes.store'), $this->payload(['check_type' => 99]))->assertSessionHasErrors('check_type');
        $this->post(route('stocktakes.store'), $this->payload(['check_date' => 'không phải ngày']))->assertSessionHasErrors('check_date');
        $this->post(route('stocktakes.store'), $this->payload(['purpose' => str_repeat('a', 201)]))->assertSessionHasErrors('purpose');

        $this->assertSame(0, InventoryCheck::query()->count());
    }

    public function test_by_area_scope_requires_locations(): void
    {
        $this->post(route('stocktakes.store'), $this->payload(['check_scope' => InventoryCheckScope::ByArea->value]))
            ->assertSessionHasErrors(['location_ids' => 'Vui lòng chọn ít nhất một khu vực / vị trí khi kiểm kê theo khu vực.']);

        $this->assertSame(0, InventoryCheck::query()->count());
    }

    public function test_overlapping_check_is_rejected_with_domain_message(): void
    {
        $first = $this->createCheck();

        $this->post(route('stocktakes.store'), $this->payload())
            ->assertRedirect(route('stocktakes.create'))
            ->assertSessionHas('error');

        $this->assertStringContainsString($first->code, session('error'));
        $this->assertSame(1, InventoryCheck::query()->count());
    }

    public function test_update_regenerates_lines_while_draft_and_is_refused_once_started(): void
    {
        $check = $this->createCheck(['check_scope' => InventoryCheckScope::ByArea->value, 'location_ids' => [$this->locB->id]]);
        $this->assertSame(0, $check->details()->count(), 'Vị trí B không có tồn.');

        $this->put(route('stocktakes.update', $check), $this->payload([
            'lock_version' => $check->lock_version,
            'check_scope' => InventoryCheckScope::ByArea->value,
            'location_ids' => [$this->locA->id],
            'purpose' => 'Đã sửa',
        ]))->assertSessionHasNoErrors()->assertRedirect(route('stocktakes.show', $check));

        $this->assertSame(1, $check->details()->count());
        $this->assertSame('Đã sửa', $check->fresh()->purpose);

        $this->assignDefaultCounter($check);
        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version]);
        $this->get(route('stocktakes.edit', $check))
            ->assertRedirect(route('stocktakes.show', $check))
            ->assertSessionHas('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');
    }

    public function test_start_freezes_whole_warehouse_and_blocks_stock_changes(): void
    {
        $check = $this->createCheck();
        $this->assignDefaultCounter($check);

        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version])
            ->assertRedirect(route('stocktakes.show', $check))
            ->assertSessionHas('success');

        $this->assertSame(InventoryCheckStatus::InProgress, $check->fresh()->status);
        $this->assertTrue($this->frozen($check));
        $this->assertWarehouseLocked($this->locA->id);
        $this->assertWarehouseLocked($this->locC->id);
    }

    public function test_start_twice_is_rejected_and_keeps_single_freeze(): void
    {
        $check = $this->createCheck();
        $this->assignDefaultCounter($check);
        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version]);

        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version])->assertSessionHas('error');

        $this->assertSame(1, $check->freezes()->count());
    }

    public function test_update_details_over_http_saves_counts_and_is_refused_on_draft(): void
    {
        $check = $this->createCheck();
        $detail = $check->details()->firstOrFail();

        $this->put(route('stocktakes.details.update', $check), ['details' => [['id' => $detail->id, 'actual_qty' => 6, 'lock_version' => $detail->lock_version]]])
            ->assertSessionHas('error');
        $this->assertNull($detail->fresh()->actual_qty);

        $this->assignDefaultCounter($check);
        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version]);
        $detail->refresh();
        $this->put(route('stocktakes.details.update', $check), ['details' => [['id' => $detail->id, 'actual_qty' => 6, 'lock_version' => $detail->lock_version]]])
            ->assertSessionHas('success', 'Đã lưu số liệu đếm.');
        $this->assertEquals(6, $detail->fresh()->actual_qty);
    }

    public function test_complete_is_blocked_with_uncounted_lines_then_unfreezes_once_counted(): void
    {
        $check = $this->createCheck();
        $this->assignDefaultCounter($check);
        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version]);

        $this->post(route('stocktakes.complete', $check), ['lock_version' => $check->fresh()->lock_version])->assertSessionHas('error');
        $this->assertStringContainsString('chưa đếm', session('error'));
        $this->assertSame(InventoryCheckStatus::InProgress, $check->fresh()->status);
        $this->assertTrue($this->frozen($check), 'Hoàn thành thất bại thì kho vẫn bị đóng băng.');

        $detail = $check->details()->firstOrFail();
        $this->put(route('stocktakes.details.update', $check), ['details' => [['id' => $detail->id, 'actual_qty' => 10, 'lock_version' => $detail->lock_version]]]);
        $this->post(route('stocktakes.complete', $check), ['lock_version' => $check->fresh()->lock_version])->assertSessionHas('success');

        $this->assertSame(InventoryCheckStatus::Completed, $check->fresh()->status);
        $this->assertFalse($this->frozen($check));
        app(StockService::class)->assertNotFrozen($this->warehouse->id, [$this->locA->id]);
        $this->assertEquals(10, Stock::query()->where('product_id', $this->product->id)->value('quantity'));
    }

    public function test_cancel_in_progress_unfreezes_and_cancel_twice_is_rejected(): void
    {
        $check = $this->createCheck();
        $this->assignDefaultCounter($check);
        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version]);

        $this->post(route('stocktakes.cancel', $check), ['lock_version' => $check->fresh()->lock_version])->assertSessionHas('success');
        $this->assertSame(InventoryCheckStatus::Cancelled, $check->fresh()->status);
        $this->assertFalse($this->frozen($check));
        app(StockService::class)->assertNotFrozen($this->warehouse->id, [$this->locA->id]);

        $this->post(route('stocktakes.cancel', $check), ['lock_version' => $check->fresh()->lock_version])->assertSessionHas('error');
        $this->assertSame(InventoryCheckStatus::Cancelled, $check->fresh()->status);
    }

    public function test_by_area_freeze_leaves_other_locations_free_and_is_lifted_on_cancel(): void
    {
        $check = $this->createCheck(['check_scope' => InventoryCheckScope::ByArea->value, 'location_ids' => [$this->locA->id]]);
        $this->assignDefaultCounter($check);
        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version]);

        $this->assertWarehouseLocked($this->locA->id);
        app(StockService::class)->assertNotFrozen($this->warehouse->id, [$this->locB->id]);

        $this->post(route('stocktakes.cancel', $check), ['lock_version' => $check->fresh()->lock_version]);
        app(StockService::class)->assertNotFrozen($this->warehouse->id, [$this->locA->id]);
        $this->addToAssertionCount(1);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        auth()->logout();

        $this->post(route('stocktakes.store'), $this->payload())->assertRedirect(route('login'));
        $this->assertSame(0, InventoryCheck::query()->count());
    }

    public function test_staff_can_view_but_not_write(): void
    {
        $check = $this->createCheck();

        $staff = $this->memberOf('Kho');
        $this->actingAs($staff);

        $this->get(route('stocktakes.index'))->assertOk();
        $this->get(route('stocktakes.show', $check))->assertOk();
        $this->get(route('stocktakes.create'))->assertOk();
        $this->post(route('stocktakes.start', $check))->assertForbidden();
        $this->put(route('stocktakes.details.update', $check), ['details' => []])->assertForbidden();
        $this->post(route('stocktakes.complete', $check))->assertForbidden();
        $this->post(route('stocktakes.cancel', $check))->assertForbidden();

        $this->assertSame(InventoryCheckStatus::Draft, $check->fresh()->status);
        $this->assertFalse($this->frozen($check));
    }

    public function test_only_warehouse_department_manager_can_start(): void
    {
        $check = $this->createCheck();
        $this->assignDefaultCounter($check);

        $this->actingAsManager('Kế toán');
        $this->post(route('stocktakes.start', $check))->assertForbidden();
        $this->assertSame(InventoryCheckStatus::Draft, $check->fresh()->status);

        $this->actingAsManager('Kho');
        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version])->assertSessionHas('success');
        $this->assertTrue($this->frozen($check));
    }

    public function test_assigned_counter_can_count_own_line_but_cannot_tamper_another_counters_line(): void
    {
        // Add a second stock row at locB so the check has 2 distinct lines
        Stock::create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'current_location_id' => $this->locB->id,
            'lot_id' => $this->lot->id,
            'quantity' => 6,
            'reserved_qty' => 0,
            'status' => 1,
        ]);

        $check = $this->createCheck();
        $details = $check->details()->orderBy('id')->get();
        $this->assertCount(2, $details);

        $counterA = $this->memberOf('Kho', 'Nhân viên');
        $counterB = $this->memberOf('Kho', 'Nhân viên');
        $this->warehouse->employees()->syncWithoutDetaching([$counterA->employee_id, $counterB->employee_id]);

        $this->actingAs($this->admin);
        $this->post(route('stocktakes.assign-counter', $check), [
            'lock_version' => $check->fresh()->lock_version,
            'detail_ids' => [$details[0]->id],
            'employee_id' => $counterA->employee_id,
        ])->assertSessionHas('success');

        $this->post(route('stocktakes.assign-counter', $check), [
            'lock_version' => $check->fresh()->lock_version,
            'detail_ids' => [$details[1]->id],
            'employee_id' => $counterB->employee_id,
        ])->assertSessionHas('success');

        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version])
            ->assertSessionHas('success');

        $ownDetail = $details[0]->fresh();
        $otherDetail = $details[1]->fresh();

        // Counter A CAN update their own assigned line
        $this->actingAs($counterA);
        $this->put(route('stocktakes.details.update', $check), [
            'details' => [[
                'id' => $ownDetail->id,
                'actual_qty' => 9,
                'lock_version' => $ownDetail->lock_version,
                'dirty' => '1',
            ]],
        ])->assertSessionHas('success');
        $this->assertEqualsWithDelta(9, (float) $ownDetail->fresh()->actual_qty, 0.0001);

        // Counter A CANNOT tamper with Counter B's assigned line (IDOR blocked with 403)
        $this->put(route('stocktakes.details.update', $check), [
            'details' => [[
                'id' => $otherDetail->id,
                'actual_qty' => 0,
                'lock_version' => $otherDetail->lock_version,
                'dirty' => '1',
            ]],
        ])->assertForbidden();
        $this->assertNull($otherDetail->fresh()->actual_qty);
    }
}
