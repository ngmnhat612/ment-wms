<?php

namespace Tests\Feature\Reports;

use App\Enums\DocumentStatus;
use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Models\Inventory\Lot;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockReceipt;
use App\Repositories\Contracts\Inventory\StockRepositoryInterface;
use App\Services\ReportService;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockMovement\StockReceiptService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class StockSummaryReportTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 10:00:00');
        $this->warehouse = Warehouse::factory()->create();
        $this->location = Location::factory()->create(['warehouse_id' => $this->warehouse->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function service(): ReportService
    {
        return app(ReportService::class);
    }

    private function entry(
        Product $product,
        LedgerDirection $direction,
        float $qty,
        string $date,
        ?Warehouse $warehouse = null,
        ?Location $location = null,
    ): void {
        StockLedger::create([
            'warehouse_id' => ($warehouse ?? $this->warehouse)->id,
            'product_id' => $product->id,
            'location_id' => ($location ?? $this->location)->id,
            'transaction_type' => LedgerTransactionType::Receipt->value,
            'direction' => $direction->value,
            'reference_id' => 1,
            'reference_type' => 'test',
            'reference_code' => 'T1',
            'quantity' => $qty,
            'balance_after' => 0,
            'transaction_date' => $date,
        ]);
    }

    private function summary(array $filters = []): \Illuminate\Support\Collection
    {
        return $this->service()->stockSummary($filters + [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
        ])['rows'];
    }

    private function codes($rows): array
    {
        return $rows->pluck('product_code')->unique()->sort()->values()->all();
    }

    public function test_opening_in_out_closing_follow_the_period(): void
    {
        $p = Product::factory()->create(['code' => 'P1']);
        $this->entry($p, LedgerDirection::In, 100, '2026-11-20 09:00:00');
        $this->entry($p, LedgerDirection::Out, 30, '2026-11-30 23:59:59');
        $this->entry($p, LedgerDirection::In, 50, '2026-12-01 00:00:00');
        $this->entry($p, LedgerDirection::Out, 20, '2026-12-15 10:00:00');
        $this->entry($p, LedgerDirection::In, 5, '2027-01-05 08:00:00'); // sau kỳ: không tính

        $row = $this->summary()->first();

        $this->assertSame(70.0, $row->opening_qty);
        $this->assertSame(50.0, $row->in_qty);
        $this->assertSame(20.0, $row->out_qty);
        $this->assertSame(100.0, $row->closing_qty);
        $this->assertSame($this->warehouse->name, $row->warehouse_name);
    }

    public function test_past_period_is_not_replaced_by_current_stock(): void
    {
        $p = Product::factory()->create();
        $this->entry($p, LedgerDirection::In, 10, '2026-11-10 08:00:00');
        $this->entry($p, LedgerDirection::Out, 4, '2026-12-10 08:00:00'); // sau kỳ tháng 11

        $row = $this->summary(['date_from' => '2026-11-01', 'date_to' => '2026-11-30'])->first();

        $this->assertSame(0.0, $row->opening_qty);
        $this->assertSame(10.0, $row->in_qty);
        $this->assertSame(0.0, $row->out_qty);
        $this->assertSame(10.0, $row->closing_qty); // tồn hiện tại là 6, không được dùng
    }

    public function test_rows_without_stock_or_movement_are_hidden_but_opening_only_rows_stay(): void
    {
        $carried = Product::factory()->create(['code' => 'CARRIED']);
        $none = Product::factory()->create(['code' => 'NONE']);
        $zeroed = Product::factory()->create(['code' => 'ZEROED']);

        $this->entry($carried, LedgerDirection::In, 8, '2026-11-01 08:00:00');   // chỉ có tồn đầu
        $this->entry($zeroed, LedgerDirection::In, 5, '2026-11-01 08:00:00');
        $this->entry($zeroed, LedgerDirection::Out, 5, '2026-11-02 08:00:00');   // về 0 trước kỳ

        $rows = $this->summary();

        $this->assertSame(['CARRIED'], $this->codes($rows));
        $this->assertSame(8.0, $rows->first()->closing_qty);
        $this->assertNotContains($none->code, $this->codes($rows));
    }

    public function test_filters_by_warehouse_product_and_category_with_children(): void
    {
        $other = Warehouse::factory()->create();
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $outsider = Category::factory()->create();

        $inParent = Product::factory()->create(['code' => 'PARENT', 'category_id' => $parent->id]);
        $inChild = Product::factory()->create(['code' => 'CHILD', 'category_id' => $child->id]);
        $inOther = Product::factory()->create(['code' => 'OTHER', 'category_id' => $outsider->id]);

        foreach ([$inParent, $inChild, $inOther] as $product) {
            $this->entry($product, LedgerDirection::In, 1, '2026-12-05 08:00:00');
        }
        $this->entry($inParent, LedgerDirection::In, 2, '2026-12-05 08:00:00', $other);

        $this->assertSame(['CHILD', 'OTHER', 'PARENT'], $this->codes($this->summary(['warehouse_id' => $this->warehouse->id])));
        $this->assertSame(['PARENT'], $this->codes($this->summary(['warehouse_id' => $other->id])));
        $this->assertSame(['CHILD', 'PARENT'], $this->codes($this->summary(['category_id' => $parent->id])));
        $this->assertSame(['CHILD'], $this->codes($this->summary(['category_id' => $child->id])));
        $this->assertSame(['OTHER'], $this->codes($this->summary(['product_id' => $inOther->id])));
    }

    public function test_default_period_is_current_month_up_to_today(): void
    {
        $filters = $this->service()->normalizeFilters([]);

        $this->assertSame('2026-12-01', $filters['date_from']);
        $this->assertSame('2026-12-18', $filters['date_to']);
        $this->assertSame('2026-11-01', $this->service()->normalizeFilters(['date_to' => '2026-11-20'])['date_from']);
    }

    public function test_reversed_period_is_rejected(): void
    {
        $this->expectException(DomainException::class);

        $this->service()->stockSummary(['date_from' => '2026-12-31', 'date_to' => '2026-12-01']);
    }

    public function test_closing_matches_inventory_screen_after_real_documents(): void
    {
        $account = Account::factory()->create();
        $this->actingAs($account);
        $product = Product::factory()->create(['code' => 'REAL']);
        $lot = Lot::create(['product_id' => $product->id, 'lot_code' => 'LO1', 'lot_number' => 1]);

        app(StockReceiptService::class)->approve(
            $this->document('stock_receipt', 'receipt_date', StockReceipt::class, $product, $lot, $account, 10)
        );
        app(StockIssueService::class)->complete(
            $this->document('stock_issue', 'issue_date', StockIssue::class, $product, $lot, $account, 3)
        );

        $row = $this->summary(['date_from' => '2026-12-01', 'date_to' => '2026-12-31', 'product_id' => $product->id])->first();
        $screen = app(StockRepositoryInterface::class)->filteredTotals(['product_id' => $product->id]);

        $this->assertSame(10.0, $row->in_qty);
        $this->assertSame(3.0, $row->out_qty);
        $this->assertSame(7.0, $row->closing_qty);
        $this->assertSame((float) $screen['quantity'], $row->closing_qty);
    }

    public function test_page_pdf_and_excel_require_login(): void
    {
        foreach (['reports.index', 'reports.export', 'reports.pdf'] as $name) {
            $this->get(route($name))->assertRedirect(route('login'));
        }
    }

    public function test_page_renders_rows_and_validates_period(): void
    {
        $p = Product::factory()->create(['code' => 'P1']);
        $this->entry($p, LedgerDirection::In, 12.5, '2026-12-05 08:00:00');
        $this->withoutVite();
        $this->actingAs($this->memberOf('Kho', 'Quản lý'));

        $this->get(route('reports.index'))
            ->assertOk()
            ->assertSee('P1')
            ->assertSee('12.5')
            ->assertSee('01/12/2026')
            ->assertSee('Xuất Excel')
            ->assertSee('Xuất PDF');

        $this->get(route('reports.index', ['date_from' => '2026-12-31', 'date_to' => '2026-12-01']))
            ->assertSessionHasErrors('date_to');
        $this->get(route('reports.index', ['date_from' => '31/12/2026']))
            ->assertSessionHasErrors('date_from');
    }

    public function test_excel_matches_screen_data_and_follows_filters(): void
    {
        $p = Product::factory()->create(['code' => 'P1', 'name' => '=1+1']);
        $this->entry($p, LedgerDirection::In, 100, '2026-11-20 09:00:00');
        $this->entry($p, LedgerDirection::In, 50, '2026-12-05 09:00:00');
        $this->entry($p, LedgerDirection::Out, 20, '2026-12-06 09:00:00');
        $this->actingAs($this->memberOf('Kho', 'Quản lý'));
        $query = ['date_from' => '2026-12-01', 'date_to' => '2026-12-31'];

        Excel::fake();
        $this->get(route('reports.export', $query))->assertOk();
        Excel::assertDownloaded('tong-hop-nxt-20261201-20261231.xlsx', function ($export) {
            $rows = $export->array();

            $this->assertSame(ReportService::EXPORT_HEADINGS, $export->headings());
            $this->assertCount(1, $rows);
            $this->assertSame(['P1', '=1+1'], array_slice($rows[0], 0, 2));
            $this->assertSame($this->warehouse->name, $rows[0][3]);
            $this->assertSame([100.0, 50.0, 20.0, 130.0], array_slice($rows[0], 5));

            return true;
        });
    }

    public function test_excel_file_is_generated_with_text_cells_and_numbers(): void
    {
        $p = Product::factory()->create(['code' => 'P1', 'name' => '=1+1']);
        $this->entry($p, LedgerDirection::In, 100, '2026-11-20 09:00:00');
        $this->entry($p, LedgerDirection::In, 50, '2026-12-05 09:00:00');
        $this->entry($p, LedgerDirection::Out, 20, '2026-12-06 09:00:00');
        $this->actingAs($this->memberOf('Kho', 'Quản lý'));

        $response = $this->get(route('reports.export', ['date_from' => '2026-12-01', 'date_to' => '2026-12-31']))->assertOk();
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

        $this->assertSame('P1', $sheet->getCell('A2')->getValue());
        $this->assertSame('s', $sheet->getCell('B2')->getDataType());
        $this->assertEquals(100, $sheet->getCell('F2')->getValue());
        $this->assertEquals(50, $sheet->getCell('G2')->getValue());
        $this->assertEquals(20, $sheet->getCell('H2')->getValue());
        $this->assertEquals(130, $sheet->getCell('I2')->getValue());
    }

    public function test_pdf_view_uses_a_font_with_vietnamese_glyphs(): void
    {
        $html = view('reports.pdf', [
            'rows' => collect(),
            'filters' => ['date_from' => '2026-12-01', 'date_to' => '2026-12-31'],
            'labels' => ['warehouse' => 'Tất cả kho', 'category' => 'Tất cả danh mục', 'product' => 'Tất cả vật tư'],
            'generatedAt' => Carbon::now(),
        ])->render();

        $this->assertStringContainsString('DejaVu Sans', $html);
        $this->assertStringContainsString('BÁO CÁO TỔNG HỢP NHẬP – XUẤT – TỒN', $html);
        $this->assertStringContainsString('Tồn đầu', $html);
    }

    public function test_pdf_is_generated_with_embedded_dejavu_font(): void
    {
        $p = Product::factory()->create(['code' => 'P1', 'name' => 'Ốc vít đầu tròn']);
        $this->entry($p, LedgerDirection::In, 50, '2026-12-05 09:00:00');
        $this->actingAs($this->memberOf('Kho', 'Quản lý'));

        $response = $this->get(route('reports.pdf', ['date_from' => '2026-12-01', 'date_to' => '2026-12-31']))->assertOk();
        $pdf = $response->getContent();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('DejaVuSans', $pdf);
        $this->assertStringContainsString('tong-hop-nxt-20261201-20261231.pdf', (string) $response->headers->get('content-disposition'));
    }

    /** Tạo phiếu nhập/xuất Nháp gồm 1 dòng, 1 chi tiết (cùng cách với StockLedgerDocumentFlowTest). */
    private function document(string $table, string $dateColumn, string $model, Product $product, Lot $lot, Account $account, float $qty)
    {
        $id = DB::table($table)->insertGetId([
            'warehouse_id' => $this->warehouse->id,
            'code' => strtoupper($table).$qty,
            'created_by' => $account->id,
            'status' => DocumentStatus::Draft->value,
            $dateColumn => now()->toDateString(),
        ]);

        $lineId = DB::table("{$table}_line")->insertGetId([
            "{$table}_id" => $id,
            'product_id' => $product->id,
            'uom_id' => $product->uom_id,
            'expected_qty' => $qty,
        ]);

        DB::table("{$table}_detail")->insert([
            "{$table}_line_id" => $lineId,
            'lot_id' => $lot->id,
            'location_id' => $this->location->id,
            'actual_qty' => $qty,
        ]);

        return $model::findOrFail($id);
    }
}
