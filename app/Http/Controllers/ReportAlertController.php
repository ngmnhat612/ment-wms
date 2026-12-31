<?php

namespace App\Http\Controllers;

use App\Exports\AlertReportExport;
use App\Http\Requests\Report\AlertFilterRequest;
use App\Services\ReorderAlertService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportAlertController extends Controller
{
    public function __construct(
        private readonly ReorderAlertService $service,
    ) {}

    public function belowMin(AlertFilterRequest $request): View
    {
        Gate::authorize('alert-report.view');

        return $this->page('below_min', $this->service->belowMin($request->validated()));
    }

    public function slowMoving(AlertFilterRequest $request): View
    {
        Gate::authorize('alert-report.view');

        return $this->page('slow_moving', $this->service->slowMoving($request->validated()));
    }

    public function nearExpiry(AlertFilterRequest $request): View
    {
        Gate::authorize('alert-report.view');

        return $this->page('near_expiry', $this->service->nearExpiry($request->validated()));
    }

    public function exportBelowMin(AlertFilterRequest $request): BinaryFileResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        $payload = $this->belowMinPayload($request->validated());

        return $this->downloadExcel('duoi-dinh-muc', $payload);
    }

    public function pdfBelowMin(AlertFilterRequest $request): Response|RedirectResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        return $this->downloadPdf('duoi-dinh-muc', $this->belowMinPayload($request->validated()), 'reports.alerts.below_min');
    }

    public function exportSlowMoving(AlertFilterRequest $request): BinaryFileResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        $payload = $this->slowMovingPayload($request->validated());

        return $this->downloadExcel('ton-dong', $payload);
    }

    public function pdfSlowMoving(AlertFilterRequest $request): Response|RedirectResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        return $this->downloadPdf('ton-dong', $this->slowMovingPayload($request->validated()), 'reports.alerts.slow_moving');
    }

    public function exportNearExpiry(AlertFilterRequest $request): BinaryFileResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        $payload = $this->nearExpiryPayload($request->validated());

        return $this->downloadExcel('sap-het-han', $payload);
    }

    public function pdfNearExpiry(AlertFilterRequest $request): Response|RedirectResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        return $this->downloadPdf('sap-het-han', $this->nearExpiryPayload($request->validated()), 'reports.alerts.near_expiry');
    }

    private function belowMinPayload(array $filters): array
    {
        $rows = $this->applySort($this->service->belowMin($filters));
        $showWarehouse = $this->hasMultipleWarehouses();
        $offset = $showWarehouse ? 1 : 0;

        $headings = $this->baseHeadings($showWarehouse, ['Tồn khả dụng', 'Min', 'Max', 'Thiếu']);
        $mapped = $rows->values()->map(function ($r, int $i) use ($showWarehouse) {
            return $this->baseRow($i + 1, $r, $showWarehouse, [
                (float) $r->qty,
                (float) $r->min_qty,
                (float) $r->max_qty,
                (float) $r->shortage,
            ]);
        });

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

    private function slowMovingPayload(array $filters): array
    {
        $rows = $this->applySort($this->service->slowMoving($filters));
        $showWarehouse = $this->hasMultipleWarehouses();
        $offset = $showWarehouse ? 1 : 0;
        $days = (int) ($filters['days'] ?? config('reports.slow_moving_days'));

        $headings = $this->baseHeadings($showWarehouse, ['Tồn', 'Xuất gần nhất', 'Số ngày không xuất']);
        $mapped = $rows->values()->map(function ($r, int $i) use ($showWarehouse) {
            return $this->baseRow($i + 1, $r, $showWarehouse, [
                (float) $r->qty,
                format_date($r->last_issue_at, empty: 'Chưa xuất'),
                (int) $r->idle_days,
            ]);
        });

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

    private function nearExpiryPayload(array $filters): array
    {
        $rows = $this->applySort($this->service->nearExpiry($filters));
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
        $options = $this->service->filterOptions();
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
        return $this->service->filterOptions()['warehouses']->count() > 1;
    }

    private function colLetters(array $indexes): array
    {
        return array_map(fn (int $i) => Coordinate::stringFromColumnIndex($i), $indexes);
    }

    private function page(string $view, Collection $rows): View
    {
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 20;
        $rows = $this->applySort($rows);

        return view("reports.alerts.{$view}", [
            'rows' => new LengthAwarePaginator(
                $rows->forPage($page, $perPage)->values(),
                $rows->count(),
                $perPage,
                $page,
                ['path' => request()->url(), 'query' => request()->query()],
            ),
        ] + $this->service->filterOptions());
    }

    private function applySort(Collection $rows): Collection
    {
        $sort = (string) request('sort', '');
        $dir = request('dir') === 'desc' ? 'desc' : 'asc';
        $numericCols = ['qty', 'min_qty', 'max_qty', 'shortage', 'days_left', 'idle_days', 'lot_number'];
        $stringCols = ['product_code', 'product_name', 'uom_name', 'lot_code', 'expiry_date', 'last_issue_at'];

        if (! in_array($sort, array_merge($numericCols, $stringCols), true)) {
            return $rows;
        }

        $isNum = in_array($sort, $numericCols, true);
        $callback = fn ($row) => $isNum
            ? (float) ($row->{$sort} ?? 0)
            : mb_strtolower((string) ($row->{$sort} ?? ''));

        return ($dir === 'desc' ? $rows->sortByDesc($callback) : $rows->sortBy($callback))->values();
    }

    private function downloadExcel(string $name, array $payload): BinaryFileResponse
    {
        return Excel::download(
            new AlertReportExport(
                headings: $payload['headings'],
                rows: $payload['rows']->all(),
                sheetTitle: $payload['sheetTitle'],
                reportTitle: $payload['reportTitle'],
                metaLine: $payload['metaLine'],
                summaryLine: $payload['summaryLine'],
                columnFormats: $payload['formats'],
                centerColumns: $payload['centerCols'],
                rightColumns: $payload['rightCols'],
            ),
            $name.'-'.now()->format('Ymd-His').'.xlsx',
        );
    }

    private function downloadPdf(string $name, array $payload, string $fallbackRoute): Response|RedirectResponse
    {
        $maxPdfRows = (int) config('reports.pdf_max_rows', 1000);
        $count = $payload['rows']->count();

        if ($maxPdfRows > 0 && $count > $maxPdfRows) {
            return redirect()->route($fallbackRoute, request()->query())
                ->with('error', "Báo cáo có {$count} dòng (vượt giới hạn {$maxPdfRows} dòng cho PDF). Vui lòng thu hẹp bộ lọc hoặc xuất Excel.");
        }

        return Pdf::loadView('reports.alerts.pdf', [
            'title' => $payload['reportTitle'],
            'metaLine' => $payload['metaLine'],
            'summaryLine' => $payload['summaryLine'],
            'headings' => $payload['headings'],
            'rows' => $payload['rows'],
            'aligns' => $payload['pdfAligns'],
            'numIndexes' => $payload['pdfNumIndexes'],
            'generatedAt' => Carbon::now(),
        ])->setPaper('a4', 'landscape')->download($name.'-'.now()->format('Ymd-His').'.pdf');
    }
}
