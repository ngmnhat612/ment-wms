<?php

namespace Tests\Feature\ActivityLog;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckType;
use App\Models\Master\Employee;
use App\Services\Master\WarehouseEmployeeService;
use App\Services\Stocktake\StockAdjustmentService;
use App\Services\Stocktake\InventoryCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

class ActivityLogStocktakeTest extends TestCase
{
    use BuildsStocktakeFixtures, RefreshDatabase;

    public function test_stocktake_start_count_and_cancel_are_logged(): void
    {
        $this->buildFixtures();
        $check   = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $service = app(InventoryCheckService::class);

        $service->updateDetails($check, [['id' => $check->details()->value('id'), 'actual_qty' => 8]]);
        $service->cancel($check->fresh());

        $events = Activity::query()->where('log_name', 'stocktake')->orderBy('id')->pluck('event')->all();

        $this->assertSame(['created', 'started', 'frozen', 'counted', 'cancelled', 'unfrozen'], $this->sortFreeze($events));
    }

    /** Thứ tự hủy phiếu / mở khóa kho không quan trọng. */
    private function sortFreeze(array $events): array
    {
        $tail = array_splice($events, -2);
        sort($tail);

        return array_merge($events, $tail);
    }

    public function test_adjustment_create_and_update_log_their_lines_once(): void
    {
        $this->buildFixtures();
        $check    = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $checks   = app(InventoryCheckService::class);
        $detailId = $check->details()->value('id');
        $checks->updateDetails($check, [['id' => $detailId, 'actual_qty' => 8]]);
        $checks->complete($check->fresh());
        Activity::query()->delete();

        $service    = app(StockAdjustmentService::class);
        $adjustment = $service->create($check->fresh(), ['adjustment_date' => now()->toDateString()], [$detailId]);

        $log = Activity::query()->sole();
        $this->assertSame('created', $log->event);
        $this->assertSame('L1', $log->properties['attributes']['details'][0]['lot_id']);

        Activity::query()->delete();
        $service->update($adjustment, ['adjustment_date' => now()->toDateString(), 'note' => 'sửa'], [$detailId]);

        $this->assertSame(['updated'], Activity::query()->pluck('event')->all());
    }

    public function test_assigning_counter_is_logged(): void
    {
        $this->buildFixtures();
        $check = app(InventoryCheckService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => InventoryCheckScope::EntireWarehouse->value,
            'check_type'   => InventoryCheckType::Quantity->value,
            'check_date'   => now()->toDateString(),
        ]);
        $khoDept = \App\Models\Master\Department::firstOrCreate(
            ['name' => \App\Rules\ReservedWarehouseDepartmentName::NAME],
            ['code' => 'KHO', 'status' => 1],
        );
        $employee = Employee::factory()->create(['department_id' => $khoDept->id]);
        $this->warehouse->employees()->attach($employee->id);
        Activity::query()->delete();

        app(InventoryCheckService::class)->assignCounter($check, [$check->details()->value('id')], $employee->id);

        $log = Activity::query()->sole();
        $this->assertSame('assigned', $log->event);
        $this->assertEquals($employee->id, $log->properties['attributes']['employee_id']);
    }

    public function test_changing_checked_locations_is_logged(): void
    {
        $this->buildFixtures();
        $service = app(InventoryCheckService::class);
        $header  = [
            'warehouse_id' => $this->warehouse->id, 'check_scope' => InventoryCheckScope::ByArea->value,
            'check_type' => InventoryCheckType::Quantity->value, 'check_date' => now()->toDateString(),
        ];
        $check = $service->create($header, [$this->locA->id]);
        $this->assertSame(['created'], Activity::query()->where('subject_type', $check::class)->pluck('event')->all());
        Activity::query()->delete();

        $service->update($check, $header, [$this->locB->id]);

        $log = Activity::query()->sole();
        $this->assertEquals($this->locB->id, $log->properties['attributes']['selectedLocations'][0]['location_id']);
    }

    public function test_replacing_primary_employee_is_logged(): void
    {
        $this->buildFixtures();
        $service = app(WarehouseEmployeeService::class);
        $data    = fn () => ['warehouse_id' => $this->warehouse->id, 'employee_id' => Employee::factory()->create()->id, 'is_primary' => true];
        $first   = $service->assign($data());
        Activity::query()->delete();

        $service->assign($data());

        $this->assertSame(['updated', 'created'], Activity::query()->where('subject_type', $first::class)->orderBy('id')->pluck('event')->all());
    }

    public function test_lockout_is_logged(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('login'), ['username' => 'ai-do', 'password' => 'sai']);
        }

        $this->assertSame(1, Activity::query()->where('event', 'lockout')->count());
        $this->assertSame(5, Activity::query()->where('event', 'login_failed')->count());
    }
}
