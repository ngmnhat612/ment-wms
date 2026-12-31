<?php

namespace App\Exports;

use App\Enums\LedgerDirection;
use App\Models\Inventory\StockLedger;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomChunkSize;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class StockLedgerExport extends BaseReportExport implements FromQuery, WithColumnFormatting, WithColumnWidths, WithCustomChunkSize, WithCustomStartCell, WithEvents, WithMapping
{
    private int $rowNumber = 0;

    public function __construct(
        private readonly Builder $query,
        private readonly ?string $dateFrom = null,
        private readonly ?string $dateTo = null,
        private readonly float $totalIn = 0.0,
        private readonly float $totalOut = 0.0,
        private readonly bool $showWarehouse = false,
    ) {}

    public function query(): Builder
    {
        return $this->query;
    }

    public function chunkSize(): int
    {
        return 1000;
    }

    public function title(): string
    {
        return 'Nhật ký giao dịch';
    }

    public function startCell(): string
    {
        return 'A5';
    }

    public function headings(): array
    {
        $cols = [
            'STT',
            'Thời gian',
            'Loại giao dịch',
            'Mã phiếu',
            'Mã MenT',
            'Tên vật tư',
        ];

        if ($this->showWarehouse) {
            $cols[] = 'Kho';
        }

        return array_merge($cols, [
            'Vị trí',
            'Lô',
            'Sê-ri',
            'ĐVT',
            'Số lượng',
            'Tồn trước',
            'Tồn sau',
            'Người thực hiện',
            'Ghi chú',
        ]);
    }

    public function map($row): array
    {
        $quantity = (float) $row->quantity;
        $after = (float) $row->balance_after;
        $before = StockLedger::balanceBefore($after, $quantity, $row->direction);
        $signed = $row->direction === LedgerDirection::In ? $quantity : -$quantity;

        $causerName = $row->created_by_full_name
            ?? $row->created_by_name
            ?? $row->created_by_username
            ?? '';
        $causer = $causerName !== '' && ! empty($row->created_by_code)
            ? "{$causerName} ({$row->created_by_code})"
            : $causerName;

        $serials = $row->serial_numbers ?? $row->serial_number ?? '';

        $cols = [
            ++$this->rowNumber,
            $row->transaction_date ? $row->transaction_date->format('d/m/Y H:i') : '',
            $row->transaction_type->label(),
            $row->reference_code ?? '',
            $row->product_code ?? '',
            $row->product_name ?? '',
        ];

        if ($this->showWarehouse) {
            $cols[] = $row->warehouse_name ?? '';
        }

        return array_merge($cols, [
            $row->location_name ?: ($row->location_code ?? ''),
            $row->lot_number !== null ? (string) $row->lot_number : '',
            $serials,
            $row->uom_name ?? '',
            $signed,
            $before,
            $after,
            $causer,
            $row->note ?? '',
        ]);
    }

    public function columnWidths(): array
    {
        $widths = [
            6,  // STT
            18, // Thời gian
            16, // Loại giao dịch
            20, // Mã phiếu
            16, // Mã MenT
            32, // Tên vật tư
        ];

        if ($this->showWarehouse) {
            $widths[] = 18; // Kho
        }

        $widths = array_merge($widths, [
            22, // Vị trí
            10, // Lô
            28, // Sê-ri
            10, // ĐVT
            14, // Số lượng
            14, // Tồn trước
            14, // Tồn sau
            24, // Người thực hiện
            30, // Ghi chú
        ]);

        $map = [];
        foreach ($widths as $idx => $width) {
            $map[Coordinate::stringFromColumnIndex($idx + 1)] = $width;
        }

        return $map;
    }

    public function columnFormats(): array
    {
        $offset = $this->showWarehouse ? 1 : 0;
        $qtyCol = Coordinate::stringFromColumnIndex(11 + $offset);
        $befCol = Coordinate::stringFromColumnIndex(12 + $offset);
        $aftCol = Coordinate::stringFromColumnIndex(13 + $offset);

        return [
            $qtyCol => '+#,##0.###;-#,##0.###;0',
            $befCol => '#,##0.###',
            $aftCol => '#,##0.###',
        ];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastCol = Coordinate::stringFromColumnIndex(count($this->headings()));
                $lastRow = max(5, $sheet->getHighestRow());

                $offset = $this->showWarehouse ? 1 : 0;
                $lotCol = Coordinate::stringFromColumnIndex(8 + $offset);
                $serCol = Coordinate::stringFromColumnIndex(9 + $offset);
                $uomCol = Coordinate::stringFromColumnIndex(10 + $offset);
                $qtyCol = Coordinate::stringFromColumnIndex(11 + $offset);
                $aftCol = Coordinate::stringFromColumnIndex(13 + $offset);
                $noteCol = Coordinate::stringFromColumnIndex(15 + $offset);

                $periodLabel = ($this->dateFrom || $this->dateTo)
                    ? 'Kỳ báo cáo: '.($this->dateFrom ? format_date($this->dateFrom) : '...').' - '.($this->dateTo ? format_date($this->dateTo) : '...')
                    : 'Kỳ báo cáo: Toàn bộ';

                $this->applyReportSheetChrome(
                    $sheet,
                    $lastCol,
                    $lastRow,
                    'NHẬT KÝ GIAO DỊCH KHO',
                    $periodLabel.'   |   Thời gian xuất: '.now()->format('d/m/Y H:i'),
                    'Tổng nhập trong kỳ: +'.format_qty($this->totalIn, 3, '0')
                    .'   |   Tổng xuất trong kỳ: -'.format_qty($this->totalOut, 3, '0'),
                );

                if ($lastRow > 5) {
                    $sheet->getStyle("A6:{$lastCol}{$lastRow}")
                        ->getAlignment()
                        ->setVertical(Alignment::VERTICAL_CENTER);

                    foreach (['A', 'B', 'C', $lotCol, $uomCol] as $centerCol) {
                        $sheet->getStyle("{$centerCol}6:{$centerCol}{$lastRow}")
                            ->getAlignment()
                            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    }

                    $sheet->getStyle("{$qtyCol}6:{$aftCol}{$lastRow}")
                        ->getAlignment()
                        ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                    $sheet->getStyle("{$serCol}6:{$serCol}{$lastRow}")->getAlignment()->setWrapText(true);
                    $sheet->getStyle("{$noteCol}6:{$noteCol}{$lastRow}")->getAlignment()->setWrapText(true);
                }
            },
        ];
    }
}
