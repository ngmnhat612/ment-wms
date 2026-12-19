<?php

namespace Tests\Feature\Inventory;

use App\Enums\DocumentStatus;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Models\Stocktake\StockAdjustment;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use App\Services\Stocktake\StockAdjustmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockLedgerDocumentFlowTest extends TestCase
{
    use RefreshDatabase;

    private Account $account;
    private Warehouse $warehouse;
    private Location $location;
    private Product $product;
    private Lot $lot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->account   = Account::factory()->create();
        $this->warehouse = Warehouse::factory()->create();
        $this->location  = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
        $this->product   = Product::factory()->create();
        $this->lot       = Lot::create(['product_id' => $this->product->id, 'lot_code' => 'LO1', 'lot_number' => 1]);
        $this->actingAs($this->account);
    }

    public function test_completed_documents_write_ledger_and_match_stock(): void
    {
        app(StockReceiptService::class)->approve($this->document('stock_receipt', 'receipt_date', StockReceipt::class, 10));
        app(StockIssueService::class)->complete($this->document('stock_issue', 'issue_date', StockIssue::class, 3));
        app(StockAdjustmentService::class)->complete($this->adjustment('DC1', 7, 9));
        app(StockAdjustmentService::class)->complete($this->adjustment('DC2', 9, 5));

        $rows = StockLedger::orderBy('id')->get()->map(fn ($r) => [
            $r->reference_type,
            $r->direction->value,
            (float) $r->quantity,
            (float) $r->balance_after,
        ])->all();

        $this->assertSame([
            ['stock_receipt', 1, 10.0, 10.0],
            ['stock_issue', 2, 3.0, 7.0],
            ['stock_adjustment', 1, 2.0, 9.0],
            ['stock_adjustment', 2, 4.0, 5.0],
        ], $rows);

        $ledgerTotal = StockLedger::all()->sum(
            fn ($r) => ($r->direction->value === 1 ? 1 : -1) * (float) $r->quantity
        );

        $this->assertSame(5.0, (float) Stock::sum('quantity'));
        $this->assertSame(5.0, (float) $ledgerTotal);
    }

    /** Tạo phiếu nhập/xuất Nháp gồm 1 dòng, 1 chi tiết. */
    private function document(string $table, string $dateColumn, string $model, float $qty)
    {
        $id = DB::table($table)->insertGetId([
            'warehouse_id' => $this->warehouse->id,
            'code'         => strtoupper($table),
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
            'lot_id'           => $this->lot->id,
            'location_id'      => $this->location->id,
            'actual_qty'       => $qty,
        ]);

        return $model::findOrFail($id);
    }

    private function adjustment(string $code, float $systemQty, float $actualQty): StockAdjustment
    {
        $id = DB::table('stock_adjustment')->insertGetId([
            'warehouse_id'    => $this->warehouse->id,
            'code'            => $code,
            'created_by'      => $this->account->id,
            'status'          => DocumentStatus::Draft->value,
            'adjustment_date' => now()->toDateString(),
        ]);

        DB::table('stock_adjustment_details')->insert([
            'stock_adjustment_id' => $id,
            'product_id'          => $this->product->id,
            'system_location_id'  => $this->location->id,
            'actual_location_id'  => $this->location->id,
            'lot_id'              => $this->lot->id,
            'uom_id'              => $this->product->uom_id,
            'system_qty'          => $systemQty,
            'actual_qty'          => $actualQty,
        ]);

        return StockAdjustment::findOrFail($id);
    }
}
