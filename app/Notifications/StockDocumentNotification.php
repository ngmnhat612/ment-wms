<?php

namespace App\Notifications;

use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Events\StockDocumentChanged;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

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

        $url = null;
        if ($change->action !== StockDocumentAction::Deleted) {
            $routeParams = $change->kind === StockDocumentKind::Adjustment && $change->parentId !== null
                ? [$change->parentId, $change->documentId]
                : $change->documentId;
            $url = route($change->kind->showRoute(), $routeParams, false);
        }

        return [
            'kind' => $change->kind->value,
            'action' => $change->action->value,
            'document_id' => $change->documentId,
            'code' => $change->code,
            'actor_id' => $change->actorId,
            'actor_name' => $change->actorName,
            'message' => "{$change->actorName} đã {$change->action->label()} {$change->kind->label()} {$change->code}",
            'url' => $url,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
