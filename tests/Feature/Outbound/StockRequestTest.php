<?php

namespace Tests\Feature\Outbound;

use App\Enums\DocumentStatus;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Warehouse;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * B8 — Yêu cầu nhập/xuất kho (StockInRequest, StockOutRequest): vòng đời
 * Nháp → Hoàn thành/Hủy, validation và phân quyền qua HTTP. Phiếu yêu cầu là
 * chứng từ khai báo, không ghi tồn kho: mọi test đều kiểm tra bảng `stocks`
 * không bị đụng tới.
 */
class StockRequestTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->warehouse = Warehouse::factory()->create();
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    private function asAdmin(): Account
    {
        $account = Account::factory()->create();
        $account->assignRole('Admin');
        $this->actingAs($account);

        return $account;
    }

    private function asManager(string $department): Account
    {
        $dept     = Department::create(['code' => 'D' . (Department::query()->count() + 1), 'name' => $department, 'status' => 1]);
        $employee = Employee::factory()->create(['department_id' => $dept->id]);
        $account  = Account::factory()->create(['employee_id' => $employee->id]);
        $account->assignRole('Quản lý');
        $this->actingAs($account);

        return $account;
    }

    private function asStaff(): Account
    {
        $account = Account::factory()->create();
        $account->assignRole('Nhân viên');
        $this->actingAs($account);

        return $account;
    }

    /** Cấu hình từng loại phiếu để dùng chung một bộ test. */
    private function kind(string $kind): array
    {
        return $kind === 'out'
            ? [
                'model'  => StockOutRequest::class,
                'prefix' => 'stock-out-requests',
                'param'  => 'stock_out_request',
                'detail' => ['issue_date' => '2026-12-18', 'product_code' => 'VT01', 'product_name' => 'Vật tư 1', 'quantity' => 5, 'actual_qty' => 0],
                'table'  => 'stock_out_request',
                'detail_table' => 'stock_out_request_detail',
            ]
            : [
                'model'  => StockInRequest::class,
                'prefix' => 'stock-in-requests',
                'param'  => 'stock_in_request',
                'detail' => ['received_date' => '2026-12-18', 'product_code' => 'VT01', 'product_name' => 'Vật tư 1', 'quantity' => 5],
                'table'  => 'stock_in_request',
                'detail_table' => 'stock_in_request_detail',
            ];
    }

    private function payload(string $kind, array $override = []): array
    {
        return array_replace([
            'warehouse_id' => $this->warehouse->id,
            'note'         => 'Ghi chú test',
            'details'      => [$this->kind($kind)['detail']],
        ], $override);
    }

    private function makeDraft(string $kind): object
    {
        $k = $this->kind($kind);
        $this->post(route("{$k['prefix']}.store"), $this->payload($kind))->assertSessionHasNoErrors();

        return $k['model']::query()->latest('id')->firstOrFail();
    }

    private function detailCount(string $kind, int $id): int
    {
        $k = $this->kind($kind);

        return $k['model']::query()->findOrFail($id)->details()->count();
    }

    public static function kinds(): array
    {
        return ['xuất kho' => ['out'], 'nhập kho' => ['in']];
    }

    // ── Tạo phiếu ────────────────────────────────────────────────────────

    #[DataProvider('kinds')]
    public function test_admin_creates_draft_request_with_generated_code_and_details(string $kind): void
    {
        $this->asAdmin();
        $k = $this->kind($kind);

        $this->post(route("{$k['prefix']}.store"), $this->payload($kind))
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $doc = $k['model']::query()->firstOrFail();
        $this->assertSame(DocumentStatus::Draft, $doc->status);
        $this->assertNotEmpty($doc->code);
        $this->assertSame($this->warehouse->id, (int) $doc->warehouse_id);
        $this->assertSame(1, $doc->details()->count());
        $this->assertEquals(5, $doc->details()->first()->quantity);
        $this->assertSame(0, Stock::query()->count(), 'Phiếu yêu cầu không được ghi tồn kho.');
    }

    #[DataProvider('kinds')]
    public function test_store_rejects_invalid_payload(string $kind): void
    {
        $this->asAdmin();
        $k = $this->kind($kind);

        $this->post(route("{$k['prefix']}.store"), $this->payload($kind, ['warehouse_id' => null]))
            ->assertSessionHasErrors('warehouse_id');

        $this->post(route("{$k['prefix']}.store"), $this->payload($kind, ['details' => []]))
            ->assertSessionHasErrors('details');

        $zero = $k['detail'];
        $zero['quantity'] = 0;
        $this->post(route("{$k['prefix']}.store"), $this->payload($kind, ['details' => [$zero]]))
            ->assertSessionHasErrors('details.0.quantity');

        $this->post(route("{$k['prefix']}.store"), $this->payload($kind, ['warehouse_id' => 999999]))
            ->assertSessionHasErrors('warehouse_id');

        $this->assertSame(0, $k['model']::query()->count());
    }

    #[DataProvider('kinds')]
    public function test_store_rejects_duplicate_code(string $kind): void
    {
        $this->asAdmin();
        $k = $this->kind($kind);

        $this->post(route("{$k['prefix']}.store"), $this->payload($kind, ['code' => 'YC-TRUNG']))->assertSessionHasNoErrors();
        $this->post(route("{$k['prefix']}.store"), $this->payload($kind, ['code' => 'YC-TRUNG']))->assertSessionHasErrors('code');

        $this->assertSame(1, $k['model']::query()->count());
    }

    // ── Sửa phiếu ────────────────────────────────────────────────────────

    #[DataProvider('kinds')]
    public function test_update_replaces_details_while_draft(string $kind): void
    {
        $this->asAdmin();
        $k   = $this->kind($kind);
        $doc = $this->makeDraft($kind);

        $d1 = $k['detail'];
        $d2 = array_replace($k['detail'], ['product_code' => 'VT02', 'quantity' => 7]);

        $this->put(route("{$k['prefix']}.update", [$k['param'] => $doc->id]), $this->payload($kind, ['note' => 'Đã sửa', 'details' => [$d1, $d2]]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route("{$k['prefix']}.show", [$k['param'] => $doc->id]));

        $this->assertSame(2, $this->detailCount($kind, $doc->id));
        $this->assertSame('Đã sửa', $doc->fresh()->note);
    }

    #[DataProvider('kinds')]
    public function test_update_is_refused_after_completion_and_keeps_data(string $kind): void
    {
        $this->asAdmin();
        $k   = $this->kind($kind);
        $doc = $this->makeDraft($kind);
        $this->post(route("{$k['prefix']}.complete", [$k['param'] => $doc->id]));

        $this->put(route("{$k['prefix']}.update", [$k['param'] => $doc->id]), $this->payload($kind, ['note' => 'Sửa lén']))
            ->assertRedirect(route("{$k['prefix']}.edit", [$k['param'] => $doc->id]))
            ->assertSessionHas('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');

        $this->assertSame('Ghi chú test', $doc->fresh()->note);
        $this->assertSame(1, $this->detailCount($kind, $doc->id));
    }

    // ── Hoàn thành / Hủy / Xóa ───────────────────────────────────────────

    #[DataProvider('kinds')]
    public function test_complete_moves_draft_to_completed_without_touching_stock(string $kind): void
    {
        $this->asAdmin();
        $k   = $this->kind($kind);
        $doc = $this->makeDraft($kind);

        $this->post(route("{$k['prefix']}.complete", [$k['param'] => $doc->id]))
            ->assertRedirect(route("{$k['prefix']}.show", [$k['param'] => $doc->id]))
            ->assertSessionHas('success');

        $this->assertSame(DocumentStatus::Completed, $doc->fresh()->status);
        $this->assertSame(0, Stock::query()->count());

        // Hoàn thành lần hai bị từ chối, trạng thái giữ nguyên.
        $this->post(route("{$k['prefix']}.complete", [$k['param'] => $doc->id]))
            ->assertSessionHas('error', 'Chỉ có thể hoàn thành phiếu ở trạng thái Nháp.');
        $this->assertSame(DocumentStatus::Completed, $doc->fresh()->status);
    }

    #[DataProvider('kinds')]
    public function test_cancel_draft_then_cannot_cancel_again_or_complete(string $kind): void
    {
        $this->asAdmin();
        $k   = $this->kind($kind);
        $doc = $this->makeDraft($kind);

        $this->post(route("{$k['prefix']}.cancel", [$k['param'] => $doc->id]))->assertSessionHas('success');
        $this->assertSame(DocumentStatus::Cancelled, $doc->fresh()->status);

        $this->post(route("{$k['prefix']}.cancel", [$k['param'] => $doc->id]))
            ->assertSessionHas('error', 'Phiếu đã được hủy trước đó.');

        $this->post(route("{$k['prefix']}.complete", [$k['param'] => $doc->id]))
            ->assertSessionHas('error', 'Chỉ có thể hoàn thành phiếu ở trạng thái Nháp.');
        $this->assertSame(DocumentStatus::Cancelled, $doc->fresh()->status);
    }

    #[DataProvider('kinds')]
    public function test_completed_request_cannot_be_cancelled(string $kind): void
    {
        $this->asAdmin();
        $k   = $this->kind($kind);
        $doc = $this->makeDraft($kind);
        $this->post(route("{$k['prefix']}.complete", [$k['param'] => $doc->id]));

        $this->post(route("{$k['prefix']}.cancel", [$k['param'] => $doc->id]))
            ->assertSessionHas('error', 'Không thể hủy phiếu đã hoàn thành.');

        $this->assertSame(DocumentStatus::Completed, $doc->fresh()->status);
    }

    #[DataProvider('kinds')]
    public function test_only_draft_can_be_deleted(string $kind): void
    {
        $this->asAdmin();
        $k      = $this->kind($kind);
        $draft  = $this->makeDraft($kind);
        $done   = $this->makeDraft($kind);
        $this->post(route("{$k['prefix']}.complete", [$k['param'] => $done->id]));

        $this->delete(route("{$k['prefix']}.destroy", [$k['param'] => $done->id]))
            ->assertSessionHas('error', 'Chỉ có thể xóa phiếu ở trạng thái Nháp.');
        $this->assertDatabaseHas($k['table'], ['id' => $done->id]);

        $this->delete(route("{$k['prefix']}.destroy", [$k['param'] => $draft->id]))
            ->assertRedirect(route('stock-requests.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing($k['table'], ['id' => $draft->id]);
        $this->assertDatabaseMissing($k['detail_table'], [$k['table'] . '_id' => $draft->id]);
    }

    // ── Phân quyền ───────────────────────────────────────────────────────

    #[DataProvider('kinds')]
    public function test_guest_is_redirected_to_login(string $kind): void
    {
        $k = $this->kind($kind);

        $this->get(route("{$k['prefix']}.create"))->assertRedirect(route('login'));
        $this->post(route("{$k['prefix']}.store"), $this->payload($kind))->assertRedirect(route('login'));
        $this->assertSame(0, $k['model']::query()->count());
    }

    #[DataProvider('kinds')]
    public function test_warehouse_manager_can_create_and_complete(string $kind): void
    {
        $this->asAdmin();
        $k   = $this->kind($kind);
        $doc = $this->makeDraft($kind);

        $this->asManager('Kho');
        $this->get(route("{$k['prefix']}.create"))->assertOk();
        $this->post(route("{$k['prefix']}.complete", [$k['param'] => $doc->id]))->assertSessionHas('success');
        $this->assertSame(DocumentStatus::Completed, $doc->fresh()->status);
    }

    #[DataProvider('kinds')]
    public function test_manager_of_other_department_is_forbidden_to_write(string $kind): void
    {
        $this->asAdmin();
        $k   = $this->kind($kind);
        $doc = $this->makeDraft($kind);

        $this->asManager('Kế toán');
        $this->get(route("{$k['prefix']}.create"))->assertForbidden();
        $this->post(route("{$k['prefix']}.store"), $this->payload($kind))->assertForbidden();
        $this->post(route("{$k['prefix']}.complete", [$k['param'] => $doc->id]))->assertForbidden();
        $this->post(route("{$k['prefix']}.cancel", [$k['param'] => $doc->id]))->assertForbidden();

        $this->assertSame(DocumentStatus::Draft, $doc->fresh()->status);
        $this->assertSame(1, $k['model']::query()->count());
    }

    #[DataProvider('kinds')]
    public function test_staff_can_view_but_not_write(string $kind): void
    {
        $this->asAdmin();
        $k   = $this->kind($kind);
        $doc = $this->makeDraft($kind);

        $this->asStaff();
        $this->get(route("{$k['prefix']}.show", [$k['param'] => $doc->id]))->assertOk()->assertSee($doc->code);
        $this->get(route('stock-requests.index'))->assertOk();

        $this->get(route("{$k['prefix']}.create"))->assertForbidden();
        $this->post(route("{$k['prefix']}.store"), $this->payload($kind))->assertForbidden();
        $this->put(route("{$k['prefix']}.update", [$k['param'] => $doc->id]), $this->payload($kind, ['note' => 'X']))->assertForbidden();
        $this->post(route("{$k['prefix']}.complete", [$k['param'] => $doc->id]))->assertForbidden();
        $this->post(route("{$k['prefix']}.cancel", [$k['param'] => $doc->id]))->assertForbidden();
        $this->delete(route("{$k['prefix']}.destroy", [$k['param'] => $doc->id]))->assertForbidden();

        $this->assertSame(DocumentStatus::Draft, $doc->fresh()->status);
        $this->assertSame('Ghi chú test', $doc->fresh()->note);
    }

    #[DataProvider('kinds')]
    public function test_warehouse_manager_cannot_delete_only_admin_can(string $kind): void
    {
        $this->asAdmin();
        $k   = $this->kind($kind);
        $doc = $this->makeDraft($kind);

        $this->asManager('Kho');
        $this->delete(route("{$k['prefix']}.destroy", [$k['param'] => $doc->id]))->assertForbidden();
        $this->assertDatabaseHas($k['table'], ['id' => $doc->id]);
    }
}
