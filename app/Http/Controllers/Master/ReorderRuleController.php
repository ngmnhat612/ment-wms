<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\ReorderRule\StoreReorderRuleRequest;
use App\Http\Requests\Master\ReorderRule\UpdateReorderRuleRequest;
use App\Models\Master\ReorderRule;
use App\Services\Master\ReorderRuleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReorderRuleController extends Controller
{
    public function __construct(
        private readonly ReorderRuleService $reorderRuleService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', ReorderRule::class);

        $filters = $request->only(['search', 'status', 'sort', 'dir']);

        foreach (['search'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = mb_substr($filters[$key], 0, 200);
            }
        }

        $rules = $this->reorderRuleService->search($filters);
        $totalCount = $this->reorderRuleService->totalCount();
        $activeCount = $this->reorderRuleService->activeCount();

        $products = $this->reorderRuleService->activeProducts();
        $employees = $this->reorderRuleService->activeNonAdminEmployees();

        $allProducts = $this->reorderRuleService->allProducts();
        $allEmployees = $this->reorderRuleService->allNonAdminEmployees();

        $defaultWarehouse = $this->reorderRuleService->defaultWarehouse();

        return view('master.reorder-rule.index', compact(
            'rules', 'totalCount', 'activeCount',
            'products', 'employees', 'allProducts', 'allEmployees', 'defaultWarehouse'
        ));
    }

    public function store(StoreReorderRuleRequest $request): RedirectResponse
    {
        Gate::authorize('create', ReorderRule::class);

        try {
            $this->reorderRuleService->create($request->validated());
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.reorder-rule.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.reorder-rule.index')
            ->with('success', 'Đã thêm quy tắc thành công.');
    }

    public function update(UpdateReorderRuleRequest $request, ReorderRule $reorder_rule): RedirectResponse
    {
        Gate::authorize('update', $reorder_rule);

        try {
            $expectedVersion = $request->filled('lock_version') ? $request->integer('lock_version') : null;
            $this->reorderRuleService->update($reorder_rule, $request->validated(), $expectedVersion);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.reorder-rule.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.reorder-rule.index')
            ->with('success', 'Đã cập nhật quy tắc thành công.');
    }

    public function destroy(ReorderRule $reorder_rule): RedirectResponse
    {
        Gate::authorize('delete', $reorder_rule);

        try {
            $this->reorderRuleService->delete($reorder_rule);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.reorder-rule.index')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.reorder-rule.index')
            ->with('success', 'Đã xóa quy tắc thành công.');
    }
}
