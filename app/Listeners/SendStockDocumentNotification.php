<?php

namespace App\Listeners;

use App\Events\StockDocumentChanged;
use App\Notifications\StockDocumentNotification;
use App\Services\Notification\StockNotificationRecipients;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

/** Laravel tự nhận listener này qua kiểu tham số của handle(), không đăng ký thêm. */
class SendStockDocumentNotification implements ShouldQueue
{
    public function __construct(private StockNotificationRecipients $recipients) {}

    public function handle(StockDocumentChanged $event): void
    {
        Notification::send($this->recipients->for($event), new StockDocumentNotification($event));
    }
}
