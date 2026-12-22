<?php

namespace Tests\Feature\Notification;

use App\Models\Master\Account;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationBellTest extends TestCase
{
    use \Tests\Concerns\SeedsPermissionCatalog;
    use RefreshDatabase;

    public function test_header_renders_bell_for_the_signed_in_account_on_all_screens(): void
    {
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
        $account = $this->memberOf('Kho', 'Quản lý');

        $html = $this->actingAs($account)->get(route('dashboard'))->assertOk()->getContent();

        preg_match('/<li[^>]*id="notificationBell"[^>]*>/s', $html, $bell);
        $this->assertNotEmpty($bell);
        $this->assertStringContainsString('data-account="' . $account->id . '"', $bell[0]);
        $this->assertStringContainsString(route('notifications.index'), $bell[0]);
        $this->assertStringNotContainsString('d-none', $bell[0], 'Chuông phải hiện cả trên mobile.');
    }
}
