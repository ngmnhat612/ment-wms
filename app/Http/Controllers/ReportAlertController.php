<?php

namespace App\Http\Controllers;

use App\Exports\AlertReportExport;
use App\Http\Requests\Report\AlertFilterRequest;
use App\Services\ReorderAlertService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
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

        return $this->download(
            'duoi-dinh-muc',
            ['Mã vật tư', 'Tên vật tư', 'Danh mục', 'Kho', 'ĐVT', 'Tồn khả dụng', 'Min', 'Max', 'Thiếu'],
            $this->service->belowMin($request->validated())->map(fn ($r) => [
                $r->product_code, $r->product_name, $r->category_name, $r->warehouse_name, $r->uom_name,
                (float) $r->qty, (float) $r->min_qty, (float) $r->max_qty, $r->shortage,
            ]),
        );
    }

    public function exportSlowMoving(AlertFilterRequest $request): BinaryFileResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        return $this->download(
            'hang-dong-kho',
            ['Mã vật tư', 'Tên vật tư', 'Danh mục', 'Kho', 'ĐVT', 'Tồn', 'Xuất gần nhất', 'Số ngày không xuất'],
            $this->service->slowMoving($request->validated())->map(fn ($r) => [
                $r->product_code, $r->product_name, $r->category_name, $r->warehouse_name, $r->uom_name,
                (float) $r->qty, format_date($r->last_issue_at, empty: 'Chưa xuất'), $r->idle_days,
            ]),
        );
    }

    public function exportNearExpiry(AlertFilterRequest $request): BinaryFileResponse
    {
        Gate::authorize('report.export');
        Gate::authorize('alert-report.view');

        return $this->download(
            'hang-can-date',
            ['Mã vật tư', 'Tên vật tư', 'Danh mục', 'Kho', 'Mã lô', 'ĐVT', 'Tồn', 'Hạn dùng', 'Số ngày còn lại'],
            $this->service->nearExpiry($request->validated())->map(fn ($r) => [
                $r->product_code, $r->product_name, $r->category_name, $r->warehouse_name, $r->lot_code, $r->uom_name,
                (float) $r->qty, format_date($r->expiry_date), $r->days_left,
            ]),
        );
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

    private function download(string $name, array $headings, Collection $rows): BinaryFileResponse
    {
        return Excel::download(
            new AlertReportExport($headings, $rows->all()),
            $name.'-'.now()->format('Ymd-His').'.xlsx',
        );
    }
}
