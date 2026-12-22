<?php

namespace App\Notifications;

use Illuminate\Notifications\Channels\BroadcastChannel;
use Illuminate\Notifications\Notification;

/**
 * Kênh broadcast không ném lỗi ra ngoài. Cần khi hàng đợi là "sync": Reverb tắt
 * sẽ không làm hỏng request và không chặn bản lưu của người nhận kế tiếp.
 */
class SafeBroadcastChannel extends BroadcastChannel
{
    public function send($notifiable, Notification $notification)
    {
        return rescue(fn () => parent::send($notifiable, $notification));
    }
}
