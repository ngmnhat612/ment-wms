<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class AlertReportExport extends BaseReportExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomStartCell, WithEvents
{
    public function __construct(
        private readonly array $headings,
        private readonly array $rows,
        private readonly string $sheetTitle = 'Cảnh báo',
        private readonly string $reportTitle = 'BÁO CÁO CẢNH BÁO TỒN KHO',
        private readonly string $metaLine = '',
        private readonly string $summaryLine = '',
        private readonly array $columnFormats = [],
        private readonly array $centerColumns = ['A'],
        private readonly array $rightColumns = [],
    ) {}

    public function startCell(): string
    {
        return 'A5';
    }

    public function title(): string
    {
        return $this->sheetTitle;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function columnFormats(): array
    {
        return $this->columnFormats;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastCol = Coordinate::stringFromColumnIndex(count($this->headings));
                $dataCount = count($this->rows);
                $lastRow = 5 + $dataCount;

                $meta = trim($this->metaLine);
                $meta = ($meta !== '' ? $meta.'   |   ' : '').'Thời gian xuất: '.now()->format('d/m/Y H:i');
                $summary = $this->summaryLine !== '' ? $this->summaryLine : "Tổng số dòng cảnh báo: {$dataCount}";

                $this->applyReportSheetChrome(
                    $sheet,
                    $lastCol,
                    $lastRow,
                    $this->reportTitle,
                    $meta,
                    $summary,
                );

                if ($dataCount > 0) {
                    $sheet->getStyle("A6:{$lastCol}{$lastRow}")
                        ->getAlignment()
                        ->setVertical(Alignment::VERTICAL_CENTER);

                    foreach ($this->centerColumns as $col) {
                        $sheet->getStyle("{$col}6:{$col}{$lastRow}")
                            ->getAlignment()
                            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    }

                    foreach ($this->rightColumns as $col) {
                        $sheet->getStyle("{$col}6:{$col}{$lastRow}")
                            ->getAlignment()
                            ->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                        $sheet->getStyle("{$col}6:{$col}{$lastRow}")
                            ->getFont()
                            ->setBold(true);
                    }
                }
            },
        ];
    }
}
