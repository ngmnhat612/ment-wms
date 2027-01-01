<?php

namespace App\Http\Controllers;

use App\Http\Requests\Report\AlertFilterRequest;
use App\Services\AlertReportExportService;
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
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportAlertController extends Controller
{
    public function __construct(
        private readonly ReorderAlertService $service,
        private readonly AlertReportExportService $exportService,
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

        $payload = $this->exportService->belowMinPayload($request->validated(), (string) $request->input('sort', ''), (string) $request->input('dir', 'asc'));

        return $this->downloadExcel('duoi-dinh-muc', $payload);
    }

    public function pdfBelowMin(AlertFilterRequest $request): Response|RedirectResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        $payload = $this->exportService->belowMinPayload($request->validated(), (string) $request->input('sort', ''), (string) $request->input('dir', 'asc'));

        return $this->downloadPdf('duoi-dinh-muc', $payload, 'reports.alerts.below_min');
    }

    public function exportSlowMoving(AlertFilterRequest $request): BinaryFileResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        $payload = $this->exportService->slowMovingPayload($request->validated(), (string) $request->input('sort', ''), (string) $request->input('dir', 'asc'));

        return $this->downloadExcel('ton-dong', $payload);
    }

    public function pdfSlowMoving(AlertFilterRequest $request): Response|RedirectResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        $payload = $this->exportService->slowMovingPayload($request->validated(), (string) $request->input('sort', ''), (string) $request->input('dir', 'asc'));

        return $this->downloadPdf('ton-dong', $payload, 'reports.alerts.slow_moving');
    }

    public function exportNearExpiry(AlertFilterRequest $request): BinaryFileResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        $payload = $this->exportService->nearExpiryPayload($request->validated(), (string) $request->input('sort', ''), (string) $request->input('dir', 'asc'));

        return $this->downloadExcel('sap-het-han', $payload);
    }

    public function pdfNearExpiry(AlertFilterRequest $request): Response|RedirectResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        $payload = $this->exportService->nearExpiryPayload($request->validated(), (string) $request->input('sort', ''), (string) $request->input('dir', 'asc'));

        return $this->downloadPdf('sap-het-han', $payload, 'reports.alerts.near_expiry');
    }

    private function page(string $view, Collection $rows): View
    {
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 20;
        $rows = $this->exportService->applySort($rows, (string) request('sort', ''), (string) request('dir', 'asc'));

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

    private function downloadExcel(string $name, array $payload): BinaryFileResponse
    {
        return Excel::download(
            $this->exportService->makeExcelExport($payload),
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
