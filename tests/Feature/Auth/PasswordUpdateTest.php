<?php

namespace Tests\Feature\Auth;

use App\Models\Master\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guest_cannot_update_password(): void
    {
        $this->put(route('password.update'), [])->assertRedirect(route('login'));
    }

    public function test_password_can_be_updated_with_correct_current_password(): void
    {
        $account = Account::factory()->create();

        $this->actingAs($account)
            ->from(route('profile.edit'))
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'MatKhauMoi123',
                'password_confirmation' => 'MatKhauMoi123',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', 'password-updated');

        $stored = $account->fresh()->password;
        $this->assertNotSame('MatKhauMoi123', $stored);
        $this->assertTrue(Hash::check('MatKhauMoi123', $stored));
        $this->assertFalse(Hash::check('password', $stored));
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $account = Account::factory()->create();

        $this->actingAs($account)
            ->from(route('profile.edit'))
            ->put(route('password.update'), [
                'current_password' => 'sai-mat-khau',
                'password' => 'MatKhauMoi123',
                'password_confirmation' => 'MatKhauMoi123',
            ])
            ->assertSessionHasErrorsIn('updatePassword', 'current_password')
            ->assertRedirect(route('profile.edit'));

        $this->assertTrue(Hash::check('password', $account->fresh()->password));
    }

    public function test_confirmation_mismatch_is_rejected(): void
    {
        $account = Account::factory()->create();

        $this->actingAs($account)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'MatKhauMoi123',
                'password_confirmation' => 'KhacHoanToan456',
            ])
            ->assertSessionHasErrorsIn('updatePassword', 'password');

        $this->assertTrue(Hash::check('password', $account->fresh()->password));
    }

    public function test_default_password_policy_is_applied(): void
    {
        $account = Account::factory()->create();

        $this->actingAs($account)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => 'ngan',
                'password_confirmation' => 'ngan',
            ])
            ->assertSessionHasErrorsIn('updatePassword', 'password');

        $tooLong = str_repeat('A', 73);
        $this->actingAs($account)
            ->put(route('password.update'), [
                'current_password' => 'password',
                'password' => $tooLong,
                'password_confirmation' => $tooLong,
            ])
            ->assertSessionHasErrorsIn('updatePassword', 'password');

        $this->assertTrue(Hash::check('password', $account->fresh()->password));
    }

    public function test_password_is_not_exposed_in_profile_page(): void
    {
        $account = Account::factory()->create();

        $html = $this->actingAs($account)->get(route('profile.edit'))->getContent();

        $this->assertStringNotContainsString($account->password, $html);
    }
}
