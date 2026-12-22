<?php

namespace Tests\Feature\Permission;

use App\Models\Master\Account;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Các tài khoản mẫu phải đủ để thử tay ma trận quyền. */
class SeededAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_accounts_cover_every_permission_profile_and_seeding_is_repeatable(): void
    {
        $seed = fn () => $this->seed([
            RoleSeeder::class, DepartmentSeeder::class, PermissionCatalogSeeder::class,
            EmployeeSeeder::class, AccountSeeder::class,
        ]);
        $seed();
        $seed();

        $this->assertSame(7, Account::count());

        // tài khoản => [dashboard.view, receipt.approve, stock_request.create, uom.view, warehouse.view]
        $expected = [
            'admin@warehouse.local'          => [true, true, true, true, true],
            'manager@warehouse.local'        => [true, true, true, true, false],
            'employee@warehouse.local'       => [true, false, false, false, false],
            'electricmanager@warehouse.local' => [false, false, true, false, false],
            'electricemployee@warehouse.local' => [false, false, false, false, false],
            'nodepartment@warehouse.local'   => [false, false, false, false, false],
        ];

        foreach ($expected as $username => $abilities) {
            $account = Account::where('username', $username)->firstOrFail();
            $actual = array_map(
                fn (string $a) => $account->can($a),
                ['dashboard.view', 'receipt.approve', 'stock_request.create', 'uom.view', 'warehouse.view'],
            );

            $this->assertSame($abilities, $actual, $username);
        }

        $this->assertNull(Account::where('username', 'nodepartment@warehouse.local')->first()->employee->department_id);
        $this->assertTrue(Account::where('username', 'nodepartment@warehouse.local')->first()->can('stock_request.view') === false);
    }
}
