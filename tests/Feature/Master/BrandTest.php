<?php

namespace Tests\Feature\Master;

use App\Models\Master\Account;
use App\Models\Master\Brand;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class BrandTest extends TestCase
{
    use RefreshDatabase, SeedsPermissionCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        // Route thương hiệu đang tạm ẩn; bật lại trong routes/web.php thì test tự chạy.
        if (! Route::has('master.brand.index')) {
            $this->markTestSkipped('Route thương hiệu đang tạm ẩn.');
        }

        $this->seed(RoleSeeder::class);
    }

    public function test_warehouse_manager_updates_a_brand(): void
    {
        $brand = Brand::create(['code' => 'B1', 'name' => 'Cũ', 'status' => 1]);
        $this->actingAs($this->memberOf('Kho', 'Quản lý'));

        $this->put(route('master.brand.update', $brand), ['code' => 'B1', 'name' => 'Mới', 'status' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Mới', $brand->fresh()->name);

        $this->put(route('master.brand.update', $brand), ['name' => str_repeat('a', 201), 'status' => 1])->assertSessionHasErrors('name');
    }

    public function test_staff_and_other_department_cannot_see_or_change_brands(): void
    {
        $brand = Brand::create(['code' => 'B1', 'name' => 'Cũ', 'status' => 1]);

        foreach ([['Kho', 'Nhân viên'], ['Điện', 'Quản lý']] as [$department, $role]) {
            $this->actingAs($this->memberOf($department, $role));
            $this->get(route('master.brand.index'))->assertForbidden();
            $this->put(route('master.brand.update', $brand), ['name' => 'X', 'status' => 1])->assertForbidden();
        }

        $this->assertSame('Cũ', $brand->fresh()->name);
    }
}
