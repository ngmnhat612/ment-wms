<?php

namespace App\Services\Concerns;

use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Events\StockDocumentChanged;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Phát sự kiện thông báo cho Quản lý Kho. */
trait NotifiesStockChanges
{
    /**
     * Chỉ gọi SAU khi thao tác đã ghi xong (ngoài DB::transaction). Lỗi gửi chỉ
     * ghi log: dữ liệu đã lưu thì người dùng không được thấy lỗi.
     */
    private function notifyStockChange(StockDocumentKind $kind, StockDocumentAction $action, Model $document): void
    {
        // Không có người đăng nhập (lệnh console) thì không có "người thao tác" để báo.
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
        ));
    }
}
