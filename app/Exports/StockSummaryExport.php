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
use PhpOffice\PhpSpreadsheet\Style\Fill;

class StockSummaryExport extends BaseReportExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomStartCell, WithEvents
{
    public function __construct(
        private readonly array $headings,
        private readonly array $rows,
        private readonly array $filters = [],
        private readonly array $labels = [],
        private readonly array $totals = ['opening' => 0.0, 'in' => 0.0, 'out' => 0.0, 'closing' => 0.0],
        private readonly bool $showWarehouse = false,
    ) {}

    public function startCell(): string
    {
        return 'A5';
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return 'Nhập - Xuất - Tồn';
    }

    public function columnFormats(): array
    {
        $colCount = count($this->headings);
        $formats = [];

        for ($i = max(1, $colCount - 3); $i <= $colCount; $i++) {
            $formats[Coordinate::stringFromColumnIndex($i)] = '#,##0.###';
        }

        return $formats;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $colCount = count($this->headings);
                $lastCol = Coordinate::stringFromColumnIndex($colCount);
                $dataCount = count($this->rows);
                $lastDataRow = 5 + $dataCount;

                $uomCol = Coordinate::stringFromColumnIndex($this->showWarehouse ? 6 : 5);
                $qtyStart = Coordinate::stringFromColumnIndex($colCount - 3);

                $metaParts = [];
                if (! empty($this->filters['date_from']) || ! empty($this->filters['date_to'])) {
                    $metaParts[] = 'Kỳ báo cáo: '
                        .(! empty($this->filters['date_from']) ? format_date($this->filters['date_from']) : '...')
                        .' - '
                        .(! empty($this->filters['date_to']) ? format_date($this->filters['date_to']) : '...');
                }
                if ($this->showWarehouse && ! empty($this->labels['warehouse'])) {
                    $metaParts[] = 'Kho: '.$this->labels['warehouse'];
                }
                if (! empty($this->labels['category'])) {
                    $metaParts[] = 'Danh mục: '.$this->labels['category'];
                }
                if (! empty($this->labels['product'])) {
                    $metaParts[] = 'Vật tư: '.$this->labels['product'];
                }
                $metaParts[] = 'Thời gian xuất: '.now()->format('d/m/Y H:i');

                $tableEndRow = $lastDataRow;

                if ($dataCount > 0) {
                    $totalRow = $lastDataRow + 1;
                    $labelEndCol = Coordinate::stringFromColumnIndex($colCount - 4);
                    $sheet->mergeCells("A{$totalRow}:{$labelEndCol}{$totalRow}");
                    $sheet->setCellValue("A{$totalRow}", "Tổng cộng ({$dataCount} dòng)");
                    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colCount - 3).$totalRow, $this->totals['opening']);
                    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colCount - 2).$totalRow, $this->totals['in']);
                    $sheet->setCellValue(Coordinate::stringFromColumnIndex($colCount - 1).$totalRow, $this->totals['out']);
                    $sheet->setCellValue($lastCol.$totalRow, $this->totals['closing']);

                    $sheet->getStyle("A{$totalRow}:{$lastCol}{$totalRow}")->applyFromArray([
                        'font' => ['bold' => true],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F3F4F6']],
                    ]);
                    $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("{$qtyStart}{$totalRow}:{$lastCol}{$totalRow}")
                        ->getNumberFormat()
                        ->setFormatCode('#,##0.###');

                    $tableEndRow = $totalRow;
                }

                $this->applyReportSheetChrome(
                    $sheet,
                    $lastCol,
                    $tableEndRow,
                    'BÁO CÁO NHẬP - XUẤT - TỒN',
                    implode('   |   ', $metaParts),
                    'Tổng tồn đầu: '.format_qty($this->totals['opening'], 3, '0')
                    .'   |   Tổng nhập: '.format_qty($this->totals['in'], 3, '0')
                    .'   |   Tổng xuất: '.format_qty($this->totals['out'], 3, '0')
                    .'   |   Tổng tồn cuối: '.format_qty($this->totals['closing'], 3, '0'),
                );

                if ($dataCount > 0) {
                    $inCol = Coordinate::stringFromColumnIndex($colCount - 2);
                    $outCol = Coordinate::stringFromColumnIndex($colCount - 1);

                    $sheet->getStyle("A6:{$lastCol}{$tableEndRow}")
                        ->getAlignment()
                        ->setVertical(Alignment::VERTICAL_CENTER);
                    $sheet->getStyle("A6:A{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("{$uomCol}6:{$uomCol}{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("{$qtyStart}6:{$lastCol}{$tableEndRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("{$qtyStart}6:{$lastCol}{$tableEndRow}")->getFont()->setBold(true);
                    $sheet->getStyle("{$inCol}6:{$inCol}{$tableEndRow}")->getFont()->getColor()->setRGB('198754');
                    $sheet->getStyle("{$outCol}6:{$outCol}{$tableEndRow}")->getFont()->getColor()->setRGB('B45309');
                }
            },
        ];
    }
}
