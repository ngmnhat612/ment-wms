<?php

namespace Tests\Feature\Permission;

use App\Models\Master\Account;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

/** Ma trận quyền đã chốt, kiểm qua route thật. */
class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase, SeedsPermissionCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public static function matrix(): array
    {
        // route => [QL Kho, NV Kho, QL khác, NV khác]
        $rows = [
            'receipts.create'                => [200, 200, 403, 403],
            'issues.create'                  => [200, 200, 403, 403],
            'stock-in-requests.create'       => [200, 403, 200, 403],
            'stock-movements.index'          => [200, 200, 200, 200],
            'stocktakes.index'               => [200, 200, 403, 403],
            'stocktakes.create'              => [200, 403, 403, 403],
            'inventory.index'                => [200, 200, 403, 403],
            'inventory.ledger'               => [200, 200, 403, 403],
            'inventory.ledger.export'        => [200, 403, 403, 403],
            'reports.index'                  => [200, 200, 403, 403],
            'reports.export'                 => [200, 403, 403, 403],
            'reports.pdf'                    => [200, 403, 403, 403],
            'reports.alerts.below_min.export' => [200, 403, 403, 403],
            'master.uom.index'               => [200, 403, 403, 403],
            'master.department.index'        => [200, 403, 403, 403],
            'master.warehouse.index'         => [403, 403, 403, 403],
            'master.employee.index'          => [403, 403, 403, 403],
            'activity-log.index'             => [403, 403, 403, 403],
        ];
        $cases = [];

        foreach ($rows as $route => $expected) {
            $cases[$route] = [$route, $expected];
        }

        return $cases;
    }

    #[DataProvider('matrix')]
    public function test_route_follows_matrix(string $route, array $expected): void
    {
        $actors = [['Kho', 'Quản lý'], ['Kho', 'Nhân viên'], ['Điện', 'Quản lý'], ['Điện', 'Nhân viên']];

        foreach ($actors as $i => [$department, $role]) {
            $this->actingAs($this->memberOf($department, $role));

            $this->assertSame($expected[$i], $this->get(route($route))->getStatusCode(), "{$role} {$department}: {$route}");
        }
    }

    public function test_admin_can_open_warehouse_page(): void
    {
        $admin = Account::factory()->create();
        $admin->assignRole('Admin');

        $this->actingAs($admin)->get(route('master.warehouse.index'))->assertOk();
    }

    public function test_landing_page_depends_on_permissions(): void
    {
        $electric = $this->memberOf('Điện');

        $this->actingAs($electric)
            ->get(route('dashboard'))->assertRedirect(route('home'));

        $this->actingAs($electric)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Chào buổi')
            ->assertSee('MenT WMS')
            ->assertDontSee('chưa được phân quyền chức năng');

        $orphan = Account::factory()->create();
        $orphan->assignRole('Nhân viên');

        $this->actingAs($orphan)
            ->get(route('dashboard'))->assertRedirect(route('home'));

        $this->actingAs($orphan)
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Chào buổi')
            ->assertSee('chưa được phân quyền chức năng')
            ->assertDontSee('Nghiệp vụ kho')
            ->assertDontSee('Danh mục')
            ->assertDontSee('Đối tác &amp; Kho', false)
            ->assertDontSee('Tồn kho')
            ->assertDontSee('Báo cáo')
            ->assertDontSee('Admin');
    }

    public function test_sidebar_hides_menus_without_permission(): void
    {
        $this->actingAs($this->memberOf('Điện'))->get(route('stock-requests.index'))
            ->assertOk()
            ->assertDontSee(route('inventory.index'))
            ->assertDontSee(route('reports.index'))
            ->assertDontSee(route('master.uom.index'))
            ->assertDontSee(route('stock-in-requests.create'));
    }
}
