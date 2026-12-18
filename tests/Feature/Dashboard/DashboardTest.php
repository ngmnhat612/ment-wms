<?php

namespace Tests\Feature\Dashboard;

use App\Models\Master\Account;
use App\Services\DashboardService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function actingAsNhanVien(): Account
    {
        $account = Account::factory()->create();
        $account->assignRole('Nhân viên');
        $this->actingAs($account);

        return $account;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_dashboard_renders_without_placeholder_page(): void
    {
        $this->actingAsNhanVien();

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Đang được phát triển')
            ->assertSee('Tổng tồn kho')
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

    public function test_summary_runs_at_most_ten_queries(): void
    {
        DB::enableQueryLog();
        app(DashboardService::class)->getSummary();

        $this->assertLessThanOrEqual(10, count(DB::getQueryLog()));
    }
}
