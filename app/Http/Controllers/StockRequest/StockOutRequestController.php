<?php

namespace App\Http\Controllers\StockRequest;

use App\Enums\DocumentStatus;
use App\Exceptions\DocumentConflictException;
use App\Exports\StockRequestTemplateExport;
use App\Http\Controllers\Concerns\HandlesDocumentConflicts;
use App\Http\Controllers\Controller;
use App\Http\Requests\StockRequest\StockOutRequestRequest;
use App\Models\StockRequest\StockOutRequest;
use App\Repositories\Contracts\StockMovement\StockMovementFormDataRepositoryInterface;
use App\Repositories\Contracts\StockRequest\StockOutRequestRepositoryInterface;
use App\Services\StockMovement\StockIssueService;
use App\Services\StockRequest\StockOutRequestService;
use App\Services\StockRequest\StockRequestExcelReader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;

class StockOutRequestController extends Controller
{
    use HandlesDocumentConflicts;

    public function __construct(
        private StockOutRequestService $outRequestService,
        private StockOutRequestRepositoryInterface $outRequestRepository,
        private StockMovementFormDataRepositoryInterface $formDataRepository,
        private StockIssueService $issueService,
    ) {}

    public function stockLots(int $productId)
    {
        Gate::authorize('viewAny', StockOutRequest::class);

        return response()->json($this->issueService->getAvailableStockForIssue($productId));
    }

    public function create()
    {
        Gate::authorize('create', StockOutRequest::class);

        return view('stock-request.out.form', $this->formData());
    }

    public function template()
    {
        Gate::authorize('create', StockOutRequest::class);

        return Excel::download(new StockRequestTemplateExport(StockRequestExcelReader::OUT_COLUMNS), 'mau-yeu-cau-xuat.xlsx');
    }

    public function import(Request $request, StockRequestExcelReader $reader)
    {
        Gate::authorize('create', StockOutRequest::class);

        $request->validate(
            ['file' => 'required|file|mimes:xlsx,xls|max:2048'],
            ['file.*' => 'Chọn file Excel (.xlsx, .xls) không quá 2 MB.']
        );

        try {
            return response()->json(['rows' => $reader->read($request->file('file'), StockRequestExcelReader::OUT_COLUMNS)]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function store(StockOutRequestRequest $request)
    {
        Gate::authorize('create', StockOutRequest::class);

        if ($duplicate = $this->rejectDuplicateSubmission($request, route('stock-requests.index'))) {
            return $duplicate;
        }

        try {
            $stockOutRequest = $this->outRequestService->create(
                $request->only(['warehouse_id', 'code', 'request_date', 'note']),
                $request->input('details', [])
            );
        } catch (\DomainException $e) {
            return redirect()->route('stock-out-requests.create')
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return $request->input('action') === 'save_and_new'
            ? redirect()->route('stock-out-requests.create')->with('success', 'Đã tạo yêu cầu xuất kho thành công.')
            : redirect()->route('stock-out-requests.show', $stockOutRequest)->with('success', 'Đã tạo yêu cầu xuất kho thành công.');
    }

    public function show(StockOutRequest $stockOutRequest)
    {
        Gate::authorize('view', $stockOutRequest);

        return view('stock-request.out.show', [
            'stockOutRequest' => $this->outRequestRepository->findWithDetails($stockOutRequest->id),
        ]);
    }

    public function edit(StockOutRequest $stockOutRequest)
    {
        Gate::authorize('update', $stockOutRequest);

        if ($stockOutRequest->status !== DocumentStatus::Draft) {
            return redirect()->route('stock-out-requests.show', $stockOutRequest)
                ->with('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');
        }

        return view('stock-request.out.form', array_merge(
            $this->formData(),
            ['stockOutRequest' => $this->outRequestRepository->findWithDetails($stockOutRequest->id)]
        ));
    }

    public function update(StockOutRequestRequest $request, StockOutRequest $stockOutRequest)
    {
        Gate::authorize('update', $stockOutRequest);

        try {
            $this->outRequestService->update(
                $stockOutRequest,
                $request->only(['warehouse_id', 'request_date', 'note']),
                $request->input('details', []),
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stock-out-requests.edit', $stockOutRequest),
                route('stock-out-requests.show', $stockOutRequest),
                withInput: true
            );
        } catch (\DomainException $e) {
            return redirect()->route('stock-out-requests.edit', $stockOutRequest)
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()->route('stock-out-requests.show', $stockOutRequest)
            ->with('success', "Đã cập nhật phiếu {$stockOutRequest->code} thành công.");
    }

    public function complete(Request $request, StockOutRequest $stockOutRequest)
    {
        Gate::authorize('complete', $stockOutRequest);

        try {
            $this->outRequestService->complete(
                $stockOutRequest,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stock-out-requests.show', $stockOutRequest),
                route('stock-out-requests.show', $stockOutRequest),
            );
        } catch (\DomainException $e) {
            return redirect()->route('stock-out-requests.show', $stockOutRequest)->with('error', $e->getMessage());
        }

        return redirect()->route('stock-out-requests.show', $stockOutRequest)
            ->with('success', "Yêu cầu {$stockOutRequest->code} đã hoàn tất.");
    }

    public function cancel(Request $request, StockOutRequest $stockOutRequest)
    {
        Gate::authorize('cancel', $stockOutRequest);

        try {
            $this->outRequestService->cancel(
                $stockOutRequest,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stock-out-requests.show', $stockOutRequest),
                route('stock-out-requests.show', $stockOutRequest),
            );
        } catch (\DomainException $e) {
            return redirect()->route('stock-out-requests.show', $stockOutRequest)->with('error', $e->getMessage());
        }

        return redirect()->route('stock-out-requests.show', $stockOutRequest)
            ->with('success', "Đã hủy yêu cầu {$stockOutRequest->code}.");
    }

    private function formData(): array
    {
        $employees = $this->formDataRepository->activeEmployees();
        $products = $this->formDataRepository->activeProducts();
        $sns = $this->formDataRepository->sns();

        return [
            'warehouses' => $this->formDataRepository->warehouses(),
            'employees' => $employees,
            'products' => $products,
            'sns' => $sns,

            'employeesJson' => $employees->map(fn ($e) => [
                'id' => $e->id,
                'code' => $e->code,
                'name' => $e->name,
            ])->values(),

            'productsJson' => $products->map(fn ($p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'specification' => $p->specification,
                'uom_name' => $p->uom->name ?? '',
                'tracking_type' => $p->tracking_type?->value ?? 1,
            ])->values(),
        ];
    }
}
