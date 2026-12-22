<?php

namespace Tests\Feature\Permission;

use App\Http\Middleware\AuthorizeBeforeValidation;
use App\Models\Master\Account;
use App\Models\Master\Category;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Models\Master\Location;
use App\Models\Master\Product;
use App\Models\Master\PutawayRule;
use App\Models\Master\ReorderRule;
use App\Models\Master\Sn;
use App\Models\Master\Supplier;
use App\Models\Master\Uom;
use App\Models\Master\Warehouse;
use App\Services\Permission\PermissionOverrideService;
use Database\Seeders\RoleSeeder;
use DomainException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

/** A12: không có quyền thì nhận 403 kể cả khi dữ liệu gửi lên sai. */
class PermissionBeforeValidationTest extends TestCase
{
    use RefreshDatabase, SeedsPermissionCatalog;

    /** Đăng nhập và hồ sơ của chính mình, không cần quyền. */
    private const OPEN_TO_ALL = ['profile.update', null];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    public function test_every_form_request_route_is_listed_with_known_permissions(): void
    {
        $missing = [];

        foreach (Route::getRoutes() as $route) {
            $action = $route->getActionName();

            if (! str_contains($action, '@') || in_array($route->getName(), self::OPEN_TO_ALL, true)) {
                continue;
            }

            foreach ((new ReflectionMethod(...explode('@', $action)))->getParameters() as $parameter) {
                $type = $parameter->getType()?->getName();

                if ($type && is_subclass_of($type, FormRequest::class)
                    && ! isset(AuthorizeBeforeValidation::PERMISSIONS[$route->getName()])) {
                    $missing[] = $route->getName();
                }
            }
        }

        $this->assertSame([], $missing);

        foreach (AuthorizeBeforeValidation::PERMISSIONS as $name => $permissions) {
            $this->assertTrue(Route::has($name), "Route không tồn tại: {$name}");

            foreach ($permissions as $permission) {
                $this->assertArrayHasKey($permission, config('permission_catalog'), $name);
            }
        }
    }

    public function test_invalid_submission_without_permission_is_forbidden(): void
    {
        $this->actingAs($this->memberOf('Điện'));

        foreach (array_keys(AuthorizeBeforeValidation::PERMISSIONS) as $name) {
            $route = Route::getRoutes()->getByName($name);
            $method = $route->methods()[0];

            // Route có tham số cần bản ghi thật, xem test cập nhật bên dưới.
            if ($route->parameterNames() !== []) {
                continue;
            }

            $this->assertSame(403, $this->call($method, route($name))->getStatusCode(), $name);
        }
    }

    public function test_invalid_update_without_permission_is_forbidden(): void
    {
        $this->actingAs(Account::factory()->create());

        $records = [
            'master.uom.update' => Uom::factory()->create(),
            'master.category.update' => Category::factory()->create(),
            'master.supplier.update' => Supplier::factory()->create(),
            'master.employee.update' => Employee::factory()->create(),
            'master.location.update' => Location::factory()->create(),
            'master.product.update' => Product::factory()->create(),
            'master.reorder-rule.update' => ReorderRule::factory()->create(),
            'master.putaway-rule.update' => PutawayRule::factory()->create(),
            'master.warehouse.update' => Warehouse::factory()->create(),
            'master.department.update' => Department::factory()->create(),
            'master.sn.update' => Sn::factory()->create(),
        ];

        $this->actingAs($this->memberOf('Điện'));

        foreach ($records as $name => $record) {
            $this->put(route($name, $record))->assertForbidden();
        }
    }

    public function test_permitted_user_still_sees_validation_errors(): void
    {
        $this->actingAs($this->memberOf('Kho', 'Quản lý'));

        $this->post(route('master.uom.store'))->assertSessionHasErrors();
    }

    public function test_activity_log_cannot_be_granted_to_non_admin(): void
    {
        $admin = Account::factory()->create();
        $admin->assignRole('Admin');
        $staff = $this->memberOf('Kho', 'Quản lý');
        $this->actingAs($admin);

        // Dòng cấp riêng còn lại từ trước cũng bị bỏ qua.
        DB::table('account_permission_overrides')->insert([
            'account_id' => $staff->id,
            'permission_id' => DB::table('permissions')->where('name', 'activity_log.view')->value('id'),
            'effect' => 'allow', 'reason' => 'cũ', 'created_by' => $admin->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($staff)->get(route('activity-log.index'))->assertForbidden();

        $this->expectException(DomainException::class);
        app(PermissionOverrideService::class)->apply($admin, $staff, ['activity_log.view' => 'deny'], 'Thử');
    }
}
