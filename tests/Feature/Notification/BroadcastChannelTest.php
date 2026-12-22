<?php

namespace Tests\Feature\Notification;

use App\Models\Master\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BroadcastChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Xác thực kênh chỉ ký HMAC tại chỗ, không cần Reverb chạy thật.
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'khoa-test',
            'broadcasting.connections.reverb.secret' => 'bi-mat-test',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        require base_path('routes/channels.php');
    }

    private function subscribe(int $accountId)
    {
        return $this->post('/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => "private-App.Models.Master.Account.{$accountId}",
        ]);
    }

    public function test_notifications_table_exists(): void
    {
        $this->assertTrue(Schema::hasColumns('notifications', ['id', 'type', 'notifiable_id', 'data', 'read_at']));
    }

    public function test_account_can_listen_to_own_channel(): void
    {
        $account = Account::factory()->create();

        $this->actingAs($account);

        $this->subscribe($account->id)->assertOk()->assertJsonStructure(['auth']);
    }

    public function test_account_cannot_listen_to_another_channel(): void
    {
        [$me, $other] = [Account::factory()->create(), Account::factory()->create()];

        $this->actingAs($me);

        $this->subscribe($other->id)->assertForbidden();
    }

    public function test_guest_cannot_listen(): void
    {
        $this->subscribe(Account::factory()->create()->id)->assertForbidden();
    }
}
