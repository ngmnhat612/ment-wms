<?php

namespace Tests\Feature\Stocktake;

use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Services\Stocktake\InventoryCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

/**
 * B10 — complete() chặn dòng chưa đếm; kiểm tra vị trí thực tế; hàm cho A10
 * (assignCounter, getDiscrepancyDetails).
 */
class InventoryCheckCompleteTest extends TestCase
{
    use RefreshDatabase;
    use BuildsStocktakeFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    private function service(): InventoryCheckService
    {
        return app(InventoryCheckService::class);
    }

    public function test_complete_is_blocked_while_lines_are_uncounted_and_reports_missing_count(): void
    {
        $check = $this->makeStartedCheck(InventoryCheckType::Quantity);

        try {
            $this->service()->complete($check);
            $this->fail('Phải ném DomainException khi còn dòng chưa đếm.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('còn 1 dòng chưa đếm', $e->getMessage());
        }

        $this->assertSame(InventoryCheckStatus::InProgress, $check->fresh()->status);
        $this->assertNotNull($check->freezes()->whereNull('unfrozen_at')->first(), 'Đóng băng phải còn nguyên.');
    }

    public function test_complete_succeeds_once_every_line_is_counted(): void
    {
        $check  = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $detail = $check->details()->firstOrFail();

        $this->service()->updateDetails($check, [['id' => $detail->id, 'actual_qty' => 10]]);
        $done = $this->service()->complete($check);

        $this->assertSame(InventoryCheckStatus::Completed, $done->status);
        $this->assertNull($check->freezes()->whereNull('unfrozen_at')->first());
    }

    public function test_counted_as_zero_is_counted(): void
    {
        $check  = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $detail = $check->details()->firstOrFail();

        $this->service()->updateDetails($check, [['id' => $detail->id, 'actual_qty' => 0]]);

        $this->assertSame(InventoryCheckStatus::Adjusting, $this->service()->complete($check)->status);
    }

    public function test_location_check_needs_actual_location_not_quantity(): void
    {
        $check  = $this->makeStartedCheck(InventoryCheckType::Location);
        $detail = $check->details()->firstOrFail();

        try {
            $this->service()->complete($check);
            $this->fail('Phải chặn khi chưa ghi vị trí thực tế.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('còn 1 dòng chưa đếm', $e->getMessage());
        }

        $this->service()->updateDetails($check, [['id' => $detail->id, 'actual_location_id' => $this->locB->id]]);

        $this->assertSame(InventoryCheckStatus::Adjusting, $this->service()->complete($check)->status);
    }

    public function test_both_check_needs_quantity_and_location(): void
    {
        $check  = $this->makeStartedCheck(InventoryCheckType::Both);
        $detail = $check->details()->firstOrFail();

        $this->service()->updateDetails($check, [['id' => $detail->id, 'actual_qty' => 10]]);

        try {
            $this->service()->complete($check);
            $this->fail('Thiếu vị trí thực tế thì chưa được hoàn thành.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('còn 1 dòng chưa đếm', $e->getMessage());
        }

        $this->service()->updateDetails($check, [['id' => $detail->id, 'actual_location_id' => $this->locA->id]]);

        $this->assertSame(InventoryCheckStatus::Completed, $this->service()->complete($check)->status);
    }

    public function test_actual_location_in_another_warehouse_is_rejected(): void
    {
        $check  = $this->makeStartedCheck(InventoryCheckType::Location);
        $detail = $check->details()->firstOrFail();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Vị trí thực tế phải là vị trí thực thuộc kho');

        $this->service()->updateDetails($check, [['id' => $detail->id, 'actual_location_id' => $this->locOtherWarehouse->id]]);
    }

    public function test_assign_counter_assigns_and_unassigns(): void
    {
        $check = $this->service()->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => \App\Enums\InventoryCheckScope::EntireWarehouse->value,
            'check_type'   => InventoryCheckType::Quantity->value,
            'check_date'   => now()->toDateString(),
        ], []);
        $detail   = $check->details()->firstOrFail();
        $kho      = Department::firstOrCreate(['name' => 'Kho'], ['code' => 'BP0001', 'status' => 1]);
        $employee = Employee::factory()->create(['department_id' => $kho->id]);
        $employee->warehouses()->attach($this->warehouse->id);

        $this->assertSame(1, $this->service()->assignCounter($check, [$detail->id], $employee->id));
        $this->assertSame($employee->id, (int) $detail->fresh()->assignment_id);

        $this->assertSame(1, $this->service()->assignCounter($check, [$detail->id], null));
        $this->assertNull($detail->fresh()->assignment_id);
    }

    public function test_assign_counter_rejects_employee_outside_the_warehouse(): void
    {
        $check    = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $detail   = $check->details()->firstOrFail();
        $outsider = Employee::factory()->create();

        $this->expectException(\DomainException::class);

        $this->service()->assignCounter($check, [$detail->id], $outsider->id);
    }

    public function test_assign_counter_rejects_completed_check(): void
    {
        $check  = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $detail = $check->details()->firstOrFail();
        $this->service()->updateDetails($check, [['id' => $detail->id, 'actual_qty' => 10]]);
        $done = $this->service()->complete($check);

        $this->expectException(\DomainException::class);

        $this->service()->assignCounter($done, [$detail->id], null);
    }

    public function test_get_discrepancy_details_filters_by_type(): void
    {
        $check  = $this->makeStartedCheck(InventoryCheckType::Both);
        $detail = $check->details()->firstOrFail();

        $this->assertCount(0, $this->service()->getDiscrepancyDetails($check), 'Chưa đếm thì chưa có chênh lệch.');

        $this->service()->updateDetails($check, [[
            'id' => $detail->id, 'actual_qty' => 7, 'actual_location_id' => $this->locA->id,
        ]]);

        $this->assertCount(1, $this->service()->getDiscrepancyDetails($check));
        $this->assertCount(1, $this->service()->getDiscrepancyDetails($check, 'quantity'));
        $this->assertCount(0, $this->service()->getDiscrepancyDetails($check, 'location'));

        $this->service()->updateDetails($check, [[
            'id' => $detail->id, 'actual_qty' => 10, 'actual_location_id' => $this->locB->id,
        ]]);

        $this->assertCount(1, $this->service()->getDiscrepancyDetails($check));
        $this->assertCount(0, $this->service()->getDiscrepancyDetails($check, 'quantity'));
        $this->assertCount(1, $this->service()->getDiscrepancyDetails($check, 'location'));
    }

    public function test_get_discrepancy_details_rejects_unknown_type(): void
    {
        $check = $this->makeStartedCheck(InventoryCheckType::Quantity);

        $this->expectException(\InvalidArgumentException::class);

        $this->service()->getDiscrepancyDetails($check, 'abc');
    }
}
