<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\LotSerialStatus;
use App\Http\Controllers\Controller;
use App\Models\Inventory\Stock;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
    ) {}

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Stock::class);

        $filters = $request->only([
            'show_virtual', 'show_zero', 'search',
            'category_id', 'product_id', 'location_id', 'status',
            'sort', 'dir',
        ]);

        $data = $this->inventoryService->getStockList($filters);
        $options = $this->inventoryService->getFilterOptions();

        return view('inventory.index', array_merge($data, $options));
    }

    public function lotSerials(Request $request)
    {
        Gate::authorize('viewAny', Stock::class);

        $request->validate([
            'product_id' => 'required|integer',
            'location_id' => 'required|integer',
            'lot_id' => 'nullable|integer',
        ]);

        $serials = $this->inventoryService->getLotSerials(
            $request->integer('product_id'),
            $request->integer('location_id'),
            $request->filled('lot_id') ? $request->integer('lot_id') : null,
        );

        return response()->json([
            'serials' => $serials->map(function ($s) {
                $statusEnum = $s->status instanceof LotSerialStatus
                    ? $s->status
                    : LotSerialStatus::tryFrom((int) $s->status);

                return [
                    'serial_number' => $s->serial_number,
                    'status_label' => $statusEnum?->label() ?? '?',
                    'status_badge' => $statusEnum?->badgeClass() ?? 'badge bg-secondary-subtle',
                    'quantity' => (float) $s->quantity,
                ];
            }),
        ]);
    }

    public function updateLocation(Request $request)
    {
        Gate::authorize('update', Stock::class);

        $data = $request->validate([
            'product_id' => 'required|integer',
            'lot_id' => 'required|integer',
            'from_location_id' => 'required|integer',
            'to_location_id' => 'required|integer|different:from_location_id',
        ]);

        $this->inventoryService->updateLocation($data);

        return redirect()
            ->route('inventory.index', $request->query())
            ->with('success', 'Đã cập nhật vị trí kho.');
    }
}
