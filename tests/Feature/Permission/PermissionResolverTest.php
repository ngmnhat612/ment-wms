<?php

namespace Tests\Feature\Permission;

use App\Enums\ActiveStatus;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Services\Permission\PermissionResolver;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PermissionResolverTest extends TestCase
{
    use RefreshDatabase;

    private Department $kho;
    private Department $dien;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->kho = Department::factory()->create(['name' => 'Kho']);
        $this->dien = Department::factory()->create(['name' => 'Điện']);
        $this->seed(PermissionCatalogSeeder::class);
    }

    private function account(string $role, ?Department $department): Account
    {
        $employee = Employee::factory()->create(['department_id' => $department?->id]);

        return tap(Account::factory()->create(['employee_id' => $employee->id]))->assignRole($role);
    }

    private function override(Account $account, string $permission, string $effect): void
    {
        DB::table('account_permission_overrides')->insert([
            'account_id' => $account->id,
            'permission_id' => Permission::findByName($permission)->id,
            'effect' => $effect,
        ]);
        app(PermissionResolver::class)->flush();
    }

    private function can(Account $account, string $permission): bool
    {
        return Gate::forUser($account)->allows($permission);
    }

    public static function matrix(): array
    {
        // [chức vụ, thuộc Kho, quyền, kết quả]
        return [
            ['Quản lý', true, 'receipt.approve', true],
            ['Quản lý', true, 'employee.view', false],
            ['Nhân viên', true, 'receipt.create', true],
            ['Nhân viên', true, 'receipt.approve', false],
            ['Nhân viên', true, 'ledger.view', true],
            ['Nhân viên', true, 'report.export', false],
            ['Quản lý', false, 'stock_request.complete', true],
            ['Quản lý', false, 'reorder_rule.create', true],
            ['Quản lý', false, 'ledger.view', false],
            ['Quản lý', false, 'dashboard.view', false],
            ['Nhân viên', false, 'issue.view', true],
            ['Nhân viên', false, 'stock_request.create', false],
        ];
    }

    #[DataProvider('matrix')]
    public function test_default_matrix(string $role, bool $inKho, string $permission, bool $expected): void
    {
        $account = $this->account($role, $inKho ? $this->kho : $this->dien);

        $this->assertSame($expected, $this->can($account, $permission));
    }

    public function test_admin_has_everything_even_with_a_deny_row(): void
    {
        $admin = $this->account('Admin', null);
        $this->override($admin, 'receipt.create', 'deny');

        $this->assertTrue($this->can($admin, 'receipt.create'));
        $this->assertTrue($this->can($admin, 'permission.manage'));
    }

    public function test_locked_account_has_nothing(): void
    {
        $admin = $this->account('Admin', null);
        $admin->update(['status' => ActiveStatus::Inactive->value]);

        $this->assertFalse($this->can($admin, 'receipt.view'));
    }

    public function test_overrides_beat_defaults_and_affect_only_that_account(): void
    {
        $a = $this->account('Nhân viên', $this->kho);
        $b = $this->account('Nhân viên', $this->kho);
        $this->override($a, 'receipt.create', 'deny');
        $this->override($a, 'receipt.approve', 'allow');

        $this->assertFalse($this->can($a, 'receipt.create'));
        $this->assertTrue($this->can($a, 'receipt.approve'));
        $this->assertTrue($this->can($b, 'receipt.create'));
        $this->assertFalse($this->can($b, 'receipt.approve'));
        $this->assertSame(
            ['default' => true, 'override' => 'deny', 'effective' => false],
            app(PermissionResolver::class)->explain($a)['receipt.create'],
        );
    }

    public function test_admin_only_permission_cannot_be_granted(): void
    {
        $manager = $this->account('Quản lý', $this->kho);
        $this->override($manager, 'account.create', 'allow');

        $this->assertFalse($this->can($manager, 'account.create'));
    }

    public function test_no_department_means_no_defaults(): void
    {
        $this->assertFalse($this->can($this->account('Quản lý', null), 'receipt.view'));
    }

    public function test_direct_spatie_grant_does_not_bypass_resolver(): void
    {
        $account = $this->account('Nhân viên', $this->dien);
        $account->givePermissionTo('ledger.view');

        $this->assertFalse($this->can($account, 'ledger.view'));
    }

    public function test_policy_business_rules_still_apply_to_admin(): void
    {
        $admin = $this->account('Admin', null);

        $this->assertFalse(Gate::forUser($admin)->allows('delete', $admin));
    }
}
