<?php

namespace App\Http\Controllers\Stocktake;

use App\Enums\InventoryCheckScope;
use App\Http\Controllers\Controller;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryFreeze;
use App\Services\Stocktake\InventoryFreezeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class InventoryFreezeController extends Controller
{
    public function __construct(
        private InventoryFreezeService $freezeService,
    ) {}

    public function store(Request $request, InventoryCheck $stocktake)
    {
        Gate::authorize('manage', $stocktake);

        $request->validate([
            'freeze_scope' => ['required', 'integer', Rule::enum(InventoryCheckScope::class)],
        ]);

        try {
            $this->freezeService->freeze($stocktake, (int) $request->input('freeze_scope'));
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.show', $stocktake)
            ->with('success', 'Đã đóng băng kho để kiểm kê.');
    }

    public function unfreeze(InventoryCheck $stocktake, InventoryFreeze $freeze)
    {
        Gate::authorize('manage', $freeze);

        try {
            $this->freezeService->unfreeze($freeze);
        } catch (\DomainException $e) {
            return redirect()->route('stocktakes.show', $stocktake)->with('error', $e->getMessage());
        }

        return redirect()->route('stocktakes.show', $stocktake)
            ->with('success', 'Đã mở đóng băng kho.');
    }
}
