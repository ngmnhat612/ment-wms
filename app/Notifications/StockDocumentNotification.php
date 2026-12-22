<?php

namespace App\Notifications;

use App\Enums\StockDocumentAction;
use App\Events\StockDocumentChanged;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Lưu vào bảng notifications (xem lại khi offline) và đẩy realtime qua Reverb.
 * Mỗi kênh của mỗi người nhận là một job riêng nên Reverb lỗi không mất bản lưu.
 */
class StockDocumentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly StockDocumentChanged $change) {}

    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    public function toArray(object $notifiable): array
    {
        $change = $this->change;

        return [
            'kind'        => $change->kind->value,
            'action'      => $change->action->value,
            'document_id' => $change->documentId,
            'code'        => $change->code,
            'actor_id'    => $change->actorId,
            'actor_name'  => $change->actorName,
            'message'     => "{$change->actorName} đã {$change->action->label()} {$change->kind->label()} {$change->code}",
            // Đường dẫn tương đối: không phụ thuộc APP_URL của tiến trình queue.
            'url'         => $change->action === StockDocumentAction::Deleted
                ? null
                : route($change->kind->showRoute(), $change->documentId, false),
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
