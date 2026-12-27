<?php

namespace Tests\Feature\Permission;

use App\Models\ActivityLog;
use App\Models\Master\Account;
use App\Services\ActivityLogPresenter;
use App\Services\Permission\PermissionOverrideService;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class PermissionOverrideServiceTest extends TestCase
{
    use RefreshDatabase, SeedsPermissionCatalog;

    private Account $admin;
    private Account $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->admin = Account::factory()->create();
        $this->admin->assignRole('Admin');
        $this->staff = $this->memberOf('Kho');
        $this->seed(PermissionCatalogSeeder::class);
    }

    private function service(): PermissionOverrideService
    {
        return app(PermissionOverrideService::class);
    }

    private function history()
    {
        return ActivityLog::where('log_name', 'permission')->orderBy('id')->get();
    }

    public function test_grant_and_deny_take_effect_at_once_and_are_logged(): void
    {
        $this->assertTrue($this->staff->can('receipt.create'));
        $this->assertFalse($this->staff->can('receipt.approve'));

        $this->service()->apply($this->admin, $this->staff, ['receipt.create' => 'deny', 'receipt.approve' => 'allow'], 'Trực thay');

        $this->assertFalse($this->staff->can('receipt.create'));
        $this->assertTrue($this->staff->can('receipt.approve'));

        $log = $this->history()->sole();
        $this->assertSame($this->admin->id, (int) $log->causer_id);
        $this->assertSame($this->staff->id, (int) $log->subject_id);
        $this->assertSame('Trực thay', $log->properties->get('reason'));
        $this->assertSame(
            ['Từ chối', 'Cấp thêm'],
            array_column(app(ActivityLogPresenter::class)->changes($log), 'new'),
        );
    }

    public function test_restore_defaults_removes_overrides_and_keeps_history(): void
    {
        $this->service()->apply($this->admin, $this->staff, ['receipt.create' => 'deny'], 'Tạm khóa');
        $this->service()->restoreDefaults($this->admin, $this->staff, 'Hết hạn');

        $this->assertTrue($this->staff->can('receipt.create'));
        $this->assertDatabaseCount('account_permission_overrides', 0);
        $this->assertSame(['receipt.create' => 'deny'], $this->history()->last()->properties->get('old'));
        $this->assertCount(2, $this->history());
    }

    public function test_unchanged_value_writes_no_history(): void
    {
        $this->service()->apply($this->admin, $this->staff, ['receipt.create' => null], 'Không đổi');

        $this->assertCount(0, $this->history());
    }

    public function test_only_admin_can_change_permissions(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->service()->apply($this->memberOf('Kho', 'Quản lý'), $this->staff, ['receipt.approve' => 'allow'], 'x');
    }

    public function test_invalid_requests_change_nothing(): void
    {
        $cases = [
            [$this->admin, ['receipt.approve' => 'allow'], 'x'],          // đích là Admin
            [$this->staff, ['account.view' => 'allow'], 'x'],             // quyền chỉ Admin
            [$this->staff, ['warehouse.view' => 'allow'], 'x'],           // trang Kho hàng chỉ Admin
            [$this->staff, ['khong.co' => 'allow'], 'x'],
            [$this->staff, ['receipt.approve' => 'maybe'], 'x'],
            [$this->staff, ['receipt.approve' => 'allow'], str_repeat('a', 501)], // lý do vượt quá 500 ký tự
        ];

        foreach ($cases as [$target, $changes, $reason]) {
            try {
                $this->service()->apply($this->admin, $target, $changes, $reason);
                $this->fail('Phải bị từ chối: ' . json_encode($changes));
            } catch (DomainException) {
                $this->assertDatabaseCount('account_permission_overrides', 0);
            }
        }

        $this->assertCount(0, $this->history());
    }
}
