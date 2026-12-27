<?php

namespace Tests\Feature\Permission;

use App\Enums\InventoryCheckType;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use App\Services\Stocktake\InventoryCheckService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\Feature\Stocktake\Concerns\BuildsStocktakeFixtures;
use Tests\TestCase;

/** A21: bổ sung bằng chứng cho REQ-PERM-099, 103, REQ-SEC-006, 019. */
class PermissionPartialGapsTest extends TestCase
{
    use BuildsStocktakeFixtures, RefreshDatabase, SeedsPermissionCatalog;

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

    // ── REQ-PERM-099 / TC-PERM-011 ───────────────────────────────────────

    public function test_second_account_for_an_employee_is_not_saved(): void
    {
        $employee = Employee::factory()->create();
        $account  = Account::factory()->create(['employee_id' => $employee->id]);
        $total    = Account::count();
        $payload  = [
            'username' => 'thu.hai', 'password' => 'Test@1234', 'password_confirmation' => 'Test@1234',
            'role' => 'Nhân viên', 'account_status' => 1,
        ];

        // Chính nhân viên đó: bị chặn ở bước kiểm dữ liệu.
        $this->post(route('master.employee.account.store', $employee), ['employee_id' => $employee->id] + $payload)
            ->assertSessionHasErrors('employee_id');

        // employee_id trong body là người khác: service vẫn chặn theo URL.
        $other = Employee::factory()->create();
        $this->post(route('master.employee.account.store', $employee), ['employee_id' => $other->id] + $payload)
            ->assertSessionHas('error');

        $this->assertSame($total, Account::count());
        $this->assertSame([$account->id], Account::where('employee_id', $employee->id)->pluck('id')->all());
    }

    // ── REQ-PERM-103 / TC-PERM-015 ───────────────────────────────────────

    public function test_protected_account_is_unchanged_after_forbidden_requests(): void
    {
        $employee  = Employee::factory()->create();
        $protected = Account::factory()->create(['employee_id' => $employee->id, 'is_protected' => true]);
        $protected->assignRole('Admin');
        $before = $protected->fresh()->getAttributes();

        $this->put(route('master.employee.account.update', $employee), [
            'role' => 'Nhân viên', 'account_status' => 0,
            'new_password' => 'Khac@12345', 'new_password_confirmation' => 'Khac@12345',
        ])->assertForbidden();
        $this->delete(route('master.employee.account.destroy', $employee))->assertForbidden();

        $this->assertNotNull($protected->fresh());
        $this->assertSame($before, $protected->fresh()->getAttributes());
        $this->assertSame(['Admin'], $protected->fresh()->getRoleNames()->all());
    }

    // ── REQ-SEC-006 / TC-SEC-006 ─────────────────────────────────────────

    public function test_update_through_another_stocktake_is_not_found(): void
    {
        $check      = $this->completedCheck();
        $adjustment = $this->draftAdjustment($check);
        // Phiếu kiểm kê thứ hai: nhân bản, vì hệ thống không cho kiểm lại khu vực còn chênh lệch.
        $other       = $check->replicate();
        $other->code = 'KK-KHAC';
        $other->save();
        $before     = $this->snapshot($adjustment);
        $payload    = $this->adjustmentPayload($check, 'Đã sửa');

        $this->put(route('stocktakes.adjustment.update', [$other, $adjustment]), $payload)->assertNotFound();
        $this->assertSame($before, $this->snapshot($adjustment));

        // Đối chứng: cùng dữ liệu, đúng phiếu kiểm kê thì sửa được.
        $this->put(route('stocktakes.adjustment.update', [$check, $adjustment]), $payload)
            ->assertSessionHas('success');
        $this->assertSame('Đã sửa', $adjustment->fresh()->note);
    }

    // ── REQ-SEC-019 / TC-SEC-019 ─────────────────────────────────────────

    public static function remainingRoutes(): array
    {
        $names = [
            'master.employee.account.store', 'master.employee.account.update',
            'receipts.update', 'issues.update', 'stock-in-requests.update', 'stock-out-requests.update',
            'stocktakes.update', 'stocktakes.assign-counter',
            'stocktakes.adjustment.store', 'stocktakes.adjustment.update',
        ];

        return array_combine($names, array_map(fn ($name) => [$name], $names));
    }

    #[DataProvider('remainingRoutes')]
    public function test_empty_submission_without_permission_is_forbidden_before_validation(string $name): void
    {
        [$method, $url] = $this->target($name);

        $this->actingAs($this->memberOf('Điện'));

        $this->call($method, $url)->assertForbidden()->assertSessionHasNoErrors();
    }

    /** @return array{0: string, 1: string} */
    private function target(string $name): array
    {
        $document = function (string $prefix, string $model): array {
            $record = new $model();
            $record->forceFill([
                'code' => 'CT01', 'warehouse_id' => $this->warehouse->id, 'created_by' => $this->admin->id,
            ]);
            $date = ['receipts' => 'receipt_date', 'issues' => 'issue_date'][$prefix] ?? null;
            if ($date) {
                $record->forceFill([$date => now()->toDateString()]);
            }
            $record->save();

            return ['PUT', route("{$prefix}.update", $record)];
        };

        return match ($name) {
            'master.employee.account.store' => ['POST', route($name, Employee::factory()->create())],
            'master.employee.account.update' => ['PUT', route($name, Account::factory()->create([
                'employee_id' => Employee::factory()->create()->id,
            ])->employee)],
            'receipts.update' => $document('receipts', StockReceipt::class),
            'issues.update' => $document('issues', StockIssue::class),
            'stock-in-requests.update' => $document('stock-in-requests', StockInRequest::class),
            'stock-out-requests.update' => $document('stock-out-requests', StockOutRequest::class),
            'stocktakes.update' => ['PUT', route($name, $this->completedCheck())],
            'stocktakes.assign-counter' => ['POST', route($name, $this->completedCheck())],
            'stocktakes.adjustment.store' => ['POST', route($name, $this->completedCheck())],
            'stocktakes.adjustment.update' => ['PUT', $this->adjustmentUrl($name)],
        };
    }

    private function adjustmentUrl(string $name): string
    {
        $check = $this->completedCheck();

        return route($name, [$check, $this->draftAdjustment($check)]);
    }

    /** Phiếu kiểm kê hoàn thành, lệch 3 so với tồn hệ thống. */
    private function completedCheck(): InventoryCheck
    {
        $service = app(InventoryCheckService::class);
        $check   = $this->makeStartedCheck(InventoryCheckType::Quantity);
        $service->updateDetails($check, [['id' => $check->details()->firstOrFail()->id, 'actual_qty' => 7]]);

        return $service->complete($check);
    }

    private function adjustmentPayload(InventoryCheck $check, string $note): array
    {
        return [
            'adjustment_date' => now()->toDateString(),
            'note'            => $note,
            'detail_ids'      => $check->details()->pluck('id')->all(),
        ];
    }

    private function draftAdjustment(InventoryCheck $check): StockAdjustment
    {
        $this->post(route('stocktakes.adjustment.store', $check), $this->adjustmentPayload($check, 'Nháp'))
            ->assertSessionHasNoErrors();

        return StockAdjustment::query()->latest('id')->firstOrFail();
    }

    private function snapshot(StockAdjustment $adjustment): array
    {
        $fresh = $adjustment->fresh();

        return [$fresh->getAttributes(), $fresh->details()->orderBy('id')->get()->toArray()];
    }
}
