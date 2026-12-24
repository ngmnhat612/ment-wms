<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** File mẫu nhập chi tiết phiếu yêu cầu: chỉ có dòng tiêu đề. */
class StockRequestTemplateExport implements FromArray, WithColumnFormatting, WithColumnWidths, WithStyles
{
    /** @param array<string, array{0: string, 1: string, 2?: int}> $columns */
    public function __construct(private readonly array $columns) {}

    public function array(): array
    {
        return [array_column(array_values($this->columns), 0)];
    }

    public function columnFormats(): array
    {
        $formats = [];

        foreach (array_values($this->columns) as $i => $column) {
            // Cột chữ để định dạng Text, tránh Excel làm mất số 0 đầu mã.
            $formats[Coordinate::stringFromColumnIndex($i + 1)] = match ($column[1]) {
                'date'            => 'dd/mm/yyyy',
                'number', 'int'   => 'General',
                default           => '@',
            };
        }

        return $formats;
    }

    public function columnWidths(): array
    {
        $widths = [];

        foreach (array_keys(array_values($this->columns)) as $i) {
            $widths[Coordinate::stringFromColumnIndex($i + 1)] = 20;
        }

        return $widths;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true]]];
    }
}
