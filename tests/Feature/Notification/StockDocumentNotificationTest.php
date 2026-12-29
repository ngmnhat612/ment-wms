<?php

namespace Tests\Feature\Notification;

use App\Enums\ActiveStatus;
use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Events\StockDocumentChanged;
use App\Models\Master\Account;
use App\Notifications\StockDocumentNotification;
use App\Services\Notification\StockNotificationRecipients;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\Concerns\SeedsPermissionCatalog;
use Tests\TestCase;

class StockDocumentNotificationTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPermissionCatalog;

    private function event(
        int $actorId,
        StockDocumentKind $kind = StockDocumentKind::StockInRequest,
        StockDocumentAction $action = StockDocumentAction::Created,
        ?int $parentId = null,
    ): StockDocumentChanged {
        return new StockDocumentChanged($kind, $action, 7, 'YCN0007', $actorId, 'Nguyễn Văn A', $parentId);
    }

    public function test_only_active_warehouse_managers_other_than_actor_receive(): void
    {
        $manager = $this->memberOf('Kho', 'Quản lý');
        $second = $this->memberOf('Kho', 'Quản lý');
        $actor = $this->memberOf('Kho', 'Quản lý');

        $this->memberOf('Kho');
        $this->memberOf('Điện', 'Quản lý');
        $this->memberOf('Điện');
        $this->memberOf('Kho', 'Quản lý')->update(['status' => ActiveStatus::Inactive]);
        $admin = $this->memberOf('Kho', 'Quản lý');
        $admin->assignRole(Role::findOrCreate('Admin', 'web'));
        Account::factory()->create()->assignRole('Admin');

        $ids = app(StockNotificationRecipients::class)->for($this->event($actor->id))->modelKeys();

        $this->assertEqualsCanonicalizing([$manager->id, $second->id], $ids);
    }

    public static function contents(): array
    {
        $cases = [];
        $kinds = [
            'stock_in_request' => ['Yêu cầu Nhập', '/stock-in-requests/7', null],
            'stock_out_request' => ['Yêu cầu Xuất', '/stock-out-requests/7', null],
            'receipt' => ['Phiếu nhập', '/receipts/7', null],
            'issue' => ['Phiếu xuất', '/issues/7', null],
            'stocktake' => ['Phiếu kiểm kê', '/stocktakes/7', null],
            'adjustment' => ['Phiếu điều chỉnh', '/stocktakes/3/adjustment/7', 3],
        ];
        $actions = [
            'created' => 'tạo',
            'updated' => 'sửa',
            'started' => 'bắt đầu',
            'cancelled' => 'hủy',
            'completed' => 'hoàn thành',
            'deleted' => 'xóa',
        ];

        foreach ($kinds as $kind => [$label, $url, $parentId]) {
            foreach ($actions as $action => $verb) {
                $cases["$kind $action"] = [
                    $kind, $action,
                    "Nguyễn Văn A đã {$verb} {$label} YCN0007",
                    $action === 'deleted' ? null : $url,
                    $parentId,
                ];
            }
        }

        return $cases;
    }

    #[DataProvider('contents')]
    public function test_message_and_url(string $kind, string $action, string $message, ?string $url, ?int $parentId = null): void
    {
        $event = $this->event(1, StockDocumentKind::from($kind), StockDocumentAction::from($action), $parentId);

        $data = (new StockDocumentNotification($event))->toArray(new Account);

        $this->assertSame($message, $data['message']);
        $this->assertSame($url, $data['url']);
        $this->assertSame([$kind, $action, 7], [$data['kind'], $data['action'], $data['document_id']]);
    }

    public function test_event_sends_one_notification_per_recipient_on_both_channels(): void
    {
        $manager = $this->memberOf('Kho', 'Quản lý');
        $staff = $this->memberOf('Kho');
        Notification::fake();

        event($this->event($staff->id));

        Notification::assertSentToTimes($manager, StockDocumentNotification::class, 1);
        Notification::assertSentTo($manager, StockDocumentNotification::class,
            fn ($n, array $channels) => $channels === ['database', 'broadcast']);
        Notification::assertCount(1);
    }

    public function test_listener_is_queued(): void
    {
        Queue::fake();

        event($this->event(1));

        Queue::assertCount(1);
    }

    public function test_nothing_is_sent_when_surrounding_transaction_rolls_back(): void
    {
        $this->memberOf('Kho', 'Quản lý');
        Notification::fake();

        try {
            DB::transaction(function () {
                event($this->event(999));
                throw new \DomainException('lỗi nghiệp vụ');
            });
        } catch (\DomainException) {
        }

        Notification::assertNothingSent();
    }

    public function test_broken_reverb_keeps_database_copy_for_every_recipient(): void
    {
        $first = $this->memberOf('Kho', 'Quản lý');
        $second = $this->memberOf('Kho', 'Quản lý');

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb' => [
                'driver' => 'reverb', 'key' => 'k', 'secret' => 's', 'app_id' => '1',
                'options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
            ],
        ]);

        event($this->event(999));

        $this->assertSame(1, $first->notifications()->count());
        $this->assertSame(1, $second->notifications()->count());
        $this->assertSame('Nguyễn Văn A đã tạo Yêu cầu Nhập YCN0007', $first->notifications()->first()->data['message']);
    }
}
