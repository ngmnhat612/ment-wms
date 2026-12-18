<?php

namespace App\Services\Inventory;

/**
 * Ném khi một giao dịch làm thay đổi tồn kho chạm vào kho/vị trí đang bị
 * đóng băng để kiểm kê. Kế thừa DomainException nên các Controller hiện có
 * (đang bắt DomainException) hiển thị được thông báo mà không cần sửa.
 */
class StockFrozenException extends \DomainException
{
    public function __construct(
        string $message,
        public readonly string $checkCode,
    ) {
        parent::__construct($message);
    }
}
