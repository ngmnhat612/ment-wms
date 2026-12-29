<?php

namespace App\Services\Concerns;

use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Events\StockDocumentChanged;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

trait NotifiesStockChanges
{
    private function notifyStockChange(
        StockDocumentKind $kind,
        StockDocumentAction $action,
        Model $document,
        ?int $parentId = null,
    ): void {
        if (! $actor = Auth::user()) {
            return;
        }

        rescue(fn () => StockDocumentChanged::dispatch(
            $kind,
            $action,
            (int) $document->getKey(),
            (string) $document->code,
            (int) $actor->getKey(),
            $actor->display_name,
            $parentId,
        ));
    }
}
