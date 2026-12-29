<?php

namespace App\Enums;

enum StockDocumentKind: string
{
    case StockInRequest = 'stock_in_request';
    case StockOutRequest = 'stock_out_request';
    case Receipt = 'receipt';
    case Issue = 'issue';
    case Stocktake = 'stocktake';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::StockInRequest => 'Yêu cầu Nhập',
            self::StockOutRequest => 'Yêu cầu Xuất',
            self::Receipt => 'Phiếu nhập',
            self::Issue => 'Phiếu xuất',
            self::Stocktake => 'Phiếu kiểm kê',
            self::Adjustment => 'Phiếu điều chỉnh',
        };
    }

    public function showRoute(): string
    {
        return match ($this) {
            self::StockInRequest => 'stock-in-requests.show',
            self::StockOutRequest => 'stock-out-requests.show',
            self::Receipt => 'receipts.show',
            self::Issue => 'issues.show',
            self::Stocktake => 'stocktakes.show',
            self::Adjustment => 'stocktakes.adjustment.show',
        };
    }
}
