<?php

namespace App\Http\Controllers\StockRequest;

use App\Exceptions\DocumentConflictException;
use App\Http\Controllers\Concerns\HandlesDocumentConflicts;
use App\Http\Controllers\Controller;
use App\Http\Requests\StockRequest\StockInRequestRequest;
use App\Enums\DocumentStatus;
use App\Models\StockRequest\StockInRequest;
use App\Repositories\Contracts\StockRequest\StockInRequestRepositoryInterface;
use App\Repositories\Contracts\StockMovement\StockMovementFormDataRepositoryInterface;
use App\Services\StockRequest\StockInRequestService;
use App\Services\StockRequest\StockRequestExcelReader;
use App\Exports\StockRequestTemplateExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StockInRequestController extends Controller
{
    use HandlesDocumentConflicts;
    public function __construct(
        private StockInRequestService $inRequestService,
        private StockInRequestRepositoryInterface $inRequestRepository,
        private StockMovementFormDataRepositoryInterface $formDataRepository,
    ) {}

    public function create()
    {
        Gate::authorize('create', StockInRequest::class);

        return view('stock-request.in.form', $this->formData());
    }

    public function template()
    {
        Gate::authorize('create', StockInRequest::class);

        return Excel::download(new StockRequestTemplateExport(StockRequestExcelReader::IN_COLUMNS), 'mau-yeu-cau-nhap.xlsx');
    }

    /** Đọc file Excel, trả dòng chi tiết để đổ vào form. Không ghi database. */
    public function import(Request $request, StockRequestExcelReader $reader)
    {
        Gate::authorize('create', StockInRequest::class);

        $request->validate(
            ['file' => 'required|file|mimes:xlsx,xls|max:2048'],
            ['file.*' => 'Chọn file Excel (.xlsx, .xls) không quá 2 MB.']
        );

        try {
            return response()->json(['rows' => $reader->read($request->file('file'), StockRequestExcelReader::IN_COLUMNS)]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function store(StockInRequestRequest $request)
    {
        Gate::authorize('create', StockInRequest::class);

        if ($duplicate = $this->rejectDuplicateSubmission($request, route('stock-requests.index'))) {
            return $duplicate;
        }

        try {
            $stockInRequest = $this->inRequestService->create(
                $request->only(['warehouse_id', 'code', 'note']),
                $request->input('details', [])
            );
        } catch (\DomainException $e) {
            return redirect()->route('stock-in-requests.create')
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return $request->input('action') === 'save_and_new'
            ? redirect()->route('stock-in-requests.create')->with('success', 'Đã tạo yêu cầu nhập kho thành công.')
            : redirect()->route('stock-in-requests.show', $stockInRequest)->with('success', 'Đã tạo yêu cầu nhập kho thành công.');
    }

    public function show(StockInRequest $stockInRequest)
    {
        Gate::authorize('view', $stockInRequest);

        return view('stock-request.in.show', [
            'stockInRequest' => $this->inRequestRepository->findWithDetails($stockInRequest->id),
        ]);
    }

    public function edit(StockInRequest $stockInRequest)
    {
        Gate::authorize('update', $stockInRequest);

        if ($stockInRequest->status !== DocumentStatus::Draft) {
            return redirect()->route('stock-in-requests.show', $stockInRequest)
                ->with('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');
        }

        return view('stock-request.in.form', array_merge(
            $this->formData(),
            ['stockInRequest' => $this->inRequestRepository->findWithDetails($stockInRequest->id)]
        ));
    }

    public function update(StockInRequestRequest $request, StockInRequest $stockInRequest)
    {
        Gate::authorize('update', $stockInRequest);

        try {
            $this->inRequestService->update(
                $stockInRequest,
                $request->only(['warehouse_id', 'note']),
                $request->input('details', []),
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stock-in-requests.edit', $stockInRequest),
                route('stock-in-requests.show', $stockInRequest),
                withInput: true
            );
        } catch (\DomainException $e) {
            return redirect()->route('stock-in-requests.edit', $stockInRequest)
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()->route('stock-in-requests.show', $stockInRequest)
            ->with('success', "Đã cập nhật phiếu {$stockInRequest->code} thành công.");
    }

    public function complete(Request $request, StockInRequest $stockInRequest)
    {
        Gate::authorize('complete', $stockInRequest);

        try {
            $this->inRequestService->complete(
                $stockInRequest,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stock-in-requests.show', $stockInRequest),
                route('stock-in-requests.show', $stockInRequest),
            );
        } catch (\DomainException $e) {
            return redirect()->route('stock-in-requests.show', $stockInRequest)->with('error', $e->getMessage());
        }

        return redirect()->route('stock-in-requests.show', $stockInRequest)
            ->with('success', "Yêu cầu {$stockInRequest->code} đã hoàn tất.");
    }

    public function cancel(Request $request, StockInRequest $stockInRequest)
    {
        Gate::authorize('cancel', $stockInRequest);

        try {
            $this->inRequestService->cancel(
                $stockInRequest,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stock-in-requests.show', $stockInRequest),
                route('stock-in-requests.show', $stockInRequest),
            );
        } catch (\DomainException $e) {
            return redirect()->route('stock-in-requests.show', $stockInRequest)->with('error', $e->getMessage());
        }

        return redirect()->route('stock-in-requests.show', $stockInRequest)
            ->with('success', "Đã hủy yêu cầu {$stockInRequest->code}.");
    }

    /**
     * Dữ liệu dropdown dùng chung cho create()/edit().
     * Lấy qua Repository — không query DB trực tiếp trong Controller (Rule #1).
     */
    private function formData(): array
    {
        $employees = $this->formDataRepository->activeEmployees();
        $products  = $this->formDataRepository->activeProducts();

        return [
            'warehouses' => $this->formDataRepository->warehouses(),
            'employees'  => $employees,
            'products'   => $products,

            'employeesJson' => $employees->map(fn ($e) => [
                'id'   => $e->id,
                'code' => $e->code,
                'name' => $e->name,
            ])->values(),

            'productsJson' => $products->map(fn ($p) => [
                'code'          => $p->code,
                'name'          => $p->name,
                'specification' => $p->specification,
                'uom_name'      => $p->uom->name ?? '',
            ])->values(),
        ];
    }
}