<?php

namespace Tests\Feature\Permission;

use App\Models\ActivityLog;
use App\Models\Master\Account;
use App\Services\Permission\RoleDefaultService;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class PermissionScreenTest extends TestCase
{
    use RefreshDatabase, SeedsPermissionCatalog;

    private Account $admin;

    private Account $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->staff = $this->memberOf('Kho');
        $this->seed(PermissionCatalogSeeder::class);
    }

    private function defaultsPayload(array $permissions): array
    {
        return [
            'role_id' => Role::findByName('Nhân viên')->id,
            'department_id' => $this->staff->employee->department_id,
            'permissions' => $permissions,
            'reason' => 'Đổi phân công',
        ];
    }

    public function test_only_admin_can_open_screens(): void
    {
        $urls = [route('permissions.defaults'), route('permissions.accounts'), route('permissions.account', $this->staff)];

        $this->actingAs($this->memberOf('Kho', 'Quản lý'));
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->put(route('permissions.defaults.save'), $this->defaultsPayload(['receipt.approve']))->assertForbidden();
        $this->put(route('permissions.account.save', $this->staff), ['overrides' => ['receipt.approve' => 'allow'], 'reason' => 'x'])->assertForbidden();

        $this->actingAs($this->admin);
        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }
        $this->get(route('permissions.account', $this->admin))->assertOk()->assertDontSee('form="accountPermissionsForm"', false);
    }

    public function test_admin_saves_defaults_with_history_and_seeder_keeps_them(): void
    {
        $this->actingAs($this->admin)
            ->put(route('permissions.defaults.save'), $this->defaultsPayload(['receipt.view', 'receipt.approve']))
            ->assertSessionHas('success');
        $this->seed(PermissionCatalogSeeder::class);

        $this->assertTrue($this->staff->can('receipt.approve'));
        $this->assertFalse($this->staff->can('receipt.create'));

        $log = ActivityLog::where('log_name', 'permission')->sole();
        $this->assertSame('on', $log->properties->get('attributes')['receipt.approve']);
        $this->get(route('activity-log.show', $log->id))->assertOk()->assertSee('Duyệt phiếu nhập')->assertSee('Đổi phân công');
    }

    public function test_defaults_reject_admin_only_and_empty_selection(): void
    {
        $role = Role::findByName('Nhân viên');
        $before = app(RoleDefaultService::class)->current($role, $this->staff->employee->department);
        $this->actingAs($this->admin);

        foreach ([['account.view'], ['activity_log.view'], []] as $permissions) {
            $this->put(route('permissions.defaults.save'), $this->defaultsPayload($permissions))->assertSessionHas('error');
        }

        $this->assertEqualsCanonicalizing($before, app(RoleDefaultService::class)->current($role, $this->staff->employee->department));
    }

    public function test_admin_overrides_and_restores_an_account(): void
    {
        $this->actingAs($this->admin);
        $url = route('permissions.account.save', $this->staff);

        $this->put($url, ['overrides' => ['receipt.approve' => 'allow', 'receipt.view' => ''], 'reason' => 'Trực thay'])
            ->assertSessionHas('success');
        $this->assertTrue($this->staff->can('receipt.approve'));

        $this->delete(route('permissions.account.restore', $this->staff), ['reason' => 'Xong'])->assertSessionHas('success');
        $this->assertDatabaseCount('account_permission_overrides', 0);
    }
}
