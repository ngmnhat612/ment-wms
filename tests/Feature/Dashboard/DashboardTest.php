<?php

namespace Tests\Feature\Dashboard;

use App\Enums\LedgerDirection;
use App\Enums\LedgerTransactionType;
use App\Models\Inventory\StockLedger;
use App\Models\Master\Account;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\Warehouse;
use App\Services\DashboardService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function actingAsRole(string $role): Account
    {
        $account = $this->memberOf('Kho', $role);
        $this->actingAs($account);

        return $account;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_admin_sees_dashboard_not_placeholder_page(): void
    {
        $this->actingAsRole('Admin');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertViewIs('dashboard.index')
            ->assertDontSee('Đang được phát triển')
            ->assertSee('Tổng tồn kho')
            ->assertSee('Giao dịch gần nhất');
    }

    public function test_nhan_vien_also_sees_dashboard(): void
    {
        $this->actingAsRole('Nhân viên');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Đang được phát triển')
            ->assertSee('Giao dịch gần nhất');
    }

    public function test_summary_has_expected_shape_on_empty_database(): void
    {
        $summary = app(DashboardService::class)->getSummary();

        $this->assertSame(0, $summary['cards']['products']);
        $this->assertSame(0.0, $summary['cards']['total_qty']);
        $this->assertSame(0, $summary['cards']['pending']);
        $this->assertCount(DashboardService::CHART_DAYS, $summary['movement']['labels']);
        $this->assertCount(0, $summary['recent']);
    }

    public function test_summary_reads_ledger_for_chart_and_recent_list(): void
    {
        Carbon::setTestNow('2026-12-18 10:00:00');

        $warehouse = Warehouse::factory()->create();
        $location  = Location::factory()->create();
        $product   = Product::factory()->create();

        StockLedger::create([
            'warehouse_id'     => $warehouse->id,
            'product_id'       => $product->id,
            'location_id'      => $location->id,
            'transaction_type' => LedgerTransactionType::Receipt->value,
            'direction'        => LedgerDirection::In->value,
            'reference_id'     => 1,
            'reference_type'   => 'test',
            'reference_code'   => 'T1',
            'quantity'         => 10,
            'balance_after'    => 10,
            'transaction_date' => '2026-12-18 09:00:00',
        ]);

        $summary = app(DashboardService::class)->getSummary();

        $this->assertSame(10.0, $summary['movement']['in'][DashboardService::CHART_DAYS - 1]);
        $this->assertSame(0.0, $summary['movement']['out'][DashboardService::CHART_DAYS - 1]);
        $this->assertCount(1, $summary['recent']);
        $this->assertSame('T1', $summary['recent'][0]->reference_code);

        $this->actingAsRole('Admin');
        $this->get(route('dashboard'))->assertOk()->assertSee('T1');
    }

    public function test_summary_runs_at_most_ten_queries(): void
    {
        DB::enableQueryLog();
        app(DashboardService::class)->getSummary();

        $this->assertLessThanOrEqual(10, count(DB::getQueryLog()));
    }
}
