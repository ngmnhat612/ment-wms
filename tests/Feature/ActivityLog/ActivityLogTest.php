<?php

namespace Tests\Feature\ActivityLog;

use App\Models\Master\Account;
use App\Models\Master\Category;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function actingAsRole(string $role): Account
    {
        $account = Account::factory()->create();
        $account->assignRole($role);
        $this->actingAs($account);

        return $account;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('activity-log.index'))->assertRedirect(route('login'));
    }

    public function test_non_admin_cannot_view_activity_log(): void
    {
        $this->actingAsRole('Nhân viên');

        $this->get(route('activity-log.index'))->assertForbidden();
    }

    public function test_admin_can_view_and_filter_activity_log(): void
    {
        $admin = $this->actingAsRole('Admin');
        Category::create(['code' => 'C1', 'name' => 'Danh mục thử', 'status' => 1]);

        $this->get(route('activity-log.index'))
            ->assertOk()
            ->assertSee('Tạo danh mục "Danh mục thử"');

        $this->get(route('activity-log.index', ['causer_id' => $admin->id, 'module' => 'master', 'event' => 'create']))
            ->assertOk()
            ->assertSee('Danh mục thử');

        $this->get(route('activity-log.index', ['module' => 'auth']))
            ->assertOk()
            ->assertDontSee('Danh mục thử');

        $this->get(route('activity-log.index', ['search' => 'khong-ton-tai-xyz']))
            ->assertOk()
            ->assertDontSee('Danh mục thử');
    }

    public function test_master_model_changes_are_logged_with_causer_and_old_values(): void
    {
        $admin = $this->actingAsRole('Admin');

        $category = Category::create(['code' => 'C1', 'name' => 'Cũ', 'status' => 1]);
        $category->update(['name' => 'Mới']);
        $category->delete();

        $logs = Activity::query()->where('subject_type', Category::class)->orderBy('id')->get();

        $this->assertSame(['created', 'updated', 'deleted'], $logs->pluck('event')->all());
        $this->assertSame($admin->id, (int) $logs[1]->causer_id);
        $this->assertSame('Cũ', $logs[1]->properties['old']['name']);
        $this->assertSame('Mới', $logs[1]->properties['attributes']['name']);
    }

    public function test_password_is_never_logged(): void
    {
        $account = Account::factory()->create();
        $account->update(['password' => 'mat-khau-moi-123']);

        $json = Activity::query()->where('subject_type', Account::class)->get()->toJson();

        $this->assertStringNotContainsString('mat-khau-moi-123', $json);
        $this->assertStringNotContainsString('"password"', $json);
    }

    public function test_login_and_failed_login_are_logged(): void
    {
        $account = Account::factory()->create();

        event(new Login('web', $account, false));
        event(new Failed('web', null, ['username' => 'ai-do', 'password' => 'bi-mat-xyz']));

        $login = Activity::query()->where('event', 'login')->firstOrFail();
        $this->assertSame($account->id, (int) $login->causer_id);

        $failed = Activity::query()->where('event', 'login_failed')->firstOrFail();
        $this->assertSame('ai-do', $failed->properties['username']);
        $this->assertStringNotContainsString('bi-mat-xyz', Activity::query()->get()->toJson());
    }
}
