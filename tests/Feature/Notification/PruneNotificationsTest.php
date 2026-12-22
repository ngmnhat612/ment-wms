<?php

namespace Tests\Feature\Notification;

use App\Models\Master\Account;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PruneNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_notifications_read_more_than_90_days_ago_are_deleted(): void
    {
        $account = Account::factory()->create();
        $make = function (?int $readDaysAgo) use ($account) {
            $n = $account->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => []]);
            $n->forceFill([
                'created_at' => now()->subDays(200),
                'read_at'    => $readDaysAgo === null ? null : now()->subDays($readDaysAgo),
            ])->save();

            return $n->id;
        };
        $old    = $make(91);
        $recent = $make(89);
        $unread = $make(null);

        $this->artisan('notifications:prune')->assertSuccessful();

        $this->assertEqualsCanonicalizing([$recent, $unread], $account->notifications()->pluck('id')->all());
        $this->assertDatabaseMissing('notifications', ['id' => $old]);
    }

    public function test_prune_is_scheduled_daily(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($e) => str_contains($e->command ?? '', 'notifications:prune'));

        $this->assertCount(1, $events);
        $this->assertSame('0 2 * * *', $events->first()->expression);
    }
}
