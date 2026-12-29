<?php

namespace Tests\Feature\Concurrency;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Exceptions\DocumentConflictException;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\Master\WarehouseEmployee;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use App\Services\StockRequest\StockInRequestService;
use App\Services\StockRequest\StockOutRequestService;
use App\Services\Stocktake\InventoryCheckService;
use App\Services\Stocktake\StockAdjustmentService;
use App\Support\SubmissionToken;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class DocumentConcurrencyTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private Account $admin;

    private Warehouse $warehouse;

    private Location $locA;

    private Location $locB;

    private Product $productA;

    private Product $productB;

    private Lot $lotA;

    private Lot $lotB;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);

        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->actingAs($this->admin);

        $this->warehouse = Warehouse::factory()->create();
        $this->locA = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->locB = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->productA = Product::factory()->create(['tracking_type' => 1]);
        $this->productB = Product::factory()->create(['tracking_type' => 1]);

        $this->lotA = Lot::create(['product_id' => $this->productA->id, 'lot_code' => 'LO1', 'lot_number' => 1]);
        $this->lotB = Lot::create(['product_id' => $this->productB->id, 'lot_code' => 'LO2', 'lot_number' => 2]);

        Stock::create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->productA->id,
            'lot_id' => $this->lotA->id,
            'current_location_id' => $this->locA->id,
            'quantity' => 10,
            'reserved_qty' => 0,
        ]);

        Stock::create([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->productB->id,
            'lot_id' => $this->lotB->id,
            'current_location_id' => $this->locB->id,
            'quantity' => 20,
            'reserved_qty' => 0,
        ]);

        $kho = Department::firstOrCreate(['name' => 'Kho'], ['code' => 'KHO', 'status' => 1]);
        $this->employee = Employee::factory()->create(['department_id' => $kho->id]);
        WarehouseEmployee::firstOrCreate(['warehouse_id' => $this->warehouse->id, 'employee_id' => $this->employee->id]);
    }

    public function test_missing_or_stale_lock_version_is_rejected_for_receipt_and_issue(): void
    {
        $receipt = $this->createReceipt(5);
        $issue = $this->createIssue(3);

        $this->put(route('receipts.update', $receipt), $this->receiptPayload(['note' => 'Thiếu version']))
            ->assertSessionHas('error', DocumentConflictException::DEFAULT_MESSAGE)
            ->assertSessionHas('conflict_reload_url');

        $this->postJson(route('receipts.approve', $receipt), [])->assertStatus(409);
        $this->postJson(route('receipts.cancel', $receipt), ['lock_version' => 999])->assertStatus(409);

        $this->putJson(route('issues.update', $issue), $this->issuePayload(['note' => 'Thiếu version']))->assertStatus(409);
        $this->postJson(route('issues.complete', $issue), [])->assertStatus(409);
        $this->postJson(route('issues.cancel', $issue), ['lock_version' => 999])->assertStatus(409);

        $this->assertSame(DocumentStatus::Draft, $receipt->fresh()->status);
        $this->assertSame(DocumentStatus::Draft, $issue->fresh()->status);
    }

    public function test_missing_or_stale_lock_version_is_rejected_for_stock_in_and_out_requests(): void
    {
        $inReq = $this->createStockInRequest();
        $outReq = $this->createStockOutRequest();

        $this->putJson(route('stock-in-requests.update', $inReq), $this->requestPayload())->assertStatus(409);
        $this->postJson(route('stock-in-requests.complete', $inReq), ['lock_version' => 99])->assertStatus(409);
        $this->postJson(route('stock-in-requests.cancel', $inReq), [])->assertStatus(409);

        $outPayload = $this->requestPayload();
        $outPayload['details'][0]['lot_number'] = 1;
        $this->putJson(route('stock-out-requests.update', $outReq), $outPayload)->assertStatus(409);
        $this->postJson(route('stock-out-requests.complete', $outReq), ['lock_version' => 99])->assertStatus(409);
        $this->postJson(route('stock-out-requests.cancel', $outReq), [])->assertStatus(409);

        $this->expectException(DocumentConflictException::class);
        app(StockInRequestService::class)->delete($inReq, expectedVersion: 99, requireVersion: true);
    }

    public function test_missing_or_stale_lock_version_is_rejected_for_stocktake_and_adjustment(): void
    {
        $check = $this->createCheck();
        $detail = $check->details()->orderBy('id')->firstOrFail();

        $this->putJson(route('stocktakes.update', $check), $this->checkPayload())->assertStatus(409);
        $this->postJson(route('stocktakes.assign-counter', $check), [
            'detail_ids' => [$detail->id],
            'employee_id' => $this->employee->id,
        ])->assertStatus(409);
        $this->postJson(route('stocktakes.start', $check), ['lock_version' => 99])->assertStatus(409);
        $this->postJson(route('stocktakes.cancel', $check), [])->assertStatus(409);

        app(InventoryCheckService::class)->assignCounter($check, $check->details()->pluck('id')->all(), $this->employee->id);
        app(InventoryCheckService::class)->start($check);
        $detail->refresh();

        $this->putJson(route('stocktakes.details.update', $check), [
            'details' => [['id' => $detail->id, 'actual_qty' => 8]],
        ])->assertStatus(409);
        $this->postJson(route('stocktakes.complete', $check), [])->assertStatus(409);

        foreach ($check->details()->get() as $d) {
            app(InventoryCheckService::class)->updateDetails($check, [
                ['id' => $d->id, 'actual_qty' => $d->id === $detail->id ? 8 : (float) $d->system_qty, 'lock_version' => $d->lock_version],
            ]);
        }
        $check = app(InventoryCheckService::class)->complete($check);
        $adj = app(StockAdjustmentService::class)->create($check, ['adjustment_date' => now()->toDateString()], [$detail->id]);

        $this->putJson(route('stocktakes.adjustment.update', [$check, $adj]), [
            'adjustment_date' => now()->toDateString(),
            'detail_ids' => [$detail->id],
        ])->assertStatus(409);
        $this->postJson(route('stocktakes.adjustment.complete', [$check, $adj]), ['lock_version' => 99])->assertStatus(409);
        $this->postJson(route('stocktakes.adjustment.cancel', [$check, $adj]), [])->assertStatus(409);
    }

    public function test_edit_vs_edit_rejects_second_saver_and_preserves_input(): void
    {
        $receipt = $this->createReceipt(5);
        $v1 = $receipt->lock_version;

        $this->put(route('receipts.update', $receipt), $this->receiptPayload([
            'lock_version' => $v1,
            'note' => 'Bản của A',
        ]))->assertRedirect(route('receipts.show', $receipt));

        $this->assertSame($v1 + 1, $receipt->fresh()->lock_version);
        $this->assertSame('Bản của A', $receipt->fresh()->note);

        $this->put(route('receipts.update', $receipt), $this->receiptPayload([
            'lock_version' => $v1,
            'note' => 'Bản của B',
        ]))
            ->assertRedirect(route('receipts.edit', $receipt))
            ->assertSessionHas('error', DocumentConflictException::DEFAULT_MESSAGE)
            ->assertSessionHas('conflict_reload_url', route('receipts.show', $receipt))
            ->assertSessionHasInput('note', 'Bản của B');

        $this->assertSame('Bản của A', $receipt->fresh()->note);
    }

    public function test_approve_vs_approve_writes_stock_and_ledger_only_once(): void
    {
        $receipt = $this->createReceipt(5);
        $v1 = $receipt->lock_version;

        $this->post(route('receipts.approve', $receipt), ['lock_version' => $v1])->assertSessionHas('success');
        $this->postJson(route('receipts.approve', $receipt), ['lock_version' => $v1])->assertStatus(409);

        $this->assertEquals(15, (float) Stock::where('product_id', $this->productA->id)->sum('quantity'));
        $this->assertSame(1, StockLedger::where('reference_type', 'stock_receipt')->count());
    }

    public function test_edit_before_approve_forces_approver_to_reload(): void
    {
        $receipt = $this->createReceipt(5);
        $v1 = $receipt->lock_version;

        $this->put(route('receipts.update', $receipt), $this->receiptPayload([
            'lock_version' => $v1,
            'note' => 'Sửa số lượng',
            'lines' => [$this->receiptLine(7)],
        ]))->assertSessionHas('success');

        $this->post(route('receipts.approve', $receipt), ['lock_version' => $v1])
            ->assertSessionHas('error', DocumentConflictException::DEFAULT_MESSAGE);

        $this->assertSame(DocumentStatus::Draft, $receipt->fresh()->status);
        $this->assertEquals(10, (float) Stock::where('product_id', $this->productA->id)->sum('quantity'));
    }

    public function test_approve_before_edit_rejects_stale_edit_even_for_warehouse_staff(): void
    {
        $receipt = $this->createReceipt(5);
        $v1 = $receipt->lock_version;

        $this->post(route('receipts.approve', $receipt), ['lock_version' => $v1])->assertSessionHas('success');

        $this->actingAs($this->memberOf('Kho'));
        $this->put(route('receipts.update', $receipt), $this->receiptPayload([
            'lock_version' => $v1,
            'note' => 'Sửa trễ sau khi đã duyệt',
        ]))
            ->assertRedirect(route('receipts.edit', $receipt))
            ->assertSessionHas('error', DocumentConflictException::DEFAULT_MESSAGE)
            ->assertSessionHasInput('note', 'Sửa trễ sau khi đã duyệt');

        $this->assertSame(DocumentStatus::Completed, $receipt->fresh()->status);
        $this->assertNotSame('Sửa trễ sau khi đã duyệt', $receipt->fresh()->note);
    }

    public function test_cancel_or_delete_vs_edit_and_approve_allows_only_one(): void
    {

        $issue = $this->createIssue(4);
        $v1 = $issue->lock_version;

        $this->post(route('issues.cancel', $issue), ['lock_version' => $v1])->assertSessionHas('success');
        $this->postJson(route('issues.complete', $issue), ['lock_version' => $v1])->assertStatus(409);
        $this->putJson(route('issues.update', $issue), $this->issuePayload(['lock_version' => $v1]))->assertStatus(409);

        $this->assertSame(DocumentStatus::Cancelled, $issue->fresh()->status);
        $this->assertEquals(10, (float) Stock::where('product_id', $this->productA->id)->value('quantity'));
        $this->assertEquals(0, (float) Stock::where('product_id', $this->productA->id)->value('reserved_qty'));

        $outReq = $this->createStockOutRequest();
        $rv1 = $outReq->lock_version;
        app(StockOutRequestService::class)->delete($outReq, expectedVersion: $rv1, requireVersion: true);

        $this->expectException(DocumentConflictException::class);
        app(StockOutRequestService::class)->complete($outReq, expectedVersion: $rv1, requireVersion: true);
    }

    public function test_stocktake_per_row_counting_and_parent_version_conflicts(): void
    {
        $check = $this->createCheck();
        $lines = $check->details()->orderBy('id')->get();
        $this->assertCount(2, $lines);

        $vDraft = $check->lock_version;
        $this->post(route('stocktakes.assign-counter', $check), [
            'lock_version' => $vDraft,
            'detail_ids' => $lines->pluck('id')->all(),
            'employee_id' => $this->employee->id,
        ])->assertSessionHas('success');
        $check->refresh();
        $this->assertSame($vDraft + 1, $check->lock_version);

        $vBeforeStart = $check->lock_version;
        $this->post(route('stocktakes.start', $check), ['lock_version' => $vBeforeStart])->assertSessionHas('success');
        $this->postJson(route('stocktakes.cancel', $check), ['lock_version' => $vBeforeStart])->assertStatus(409);
        $check->refresh();
        $vInProgress = $check->lock_version;

        $d1 = $lines[0]->fresh();
        $d2 = $lines[1]->fresh();
        $d1v = $d1->lock_version;
        $d2v = $d2->lock_version;

        $this->put(route('stocktakes.details.update', $check), [
            'details' => [
                ['id' => $d1->id, 'actual_qty' => 9, 'lock_version' => $d1v, 'dirty' => '1'],
                ['id' => $d2->id, 'actual_qty' => '', 'lock_version' => $d2v, 'dirty' => '0'],
            ],
        ])->assertSessionHas('success');

        $this->put(route('stocktakes.details.update', $check), [
            'details' => [
                ['id' => $d1->id, 'actual_qty' => '', 'lock_version' => $d1v, 'dirty' => '0'],
                ['id' => $d2->id, 'actual_qty' => 18, 'lock_version' => $d2v, 'dirty' => '1'],
            ],
        ])->assertSessionHas('success');

        $this->assertEquals(9, (float) $d1->fresh()->actual_qty);
        $this->assertEquals(18, (float) $d2->fresh()->actual_qty);

        $this->putJson(route('stocktakes.details.update', $check), [
            'details' => [
                ['id' => $d1->id, 'actual_qty' => 1, 'lock_version' => $d1v, 'dirty' => '1'],
            ],
        ])->assertStatus(409);
        $this->assertEquals(9, (float) $d1->fresh()->actual_qty);

        $this->postJson(route('stocktakes.complete', $check), ['lock_version' => $vInProgress])->assertStatus(409);
        $this->assertSame(InventoryCheckStatus::InProgress, $check->fresh()->status);

        $this->post(route('stocktakes.complete', $check), ['lock_version' => $check->fresh()->lock_version])
            ->assertSessionHas('success');
        $this->assertSame(InventoryCheckStatus::Adjusting, $check->fresh()->status);
    }

    public function test_two_adjustments_cannot_claim_same_discrepancy_line(): void
    {
        $check = $this->createCheck();
        $lines = $check->details()->orderBy('id')->get();
        app(InventoryCheckService::class)->assignCounter($check, $lines->pluck('id')->all(), $this->employee->id);
        app(InventoryCheckService::class)->start($check);
        app(InventoryCheckService::class)->updateDetails($check, [
            ['id' => $lines[0]->id, 'actual_qty' => 8, 'lock_version' => $lines[0]->fresh()->lock_version],
            ['id' => $lines[1]->id, 'actual_qty' => 20, 'lock_version' => $lines[1]->fresh()->lock_version],
        ]);
        $check = app(InventoryCheckService::class)->complete($check);

        $first = app(StockAdjustmentService::class)->create($check, ['adjustment_date' => now()->toDateString()], [$lines[0]->id]);
        $this->assertSame(1, StockAdjustment::count());

        $this->expectException(\DomainException::class);
        app(StockAdjustmentService::class)->create($check, ['adjustment_date' => now()->toDateString()], [$lines[0]->id]);
    }

    public function test_two_different_issues_against_same_stock_never_go_negative(): void
    {
        $issue1 = $this->createIssue(6);
        $this->assertEquals(6, (float) Stock::where('product_id', $this->productA->id)->value('reserved_qty'));

        $this->post(route('issues.store'), $this->issuePayload(['lines' => [$this->issueLine(6)]]))
            ->assertSessionHasErrors();

        $this->assertSame(1, StockIssue::count());
        $this->post(route('issues.complete', $issue1), ['lock_version' => $issue1->lock_version])->assertSessionHas('success');
        $this->assertEquals(4, (float) Stock::where('product_id', $this->productA->id)->value('quantity'));
        $this->assertGreaterThanOrEqual(0, (float) Stock::where('product_id', $this->productA->id)->value('quantity'));
    }

    public function test_duplicate_create_submission_with_same_token_is_rejected(): void
    {
        $token = SubmissionToken::issue();

        $payload = $this->receiptPayload([SubmissionToken::FIELD_NAME => $token]);

        $this->post(route('receipts.store'), $payload)->assertSessionHas('success');
        $this->assertSame(1, StockReceipt::count());

        $this->postJson(route('receipts.store'), $payload)->assertStatus(409);
        $this->assertSame(1, StockReceipt::count());
    }

    private function receiptLine(float $qty = 5): array
    {
        return [
            'product_id' => $this->productA->id,
            'uom_id' => $this->productA->uom_id,
            'expected_qty' => $qty,
            'actual_qty' => $qty,
            'location_id' => $this->locA->id,
            'receiver_id' => $this->employee->id,
            'lot_number' => '',
        ];
    }

    private function receiptPayload(array $override = []): array
    {
        return array_replace([
            'warehouse_id' => $this->warehouse->id,
            'code' => '',
            'receipt_date' => now()->toDateString(),
            'note' => 'Ghi chú ban đầu',
            'lines' => [$this->receiptLine()],
        ], $override);
    }

    private function createReceipt(float $qty = 5): StockReceipt
    {
        $this->post(route('receipts.store'), $this->receiptPayload(['lines' => [$this->receiptLine($qty)]]))
            ->assertSessionHasNoErrors();

        return StockReceipt::latest('id')->firstOrFail();
    }

    private function issueLine(float $qty = 3): array
    {
        return [
            'product_id' => $this->productA->id,
            'uom_id' => $this->productA->uom_id,
            'expected_qty' => $qty,
            'actual_qty' => $qty,
            'location_id' => $this->locA->id,
            'receiver_id' => $this->employee->id,
            'lot_number' => (string) $this->lotA->lot_number,
        ];
    }

    private function issuePayload(array $override = []): array
    {
        return array_replace([
            'warehouse_id' => $this->warehouse->id,
            'code' => '',
            'issue_date' => now()->toDateString(),
            'note' => 'Xuất ban đầu',
            'lines' => [$this->issueLine()],
        ], $override);
    }

    private function createIssue(float $qty = 3): StockIssue
    {
        $this->post(route('issues.store'), $this->issuePayload(['lines' => [$this->issueLine($qty)]]))
            ->assertSessionHasNoErrors();

        return StockIssue::latest('id')->firstOrFail();
    }

    private function requestPayload(array $override = []): array
    {
        return array_replace([
            'warehouse_id' => $this->warehouse->id,
            'note' => 'Yêu cầu ban đầu',
            'details' => [[
                'product_code' => $this->productA->code,
                'product_name' => $this->productA->name,
                'quantity' => 2,
                'actual_qty' => 2,
                'received_date' => now()->toDateString(),
                'issue_date' => now()->toDateString(),
            ]],
        ], $override);
    }

    private function createStockInRequest(): StockInRequest
    {
        $this->post(route('stock-in-requests.store'), $this->requestPayload())->assertSessionHasNoErrors();

        return StockInRequest::latest('id')->firstOrFail();
    }

    private function createStockOutRequest(): StockOutRequest
    {
        $payload = $this->requestPayload();
        $payload['details'][0]['lot_number'] = 1;
        $this->post(route('stock-out-requests.store'), $payload)->assertSessionHasNoErrors();

        return StockOutRequest::latest('id')->firstOrFail();
    }

    private function checkPayload(array $override = []): array
    {
        return array_replace([
            'warehouse_id' => $this->warehouse->id,
            'check_scope' => InventoryCheckScope::EntireWarehouse->value,
            'check_type' => InventoryCheckType::Quantity->value,
            'check_date' => now()->toDateString(),
            'purpose' => 'Kiểm kê tranh chấp',
        ], $override);
    }

    private function createCheck(): InventoryCheck
    {
        $this->post(route('stocktakes.store'), $this->checkPayload())->assertSessionHasNoErrors();

        return InventoryCheck::latest('id')->firstOrFail();
    }
}
