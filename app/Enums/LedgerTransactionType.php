<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum LedgerTransactionType: int
{
    use HasOptions;

    case Receipt  = 1;
    case Issue    = 2;
    case Adjust   = 3;
    case Transfer = 4;

    public function label(): string
    {
        return match ($this) {
            self::Receipt  => 'Nhập kho',
            self::Issue    => 'Xuất kho',
            self::Adjust   => 'Điều chỉnh',
            self::Transfer => 'Chuyển vị trí',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Receipt  => 'badge bg-success-subtle text-success border border-success-subtle',
            self::Issue    => 'badge bg-warning-subtle text-warning border border-warning-subtle',
            self::Adjust   => 'badge bg-secondary-subtle text-secondary border border-secondary-subtle',
            self::Transfer => 'badge bg-info-subtle text-info border border-info-subtle',
        };
    }
}
