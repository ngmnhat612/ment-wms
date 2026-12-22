<?php

namespace Tests\Feature\Notification;

use App\Models\Master\Account;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationEndpointTest extends TestCase
{
    use RefreshDatabase;

    private Account $me;
    private Account $other;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->me, $this->other] = [Account::factory()->create(), Account::factory()->create()];
    }

    private function notify(Account $account, string $message = 'Thông báo', int $minutesAgo = 0): DatabaseNotification
    {
        $notification = $account->notifications()->create([
            'id'   => (string) Str::uuid(),
            'type' => 'test',
            'data' => ['message' => $message, 'url' => '/receipts/1'],
        ]);
        $notification->forceFill(['created_at' => now()->subMinutes($minutesAgo)])->save();

        return $notification;
    }

    public function test_index_returns_ten_latest_own_notifications_and_unread_count(): void
    {
        foreach (range(1, 12) as $i) {
            $this->notify($this->me, "Số $i", 20 - $i);
        }
        $this->me->notifications()->where('data->message', 'Số 12')->first()->markAsRead();
        $this->notify($this->other, 'Của người khác');

        $response = $this->actingAs($this->me)->getJson(route('notifications.index'))->assertOk();

        $response->assertJsonPath('unread', 11)
            ->assertJsonCount(10, 'items')
            ->assertJsonPath('items.0.message', 'Số 12')
            ->assertJsonPath('items.0.read', true)
            ->assertJsonPath('items.9.message', 'Số 3')
            ->assertJsonPath('items.1.url', '/receipts/1');
        $this->assertNotEmpty($response->json('items.0.time'));
    }

    public function test_mark_one_as_read(): void
    {
        $first = $this->notify($this->me);
        $this->notify($this->me);

        $this->actingAs($this->me)->postJson(route('notifications.read', $first->id))
            ->assertOk()->assertExactJson(['unread' => 1]);

        $this->assertNotNull($first->fresh()->read_at);
    }

    public function test_someone_elses_or_unknown_notification_is_404(): void
    {
        $theirs = $this->notify($this->other);
        $this->actingAs($this->me);

        $this->postJson(route('notifications.read', $theirs->id))->assertNotFound();
        $this->postJson(route('notifications.read', (string) Str::uuid()))->assertNotFound();
        $this->postJson('/notifications/abc/read')->assertNotFound();
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_mark_all_only_touches_own_notifications(): void
    {
        $this->notify($this->me);
        $this->notify($this->me);
        $theirs = $this->notify($this->other);

        $this->actingAs($this->me)->postJson(route('notifications.read-all'))->assertOk();

        $this->assertSame(0, $this->me->unreadNotifications()->count());
        $this->assertNull($theirs->fresh()->read_at);
    }

    public function test_guest_is_rejected(): void
    {
        $this->getJson(route('notifications.index'))->assertUnauthorized();
        $this->postJson(route('notifications.read-all'))->assertUnauthorized();
    }
}
