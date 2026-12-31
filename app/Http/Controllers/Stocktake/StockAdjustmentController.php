<?php

namespace App\Http\Controllers\Stocktake;

use App\Enums\DocumentStatus;
use App\Enums\TrackingType;
use App\Exceptions\DocumentConflictException;
use App\Http\Controllers\Concerns\HandlesDocumentConflicts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stocktake\StockAdjustmentRequest;
use App\Models\Inventory\Serial;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\StockAdjustment;
use App\Repositories\Contracts\Master\LocationRepositoryInterface;
use App\Repositories\Contracts\Stocktake\StockAdjustmentRepositoryInterface;
use App\Services\Stocktake\StockAdjustmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StockAdjustmentController extends Controller
{
    use HandlesDocumentConflicts;

    public function __construct(
        private StockAdjustmentService $adjustmentService,
        private StockAdjustmentRepositoryInterface $adjustmentRepository,
        private LocationRepositoryInterface $locationRepository,
    ) {}

    public function create(InventoryCheck $stocktake): View|RedirectResponse
    {
        Gate::authorize('create', StockAdjustment::class);

        $inventoryCheck = $stocktake->load(
            'details.product',
            'details.uom',
            'details.lot',
            'details.systemLocation',
            'details.actualLocation',
            'details.lockedByAdjustment'
        );

        $unlockedDetails = $inventoryCheck->details->filter(fn ($d) => $d->locked_by_adjustment_id === null);

        $hasQtyDiff = $unlockedDetails->contains(fn ($d) => (float) $d->diff_qty !== 0.0);

        $hasLocationDiff = $unlockedDetails->contains(fn ($d) => $d->actual_location_id !== null
            && $d->system_location_id !== null
            && (int) $d->actual_location_id !== (int) $d->system_location_id);

        if (! $hasQtyDiff && ! $hasLocationDiff) {
            return redirect()->route('stocktakes.show', $stocktake)
                ->with('error', 'Không còn dòng chênh lệch nào để tạo phiếu điều chỉnh mới (đã được điều chỉnh ở phiếu khác, hoặc không có chênh lệch).');
        }

        return view('stocktake.adjustment.form', [
            'inventoryCheck' => $inventoryCheck,
            'availableSerials' => $this->availableSerialsByLot($inventoryCheck),
            'locations' => $this->locationRepository->allInternalOrdered(),
        ]);
    }

    public function store(StockAdjustmentRequest $request, InventoryCheck $stocktake)
    {
        Gate::authorize('create', StockAdjustment::class);

        if ($duplicate = $this->rejectDuplicateSubmission($request, route('stocktakes.show', $stocktake))) {
            return $duplicate;
        }

        try {
            $adjustment = $this->adjustmentService->create(
                $stocktake,
                $request->only(['adjustment_date', 'note']),
                $request->input('detail_ids', []),
                $request->input('existing_serial_ids', []),
                $request->input('new_serial_numbers', []),
                $request->input('actual_qty', []),
                $request->input('actual_location_id', [])
            );
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.adjustment.create', $stocktake)
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.adjustment.show', [$stocktake, $adjustment])
            ->with('success', 'Đã tạo phiếu điều chỉnh thành công.');
    }

    public function show(InventoryCheck $stocktake, StockAdjustment $adjustment): View
    {
        Gate::authorize('view', $adjustment);

        return view('stocktake.adjustment.show', [
            'inventoryCheck' => $stocktake,
            'adjustment' => $this->adjustmentRepository->findWithDetails($adjustment->id),
        ]);
    }

    public function complete(Request $request, InventoryCheck $stocktake, StockAdjustment $adjustment)
    {
        Gate::authorize('complete', $adjustment);

        try {
            $this->adjustmentService->complete(
                $adjustment,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stocktakes.adjustment.show', [$stocktake, $adjustment]),
                route('stocktakes.adjustment.show', [$stocktake, $adjustment]),
            );
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.adjustment.show', [$stocktake, $adjustment])->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.adjustment.show', [$stocktake, $adjustment])
            ->with('success', "Phiếu {$adjustment->code} đã được xác nhận. Tồn kho đã được cập nhật.");
    }

    public function cancel(Request $request, InventoryCheck $stocktake, StockAdjustment $adjustment)
    {
        Gate::authorize('cancel', $adjustment);

        try {
            $this->adjustmentService->cancel(
                $adjustment,
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stocktakes.adjustment.show', [$stocktake, $adjustment]),
                route('stocktakes.adjustment.show', [$stocktake, $adjustment]),
            );
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.adjustment.show', [$stocktake, $adjustment])->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.adjustment.show', [$stocktake, $adjustment])
            ->with('success', "Đã hủy phiếu {$adjustment->code}.");
    }

    public function edit(Request $request, InventoryCheck $stocktake, StockAdjustment $adjustment): View|RedirectResponse
    {
        abort_unless($request->user()->can('adjustment.edit'), 403);

        if ($adjustment->status !== DocumentStatus::Draft) {
            return redirect()->route('stocktakes.adjustment.show', [$stocktake, $adjustment])
                ->with('error', 'Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');
        }

        $inventoryCheck = $stocktake->load(
            'details.product',
            'details.uom',
            'details.lot',
            'details.systemLocation',
            'details.actualLocation',
            'details.lockedByAdjustment'
        );

        return view('stocktake.adjustment.form', [
            'inventoryCheck' => $inventoryCheck,
            'adjustment' => $this->adjustmentRepository->findWithDetails($adjustment->id),
            'availableSerials' => $this->availableSerialsByLot($inventoryCheck),
            'locations' => $this->locationRepository->allInternalOrdered(),
        ]);
    }

    public function update(StockAdjustmentRequest $request, InventoryCheck $stocktake, StockAdjustment $adjustment)
    {
        abort_unless($request->user()->can('adjustment.edit'), 403);

        try {
            $this->adjustmentService->update(
                $adjustment,
                $request->only(['adjustment_date', 'note']),
                $request->input('detail_ids', []),
                $request->input('existing_serial_ids', []),
                $request->input('new_serial_numbers', []),
                $request->input('actual_qty', []),
                $request->input('actual_location_id', []),
                expectedVersion: $this->extractLockVersion($request),
                requireVersion: true,
                enforcePolicy: true,
            );
        } catch (DocumentConflictException $e) {
            return $this->conflictResponse(
                $request,
                $e,
                route('stocktakes.adjustment.edit', [$stocktake, $adjustment]),
                route('stocktakes.adjustment.show', [$stocktake, $adjustment]),
                withInput: true
            );
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.adjustment.edit', [$stocktake, $adjustment])
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.adjustment.show', [$stocktake, $adjustment])
            ->with('success', 'Đã cập nhật phiếu điều chỉnh thành công.');
    }

    private function availableSerialsByLot(InventoryCheck $inventoryCheck): array
    {
        $lotIds = $inventoryCheck->details
            ->filter(fn ($d) => $d->serial_id === null
                && $d->product?->tracking_type === TrackingType::LotAndSerial)
            ->pluck('lot_id')
            ->unique()
            ->filter()
            ->values();

        if ($lotIds->isEmpty()) {
            return [];
        }

        return Serial::query()
            ->whereIn('lot_id', $lotIds)
            ->inStock()
            ->orderBy('serial_number')
            ->get(['id', 'lot_id', 'serial_number'])
            ->groupBy('lot_id')
            ->map(fn ($serials) => $serials->map(fn ($s) => [
                'id' => $s->id,
                'serial_number' => $s->serial_number,
            ])->values()->all())
            ->all();
    }
}
