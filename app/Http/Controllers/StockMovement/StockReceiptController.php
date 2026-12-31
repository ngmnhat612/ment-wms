<?php

namespace App\Http\Controllers\StockMovement;

use App\Enums\DocumentStatus;
use App\Exceptions\DocumentConflictException;
use App\Http\Controllers\Concerns\HandlesDocumentConflicts;
use App\Http\Controllers\Controller;
use App\Http\Requests\StockMovement\StockReceiptRequest;
use App\Models\StockMovement\StockReceipt;
use App\Repositories\Contracts\StockMovement\StockMovementFormDataRepositoryInterface;
use App\Repositories\Contracts\StockMovement\StockReceiptRepositoryInterface;
use App\Repositories\Contracts\StockRequest\StockInRequestRepositoryInterface;
use App\Services\StockMovement\StockReceiptService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StockReceiptController extends Controller
{
    use HandlesDocumentConflicts;

    public function __construct(
        private StockReceiptService $receiptService,
        private StockReceiptRepositoryInterface $receiptRepository,
        private StockMovementFormDataRepositoryInterface $formDataRepository,
        private StockInRequestRepositoryInterface $inRequestRepository,
    ) {}

    public function create(Request $request)
    {
        Gate::authorize('create', StockReceipt::class);

        $formData = $this->formData();

        $stockInRequestId = $request->query('stock_in_request_id');

        if ($stockInRequestId) {
            $stockInRequest = $this->inRequestRepository->findWithDetails((int) $stockInRequestId);

            if ($stockInRequest) {
                $formData['prefillLines'] = $this->buildPrefillLines($stockInRequest, $formData['products']);
                $formData['prefillStockInRequestId'] = $stockInRequest->id;
                $formData['prefillStockInRequestCode'] = $stockInRequest->code;
            }
        }

        return view('stock-movement.receipt.form', $formData);
    }

    public function store(StockReceiptRequest $request)
    {
        Gate::authorize('create', StockReceipt::class);

        if ($duplicate = $this->rejectDuplicateSubmission($request, route('stock-movements.index'))) {
            return $duplicate;
        }

        try {
            $receipt = $this->receiptService->create(
                $request->only(['warehouse_id', 'stock_in_request_id', 'code', 'note', 'receipt_date']),
                $request->input('lines', [])
            );
        } catch (\DomainException $e) {
            return redirect()->route('receipts.create')
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return $request->input('action') === 'save_and_new'
            ? redirect()->route('receipts.create')->with('success', 'Đã tạo phiếu nhập thành công.')
            : redirect()->route('receipts.show', $receipt)->with('success', 'Đã tạo phiếu nhập thành công.');
    }

    public function show(StockReceipt $receipt)
    {
        Gate::authorize('view', $receipt);

        return view('stock-movement.receipt.show', [
            'receipt' => $this->receiptRepository->findWithDetails($receipt->id),
        ]);
    }

    public function print(StockReceipt $receipt)
    {
        Gate::authorize('print', $receipt);
        abort_if($receipt->status === DocumentStatus::Cancelled, 403, 'Không thể in phiếu đã hủy.');

        return view('stock-movement.receipt.print', [
            'receipt' => $this->receiptRepository->findWithDetails($receipt->id)
                ->load('warehouse', 'createdBy.employee', 'approvedBy.employee'),
        ]);
    }

    public function edit(Request $request, StockReceipt $receipt)
    {
        if ($request->session()->pull('conflict_reload_url') !== null
            && $request->user()->can('receipt.edit')
            && $receipt->status !== DocumentStatus::Draft) {
            return redirect()->route('receipts.show', $receipt)
                ->with('error', $request->session()->get('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.'));
        }

        Gate::authorize('update', $receipt);

        if ($receipt->status !== DocumentStatus::Draft) {
            return redirect()->route('receipts.show', $receipt)
                ->with('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');
        }

        return view('stock-movement.receipt.form', array_merge(
            $this->formData(),
            ['receipt' => $this->receiptRepository->findWithDetails($receipt->id)]
        ));
    }

    public function update(StockReceiptRequest $request, StockReceipt $receipt)
    {
        abort_unless($request->user()->can('receipt.edit'), 403);

        try {
            $this->receiptService->update(
                $receipt,
                $request->only(['stock_in_request_id', 'note', 'receipt_date']),
                $request->input('lines', []),
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('receipts.edit', $receipt),
                route('receipts.show', $receipt),
                withInput: true
            );
        } catch (\DomainException $e) {
            return redirect()->route('receipts.edit', $receipt)
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()->route('receipts.show', $receipt)
            ->with('success', "Đã cập nhật phiếu {$receipt->code} thành công.");
    }

    public function approve(Request $request, StockReceipt $receipt)
    {
        Gate::authorize('approve', $receipt);

        try {
            $this->receiptService->approve(
                $receipt,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('receipts.show', $receipt),
                route('receipts.show', $receipt),
            );
        } catch (\DomainException $e) {
            return redirect()->route('receipts.show', $receipt)->with('error', $e->getMessage());
        }

        return redirect()->route('receipts.show', $receipt)
            ->with('success', "Phiếu {$receipt->code} đã được duyệt. Tồn kho đã được cập nhật.");
    }

    public function cancel(Request $request, StockReceipt $receipt)
    {
        abort_unless($request->user()->can('receipt.cancel'), 403);

        try {
            $this->receiptService->cancel(
                $receipt,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('receipts.show', $receipt),
                route('receipts.show', $receipt),
            );
        } catch (\DomainException $e) {
            return redirect()->route('receipts.show', $receipt)->with('error', $e->getMessage());
        }

        return redirect()->route('receipts.show', $receipt)->with('success', "Đã hủy phiếu {$receipt->code}.");
    }

    private function buildPrefillLines($stockInRequest, $products): array
    {
        $lines = [];

        foreach ($stockInRequest->details as $detail) {
            $code = trim((string) ($detail->product_code ?: $detail->new_product_code));
            $product = $code !== ''
                ? $products->first(fn ($p) => strtoupper($p->code) === strtoupper($code))
                : null;

            if (! $product) {
                continue;
            }

            $lines[] = [
                'product_id' => $product->id,
                'uom_id' => $product->uom_id,
                'expected_qty' => (float) $detail->quantity,
                'lot_number' => $detail->lot_number,
            ];
        }

        return $lines;
    }

    private function formData(): array
    {
        $products = $this->formDataRepository->activeProducts();
        $locations = $this->formDataRepository->receivingLocations();
        $employees = $this->formDataRepository->activeEmployees();
        $sns = $this->formDataRepository->sns();
        $suggestions = $this->formDataRepository->putawaySuggestions();

        return [
            'products' => $products,
            'suppliers' => $this->formDataRepository->suppliers(),
            'brands' => $this->formDataRepository->brands(),
            'locations' => $locations,
            'uoms' => $this->formDataRepository->uoms(),
            'warehouses' => $this->formDataRepository->warehouses(),
            'employees' => $employees,
            'sns' => $sns,
            'stockInRequests' => $this->formDataRepository->stockInRequests(),

            'productsJson' => $products->map(fn ($p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'uom' => $p->uom?->name,
                'uom_id' => $p->uom_id,
                'specification' => $p->specification,
                'tracking' => $p->tracking_type?->value ?? 1,
                'suggested_location_id' => $suggestions['by_product'][$p->id]
                    ?? ($p->category_id ? ($suggestions['by_category'][$p->category_id] ?? null) : null),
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
