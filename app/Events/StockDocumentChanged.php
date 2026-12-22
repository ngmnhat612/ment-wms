<?php

namespace App\Events;

use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Một Yêu cầu / Phiếu vừa thay đổi. Chỉ mang dữ liệu thuần: chứng từ bị xóa thì
 * không còn model để nạp lại. Chỉ phát khi giao dịch đã commit.
 */
class StockDocumentChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly StockDocumentKind $kind,
        public readonly StockDocumentAction $action,
        public readonly int $documentId,
        public readonly string $code,
        public readonly int $actorId,
        public readonly string $actorName,
    ) {}
}
