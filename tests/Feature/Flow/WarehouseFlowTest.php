<?php

namespace Tests\Feature\Flow;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckStatus;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use App\Services\Inventory\StockLedgerService;
use App\Services\Inventory\StockService;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A13: chạy trọn luồng qua HTTP bằng tài khoản seed (Quản lý Kho). */
class WarehouseFlowTest extends TestCase
{
    use RefreshDatabase;

    private Account $manager;
    private Warehouse $warehouse;
    private Location $location;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([
            RoleSeeder::class, DepartmentSeeder::class, PermissionCatalogSeeder::class,
            EmployeeSeeder::class, AccountSeeder::class,
        ]);
        $this->manager   = Account::where('username', 'manager@warehouse.local')->firstOrFail();
        $this->warehouse = Warehouse::factory()->create();
        $this->location  = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->product   = Product::factory()->create(['tracking_type' => 1]);
        $this->actingAs($this->manager);
    }

    public function test_request_receipt_issue_stock_ledger_report(): void
    {
        // Yêu cầu nhập → phiếu nhập → duyệt → hoàn thành yêu cầu
        $this->post(route('stock-in-requests.store'), $this->requestPayload('received_date', 10))
            ->assertSessionHasNoErrors();
        $inRequest = StockInRequest::firstOrFail();

        $receipt = $this->receive(10, $inRequest->id);
        $this->post(route('receipts.approve', $receipt), ['lock_version' => $receipt->lock_version])->assertSessionMissing('error');
        $this->assertSame(DocumentStatus::Completed, $receipt->fresh()->status);
        $this->post(route('stock-in-requests.complete', $inRequest), ['lock_version' => $inRequest->lock_version])->assertSessionMissing('error');
        $this->assertSame(DocumentStatus::Completed, $inRequest->fresh()->status);

        // Yêu cầu xuất → phiếu xuất (giữ chỗ) → hoàn thành
        $this->post(route('stock-out-requests.store'), $this->requestPayload('issue_date', 3))
            ->assertSessionHasNoErrors();
        $outRequest = StockOutRequest::firstOrFail();

        // Nút "Xuất" chỉ hiện khi yêu cầu đã hoàn thành
        $this->post(route('stock-out-requests.complete', $outRequest), ['lock_version' => $outRequest->lock_version])->assertSessionMissing('error');
        $createUrl = route('issues.create', ['stock_out_request_id' => $outRequest->id]);
        $this->get(route('stock-out-requests.show', $outRequest))->assertOk()->assertSee($createUrl);
        $this->get($createUrl)->assertOk()
            ->assertViewHas('prefillLines', fn ($lines) => $lines[0]['product_id'] === $this->product->id
                && $lines[0]['expected_qty'] === 3.0)
            ->assertSee($this->product->code . ' - ' . $this->product->name)
            ->assertSee($outRequest->code);

        $issue = $this->issue(3, $outRequest->id);
        $this->assertStock(10, 3);
        $this->post(route('issues.complete', $issue), ['lock_version' => $issue->lock_version])->assertSessionMissing('error');
        $this->assertStock(7, 0);

        // Ledger và tổng hợp theo kỳ khớp tồn
        $this->assertSame(2, StockLedger::count());
        $summary = app(StockLedgerService::class)->getPeriodSummary(
            now()->startOfMonth()->toDateString(), now()->toDateString(), $this->warehouse->id
        );
        $row = (array) collect($summary)->first();
        $this->assertEquals(10, $row['in_qty']);
        $this->assertEquals(3, $row['out_qty']);
        $this->assertEquals(7, $row['closing_qty']);

        $this->get(route('inventory.ledger'))->assertOk()->assertSee($receipt->code)->assertSee($issue->code);
        $this->get(route('reports.index'))->assertOk()->assertSee($this->product->code);
    }

    public function test_cancel_draft_issue_releases_reservation_and_writes_no_ledger(): void
    {
        $r = $this->receive(5);
        $this->post(route('receipts.approve', $r), ['lock_version' => $r->lock_version]);
        $issue = $this->issue(5);
        $this->assertStock(5, 5);

        $this->post(route('issues.cancel', $issue), ['lock_version' => $issue->lock_version])->assertSessionMissing('error');

        $this->assertStock(5, 0);
        $this->assertSame(1, StockLedger::count());
    }

    public function test_stocktake_adjustment_updates_stock_and_ledger(): void
    {
        $r = $this->receive(10);
        $this->post(route('receipts.approve', $r), ['lock_version' => $r->lock_version]);
        [$check, $detail] = $this->countedCheck(8);

        $adjustment = $this->adjust($check, $detail->id);
        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), ['lock_version' => $adjustment->lock_version])->assertSessionMissing('error');

        $this->assertSame(InventoryCheckStatus::Completed, $check->fresh()->status);
        $this->assertStock(8, 0);
        $this->assertEquals(2, (float) StockLedger::latest('id')->first()->quantity);
    }

    /** Phiếu xuất nháp đang giữ 8, đếm chỉ còn 5: điều chỉnh không được để tồn < đang giữ. */
    public function test_adjustment_never_leaves_reserved_above_quantity(): void
    {
        $r = $this->receive(10);
        $this->post(route('receipts.approve', $r), ['lock_version' => $r->lock_version]);
        $this->issue(8);
        [$check, $detail] = $this->countedCheck(5);

        $adjustment = $this->adjust($check, $detail->id);
        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), ['lock_version' => $adjustment->lock_version]);

        // Bị chặn: tồn giữ nguyên, phiếu điều chỉnh vẫn là Nháp
        $this->assertStringContainsString('giữ chỗ', (string) session('error'));
        $this->assertStock(10, 8);
        $this->assertSame(DocumentStatus::Draft, $adjustment->fresh()->status);

        // Hủy phiếu xuất nháp rồi xác nhận lại thì được
        $draftIssue = StockIssue::firstOrFail();
        $this->post(route('issues.cancel', $draftIssue), ['lock_version' => $draftIssue->lock_version])->assertSessionMissing('error');
        $this->post(route('stocktakes.adjustment.complete', [$check, $adjustment]), ['lock_version' => $adjustment->fresh()->lock_version])->assertSessionMissing('error');
        $this->assertStock(5, 0);
    }

    public function test_each_seeded_account_logs_in_and_is_limited_by_permission(): void
    {
        // tài khoản => [mật khẩu, /dashboard (302 = chuyển đi vì thiếu quyền), /inventory/ledger, /activity-log]
        $matrix = [
            'admin@warehouse.local'            => ['Admin@1234', 200, 200, 200],
            'manager@warehouse.local'          => ['Test@1234', 200, 200, 403],
            'electricemployee@warehouse.local' => ['Test@1234', 302, 403, 403],
            'nodepartment@warehouse.local'     => ['Test@1234', 302, 403, 403],
        ];

        foreach ($matrix as $username => [$password, $dashboard, $ledger, $log]) {
            auth()->logout();
            $this->flushSession();

            $this->post(route('login'), ['username' => $username, 'password' => $password])
                ->assertSessionHasNoErrors();
            $this->assertAuthenticatedAs(Account::where('username', $username)->first());

            $this->assertSame($dashboard, $this->get(route('dashboard'))->status(), "$username dashboard");
            $this->assertSame($ledger, $this->get(route('inventory.ledger'))->status(), "$username ledger");
            $this->assertSame($log, $this->get(route('activity-log.index'))->status(), "$username activity-log");
        }
    }

    /** Chuyển vị trí lô đang giữ chỗ làm phiếu xuất nháp bị kẹt, nên phải chặn. */
    public function test_relocate_is_blocked_while_stock_is_reserved(): void
    {
        $r = $this->receive(10);
        $this->post(route('receipts.approve', $r), ['lock_version' => $r->lock_version]);
        $issue = $this->issue(8);
        $to = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);

        try {
            app(StockService::class)->relocate([
                'product_id'       => $this->product->id,
                'lot_id'           => Stock::firstOrFail()->lot_id,
                'from_location_id' => $this->location->id,
                'to_location_id'   => $to->id,
            ]);
            $this->fail('Phải chặn chuyển vị trí khi đang giữ chỗ.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('giữ chỗ', $e->getMessage());
        }

        // Màn Tồn kho phải hiện thông báo
        $route = collect(app('router')->getRoutes())->first(fn ($r) => str_ends_with($r->getActionName(), 'InventoryController@updateLocation'));
        $this->from(route('inventory.index'))
            ->followingRedirects()
            ->call($route->methods()[0], route($route->getName()), [
                'product_id'       => $this->product->id,
                'lot_id'           => Stock::firstOrFail()->lot_id,
                'from_location_id' => $this->location->id,
                'to_location_id'   => $to->id,
            ])
            ->assertOk()
            ->assertSee('đang được giữ chỗ tại vị trí này');

        $this->post(route('issues.complete', $issue), ['lock_version' => $issue->lock_version])->assertSessionMissing('error');
        $this->assertStock(2, 0);
    }

    // ── Helper ──

    private function requestPayload(string $dateColumn, float $qty): array
    {
        return [
            'warehouse_id' => $this->warehouse->id,
            'details'      => [[
                $dateColumn    => now()->toDateString(),
                'product_code' => $this->product->code,
                'product_name' => $this->product->name,
                'quantity'     => $qty,
                'actual_qty'   => $qty,
            ]],
        ];
    }

    private function line(float $qty, array $extra = []): array
    {
        return array_merge([
            'product_id'   => $this->product->id,
            'uom_id'       => $this->product->uom_id,
            'expected_qty' => $qty,
            'actual_qty'   => $qty,
            'location_id'  => $this->location->id,
            'receiver_id'  => $this->manager->employee_id,
        ], $extra);
    }

    private function receive(float $qty, ?int $requestId = null): StockReceipt
    {
        $this->post(route('receipts.store'), [
            'warehouse_id'        => $this->warehouse->id,
            'stock_in_request_id' => $requestId,
            'receipt_date'        => now()->toDateString(),
            'lines'               => [$this->line($qty)],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return StockReceipt::latest('id')->firstOrFail();
    }

    private function issue(float $qty, ?int $requestId = null): StockIssue
    {
        $lot = Lot::where('product_id', $this->product->id)->firstOrFail();

        $this->post(route('issues.store'), [
            'warehouse_id'         => $this->warehouse->id,
            'stock_out_request_id' => $requestId,
            'issue_date'           => now()->toDateString(),
            'lines'                => [$this->line($qty, ['lot_number' => (string) $lot->lot_number])],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return StockIssue::latest('id')->firstOrFail();
    }

    private function countedCheck(float $actual): array
    {
        $this->post(route('stocktakes.store'), [
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => 1,
            'check_type'   => 1,
            'check_date'   => now()->toDateString(),
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $check = InventoryCheck::firstOrFail();

        $counter = \App\Models\Master\Employee::factory()->create();
        $check->details()->update(['assignment_id' => $counter->id]);

        $this->post(route('stocktakes.start', $check), ['lock_version' => $check->lock_version])->assertSessionMissing('error');
        $detail = $check->details()->firstOrFail();
        $this->put(route('stocktakes.details.update', $check), [
            'details' => [['id' => $detail->id, 'actual_qty' => $actual, 'lock_version' => $detail->lock_version]],
        ])->assertSessionMissing('error');
        $this->post(route('stocktakes.complete', $check), ['lock_version' => $check->fresh()->lock_version])->assertSessionMissing('error');
        $this->assertSame(InventoryCheckStatus::Adjusting, $check->fresh()->status);

        return [$check, $detail];
    }

    private function adjust(InventoryCheck $check, int $detailId): StockAdjustment
    {
        $this->post(route('stocktakes.adjustment.store', $check), [
            'adjustment_date' => now()->toDateString(),
            'detail_ids'      => [$detailId],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error');

        return StockAdjustment::firstOrFail();
    }

    private function assertStock(float $quantity, float $reserved): void
    {
        $this->assertSame($quantity, (float) Stock::sum('quantity'), 'quantity');
        $this->assertSame($reserved, (float) Stock::sum('reserved_qty'), 'reserved');
    }
}
