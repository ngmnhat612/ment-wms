<?php

namespace App\Http\Controllers;

use App\Exports\StockSummaryExport;
use App\Http\Requests\Report\StockSummaryRequest;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use DomainException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;

class ReportController extends Controller
{
    private const PER_PAGE = 20;

    public function __construct(
        private readonly ReportService $service,
    ) {}

    public function index(StockSummaryRequest $request)
    {
        Gate::authorize('alert-report.view');

        return $this->summary($request, function (array $report) {
            $page = LengthAwarePaginator::resolveCurrentPage();
            $rows = $this->applySort($report['rows']);

            return view('reports.index', [
                'rows' => new LengthAwarePaginator(
                    $rows->forPage($page, self::PER_PAGE)->values(),
                    $rows->count(),
                    self::PER_PAGE,
                    $page,
                    ['path' => request()->url(), 'query' => request()->query()],
                ),
                'filters' => $report['filters'],
                'query' => array_filter($report['filters'], fn ($v) => $v !== null),
            ] + $this->service->filterOptions());
        });
    }

    private function applySort(Collection $rows): Collection
    {
        $sort = (string) request('sort', '');
        $dir = request('dir') === 'desc' ? 'desc' : 'asc';
        $allowed = ['uom_name', 'opening_qty', 'in_qty', 'out_qty', 'closing_qty'];

        if (! in_array($sort, $allowed, true)) {
            return $rows;
        }

        $numeric = $sort !== 'uom_name';
        $callback = fn ($row) => $numeric ? (float) ($row->{$sort} ?? 0) : mb_strtolower((string) ($row->{$sort} ?? ''));

        return ($dir === 'desc' ? $rows->sortByDesc($callback) : $rows->sortBy($callback))->values();
    }

    public function exportExcel(StockSummaryRequest $request)
    {
        Gate::authorize('report.export');

        return $this->summary($request, function (array $report) {
            $rows = $this->applySort($report['rows']);
            $showWarehouse = $this->service->hasMultipleWarehouses();

            return Excel::download(
                new StockSummaryExport(
                    headings: $this->service->exportHeadings($showWarehouse),
                    rows: $this->service->exportRows($rows, $showWarehouse),
                    filters: $report['filters'],
                    labels: $this->service->filterLabels($report['filters']),
                    totals: $this->service->exportTotals($rows),
                    showWarehouse: $showWarehouse,
                ),
                $this->fileName($report['filters'], 'xlsx'),
            );
        });
    }

    public function exportPdf(StockSummaryRequest $request)
    {
        Gate::authorize('report.export');

        return $this->summary($request, function (array $report) use ($request) {
            $rows = $this->applySort($report['rows']);
            $maxPdfRows = (int) config('reports.pdf_max_rows', 1000);

            if ($maxPdfRows > 0 && $rows->count() > $maxPdfRows) {
                return redirect()->route('reports.index', $request->query())
                    ->with('error', "Báo cáo có {$rows->count()} dòng (vượt giới hạn {$maxPdfRows} dòng cho PDF). Vui lòng thu hẹp bộ lọc hoặc xuất Excel.");
            }

            $showWarehouse = $this->service->hasMultipleWarehouses();

            return Pdf::loadView('reports.pdf', [
                'rows' => $rows,
                'filters' => $report['filters'],
                'labels' => $this->service->filterLabels($report['filters']),
                'totals' => $this->service->exportTotals($rows),
                'showWarehouse' => $showWarehouse,
                'generatedAt' => Carbon::now(),
            ])->setPaper('a4', 'landscape')->download($this->fileName($report['filters'], 'pdf'));
        });
    }

    private function summary(StockSummaryRequest $request, Closure $respond)
    {
        Gate::authorize('alert-report.view');

        try {
            return $respond($this->service->stockSummary($request->validated()));
        } catch (DomainException $e) {
            return redirect()->route('reports.index')->withErrors(['date_from' => $e->getMessage()]);
        }
    }

    private function fileName(array $filters, string $extension): string
    {
        $from = str_replace('-', '', $filters['date_from']);
        $to = str_replace('-', '', $filters['date_to']);

        return "nhap-xuat-ton-{$from}-{$to}.{$extension}";
    }
}
