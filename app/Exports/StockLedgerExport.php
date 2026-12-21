<?php

namespace App\Exports;

use App\Enums\LedgerDirection;
use App\Models\Inventory\StockLedger;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/** Xuất Nhật ký giao dịch: đọc theo chunk, không nạp cả bảng một lần. */
class StockLedgerExport extends DefaultValueBinder implements FromQuery, ShouldAutoSize, WithCustomChunkSize, WithCustomValueBinder, WithHeadings, WithMapping, WithStrictNullComparison
{
    public function __construct(private readonly Builder $query) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function chunkSize(): int
    {
        return 1000;
    }

    public function headings(): array
    {
        return ['Mã GD', 'Thời gian', 'Loại GD', 'Mã phiếu', 'Mã hàng', 'Tên hàng', 'Kho', 'Vị trí',
            'Lô', 'Serial', 'ĐVT', 'Chiều', 'Số lượng', 'Tồn trước', 'Tồn sau', 'Người thực hiện', 'Lý do / ghi chú'];
    }

    /** @param  StockLedger  $row */
    public function map($row): array
    {
        $quantity = (float) $row->quantity;
        $after    = (float) $row->balance_after;

        return [
            (int) $row->id,
            $row->transaction_date->format('d/m/Y H:i'),
            $row->transaction_type->label(),
            $row->reference_code,
            $row->product_code,
            $row->product_name,
            $row->warehouse_name,
            $row->location_code,
            $row->lot_number,
            $row->serial_number,
            $row->uom_name,
            $row->direction->label(),
            $row->direction === LedgerDirection::In ? $quantity : -$quantity,
            StockLedger::balanceBefore($after, $quantity, $row->direction),
            $after,
            $row->created_by_name,
            $row->note,
        ];
    }

    /** Chuỗi luôn ghi dạng text để Excel không chạy như công thức. */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
