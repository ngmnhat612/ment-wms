<?php

namespace App\Services;

use App\Exports\AlertReportExport;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

class AlertReportExportService
{
    private const NUMERIC_SORT_COLUMNS = ['qty', 'min_qty', 'max_qty', 'shortage', 'days_left', 'idle_days', 'lot_number'];

    private const STRING_SORT_COLUMNS = ['product_code', 'product_name', 'uom_name', 'lot_code', 'expiry_date', 'last_issue_at'];

    public function __construct(
        private readonly ReorderAlertService $alertService,
    ) {}

    public function applySort(Collection $rows, string $sort = '', string $dir = 'asc'): Collection
    {
        $direction = $dir === 'desc' ? 'desc' : 'asc';
        $allowed = array_merge(self::NUMERIC_SORT_COLUMNS, self::STRING_SORT_COLUMNS);

        if (! in_array($sort, $allowed, true)) {
            return $rows;
        }

        $isNumeric = in_array($sort, self::NUMERIC_SORT_COLUMNS, true);
        $callback = fn ($row) => $isNumeric
            ? (float) ($row->{$sort} ?? 0)
            : mb_strtolower((string) ($row->{$sort} ?? ''));

        return ($direction === 'desc' ? $rows->sortByDesc($callback) : $rows->sortBy($callback))->values();
    }

    public function belowMinPayload(array $filters, string $sort = '', string $dir = 'asc'): array
    {
        $rows = $this->applySort($this->alertService->belowMin($filters), $sort, $dir);
        $showWarehouse = $this->hasMultipleWarehouses();
        $offset = $showWarehouse ? 1 : 0;

        $headings = $this->baseHeadings($showWarehouse, ['Tồn khả dụng', 'Min', 'Max', 'Thiếu']);
        $mapped = $rows->values()->map(fn ($r, int $i) => $this->baseRow($i + 1, $r, $showWarehouse, [
            (float) $r->qty,
            (float) $r->min_qty,
            (float) $r->max_qty,
            (float) $r->shortage,
        ]));

        $qtyCols = $this->colLetters([6 + $offset, 7 + $offset, 8 + $offset, 9 + $offset]);

        return [
            'sheetTitle' => 'Dưới định mức',
            'reportTitle' => 'BÁO CÁO VẬT TƯ DƯỚI ĐỊNH MỨC',
            'metaLine' => $this->metaLine($filters, $showWarehouse),
            'summaryLine' => 'Tổng số dòng cảnh báo: '.$rows->count()
                .'   |   Tổng SL thiếu: '.format_qty((float) $rows->sum('shortage'), 3, '0'),
            'headings' => $headings,
            'rows' => $mapped,
            'formats' => array_fill_keys($qtyCols, '#,##0.###'),
            'centerCols' => $this->colLetters([1, 5 + $offset]),
            'rightCols' => $qtyCols,
            'pdfAligns' => array_merge(['center', 'left', 'left', 'left'], $showWarehouse ? ['left'] : [], ['center', 'right', 'right', 'right', 'right']),
            'pdfNumIndexes' => [5 + $offset, 6 + $offset, 7 + $offset, 8 + $offset],
        ];
    }

    public function slowMovingPayload(array $filters, string $sort = '', string $dir = 'asc'): array
    {
        $rows = $this->applySort($this->alertService->slowMoving($filters), $sort, $dir);
        $showWarehouse = $this->hasMultipleWarehouses();
        $offset = $showWarehouse ? 1 : 0;
        $days = (int) ($filters['days'] ?? config('reports.slow_moving_days'));

        $headings = $this->baseHeadings($showWarehouse, ['Tồn', 'Xuất gần nhất', 'Số ngày không xuất']);
        $mapped = $rows->values()->map(fn ($r, int $i) => $this->baseRow($i + 1, $r, $showWarehouse, [
            (float) $r->qty,
            format_date($r->last_issue_at, empty: 'Chưa xuất'),
            (int) $r->idle_days,
        ]));

        $qtyCol = Coordinate::stringFromColumnIndex(6 + $offset);
        $dateCol = Coordinate::stringFromColumnIndex(7 + $offset);
        $daysCol = Coordinate::stringFromColumnIndex(8 + $offset);

        return [
            'sheetTitle' => 'Tồn đọng',
            'reportTitle' => 'BÁO CÁO VẬT TƯ TỒN ĐỌNG',
            'metaLine' => $this->metaLine($filters, $showWarehouse, "Không xuất từ: {$days} ngày"),
            'summaryLine' => 'Tổng số dòng cảnh báo: '.$rows->count()
                .'   |   Tổng SL tồn: '.format_qty((float) $rows->sum('qty'), 3, '0'),
            'headings' => $headings,
            'rows' => $mapped,
            'formats' => [$qtyCol => '#,##0.###', $daysCol => '#,##0'],
            'centerCols' => array_merge($this->colLetters([1, 5 + $offset]), [$dateCol]),
            'rightCols' => [$qtyCol, $daysCol],
            'pdfAligns' => array_merge(['center', 'left', 'left', 'left'], $showWarehouse ? ['left'] : [], ['center', 'right', 'center', 'right']),
            'pdfNumIndexes' => [5 + $offset],
        ];
    }

    public function nearExpiryPayload(array $filters, string $sort = '', string $dir = 'asc'): array
    {
        $rows = $this->applySort($this->alertService->nearExpiry($filters), $sort, $dir);
        $showWarehouse = $this->hasMultipleWarehouses();
        $offset = $showWarehouse ? 1 : 0;
        $daysText = isset($filters['days']) && $filters['days'] !== '' && $filters['days'] !== null
            ? "Hết hạn trong: {$filters['days']} ngày"
            : 'Ngưỡng cảnh báo: Theo vật tư';

        $headings = $this->baseHeadings($showWarehouse, ['Lô', 'Tồn', 'Hạn dùng', 'Tình trạng']);
        $mapped = $rows->values()->map(function ($r, int $i) use ($showWarehouse) {
            $status = $r->days_left <= 0 ? 'Hết hạn' : 'Còn '.$r->days_left.' ngày';

            return $this->baseRow($i + 1, $r, $showWarehouse, [
                $r->lot_number !== null ? (string) $r->lot_number : ($r->lot_code ?? '-'),
                (float) $r->qty,
                format_date($r->expiry_date),
                $status,
            ]);
        });

        $lotCol = Coordinate::stringFromColumnIndex(6 + $offset);
        $qtyCol = Coordinate::stringFromColumnIndex(7 + $offset);
        $expCol = Coordinate::stringFromColumnIndex(8 + $offset);
        $statusCol = Coordinate::stringFromColumnIndex(9 + $offset);

        return [
            'sheetTitle' => 'Sắp hết hạn',
            'reportTitle' => 'BÁO CÁO VẬT TƯ SẮP HẾT HẠN',
            'metaLine' => $this->metaLine($filters, $showWarehouse, $daysText),
            'summaryLine' => 'Tổng số dòng cảnh báo: '.$rows->count()
                .'   |   Tổng SL tồn: '.format_qty((float) $rows->sum('qty'), 3, '0'),
            'headings' => $headings,
            'rows' => $mapped,
            'formats' => [$qtyCol => '#,##0.###'],
            'centerCols' => array_merge($this->colLetters([1, 5 + $offset]), [$lotCol, $expCol, $statusCol]),
            'rightCols' => [$qtyCol],
            'pdfAligns' => array_merge(['center', 'left', 'left', 'left'], $showWarehouse ? ['left'] : [], ['center', 'center', 'right', 'center', 'center']),
            'pdfNumIndexes' => [6 + $offset],
        ];
    }

    public function makeExcelExport(array $payload): AlertReportExport
    {
        return new AlertReportExport(
            headings: $payload['headings'],
            rows: $payload['rows']->all(),
            sheetTitle: $payload['sheetTitle'],
            reportTitle: $payload['reportTitle'],
            metaLine: $payload['metaLine'],
            summaryLine: $payload['summaryLine'],
            columnFormats: $payload['formats'],
            centerColumns: $payload['centerCols'],
            rightColumns: $payload['rightCols'],
        );
    }

    private function baseHeadings(bool $showWarehouse, array $tail): array
    {
        $cols = ['STT', 'Mã MenT', 'Tên vật tư', 'Danh mục'];
        if ($showWarehouse) {
            $cols[] = 'Kho';
        }
        $cols[] = 'ĐVT';

        return array_merge($cols, $tail);
    }

    private function baseRow(int $stt, object $r, bool $showWarehouse, array $tail): array
    {
        $cols = [
            $stt,
            $r->product_code,
            $r->product_name,
            $r->category_name ?? '-',
        ];
        if ($showWarehouse) {
            $cols[] = $r->warehouse_name ?? '-';
        }
        $cols[] = $r->uom_name ?? '-';

        return array_merge($cols, $tail);
    }

    private function metaLine(array $filters, bool $showWarehouse, ?string $extra = null): string
    {
        $options = $this->alertService->filterOptions();
        $parts = [];

        $catName = ! empty($filters['category_id'])
            ? ($options['categories']->firstWhere('id', (int) $filters['category_id'])->name ?? '-')
            : 'Tất cả danh mục';
        $parts[] = 'Danh mục: '.$catName;

        if ($showWarehouse) {
            $whName = ! empty($filters['warehouse_id'])
                ? ($options['warehouses']->firstWhere('id', (int) $filters['warehouse_id'])->name ?? '-')
                : 'Tất cả kho';
            $parts[] = 'Kho: '.$whName;
        }

        if ($extra !== null) {
            $parts[] = $extra;
        }

        return implode('   |   ', $parts);
    }

    private function hasMultipleWarehouses(): bool
    {
        return $this->alertService->filterOptions()['warehouses']->count() > 1;
    }

    private function colLetters(array $indexes): array
    {
        return array_map(fn (int $i) => Coordinate::stringFromColumnIndex($i), $indexes);
    }
}
