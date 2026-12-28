<?php

namespace Tests\Feature\StocktakeOps;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Exports\StocktakeDiscrepancyExport;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Product;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Services\Stocktake\InventoryCheckService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

/**
 * A10 — Kiểm kê vận hành: giao người đếm, lọc, in phiếu, xuất Excel chênh lệch,
 * cảnh báo dòng chưa đếm. Chỉ gọi Service/Repository của B, không sửa.
 *
 * Fixture: kho có 2 dòng tồn: 10 tại vị trí A, 5 tại vị trí B (vật tư khác).
 */
class StocktakeOpsTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;
    use BuildsStocktakeFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->buildFixtures();

        $admin = Account::factory()->create();
        $admin->assignRole('Admin');
        $this->actingAs($admin);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function service(): InventoryCheckService
    {
        return app(InventoryCheckService::class);
    }

    private function addSecondStockLine(): void
    {
        $product = Product::factory()->create();
        $lot     = Lot::create(['product_id' => $product->id, 'lot_code' => 'L' . $product->id, 'lot_number' => $product->id]);

        Stock::create([
            'warehouse_id'        => $this->warehouse->id,
            'product_id'          => $product->id,
            'lot_id'              => $lot->id,
            'current_location_id' => $this->locB->id,
            'quantity'            => 5,
            'reserved_qty'        => 0,
        ]);
    }

    /** Phiếu Nháp có 2 dòng (tồn 10 và 5), chưa gán người kiểm. */
    private function draftCheck(InventoryCheckType $type = InventoryCheckType::Quantity): InventoryCheck
    {
        $this->addSecondStockLine();

        return $this->service()->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => InventoryCheckScope::EntireWarehouse->value,
            'check_type'   => $type->value,
            'check_date'   => now()->toDateString(),
        ], [])->load('details');
    }

    /** Phiếu Đang kiểm kê có 2 dòng (tồn 10 và 5). */
    private function startedCheck(InventoryCheckType $type = InventoryCheckType::Quantity): InventoryCheck
    {
        $this->addSecondStockLine();

        return $this->makeStartedCheck($type)->load('details');
    }

    private function line(InventoryCheck $check, float $systemQty): InventoryCheckDetail
    {
        return $check->details()->get()->first(fn ($d) => (float) $d->system_qty === $systemQty);
    }

    private function employeeInWarehouse(string $name, string $departmentName = 'Kho'): Employee
    {
        $department = Department::firstOrCreate(
            ['name' => $departmentName],
            ['code' => 'BP-' . Str::upper(Str::random(4)), 'status' => 1]
        );
        $employee = Employee::factory()->create([
            'name'          => $name,
            'department_id' => $department->id,
        ]);
        $employee->warehouses()->attach($this->warehouse->id);

        return $employee;
    }

    /** Đếm: dòng tồn 10 đếm được $qty10, dòng tồn 5 đếm được $qty5. */
    private function countLines(InventoryCheck $check, float $qty10, float $qty5): void
    {
        $this->service()->updateDetails($check, [
            ['id' => $this->line($check, 10)->id, 'actual_qty' => $qty10],
            ['id' => $this->line($check, 5)->id,  'actual_qty' => $qty5],
        ]);
    }

    // ── Giao người kiểm ───────────────────────────────────────────────────

    public function test_manager_assigns_counter_to_selected_lines_only(): void
    {
        $check    = $this->draftCheck();
        $employee = $this->employeeInWarehouse('Nguyen Van A');

        $this->post(route('stocktakes.assign-counter', $check), [
            'lock_version' => $check->lock_version,
            'detail_ids'   => [$this->line($check, 10)->id],
            'employee_id'  => $employee->id,
        ])->assertRedirect(route('stocktakes.show', $check))
          ->assertSessionHas('success');

        $this->assertSame($employee->id, (int) $this->line($check, 10)->assignment_id);
        $this->assertNull($this->line($check, 5)->assignment_id);
    }

    public function test_empty_employee_unassigns_counter(): void
    {
        $check    = $this->draftCheck();
        $employee = $this->employeeInWarehouse('Nguyen Van A');
        $line     = $this->line($check, 10);
        $this->service()->assignCounter($check, [$line->id], $employee->id);

        $this->post(route('stocktakes.assign-counter', $check), [
            'lock_version' => $check->fresh()->lock_version,
            'detail_ids'   => [$line->id],
            'employee_id'  => '',
        ])->assertSessionHas('success');

        $this->assertNull($line->fresh()->assignment_id);
    }

    public function test_employee_outside_warehouse_is_rejected(): void
    {
        $check    = $this->draftCheck();
        $outsider = Employee::factory()->create();
        $line     = $this->line($check, 10);

        $this->post(route('stocktakes.assign-counter', $check), [
            'lock_version' => $check->lock_version,
            'detail_ids'   => [$line->id],
            'employee_id'  => $outsider->id,
        ])->assertSessionHas('error');

        $this->assertNull($line->fresh()->assignment_id);
    }

    public function test_assign_requires_at_least_one_line(): void
    {
        $check = $this->draftCheck();

        $this->post(route('stocktakes.assign-counter', $check), ['detail_ids' => []])
            ->assertSessionHasErrors('detail_ids');
    }

    public function test_cannot_assign_on_in_progress_or_completed_check(): void
    {
        $check = $this->startedCheck();
        $employee = $this->employeeInWarehouse('Nguyen Van A');

        $this->post(route('stocktakes.assign-counter', $check), [
            'lock_version' => $check->fresh()->lock_version,
            'detail_ids'   => [$this->line($check, 10)->id],
            'employee_id'  => $employee->id,
        ])->assertSessionHas('error');

        $this->countLines($check, 10, 5);
        $this->service()->complete($check);

        $this->post(route('stocktakes.assign-counter', $check), [
            'lock_version' => $check->fresh()->lock_version,
            'detail_ids'   => [$this->line($check, 10)->id],
            'employee_id'  => $employee->id,
        ])->assertSessionHas('error');
    }

    public function test_start_is_blocked_while_lines_are_unassigned(): void
    {
        $check = $this->draftCheck();
        $employee = $this->employeeInWarehouse('Nguyen Van A');

        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->lock_version])->assertSessionHas('error');
        $this->assertSame(InventoryCheckStatus::Draft, $check->fresh()->status);

        $this->service()->assignCounter($check, $check->details->pluck('id')->all(), $employee->id);
        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->fresh()->lock_version])->assertSessionHas('success');
        $this->assertSame(InventoryCheckStatus::InProgress, $check->fresh()->status);
    }

    public function test_user_without_manage_permission_cannot_assign_but_can_view_and_print(): void
    {
        $check = $this->draftCheck();
        $this->actingAs($this->memberOf('Kho')); // Nhân viên Kho

        $this->post(route('stocktakes.assign-counter', $check), ['detail_ids' => [1]])->assertForbidden();

        $this->get(route('stocktakes.show', $check))->assertOk()->assertDontSee('Giao người kiểm');
        $this->get(route('stocktakes.print', $check))->assertOk();
    }

    public function test_manager_sees_assign_form_on_draft_and_hidden_on_in_progress(): void
    {
        $draft = $this->draftCheck();
        $this->get(route('stocktakes.show', $draft))->assertOk()->assertSee('Giao người kiểm');

        $this->assignDefaultCounter($draft);
        $this->service()->start($draft);

        $this->get(route('stocktakes.show', $draft))->assertOk()->assertDontSee('Giao người kiểm');
    }

    // ── Lọc / dữ liệu trang chi tiết ─────────────────────────────────────

    public function test_filters_by_assignee_none_and_only_diff(): void
    {
        $check    = $this->draftCheck();
        $employee = $this->employeeInWarehouse('Nguyen Van A');
        $line10   = $this->line($check, 10);
        $line5    = $this->line($check, 5);
        $this->service()->assignCounter($check, [$line10->id], $employee->id);

        $all = $this->get(route('stocktakes.show', $check))->viewData('visibleDetails');
        $this->assertCount(2, $all);

        $byEmployee = $this->get(route('stocktakes.show', [$check, 'assignee' => $employee->id]))->viewData('visibleDetails');
        $this->assertSame([$line10->id], $byEmployee->pluck('id')->all());

        $unassigned = $this->get(route('stocktakes.show', [$check, 'assignee' => 'none']))->viewData('visibleDetails');
        $this->assertSame([$line5->id], $unassigned->pluck('id')->all());

        $this->service()->assignCounter($check, [$line5->id], $employee->id);
        $this->service()->start($check);
        $this->countLines($check, 7, 5); // dòng tồn 10 lệch (-3), dòng tồn 5 khớp

        $onlyDiff = $this->get(route('stocktakes.show', [$check, 'only_diff' => 1]))->viewData('visibleDetails');
        $this->assertSame([$line10->id], $onlyDiff->pluck('id')->all());

        $this->get(route('stocktakes.show', [$check, 'assignee' => 'abc']))->assertOk(); // giá trị lạ: bỏ qua, không lỗi
    }

    public function test_show_passes_warehouse_scoped_options(): void
    {
        $check      = $this->startedCheck();
        $inside     = $this->employeeInWarehouse('Nguyen Van A', 'Kho');
        $otherDept  = $this->employeeInWarehouse('Le Cung Ung', 'Cung ứng');
        $outsider   = Employee::factory()->create();

        $response = $this->get(route('stocktakes.show', $check));

        $employeeIds = $response->viewData('counterOptions')->pluck('id')->all();
        $this->assertContains($inside->id, $employeeIds);
        $this->assertNotContains($otherDept->id, $employeeIds);
        $this->assertNotContains($outsider->id, $employeeIds);
        $response->assertSee($inside->code . ' - ' . $inside->name);

        $locationIds = $response->viewData('locationOptions')->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$this->locA->id, $this->locB->id, $this->locC->id], $locationIds);
        $this->assertNotContains($this->locOtherWarehouse->id, $locationIds);
    }

    public function test_uncounted_count_drops_as_lines_are_counted(): void
    {
        $check = $this->startedCheck();

        $this->assertSame(2, $this->get(route('stocktakes.show', $check))->viewData('uncountedCount'));

        $this->service()->updateDetails($check, [['id' => $this->line($check, 10)->id, 'actual_qty' => 10]]);
        $this->assertSame(1, $this->get(route('stocktakes.show', $check))->viewData('uncountedCount'));

        $this->service()->updateDetails($check, [['id' => $this->line($check, 5)->id, 'actual_qty' => 5]]);
        $this->assertSame(0, $this->get(route('stocktakes.show', $check))->viewData('uncountedCount'));
    }

    public function test_location_check_can_complete_after_confirming_in_place(): void
    {
        $check = $this->startedCheck(InventoryCheckType::Location);

        // Chưa chọn vị trí thực tế: chưa hoàn thành được
        $this->post(route('stocktakes.complete', $check), ['lock_version' => $check->fresh()->lock_version])->assertSessionHas('error');

        // Xác nhận "đúng vị trí" (= vị trí hệ thống) cho mọi dòng
        $rows = $check->details()->get()->map(fn ($d) => [
            'id'                 => $d->id,
            'actual_location_id' => $d->system_location_id,
        ])->all();
        $this->service()->updateDetails($check, $rows);

        $this->post(route('stocktakes.complete', $check), ['lock_version' => $check->fresh()->lock_version])->assertSessionHas('success');
        $this->assertSame(InventoryCheckStatus::Completed, $check->fresh()->status);
    }

    // ── In phiếu ─────────────────────────────────────────────────────────

    public function test_print_sheet_hides_system_qty_by_default_and_filters_by_assignee(): void
    {
        $check    = $this->draftCheck();
        $employee = $this->employeeInWarehouse('Nguyen Van A');
        $other    = $this->employeeInWarehouse('Tran Van B');
        $this->service()->assignCounter($check, [$this->line($check, 10)->id], $employee->id);
        $this->service()->assignCounter($check, [$this->line($check, 5)->id], $other->id);
        $this->service()->start($check);

        $this->get(route('stocktakes.print', $check))
            ->assertOk()
            ->assertSee($check->code)
            ->assertDontSee('Tồn hệ thống');

        $this->get(route('stocktakes.print', [$check, 'show_system' => 1]))
            ->assertOk()
            ->assertSee('Tồn hệ thống');

        $response = $this->get(route('stocktakes.print', [$check, 'assignee' => $employee->id]));
        $response->assertOk()->assertSee('Nguyen Van A');
        $this->assertCount(1, $response->viewData('details'));
    }

    // ── Xuất Excel chênh lệch ────────────────────────────────────────────

    public function test_export_rejects_draft_check(): void
    {
        Excel::fake();
        $draft = $this->service()->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => InventoryCheckScope::EntireWarehouse->value,
            'check_type'   => InventoryCheckType::Quantity->value,
            'check_date'   => now()->toDateString(),
        ], []);

        $this->get(route('stocktakes.export-discrepancy', $draft))->assertSessionHas('error');
    }

    public function test_export_rejects_when_there_is_no_discrepancy(): void
    {
        Excel::fake();
        $check = $this->startedCheck();
        $this->countLines($check, 10, 5); // khớp hết

        $this->get(route('stocktakes.export-discrepancy', $check))->assertSessionHas('error');
    }

    public function test_export_contains_only_discrepancy_lines(): void
    {
        Excel::fake();
        $check = $this->startedCheck();
        $this->countLines($check, 7, 5); // chỉ dòng tồn 10 lệch (-3)

        $this->get(route('stocktakes.export-discrepancy', $check))->assertOk();

        Excel::assertDownloaded(
            'chenh-lech-kiem-ke-' . Str::slug($check->code) . '.xlsx',
            function (StocktakeDiscrepancyExport $export) {
                $rows = $export->array();

                return count($rows) === 1
                    && (float) $rows[0][9] === 10.0     // tồn hệ thống
                    && (float) $rows[0][10] === 7.0     // tồn thực tế
                    && (float) $rows[0][11] === -3.0    // chênh lệch
                    && $rows[0][12] === 'Thiếu';
            }
        );
    }
}
