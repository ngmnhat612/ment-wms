<?php

namespace Tests\Feature\Permission;

use App\Models\ActivityLog;
use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Services\Permission\RoleDefaultService;
use Database\Seeders\AccountSeeder;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\EmployeeSeeder;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** TC-PERM-031, 032, 034..037, 041, 049, 050 (PQ mục 5). Phần JavaScript thử tay. */
class PermissionScreenExtraTest extends TestCase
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

    public function test_tc_perm_031_only_admin_sees_the_sidebar_link(): void
    {
        $link = 'href="'.route('permissions.defaults').'"';
        $this->get(route('profile.edit'))->assertOk()->assertSee($link, false);

        foreach (['manager', 'employee', 'electricmanager', 'nodepartment'] as $name) {
            $this->actingAs($this->user($name))->get(route('profile.edit'))->assertOk()->assertDontSee($link, false);
        }
    }

    public function test_tc_perm_032_matrix_follows_role_and_department_and_excludes_admin(): void
    {
        $service = app(RoleDefaultService::class);
        $editable = array_keys($service->editable());

        foreach (RoleDefaultService::ROLES as $roleName) {
            foreach (Department::all() as $department) {
                $role = Role::findByName($roleName);
                $html = $this->get(route('permissions.defaults', [
                    'role_id' => $role->id, 'department_id' => $department->id,
                ]))->assertOk()->getContent();

                $boxes = $this->checkboxes($html);
                $label = "{$roleName} - {$department->name}";
                // Quyền không có ô sẽ bị gỡ âm thầm khi bấm Lưu.
                $this->assertEqualsCanonicalizing($editable, array_keys($boxes), $label);
                $this->assertEqualsCanonicalizing(
                    array_values(array_intersect($service->current($role, $department), $editable)),
                    array_keys(array_filter($boxes)),
                    $label,
                );
            }
        }

        // Ép role Admin lên URL cũng không chọn được.
        $admin = Role::findByName('Admin')->id;
        $html = $this->get(route('permissions.defaults', ['role_id' => $admin]))->assertOk()->getContent();
        $this->assertStringNotContainsString('<option value="'.$admin.'" selected', $html);
        preg_match('/<select[^>]*name="role_id".*?<\/select>/s', $html, $select);
        $this->assertStringNotContainsString('>Admin<', $select[0]);
    }

    public static function reasons(): array
    {
        return [
            'rỗng' => ['', true],
            'chỉ có dấu cách' => ['   ', true],
            '500 ký tự' => [str_repeat('ạ', 500), true],
            '501 ký tự' => [str_repeat('ạ', 501), false],
        ];
    }

    #[DataProvider('reasons')]
    public function test_tc_perm_034_defaults_require_a_reason(string $reason, bool $saved): void
    {
        $role = Role::findByName('Nhân viên');
        $department = Department::firstWhere('name', 'Kho');
        $before = app(RoleDefaultService::class)->current($role, $department);

        $response = $this->put(route('permissions.defaults.save'), [
            'role_id' => $role->id, 'department_id' => $department->id,
            'permissions' => [...$before, 'report.export'], 'reason' => $reason,
        ]);

        $saved ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('reason');
        $this->assertSame($saved, in_array('report.export', app(RoleDefaultService::class)->current($role, $department), true));
        $this->assertSame($saved ? 1 : 0, ActivityLog::where('log_name', 'permission')->count());
    }

    public static function searches(): array
    {
        return [
            'theo username' => ['electricmanager'],
            'theo tên nhân viên' => [null],
            'không tồn tại' => ['khong-co-ai'],
        ];
    }

    #[DataProvider('searches')]
    public function test_tc_perm_035_search_accounts(?string $keyword): void
    {
        $target = $this->user('electricmanager');
        $keyword ??= $target->employee->name;

        $response = $this->get(route('permissions.accounts', ['search' => $keyword]))->assertOk();
        $accounts = $response->viewData('accounts');

        if ($keyword === 'khong-co-ai') {
            $this->assertSame(0, $accounts->total());
            $response->assertSee('Không tìm thấy tài khoản');

            return;
        }

        $this->assertSame([$target->username], $accounts->pluck('username')->all());
        $response->assertSeeInOrder([$target->username, $target->employee->name, 'Quản lý', 'Điện']);
    }

    public function test_tc_perm_036_three_choices_and_reason_is_required(): void
    {
        $account = $this->user('employee');
        $save = fn (array $overrides, string $reason = 'TC-036') => $this->put(
            route('permissions.account.save', $account), ['overrides' => $overrides, 'reason' => $reason],
        );

        $save(['report.export' => 'allow'], '')->assertSessionHasNoErrors();
        $this->assertEquals(['report.export' => 'allow'], $this->overrides($account));

        $save(['report.export' => 'allow', 'receipt.create' => 'deny'])->assertSessionHasNoErrors();
        $this->assertEquals(['report.export' => 'allow', 'receipt.create' => 'deny'], $this->overrides($account));

        // "Mặc định" gửi giá trị rỗng và xóa đúng dòng đó.
        $save(['report.export' => '', 'receipt.create' => 'deny'])->assertSessionHasNoErrors();
        $this->assertSame(['receipt.create' => 'deny'], $this->overrides($account));

        $this->delete(route('permissions.account.restore', $account), ['reason' => ''])->assertSessionHasNoErrors();
        $this->assertSame([], $this->overrides($account));
    }

    public function test_tc_perm_037_default_and_effective_columns(): void
    {
        $account = $this->user('employee');
        $this->put(route('permissions.account.save', $account), [
            'overrides' => ['report.export' => 'allow', 'receipt.create' => 'deny'], 'reason' => 'TC-037',
        ])->assertSessionHasNoErrors();

        $html = $this->get(route('permissions.account', $account))->assertOk()->getContent();

        // quyền => [mặc định, quyền riêng, trạng thái]
        foreach ([
            'report.export' => ['Không', 'allow', 'Hoạt động'],
            'receipt.create' => ['Có', 'deny', 'Ngưng'],
            'receipt.view' => ['Có', '', 'Hoạt động'],
            'project.create' => ['Không', '', 'Ngưng'],
        ] as $permission => $expected) {
            $this->assertSame($expected, $this->row($html, $permission), $permission);
        }
    }

    public function test_tc_perm_041_activity_log_filters_permission_changes(): void
    {
        $account = $this->user('employee');
        $this->put(route('permissions.account.save', $account), [
            'overrides' => ['report.export' => 'allow'], 'reason' => 'Lý do TC-041',
        ])->assertSessionHasNoErrors();
        activity('account')->log('Dòng không thuộc phân quyền');

        $response = $this->get(route('activity-log.index', ['module' => 'account', 'event' => 'update']))->assertOk();
        $logs = $response->viewData('logs');
        $this->assertSame(['permission'], $logs->pluck('log_name')->unique()->values()->all());
        $response->assertDontSee('Dòng không thuộc phân quyền');

        $log = $logs->first();
        $this->assertSame(['report.export' => 'default'], $log->properties['old']);
        $this->assertSame(['report.export' => 'allow'], $log->properties['attributes']);
        $this->get(route('activity-log.show', $log->id))->assertOk()->assertSee('Lý do TC-041');
    }

    public function test_tc_perm_049_history_records_who_when_and_why(): void
    {
        $this->freezeSecond();
        $account = $this->user('employee');
        $role = Role::findByName('Nhân viên');
        $department = Department::firstWhere('name', 'Kho');

        $this->put(route('permissions.defaults.save'), [
            'role_id' => $role->id, 'department_id' => $department->id,
            'permissions' => [...app(RoleDefaultService::class)->current($role, $department), 'report.export'],
            'reason' => 'đổi mặc định',
        ])->assertSessionHasNoErrors();
        $this->put(route('permissions.account.save', $account), [
            'overrides' => ['ledger.export' => 'allow'], 'reason' => 'cấp riêng',
        ])->assertSessionHasNoErrors();
        $this->delete(route('permissions.account.restore', $account), ['reason' => 'khôi phục'])
            ->assertSessionHasNoErrors();

        $logs = ActivityLog::where('log_name', 'permission')->orderBy('id')->get();
        $this->assertSame(['đổi mặc định', 'cấp riêng', 'khôi phục'], $logs->map(fn ($l) => $l->properties['reason'])->all());
        foreach ($logs as $log) {
            $this->assertSame($this->user('admin')->id, (int) $log->causer_id);
            $this->assertTrue($log->created_at->equalTo(now()));
        }
    }

    public function test_tc_perm_050_log_cleanup_is_not_scheduled(): void
    {
        $commands = collect(app(Schedule::class)->events())->map->command->implode("\n");

        $this->assertStringNotContainsString('activitylog:clean', $commands);
    }

    // ── Helper ──

    private function user(string $name): Account
    {
        return Account::where('username', "{$name}@warehouse.local")->firstOrFail();
    }

    private function overrides(Account $account): array
    {
        return DB::table('account_permission_overrides as o')
            ->join('permissions as p', 'p.id', '=', 'o.permission_id')
            ->where('o.account_id', $account->id)->pluck('o.effect', 'p.name')->all();
    }

    /** @return array<string, bool> quyền => đã tick */
    private function checkboxes(string $html): array
    {
        preg_match_all('/<input[^>]*name="permissions\[\]" value="([^"]+)"[^>]*?>/s', $html, $matches, PREG_SET_ORDER);

        return array_column(array_map(
            fn ($m) => [$m[1], (bool) preg_match('/\schecked(\s|>)/', $m[0])], $matches,
        ), 1, 0);
    }

    private function row(string $html, string $permission): array
    {
        preg_match_all('/<tr data-overridden.*?<\/tr>/s', $html, $rows);
        $row = collect($rows[0])->first(fn ($r) => str_contains($r, "name=\"overrides[{$permission}]\""));
        $this->assertNotNull($row, $permission);

        preg_match('/<td class="text-center[^"]*">\s*(Có|Không)\s*<\/td>/u', $row, $default);
        preg_match('/<option value="(allow|deny)"\s+selected/', $row, $override);
        preg_match('/<span class="badge[^"]*">\s*(Hoạt động|Ngưng)\s*<\/span>/u', $row, $effective);

        return [$default[1] ?? null, $override[1] ?? '', $effective[1] ?? null];
    }
}
