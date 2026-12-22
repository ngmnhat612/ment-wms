<?php

namespace Tests\Feature\Reports;

use App\Models\Inventory\Lot;
use App\Models\Inventory\Stock;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\ReorderRule;
use App\Models\Master\Warehouse;
use App\Services\ReorderAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AlertReportTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Location $location;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-16 10:00:00');
        $this->warehouse = Warehouse::factory()->create();
        $this->location = Location::factory()->create();
    }

    private function service(): ReorderAlertService
    {
        return app(ReorderAlertService::class);
    }

    private function stock(Product $product, float $qty, array $options = []): Stock
    {
        static $number = 0;
        $number++;

        $lot = Lot::create([
            'product_id' => $product->id,
            'lot_code' => "LO{$number}",
            'lot_number' => $number,
            'expiry_date' => $options['expiry'] ?? null,
        ]);

        return Stock::create([
            'warehouse_id' => ($options['warehouse'] ?? $this->warehouse)->id,
            'product_id' => $product->id,
            'current_location_id' => ($options['location'] ?? $this->location)->id,
            'lot_id' => $lot->id,
            'quantity' => $qty,
            'reserved_qty' => $options['reserved'] ?? 0,
        ]);
    }

    private function rule(Product $product, float $min, array $extra = []): void
    {
        ReorderRule::create($extra + [
            'product_id' => $product->id,
            'warehouse_id' => $this->warehouse->id,
            'min_qty' => $min,
            'max_qty' => 100,
            'status' => 1,
        ]);
    }

    private function ledger(Stock $stock, int $type, int $direction, int $daysAgo): void
    {
        StockLedger::create([
            'warehouse_id' => $stock->warehouse_id,
            'product_id' => $stock->product_id,
            'location_id' => $stock->current_location_id,
            'transaction_type' => $type,
            'direction' => $direction,
            'reference_id' => 1,
            'reference_type' => 'test',
            'reference_code' => 'T1',
            'quantity' => 1,
            'balance_after' => 1,
            'transaction_date' => now()->subDays($daysAgo),
        ]);
    }

    private function codes($rows): array
    {
        return $rows->pluck('product_code')->sort()->values()->all();
    }

    public function test_below_min_uses_available_quantity_in_internal_locations(): void
    {
        $virtual = Location::factory()->create();
        DB::table('locations')->where('id', $virtual->id)->update(['type' => 2]);

        [$below, $equal, $above, $empty, $reserved, $inactive, $hidden] = collect(range(1, 7))
            ->map(fn ($i) => Product::factory()->create(['code' => "P{$i}"]))->all();

        foreach ([$below, $equal, $above, $empty, $reserved, $hidden] as $product) {
            $this->rule($product, 10);
        }
        $this->rule($inactive, 10, ['status' => 0]);

        $this->stock($below, 9);
        $this->stock($equal, 10);
        $this->stock($above, 11);
        $this->stock($reserved, 12, ['reserved' => 5]);
        $this->stock($hidden, 8);
        $this->stock($hidden, 5, ['location' => $virtual]);

        $rows = $this->service()->belowMin();

        $this->assertSame(['P1', 'P4', 'P5', 'P7'], $this->codes($rows));
        $this->assertEquals(3, $rows->firstWhere('product_code', 'P5')->shortage);
        $this->assertEquals(10, $rows->firstWhere('product_code', 'P4')->shortage);
    }

    public function test_slow_moving_counts_from_last_issue_or_first_receipt(): void
    {
        [$old, $recent, $never, $adjusted, $gone] = collect(range(1, 5))
            ->map(fn ($i) => Product::factory()->create(['code' => "P{$i}"]))->all();

        $this->ledger($this->stock($old, 5), 2, 2, 90);      // xuất đúng ngưỡng
        $this->ledger($this->stock($recent, 5), 2, 2, 89);
        $this->ledger($this->stock($never, 5), 1, 1, 120);   // chỉ có nhập
        $stock = $this->stock($adjusted, 5);
        $this->ledger($stock, 2, 2, 100);
        $this->ledger($stock, 3, 2, 1);                      // điều chỉnh giảm không tính
        $this->ledger($this->stock($gone, 0), 2, 2, 200);

        $this->assertSame(['P1', 'P3', 'P4'], $this->codes($this->service()->slowMoving()));
        $this->assertSame(['P3', 'P4'], $this->codes($this->service()->slowMoving(['days' => 91])));
    }

    public function test_near_expiry_threshold_priority(): void
    {
        $default = Product::factory()->create(['code' => 'P1']);
        $custom = Product::factory()->create(['code' => 'P2', 'alert_before_expiry' => 60]);

        $this->stock($default, 1, ['expiry' => '2026-12-01']);  // đã hết hạn
        $this->stock($default, 1, ['expiry' => '2026-12-16']);  // hôm nay
        $this->stock($default, 1, ['expiry' => '2027-01-15']);  // đúng 30 ngày
        $this->stock($default, 1, ['expiry' => '2027-01-16']);  // ngoài 30 ngày
        $this->stock($default, 1);                              // không có hạn
        $this->stock($default, 0, ['expiry' => '2026-12-01']);  // hết tồn
        $this->stock($custom, 1, ['expiry' => '2027-02-14']);   // đúng 60 ngày

        $this->assertSame([-15, 0, 30, 60], $this->service()->nearExpiry()->pluck('days_left')->all());
        $this->assertSame([-15, 0], $this->service()->nearExpiry(['days' => 0])->pluck('days_left')->all());
    }

    public function test_warehouse_and_category_filters_include_child_categories(): void
    {
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $other = Warehouse::factory()->create();

        $inParent = Product::factory()->create(['code' => 'P1', 'category_id' => $parent->id]);
        $inChild = Product::factory()->create(['code' => 'P2', 'category_id' => $child->id]);
        $outside = Product::factory()->create(['code' => 'P3']);

        foreach ([$inParent, $inChild, $outside] as $product) {
            $this->rule($product, 10);
        }
        $this->rule($inParent, 10, ['warehouse_id' => $other->id]);

        $this->assertSame(['P1', 'P2'], $this->codes($this->service()->belowMin([
            'category_id' => $parent->id,
            'warehouse_id' => $this->warehouse->id,
        ])));
        $this->assertSame(['P1'], $this->codes($this->service()->belowMin(['warehouse_id' => $other->id])));
    }

    public function test_guest_is_redirected(): void
    {
        foreach (['below_min', 'slow_moving', 'near_expiry'] as $report) {
            $this->get(route("reports.alerts.{$report}"))->assertRedirect(route('login'));
            $this->get(route("reports.alerts.{$report}.export"))->assertRedirect(route('login'));
        }
    }

    public function test_pages_render_and_export_follows_filters(): void
    {
        $product = Product::factory()->create(['code' => 'P1']);
        $this->rule($product, 10);
        $this->stock($product, 2, ['expiry' => '2026-12-20']);
        $this->actingAs($this->memberOf('Kho', 'Quản lý'));

        foreach (['below_min', 'near_expiry'] as $report) {
            $this->get(route("reports.alerts.{$report}"))->assertOk()->assertSee('P1')->assertSee('Xuất Excel');
        }
        $this->get(route('reports.alerts.slow_moving', ['days' => 0]))->assertOk()->assertSee('P1');
        $this->get(route('reports.alerts.slow_moving', ['days' => -1]))->assertSessionHasErrors('days');

        Excel::fake();
        Carbon::setTestNow('2026-12-16 10:00:00');
        $other = Warehouse::factory()->create();

        $this->get(route('reports.alerts.below_min.export', ['warehouse_id' => $other->id]))->assertOk();
        Excel::assertDownloaded('duoi-dinh-muc-20261216-100000.xlsx', fn ($export) => $export->array() === []);
    }

    public function test_excel_file_is_generated(): void
    {
        $product = Product::factory()->create(['code' => 'P1', 'name' => '=1+1']);
        $this->rule($product, 10);
        $this->actingAs($this->memberOf('Kho', 'Quản lý'));

        $response = $this->get(route('reports.alerts.below_min.export'))->assertOk();
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();

        $this->assertSame('P1', $sheet->getCell('A2')->getValue());
        $this->assertSame('s', $sheet->getCell('B2')->getDataType());
        $this->assertEquals(10, $sheet->getCell('I2')->getValue());
    }
}
