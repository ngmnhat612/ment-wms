<?php

namespace Tests\Feature\Auth;

use App\Models\Master\Account;
use App\Models\Master\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Layout dùng @vite; public/build không được commit nên bỏ qua manifest khi test.
        $this->withoutVite();
    }

    private function makeAccount(array $employee = []): Account
    {
        $emp = Employee::factory()->create($employee);

        return Account::factory()->create(['employee_id' => $emp->id]);
    }

    // ===== ROUTE / GIAO DIỆN =====

    public function test_profile_routes_have_expected_names_and_paths(): void
    {
        $this->assertTrue(Route::has('profile.edit'));
        $this->assertTrue(Route::has('profile.update'));
        $this->assertSame('profile', Route::getRoutes()->getByName('profile.edit')->uri());
        $this->assertSame('profile', Route::getRoutes()->getByName('profile.update')->uri());
        $this->assertFalse(Route::has('profile.destroy'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->patch(route('profile.update'), ['name' => 'Ai Đó'])->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_open_profile_page(): void
    {
        $account = $this->makeAccount(['name' => 'Nguyễn Văn A']);

        $this->actingAs($account)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Cài đặt tài khoản')
            ->assertSee('Nguyễn Văn A')
            ->assertSee($account->username);
    }

    public function test_header_settings_link_points_to_profile_page(): void
    {
        $account = $this->makeAccount();

        $html = $this->actingAs($account)->get(route('profile.edit'))->getContent();

        $this->assertMatchesRegularExpression(
            '#<a class="dropdown-item" href="' . preg_quote(route('profile.edit'), '#') . '">\s*<svg[^>]*>.*?</svg>\s*Cài đặt#s',
            $html
        );
        $this->assertStringNotContainsString(route('under-construction') . '">', $html);
    }

    // ===== CẬP NHẬT HỒ SƠ =====

    public function test_user_can_update_name_and_phone(): void
    {
        $account = $this->makeAccount(['code' => 'NV0001']);

        $this->actingAs($account)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), ['name' => 'Trần Thị B', 'phone_number' => '0912345678'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('success');

        $employee = $account->employee->fresh();
        $this->assertSame('Trần Thị B', $employee->name);
        $this->assertSame('0912345678', $employee->phone_number);
        $this->assertSame('Trần Thị B NV0001', $employee->unique_name);
    }

    public function test_phone_is_optional_and_can_be_cleared(): void
    {
        $account = $this->makeAccount(['phone_number' => '0900000000']);

        $this->actingAs($account)
            ->patch(route('profile.update'), ['name' => 'Tên Mới', 'phone_number' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($account->employee->fresh()->phone_number);
    }

    public function test_update_does_not_touch_other_fields(): void
    {
        $account = $this->makeAccount(['note' => 'Ghi chú gốc']);
        $before  = $account->employee;

        $this->actingAs($account)->patch(route('profile.update'), [
            'name'          => 'Tên Mới',
            'department_id' => 999,
            'status'        => 0,
            'note'          => 'Bị sửa',
            'username'      => 'hacker',
        ]);

        $employee = $account->employee->fresh();
        $this->assertSame('Ghi chú gốc', $employee->note);
        $this->assertSame($before->status, $employee->status);
        $this->assertNull($employee->department_id);
        $this->assertNotSame('hacker', $account->fresh()->username);
    }

    public function test_cannot_update_another_users_profile_by_changing_ids(): void
    {
        $me    = $this->makeAccount(['name' => 'Tôi']);
        $other = $this->makeAccount(['name' => 'Người Khác']);

        $this->actingAs($me)->patch(route('profile.update'), [
            'name'        => 'Tên Mới',
            'id'          => $other->id,
            'account_id'  => $other->id,
            'employee_id' => $other->employee_id,
        ])->assertSessionHasNoErrors();

        $this->assertSame('Tên Mới', $me->employee->fresh()->name);
        $this->assertSame('Người Khác', $other->employee->fresh()->name);
    }

    public function test_invalid_data_returns_validation_errors(): void
    {
        $account = $this->makeAccount(['name' => 'Giữ Nguyên']);

        $this->actingAs($account)->from(route('profile.edit'))
            ->patch(route('profile.update'), ['name' => ''])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('name');

        $this->actingAs($account)->patch(route('profile.update'), ['name' => str_repeat('a', 201)])
            ->assertSessionHasErrors('name');

        $this->actingAs($account)->patch(route('profile.update'), ['name' => 'Hợp lệ', 'phone_number' => '09 12-abc'])
            ->assertSessionHasErrors('phone_number');

        $this->actingAs($account)->patch(route('profile.update'), ['name' => 'Hợp lệ', 'phone_number' => str_repeat('1', 21)])
            ->assertSessionHasErrors('phone_number');

        $this->assertSame('Giữ Nguyên', $account->employee->fresh()->name);
    }
}
