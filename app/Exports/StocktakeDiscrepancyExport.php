<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class StocktakeDiscrepancyExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithTitle
{
    /** @param Collection<int, \App\Models\Stocktake\InventoryCheckDetail> $details */
    public function __construct(private readonly Collection $details) {}

    public function headings(): array
    {
        return [
            '#', 'Vị trí hệ thống', 'Vị trí thực tế', 'Mã vật tư', 'Tên vật tư', 'ĐVT',
            'Lô', 'Sê-ri', 'Người đếm', 'Tồn hệ thống', 'Tồn thực tế', 'Chênh lệch',
            'Loại chênh lệch', 'Ghi chú',
        ];
    }

    public function array(): array
    {
        return $this->details->values()->map(function ($d, $i) {
            $hasQtyDiff = $d->actual_qty !== null && (float) $d->diff_qty != 0;
            $hasLocDiff = $d->actual_location_id !== null
                && $d->system_location_id !== null
                && (int) $d->actual_location_id !== (int) $d->system_location_id;

            $types = array_filter([
                $hasQtyDiff ? ((float) $d->diff_qty > 0 ? 'Thừa' : 'Thiếu') : null,
                $hasLocDiff ? 'Sai vị trí' : null,
            ]);

            return [
                $i + 1,
                $d->systemLocation?->code,
                $d->actualLocation?->code,
                $d->product?->code,
                $d->product?->name,
                $d->uom?->name,
                $d->lot?->lot_code,
                $d->serial?->serial_number,
                $d->assignment?->name,
                (float) $d->system_qty,
                $d->actual_qty !== null ? (float) $d->actual_qty : null,
                $d->actual_qty !== null ? (float) $d->diff_qty : null,
                implode(' + ', $types),
                $d->note,
            ];
        })->all();
    }

    public function title(): string
    {
        return 'Chênh lệch kiểm kê';
    }

    /** Ba cột số lượng: tồn hệ thống (J), tồn thực tế (K), chênh lệch (L). */
    public function columnFormats(): array
    {
        $format = '#,##0.###';

        return ['J' => $format, 'K' => $format, 'L' => $format];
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
