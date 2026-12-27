<?php

namespace Tests\Feature\Master;

use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Services\Permission\PermissionResolver;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/** BUG-003 / REQ-PERM-100: nhân viên có thể không thuộc bộ phận nào. */
class EmployeeOptionalDepartmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([
            RoleSeeder::class, DepartmentSeeder::class, PermissionCatalogSeeder::class,
            EmployeeSeeder::class, AccountSeeder::class,
        ]);
        $this->actingAs($this->user('admin'));
    }

    private function user(string $name): Account
    {
        return Account::where('username', "{$name}@warehouse.local")->firstOrFail();
    }

    private function payload(array $extra = []): array
    {
        return array_merge(['name' => 'Người thử', 'status' => 1], $extra);
    }

    public function test_create_with_blank_department(): void
    {
        $this->post(route('master.employee.store'), $this->payload(['code' => 'BUG003A', 'department_id' => '']))
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertNull(Employee::where('code', 'BUG003A')->firstOrFail()->department_id);
    }

    public function test_create_without_department_field(): void
    {
        $this->post(route('master.employee.store'), $this->payload(['code' => 'BUG003B']))
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertNull(Employee::where('code', 'BUG003B')->firstOrFail()->department_id);
    }

    public function test_edit_employee_who_has_no_department(): void
    {
        $employee = $this->user('nodepartment')->employee;

        $this->put(route('master.employee.update', $employee), $this->payload(['department_id' => '']))
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame('Người thử', $employee->fresh()->name);
        $this->assertNull($employee->fresh()->department_id);
    }

    public function test_removing_department_removes_defaults_and_keeps_overrides(): void
    {
        $account = $this->user('employee');
        DB::table('account_permission_overrides')->insert([
            'account_id' => $account->id,
            'permission_id' => Permission::findByName('report.export')->id,
            'effect' => 'allow',
        ]);
        app(PermissionResolver::class)->flush();
        $this->assertTrue(Gate::forUser($account)->allows('receipt.view'));

        $this->put(route('master.employee.update', $account->employee), $this->payload(['department_id' => '']))
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        app(PermissionResolver::class)->flush();

        $moved = $account->fresh();
        $this->assertNull($moved->employee->department_id);
        $this->assertFalse(Gate::forUser($moved)->allows('receipt.view'));
        $this->assertTrue(Gate::forUser($moved)->allows('report.export'));
    }

    public function test_update_without_department_field_keeps_current_department(): void
    {
        $employee = $this->user('employee')->employee;
        $departmentId = $employee->department_id;
        $this->assertNotNull($departmentId);

        $this->put(route('master.employee.update', $employee), $this->payload())
            ->assertSessionHasNoErrors()->assertSessionMissing('error');

        $this->assertSame($departmentId, $employee->fresh()->department_id);
    }

    public function test_unknown_department_is_still_rejected(): void
    {
        $employee = $this->user('employee')->employee;
        $missing = Department::max('id') + 1;

        $this->post(route('master.employee.store'), $this->payload(['code' => 'BUG003C', 'department_id' => $missing]))
            ->assertSessionHasErrors('department_id');
        $this->put(route('master.employee.update', $employee), $this->payload(['department_id' => $missing]))
            ->assertSessionHasErrors('department_id');

        $this->assertDatabaseMissing('employees', ['code' => 'BUG003C']);
        $this->assertSame($employee->department_id, $employee->fresh()->department_id);
    }

    public function test_form_does_not_require_department(): void
    {
        $html = $this->get(route('master.employee.index'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('/<select[^>]*id="empDepartment"[^>]*>/s', $html, $select));
        $this->assertStringNotContainsString('required', $select[0]);
    }
}
