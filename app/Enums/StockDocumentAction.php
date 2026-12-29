<?php

namespace App\Enums;

enum StockDocumentAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Started = 'started';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case Deleted = 'deleted';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'tạo',
            self::Updated => 'sửa',
            self::Started => 'bắt đầu',
            self::Cancelled => 'hủy',
            self::Completed => 'hoàn thành',
            self::Deleted => 'xóa',
        };
    }
}
