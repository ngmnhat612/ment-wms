<?php

namespace Tests\Feature\Inventory;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckScope;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\Stocktake\InventoryCheck;
use App\Services\Inventory\StockFrozenException;
use App\Services\Inventory\StockService;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use App\Services\Stocktake\InventoryCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A9 — kiểm kê chặn giao dịch khi kho đóng băng (kiểm tra ở tầng service).
 *
 * Dữ liệu: kho có 3 vị trí. A và B có tồn (mỗi vị trí 1 lô riêng), C đang trống.
 */
class StockFreezeTest extends TestCase
{
    use RefreshDatabase;

    private Account $account;
    private Warehouse $warehouse;
    private Location $locA;
    private Location $locB;
    private Location $locC;
    private Product $product;
    private Lot $lotA;
    private Lot $lotB;
    private StockService $stock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account   = Account::factory()->create();
        $this->warehouse = Warehouse::factory()->create();
        $this->locA = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->locB = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->locC = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->product = Product::factory()->create();
        $this->lotA = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'LA', 'lot_number' => 1]);
        $this->lotB = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'LB', 'lot_number' => 2]);
        $this->actingAs($this->account);

        $this->stock = app(StockService::class);
        $this->stock->increase($this->params($this->locA, $this->lotA, 10));
        $this->stock->increase($this->params($this->locB, $this->lotB, 10));
    }

    // ───────────── Kiểm kê toàn kho ─────────────

    public function test_entire_warehouse_blocks_receipt_approval_and_keeps_draft(): void
    {
        $receipt = $this->receipt($this->locC, $this->lotA, 5);
        $check   = $this->startCheck(InventoryCheckScope::EntireWarehouse);
        $before  = $this->snapshot();

        try {
            app(StockReceiptService::class)->approve($receipt);
            $this->fail('Phiếu nhập phải bị chặn.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString($receipt->code, $e->getMessage());
            $this->assertStringContainsString($check->code, $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(DocumentStatus::Draft, $receipt->fresh()->status);
    }

    public function test_entire_warehouse_blocks_issue_completion_and_keeps_draft(): void
    {
        $issue = $this->issue($this->locA, $this->lotA, 3);
        $check = $this->startCheck(InventoryCheckScope::EntireWarehouse);
        $before = $this->snapshot();

        try {
            app(StockIssueService::class)->complete($issue);
            $this->fail('Phiếu xuất phải bị chặn.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString($issue->code, $e->getMessage());
            $this->assertStringContainsString($check->code, $e->getMessage());
        }

        $this->assertSame($before, $this->snapshot());
        $this->assertSame(DocumentStatus::Draft, $issue->fresh()->status);
    }

    public function test_entire_warehouse_blocks_increase_decrease_reserve_relocate(): void
    {
        $this->startCheck(InventoryCheckScope::EntireWarehouse);
        $before = $this->snapshot();

        $calls = [
            'increase (vị trí có tồn)' => fn () => $this->stock->increase($this->params($this->locA, $this->lotA, 1)),
            'increase (vị trí trống)'  => fn () => $this->stock->increase($this->params($this->locC, $this->lotA, 1)),
            'decrease'                 => fn () => $this->stock->decrease($this->params($this->locA, $this->lotA, 1)),
            'reserve'                  => fn () => $this->stock->reserve($this->params($this->locA, $this->lotA, 1)),
            'relocate'                 => fn () => $this->stock->relocate($this->relocateParams($this->locA, $this->locC, $this->lotA)),
        ];

        foreach ($calls as $name => $call) {
            try {
                $call();
                $this->fail("{$name} phải bị chặn.");
            } catch (StockFrozenException $e) {
                $this->assertNotEmpty($e->checkCode, $name);
            }
        }

        $this->assertSame($before, $this->snapshot(), 'Tồn kho không được đổi khi giao dịch bị chặn.');
    }

    public function test_release_is_not_blocked_while_frozen(): void
    {
        $this->stock->reserve($this->params($this->locA, $this->lotA, 4));
        $this->startCheck(InventoryCheckScope::EntireWarehouse);

        $this->stock->release($this->params($this->locA, $this->lotA, 4));

        $this->assertSame(0.0, (float) $this->stockRow($this->locA, $this->lotA)->reserved_qty);
    }

    // ───────────── Kiểm kê theo khu vực ─────────────

    public function test_by_area_blocks_only_locations_in_scope(): void
    {
        $this->startCheck(InventoryCheckScope::ByArea, [$this->locA->id]);

        $this->assertFrozen(fn () => $this->stock->increase($this->params($this->locA, $this->lotA, 1)));
        $this->assertFrozen(fn () => $this->stock->decrease($this->params($this->locA, $this->lotA, 1)));
        $this->assertFrozen(fn () => $this->stock->reserve($this->params($this->locA, $this->lotA, 1)));

        // Ngoài khu vực kiểm kê: vẫn thực hiện bình thường.
        $this->stock->increase($this->params($this->locB, $this->lotB, 2));
        $this->stock->decrease($this->params($this->locB, $this->lotB, 1));
        $this->stock->reserve($this->params($this->locB, $this->lotB, 1));

        $this->assertSame(11.0, (float) $this->stockRow($this->locB, $this->lotB)->quantity);
        $this->assertSame(10.0, (float) $this->stockRow($this->locA, $this->lotA)->quantity);
    }

    public function test_by_area_checks_both_source_and_destination_of_relocate(): void
    {
        $this->startCheck(InventoryCheckScope::ByArea, [$this->locA->id]);
        $before = $this->snapshot();

        // Từ vị trí đang kiểm kê sang vị trí khác.
        $this->assertFrozen(fn () => $this->stock->relocate($this->relocateParams($this->locA, $this->locC, $this->lotA)));
        // Từ vị trí khác vào khu vực đang kiểm kê.
        $this->assertFrozen(fn () => $this->stock->relocate($this->relocateParams($this->locB, $this->locA, $this->lotB)));

        $this->assertSame($before, $this->snapshot());

        // Cả nguồn lẫn đích đều ngoài khu vực: được phép.
        $this->stock->relocate($this->relocateParams($this->locB, $this->locC, $this->lotB));
        $this->assertSame(10.0, (float) $this->stockRow($this->locC, $this->lotB)->quantity);
    }

    public function test_by_area_increase_checks_current_location_of_lot(): void
    {
        $this->startCheck(InventoryCheckScope::ByArea, [$this->locA->id]);

        // Lô A đang ở vị trí A (đang kiểm kê): nhập sang vị trí B sẽ kéo cả lô
        // ra khỏi khu vực kiểm kê, nên phải bị chặn.
        $this->assertFrozen(fn () => $this->stock->increase($this->params($this->locB, $this->lotA, 1)));
        $this->assertSame(10.0, (float) $this->stockRow($this->locA, $this->lotA)->quantity);
    }

    public function test_by_area_allows_receipt_and_issue_outside_scope(): void
    {
        $receipt = $this->receipt($this->locB, $this->lotB, 5);
        $issue   = $this->issue($this->locB, $this->lotB, 2);
        $this->startCheck(InventoryCheckScope::ByArea, [$this->locA->id]);

        app(StockReceiptService::class)->approve($receipt);
        app(StockIssueService::class)->complete($issue);

        $this->assertSame(DocumentStatus::Completed, $receipt->fresh()->status);
        $this->assertSame(DocumentStatus::Completed, $issue->fresh()->status);
        $this->assertSame(13.0, (float) $this->stockRow($this->locB, $this->lotB)->quantity);
    }

    public function test_by_area_blocks_receipt_inside_scope(): void
    {
        $receipt = $this->receipt($this->locA, $this->lotA, 5);
        $check   = $this->startCheck(InventoryCheckScope::ByArea, [$this->locA->id]);

        try {
            app(StockReceiptService::class)->approve($receipt);
            $this->fail('Phiếu nhập phải bị chặn.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString($receipt->code, $e->getMessage());
            $this->assertStringContainsString($check->code, $e->getMessage());
        }

        $this->assertSame(DocumentStatus::Draft, $receipt->fresh()->status);
        $this->assertSame(10.0, (float) $this->stockRow($this->locA, $this->lotA)->quantity);
    }

    public function test_by_area_blocks_empty_selected_location(): void
    {
        // BA-007: locC đang trống nhưng được chọn vào khu vực kiểm kê.
        $this->startCheck(InventoryCheckScope::ByArea, [$this->locC->id]);

        $this->assertFrozen(fn () => $this->stock->increase($this->params($this->locC, $this->lotA, 1)));

        // Vị trí khác vẫn giao dịch bình thường.
        $this->stock->increase($this->params($this->locB, $this->lotB, 2));
        $this->assertSame(12.0, (float) $this->stockRow($this->locB, $this->lotB)->quantity);
    }

    public function test_by_area_without_freeze_detail_falls_back_to_check_details(): void
    {
        // Đóng băng tạo trước patch: không có inventory_freeze_detail.
        $this->startCheck(InventoryCheckScope::ByArea, [$this->locA->id]);
        DB::table('inventory_freeze_detail')->delete();

        $this->assertFrozen(fn () => $this->stock->increase($this->params($this->locA, $this->lotA, 1)));
        $this->stock->increase($this->params($this->locB, $this->lotB, 1));
    }

    // ───────────── Mở khóa sau kiểm kê ─────────────

    public function test_completing_check_reopens_transactions(): void
    {
        $check = $this->startCheck(InventoryCheckScope::EntireWarehouse);
        $this->assertFrozen(fn () => $this->stock->increase($this->params($this->locA, $this->lotA, 1)));

        $this->countAllLines($check);
        app(InventoryCheckService::class)->complete($check);

        $this->stock->increase($this->params($this->locA, $this->lotA, 1));
        $this->assertSame(11.0, (float) $this->stockRow($this->locA, $this->lotA)->quantity);
    }

    public function test_cancelling_check_reopens_transactions(): void
    {
        $check = $this->startCheck(InventoryCheckScope::EntireWarehouse);
        $this->assertFrozen(fn () => $this->stock->decrease($this->params($this->locA, $this->lotA, 1)));

        app(InventoryCheckService::class)->cancel($check);

        $this->stock->decrease($this->params($this->locA, $this->lotA, 1));
        $this->assertSame(9.0, (float) $this->stockRow($this->locA, $this->lotA)->quantity);
    }

    public function test_completing_one_check_does_not_unlock_another_active_check(): void
    {
        $checkA = $this->startCheck(InventoryCheckScope::ByArea, [$this->locA->id]);
        $this->startCheck(InventoryCheckScope::ByArea, [$this->locB->id]);

        $this->countAllLines($checkA);
        app(InventoryCheckService::class)->complete($checkA);

        $this->stock->increase($this->params($this->locA, $this->lotA, 1)); // đã mở
        $this->assertFrozen(fn () => $this->stock->increase($this->params($this->locB, $this->lotB, 1))); // vẫn băng
    }

    public function test_draft_check_does_not_freeze(): void
    {
        app(InventoryCheckService::class)->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => InventoryCheckScope::EntireWarehouse->value,
            'check_type'   => 1,
            'check_date'   => now()->toDateString(),
        ]);

        $this->stock->increase($this->params($this->locA, $this->lotA, 1));
        $this->assertSame(11.0, (float) $this->stockRow($this->locA, $this->lotA)->quantity);
    }

    // ───────────── Helpers ─────────────

    private function startCheck(InventoryCheckScope $scope, array $locationIds = []): InventoryCheck
    {
        $service = app(InventoryCheckService::class);

        $check = $service->create([
            'warehouse_id' => $this->warehouse->id,
            'check_scope'  => $scope->value,
            'check_type'   => 1,
            'check_date'   => now()->toDateString(),
        ], $locationIds);
        $counter = \App\Models\Master\Employee::factory()->create();
        $check->details()->update(['assignment_id' => $counter->id]);

        return $service->start($check);
    }

    /** B10: complete() chỉ chạy khi mọi dòng đã đếm — đếm đúng bằng tồn hệ thống. */
    private function countAllLines(InventoryCheck $check): void
    {
        app(InventoryCheckService::class)->updateDetails($check, $check->details()->get()->map(
            fn ($d) => ['id' => $d->id, 'actual_qty' => (float) $d->system_qty]
        )->all());
    }

    private function assertFrozen(callable $call): void
    {
        try {
            $call();
        } catch (StockFrozenException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Giao dịch phải bị chặn vì đang đóng băng.');
    }

    private function params(Location $location, Lot $lot, float $qty): array
    {
        return [
            'warehouse_id' => $this->warehouse->id,
            'product_id'   => $this->product->id,
            'location_id'  => $location->id,
            'lot_id'       => $lot->id,
            'serial_id'    => null,
            'quantity'     => $qty,
            // Mọi biến động tồn đều phải có chứng từ.
            'transaction_type' => StockService::TYPE_RECEIPT,
            'reference_id'     => 1,
            'reference_type'   => 'stock_receipt',
            'reference_code'   => 'PN-FIXTURE',
        ];
    }

    private function relocateParams(Location $from, Location $to, Lot $lot): array
    {
        return [
            'product_id'       => $this->product->id,
            'lot_id'           => $lot->id,
            'from_location_id' => $from->id,
            'to_location_id'   => $to->id,
        ];
    }

    private function stockRow(Location $location, Lot $lot): Stock
    {
        return Stock::query()
            ->where('current_location_id', $location->id)
            ->where('lot_id', $lot->id)
            ->firstOrFail();
    }

    /** Ảnh chụp toàn bộ bảng stocks để so sánh trước/sau. */
    private function snapshot(): array
    {
        return Stock::query()->orderBy('id')->get()
            ->map(fn ($s) => [$s->id, $s->current_location_id, (float) $s->quantity, (float) $s->reserved_qty])
            ->all();
    }

    private function receipt(Location $location, Lot $lot, float $qty): StockReceipt
    {
        return $this->document('stock_receipt', 'receipt_date', StockReceipt::class, $location, $lot, $qty);
    }

    private function issue(Location $location, Lot $lot, float $qty): StockIssue
    {
        return $this->document('stock_issue', 'issue_date', StockIssue::class, $location, $lot, $qty);
    }

    private function document(string $table, string $dateColumn, string $model, Location $location, Lot $lot, float $qty)
    {
        static $n = 0;
        $n++;

        $id = DB::table($table)->insertGetId([
            'warehouse_id' => $this->warehouse->id,
            'code'         => strtoupper($table) . "-{$n}",
            'created_by'   => $this->account->id,
            'status'       => DocumentStatus::Draft->value,
            $dateColumn    => now()->toDateString(),
        ]);

        $lineId = DB::table("{$table}_line")->insertGetId([
            "{$table}_id"  => $id,
            'product_id'   => $this->product->id,
            'uom_id'       => $this->product->uom_id,
            'expected_qty' => $qty,
        ]);

        DB::table("{$table}_detail")->insert([
            "{$table}_line_id" => $lineId,
            'lot_id'           => $lot->id,
            'location_id'      => $location->id,
            'actual_qty'       => $qty,
        ]);

        return $model::findOrFail($id);
    }
}
