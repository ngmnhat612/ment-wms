<?php

namespace Tests\Feature\Auth;

use App\Enums\ActiveStatus;
use App\Models\Master\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const WRONG_CREDENTIALS = 'Tên đăng nhập hoặc mật khẩu không đúng.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        RateLimiter::clear('nguyenvana|127.0.0.1');
    }

    public function test_login_page_renders_for_guest(): void
    {
        $this->get(route('login'))->assertOk();
    }

    public function test_authenticated_user_is_redirected_away_from_login_page(): void
    {
        $this->actingAs(Account::factory()->create())
            ->get(route('login'))
            ->assertRedirect();
    }

    public function test_guest_is_redirected_to_login_from_protected_page(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $account = $this->makeAccount();

        $this->post(route('login'), ['username' => 'nguyenvana', 'password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($account);
    }

    public function test_login_returns_user_to_the_page_they_originally_wanted(): void
    {
        $this->makeAccount();

        $this->get(route('stock-movements.index'))->assertRedirect(route('login'));

        $this->post(route('login'), ['username' => 'nguyenvana', 'password' => 'password'])
            ->assertRedirect(route('stock-movements.index'));
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->makeAccount();

        $this->post(route('login'), ['username' => 'nguyenvana', 'password' => 'sai-mat-khau'])
            ->assertSessionHasErrors(['username' => self::WRONG_CREDENTIALS]);

        $this->assertGuest();
    }

    public function test_unknown_username_gets_the_same_error_as_wrong_password(): void
    {
        $this->makeAccount();

        $this->post(route('login'), ['username' => 'khong-ton-tai', 'password' => 'password'])
            ->assertSessionHasErrors(['username' => self::WRONG_CREDENTIALS]);

        $this->assertGuest();
    }

    public function test_empty_fields_show_vietnamese_validation_messages(): void
    {
        $this->post(route('login'), [])
            ->assertSessionHasErrors([
                'username' => 'Chưa nhập tên đăng nhập.',
                'password' => 'Chưa nhập mật khẩu.',
            ]);

        $this->assertGuest();
    }

    public function test_inactive_account_cannot_login_even_with_correct_password(): void
    {
        $this->makeAccount(['status' => ActiveStatus::Inactive->value]);

        $this->post(route('login'), ['username' => 'nguyenvana', 'password' => 'password'])
            ->assertSessionHasErrors(['username' => 'Tài khoản của bạn đã bị vô hiệu hóa.']);

        $this->assertGuest();
    }

    public function test_login_is_locked_after_five_failed_attempts(): void
    {
        $this->makeAccount();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login'), ['username' => 'nguyenvana', 'password' => 'sai'])
                ->assertSessionHasErrors(['username' => self::WRONG_CREDENTIALS]);
        }

        $response = $this->post(route('login'), ['username' => 'nguyenvana', 'password' => 'password']);

        $response->assertSessionHasErrors('username');
        $this->assertNotSame(
            self::WRONG_CREDENTIALS,
            session('errors')->first('username'),
            'Phải là thông báo khóa tạm, không phải thông báo sai mật khẩu.'
        );
        $this->assertGuest();
    }

    public function test_authenticated_user_can_logout(): void
    {
        $this->actingAs(Account::factory()->create());

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_guest_cannot_use_logout_route(): void
    {
        $this->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_login_logout_and_failed_login_are_written_to_activity_log(): void
    {
        $account = $this->makeAccount();

        $this->post(route('login'), ['username' => 'nguyenvana', 'password' => 'mat-khau-sai-xyz']);
        $this->post(route('login'), ['username' => 'nguyenvana', 'password' => 'password']);
        $this->post(route('logout'));

        $failed = Activity::query()->where('event', 'login_failed')->firstOrFail();
        $this->assertSame('nguyenvana', $failed->properties['username']);

        $login = Activity::query()->where('event', 'login')->firstOrFail();
        $this->assertSame($account->id, (int) $login->causer_id);

        $logout = Activity::query()->where('event', 'logout')->firstOrFail();
        $this->assertSame($account->id, (int) $logout->causer_id);

        $this->assertStringNotContainsString('mat-khau-sai-xyz', Activity::query()->get()->toJson(), 'Không được ghi mật khẩu vào nhật ký.');
    }

    private function makeAccount(array $override = []): Account
    {
        return Account::factory()->create(array_merge(['username' => 'nguyenvana'], $override));
    }
}
