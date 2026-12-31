<?php

namespace App\Http\Controllers\StockMovement;

use App\Enums\DocumentStatus;
use App\Exceptions\DocumentConflictException;
use App\Http\Controllers\Concerns\HandlesDocumentConflicts;
use App\Http\Controllers\Controller;
use App\Http\Requests\StockMovement\StockIssueRequest;
use App\Models\StockMovement\StockIssue;
use App\Repositories\Contracts\StockMovement\StockIssueRepositoryInterface;
use App\Repositories\Contracts\StockMovement\StockMovementFormDataRepositoryInterface;
use App\Repositories\Contracts\StockRequest\StockOutRequestRepositoryInterface;
use App\Repositories\Contracts\Stocktake\InventoryCheckRepositoryInterface;
use App\Services\StockMovement\StockIssueService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StockIssueController extends Controller
{
    use HandlesDocumentConflicts;

    public function __construct(
        private StockIssueService $issueService,
        private StockIssueRepositoryInterface $issueRepository,
        private StockMovementFormDataRepositoryInterface $formDataRepository,
        private InventoryCheckRepositoryInterface $checkRepository,
        private StockOutRequestRepositoryInterface $outRequestRepository,
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', StockIssue::class);

        $filters = $request->only(['search', 'status', 'date_from', 'date_to']);
        $issues = $this->issueRepository->paginate($filters);

        return view('stock-movement.issue.index', [
            'issues' => $issues,
            'totalCount' => $this->issueRepository->totalCount(),
            'draftCount' => $this->issueRepository->countByStatus(DocumentStatus::Draft->value),
            'completedCount' => $this->issueRepository->countByStatus(DocumentStatus::Completed->value),
            'cancelledCount' => $this->issueRepository->countByStatus(DocumentStatus::Cancelled->value),
        ]);
    }

    public function create(Request $request)
    {
        Gate::authorize('create', StockIssue::class);

        $formData = $this->formData();

        $requestId = (int) $request->query('stock_out_request_id');
        $outRequest = $requestId ? $this->outRequestRepository->findWithDetails($requestId) : null;

        if ($outRequest) {
            $formData['prefillLines'] = $this->buildPrefillLines($outRequest, $formData['products'], $formData['sns']);
            $formData['prefillRequest'] = $outRequest;
        }

        return view('stock-movement.issue.form', $formData);
    }

    private function buildPrefillLines($outRequest, $products, $sns = null): array
    {
        $lines = [];
        $stockCache = [];

        foreach ($outRequest->details as $detail) {
            $product = $detail->product_code
                ? $products->firstWhere('code', $detail->product_code)
                : null;

            if (! $product) {
                continue;
            }

            $sn = ($detail->sn_code && $sns)
                ? $sns->firstWhere('code', $detail->sn_code)
                : null;

            $lotId = null;
            $locationId = null;
            $lotNumber = $detail->lot_number !== null && $detail->lot_number !== ''
                ? (string) $detail->lot_number
                : '';
            $serialNumbers = trim((string) ($detail->serial_number ?? ''));

            if ($lotNumber !== '') {
                $availableStocks = $stockCache[$product->id]
                    ??= $this->issueService->getAvailableStockForIssue($product->id);

                $lotStocks = $availableStocks->filter(
                    fn ($s) => (string) ($s['lot_number'] ?? '') === $lotNumber
                );

                $matchedStock = null;
                if ($serialNumbers !== '') {
                    $requestedSerials = array_values(array_filter(preg_split('/\s+/', $serialNumbers)));
                    $matchedStock = $lotStocks->first(
                        fn ($s) => ! empty($s['serial_number']) && in_array($s['serial_number'], $requestedSerials, true)
                    );
                }
                $matchedStock ??= $lotStocks->first();

                if ($matchedStock) {
                    $lotId = $matchedStock['lot_id'] ?? null;
                    $locationId = $matchedStock['location_id'] ?? null;
                }
            }

            $lines[] = [
                'product_id' => $product->id,
                'uom_id' => $product->uom_id,
                'expected_qty' => (float) $detail->quantity,
                'actual_qty' => $detail->actual_qty !== null ? (float) $detail->actual_qty : '',
                'location_id' => $locationId,
                'receiver_id' => $detail->receiver_id,
                'sn_id' => $sn?->id,
                'lot_id' => $lotId,
                'lot_number' => $lotNumber,
                'serial_numbers' => $serialNumbers,
                'note' => $detail->note,
            ];
        }

        return $lines;
    }

    public function store(StockIssueRequest $request)
    {
        Gate::authorize('create', StockIssue::class);

        if ($duplicate = $this->rejectDuplicateSubmission($request, route('stock-movements.index'))) {
            return $duplicate;
        }

        try {
            $issue = $this->issueService->create(
                $request->only(['warehouse_id', 'stock_out_request_id', 'code', 'note', 'issue_date']),
                $request->input('lines', [])
            );
        } catch (\DomainException $e) {
            return redirect()->route('issues.create')
                ->withInput()
                ->with('error', $e->getMessage());
        }

        $warning = $this->shortageWarning($request->input('lines', []));

        return $request->input('action') === 'save_and_new'
            ? redirect()->route('issues.create')->with('success', 'Đã tạo phiếu xuất thành công.')->with('warning', $warning)
            : redirect()->route('issues.show', $issue)->with('success', 'Đã tạo phiếu xuất thành công.')->with('warning', $warning);
    }

    public function show(StockIssue $issue)
    {
        Gate::authorize('view', $issue);

        return view('stock-movement.issue.show', [
            'issue' => $this->issueRepository->findWithDetails($issue->id),
        ]);
    }

    public function print(StockIssue $issue)
    {
        Gate::authorize('print', $issue);
        abort_if($issue->status === DocumentStatus::Cancelled, 403, 'Không thể in phiếu đã hủy.');

        return view('stock-movement.issue.print', [
            'issue' => $this->issueRepository->findWithDetails($issue->id)
                ->load('warehouse', 'createdBy.employee', 'approvedBy.employee'),
        ]);
    }

    public function edit(Request $request, StockIssue $issue)
    {
        if ($request->session()->pull('conflict_reload_url') !== null
            && $request->user()->can('issue.edit')
            && $issue->status !== DocumentStatus::Draft) {
            return redirect()->route('issues.show', $issue)
                ->with('error', $request->session()->get('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.'));
        }

        Gate::authorize('update', $issue);

        if ($issue->status !== DocumentStatus::Draft) {
            return redirect()->route('issues.show', $issue)
                ->with('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');
        }

        return view('stock-movement.issue.form', array_merge(
            $this->formData(),
            ['issue' => $this->issueRepository->findWithDetails($issue->id)]
        ));
    }

    public function update(StockIssueRequest $request, StockIssue $issue)
    {
        abort_unless($request->user()->can('issue.edit'), 403);

        try {
            $this->issueService->update(
                $issue,
                $request->only(['stock_out_request_id', 'note', 'issue_date']),
                $request->input('lines', []),
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('issues.edit', $issue),
                route('issues.show', $issue),
                withInput: true
            );
        } catch (\DomainException $e) {
            return redirect()->route('issues.edit', $issue)
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()->route('issues.show', $issue)
            ->with('success', "Đã cập nhật phiếu {$issue->code} thành công.")
            ->with('warning', $this->shortageWarning($request->input('lines', [])));
    }

    public function complete(Request $request, StockIssue $issue)
    {
        Gate::authorize('complete', $issue);

        try {
            $this->issueService->complete(
                $issue,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('issues.show', $issue),
                route('issues.show', $issue),
            );
        } catch (\DomainException $e) {
            return redirect()->route('issues.show', $issue)->with('error', $e->getMessage());
        }

        return redirect()->route('issues.show', $issue)
            ->with('success', "Phiếu {$issue->code} đã được duyệt. Tồn kho đã được trừ.");
    }

    public function cancel(Request $request, StockIssue $issue)
    {
        abort_unless($request->user()->can('issue.cancel'), 403);

        try {
            $this->issueService->cancel(
                $issue,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('issues.show', $issue),
                route('issues.show', $issue),
            );
        } catch (\DomainException $e) {
            return redirect()->route('issues.show', $issue)->with('error', $e->getMessage());
        }

        return redirect()->route('issues.show', $issue)
            ->with('success', "Đã hủy phiếu {$issue->code}. Hàng đã được trả về trạng thái sẵn sàng.");
    }

    public function stockLocations(Request $request, int $productId)
    {
        Gate::authorize('create', StockIssue::class);

        $issueId = $request->integer('issue_id') ?: null;

        return response()->json($this->issueService->getAvailableStockForIssue($productId, $issueId));
    }

    private function shortageWarning(array $lines): ?string
    {
        $shortages = $this->checkRepository->unresolvedShortages($lines);

        if ($shortages->isEmpty()) {
            return null;
        }

        $codes = $shortages->pluck('check_code')->unique()->implode(', ');

        return 'Lưu ý: một số dòng vừa xuất nằm ở vị trí/lô có chênh lệch âm (đếm thực tế ít hơn sổ sách) '
            ."từ phiếu kiểm kê {$codes} nhưng CHƯA được điều chỉnh. Tồn kho hệ thống hiện có thể chưa "
            .'phản ánh đúng thực tế - vui lòng tạo phiếu điều chỉnh sớm.';
    }

    private function formData(): array
    {
        $products = $this->formDataRepository->activeProducts();
        $locations = $this->formDataRepository->issuingLocations();
        $employees = $this->formDataRepository->activeEmployees();
        $sns = $this->formDataRepository->sns();

        return [
            'products' => $products,
            'locations' => $locations,
            'employees' => $employees,
            'sns' => $sns,
            'warehouses' => $this->formDataRepository->warehouses(),
            'lots' => $this->formDataRepository->lotsInStockGroupedByProduct(),
            'stockOutRequests' => $this->formDataRepository->stockOutRequests(),

            'productsJson' => $products->map(fn ($p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'uom' => $p->uom?->name,
                'uom_id' => $p->uom_id,
                'specification' => $p->specification,
                'stock' => 0,
                'tracking_type' => $p->tracking_type?->value ?? 1,
            ])->values(),

            'locationsJson' => $locations->map(fn ($l) => [
                'id' => $l->id,
                'code' => $l->code,
                'name' => $l->name,
            ])->values(),

            'employeesJson' => $employees->map(fn ($e) => [
                'id' => $e->id,
                'code' => $e->code,
                'name' => $e->name,
            ])->values(),

            'snsJson' => $sns->map(fn ($s) => [
                'id' => $s->id,
                'code' => $s->code,
                'name' => $s->name,
            ])->values(),
        ];
    }
}
