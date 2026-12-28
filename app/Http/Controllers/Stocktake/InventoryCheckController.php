<?php

namespace App\Http\Controllers\Stocktake;

use App\Exceptions\DocumentConflictException;
use App\Http\Controllers\Concerns\HandlesDocumentConflicts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stocktake\InventoryCheckRequest;
use App\Http\Requests\Stocktake\AssignCounterRequest;
use App\Models\Stocktake\InventoryCheck;
use App\Repositories\Contracts\Master\LocationRepositoryInterface;
use App\Repositories\Contracts\Master\WarehouseRepositoryInterface;
use App\Repositories\Contracts\Master\EmployeeRepositoryInterface;
use App\Repositories\Contracts\Stocktake\InventoryCheckRepositoryInterface;
use App\Services\Stocktake\InventoryCheckService;
use App\Enums\InventoryCheckType;
use App\Enums\InventoryCheckStatus;
use App\Exports\StocktakeDiscrepancyExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;

class InventoryCheckController extends Controller
{
    use HandlesDocumentConflicts;
    public function __construct(
        private InventoryCheckService $checkService,
        private InventoryCheckRepositoryInterface $checkRepository,
        private WarehouseRepositoryInterface $warehouseRepository,
        private LocationRepositoryInterface $locationRepository,
        private EmployeeRepositoryInterface $employeeRepository,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', InventoryCheck::class);

        $filters = $request->only(['search', 'check_scope', 'check_type', 'status', 'date_from', 'date_to', 'sort', 'dir']);

        $checks = $this->checkRepository->paginateForList($filters)
            ->through(function (InventoryCheck $check) {
                $check->created_by_name = $check->createdBy?->employee?->name ?? $check->createdBy?->username;
                $check->created_by_code = $check->createdBy?->employee?->code;
                $check->lines_count     = $check->details_count;
                $check->active_freeze   = $check->activeFreeze;

                return $check;
            });

        return view('stocktake.index', [
            'checks' => $checks,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', InventoryCheck::class);

        return view('stocktake.form', $this->formData());
    }

    public function store(InventoryCheckRequest $request)
    {
        Gate::authorize('create', InventoryCheck::class);

        if ($duplicate = $this->rejectDuplicateSubmission($request, route('stocktakes.index'))) {
            return $duplicate;
        }

        try {
            $inventoryCheck = $this->checkService->create(
                $request->only(['warehouse_id', 'code', 'check_scope', 'check_type', 'check_date', 'purpose', 'note']),
                $request->input('location_ids', [])
            );
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.create')
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.show', $inventoryCheck)
            ->with('success', 'Đã tạo phiếu kiểm kê thành công.');
    }

    public function show(Request $request, InventoryCheck $stocktake): View
    {
        Gate::authorize('view', $stocktake);

        $inventoryCheck = $this->checkRepository->findWithDetails($stocktake->id);

        return view('stocktake.show', [
            'inventoryCheck'  => $inventoryCheck,
            'visibleDetails'  => $this->filterDetails($request, $inventoryCheck),
            'locationOptions' => $this->locationRepository->internalByWarehouse((int) $inventoryCheck->warehouse_id),
            'counterOptions'  => $this->employeeRepository->activeByWarehouse((int) $inventoryCheck->warehouse_id),
            'unassignedCount' => $inventoryCheck->status === \App\Enums\InventoryCheckStatus::Draft
                ? $inventoryCheck->details->whereNull('assignment_id')->count()
                : 0,
            'uncountedCount'  => $inventoryCheck->status === \App\Enums\InventoryCheckStatus::InProgress
                ? $this->checkRepository->countUncountedDetails($inventoryCheck)
                : 0,
        ]);
    }

    public function edit(InventoryCheck $stocktake): View|\Illuminate\Http\RedirectResponse
    {
        Gate::authorize('update', $stocktake);

        if ($stocktake->status !== \App\Enums\InventoryCheckStatus::Draft) {
            return redirect()->route('stocktakes.show', $stocktake)
                ->with('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');
        }

        return view('stocktake.form', array_merge(
            $this->formData(),
            [
                'inventoryCheck'      => $stocktake,
                'selectedLocationIds' => $this->checkRepository->selectedLocationIds($stocktake)
                    ?: $this->checkRepository->detailLocationIds($stocktake),
            ]
        ));
    }

    public function update(InventoryCheckRequest $request, InventoryCheck $stocktake)
    {
        Gate::authorize('update', $stocktake);

        try {
            $this->checkService->update(
                $stocktake,
                $request->only(['warehouse_id', 'check_scope', 'check_type', 'check_date', 'purpose', 'note']),
                $request->input('location_ids', []),
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stocktakes.edit', $stocktake),
                route('stocktakes.show', $stocktake),
                withInput: true
            );
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.edit', $stocktake)
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.show', $stocktake)
            ->with('success', "Đã cập nhật phiếu {$stocktake->code} thành công.");
    }

    public function start(Request $request, InventoryCheck $stocktake)
    {
        Gate::authorize('manage', $stocktake);

        try {
            $this->checkService->start(
                $stocktake,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stocktakes.show', $stocktake),
                route('stocktakes.show', $stocktake),
            );
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.show', $stocktake)
            ->with('success', "Phiếu {$stocktake->code} đã chuyển sang trạng thái Đang kiểm kê.");
    }

    public function updateDetails(Request $request, InventoryCheck $stocktake)
    {
        Gate::authorize('manage', $stocktake);

        try {
            $this->checkService->updateDetails(
                $stocktake,
                $request->input('details', []),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stocktakes.show', $stocktake),
                route('stocktakes.show', $stocktake),
                withInput: true
            );
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.show', $stocktake)
            ->with('success', 'Đã lưu số liệu đếm.');
    }

    public function assignCounter(AssignCounterRequest $request, InventoryCheck $stocktake)
    {
        Gate::authorize('manage', $stocktake);

        $employeeId = $request->validated('employee_id');

        try {
            $count = $this->checkService->assignCounter(
                $stocktake,
                $request->validated('detail_ids'),
                $employeeId ? (int) $employeeId : null,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stocktakes.show', $stocktake),
                route('stocktakes.show', $stocktake),
            );
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.show', $stocktake)
            ->with('success', $employeeId
                ? "Đã giao người đếm cho {$count} dòng."
                : "Đã bỏ gán người đếm ở {$count} dòng.");
    }

    public function printSheet(Request $request, InventoryCheck $stocktake): View
    {
        Gate::authorize('view', $stocktake);

        $inventoryCheck = $this->checkRepository->findWithDetails($stocktake->id);
        $assignee       = (string) $request->query('assignee', '');

        // Sắp theo vị trí rồi mã vật tư để người đếm đi một lượt theo kho
        $details = $this->filterDetails($request, $inventoryCheck)
            ->sortBy(fn ($d) => ($d->systemLocation?->code ?? '') . '|' . ($d->product?->code ?? ''), SORT_NATURAL)
            ->values();

        $assigneeLabel = match (true) {
            $assignee === 'none'   => 'Chưa giao người đếm',
            ctype_digit($assignee) => $inventoryCheck->details->firstWhere('assignment_id', (int) $assignee)?->assignment?->name,
            default                => null,
        };

        return view('stocktake.print', [
            'inventoryCheck' => $inventoryCheck,
            'details'        => $details,
            'assigneeLabel'  => $assigneeLabel,
            'showSystem'     => $request->boolean('show_system'),
        ]);
    }

    public function exportDiscrepancy(Request $request, InventoryCheck $stocktake)
    {
        Gate::authorize('export', $stocktake);

        $inventoryCheck = $this->checkRepository->findWithDetails($stocktake->id);

        if (! in_array($inventoryCheck->status, [
            InventoryCheckStatus::InProgress,
            InventoryCheckStatus::Adjusting,
            InventoryCheckStatus::Completed,
        ], true)) {
            return redirect()->route('stocktakes.show', $stocktake)
                ->with('error', 'Chỉ xuất chênh lệch khi phiếu đang kiểm kê, điều chỉnh hoặc đã hoàn thành.');
        }

        $details = $this->filterDetails($request, $inventoryCheck, true);

        if ($details->isEmpty()) {
            return redirect()->route('stocktakes.show', $stocktake)
                ->with('error', 'Không có dòng chênh lệch để xuất.');
        }

        return Excel::download(
            new StocktakeDiscrepancyExport($details),
            'chenh-lech-kiem-ke-' . Str::slug($inventoryCheck->code) . '.xlsx'
        );
    }

    public function complete(Request $request, InventoryCheck $stocktake)
    {
        Gate::authorize('manage', $stocktake);

        try {
            $this->checkService->complete(
                $stocktake,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stocktakes.show', $stocktake),
                route('stocktakes.show', $stocktake),
            );
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.show', $stocktake)
            ->with('success', "Phiếu {$stocktake->code} đã hoàn thành kiểm kê.");
    }

    public function cancel(Request $request, InventoryCheck $stocktake)
    {
        Gate::authorize('cancel', $stocktake);

        try {
            $this->checkService->cancel(
                $stocktake,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stocktakes.show', $stocktake),
                route('stocktakes.show', $stocktake),
            );
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.show', $stocktake)
            ->with('success', "Đã hủy phiếu {$stocktake->code}.");
    }

    /**
     * Lọc dòng kiểm kê theo query: only_diff, assignee (none | id). Dùng cho show() và printSheet().
     */
    private function filterDetails(Request $request, InventoryCheck $inventoryCheck, bool $onlyDiff = false): \Illuminate\Support\Collection
    {
        $details = ($onlyDiff || $request->boolean('only_diff'))
            ? $this->checkService->getDiscrepancyDetails(
                $inventoryCheck,
                match ($inventoryCheck->check_type) {
                    InventoryCheckType::Quantity => 'quantity',
                    InventoryCheckType::Location => 'location',
                    default                      => 'all',
                }
            )
            : $inventoryCheck->details;

        $assignee = (string) $request->query('assignee', '');
        if ($assignee === 'none') {
            $details = $details->whereNull('assignment_id');
        } elseif (ctype_digit($assignee)) {
            $details = $details->where('assignment_id', (int) $assignee);
        }

        return $details->values();
    }

    /**
     * Dữ liệu dropdown dùng chung cho create()/edit().
     * Lấy qua Repository — không query DB trực tiếp trong Controller (Rule #1).
     */
    private function formData(): array
    {
        return [
            'warehouses' => $this->warehouseRepository->allActive(),
            'locations'  => $this->locationRepository->allInternalOrdered(),
        ];
    }
}
