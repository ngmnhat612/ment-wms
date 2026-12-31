<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\PutawayRule\StorePutawayRuleRequest;
use App\Http\Requests\Master\PutawayRule\UpdatePutawayRuleRequest;
use App\Models\Master\PutawayRule;
use App\Services\Master\PutawayRuleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PutawayRuleController extends Controller
{
    public function __construct(
        private readonly PutawayRuleService $putawayRuleService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', PutawayRule::class);

        $filters = $request->only(['search', 'apply_on', 'status', 'sort', 'dir']);

        foreach (['search'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = mb_substr($filters[$key], 0, 200);
            }
        }

        $rules = $this->putawayRuleService->search($filters);
        $totalCount = $this->putawayRuleService->totalCount();
        $activeCount = $this->putawayRuleService->activeCount();

        $products = $this->putawayRuleService->activeProducts();
        $categories = $this->putawayRuleService->activeCategories();
        $locations = $this->putawayRuleService->activeInternalLocations();

        $allProducts = $this->putawayRuleService->allProducts();
        $allCategories = $this->putawayRuleService->allCategories();
        $allLocations = $this->putawayRuleService->allInternalLocations();

        $defaultWarehouse = $this->putawayRuleService->defaultWarehouse();

        return view('master.putaway-rule.index', compact(
            'rules', 'totalCount', 'activeCount',
            'products', 'categories', 'locations',
            'allProducts', 'allCategories', 'allLocations',
            'defaultWarehouse'
        ));
    }

    public function store(StorePutawayRuleRequest $request): RedirectResponse
    {
        Gate::authorize('create', PutawayRule::class);

        try {
            $this->putawayRuleService->create($request->validated());
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.putaway-rule.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.putaway-rule.index')
            ->with('success', 'Đã thêm quy tắc thành công.');
    }

    public function update(UpdatePutawayRuleRequest $request, PutawayRule $putaway_rule): RedirectResponse
    {
        Gate::authorize('update', $putaway_rule);

        try {
            $expectedVersion = $request->filled('lock_version') ? $request->integer('lock_version') : null;
            $this->putawayRuleService->update($putaway_rule, $request->validated(), $expectedVersion);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.putaway-rule.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.putaway-rule.index')
            ->with('success', 'Đã cập nhật quy tắc thành công.');
    }

    public function destroy(PutawayRule $putaway_rule): RedirectResponse
    {
        Gate::authorize('delete', $putaway_rule);

        try {
            $this->putawayRuleService->delete($putaway_rule);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.putaway-rule.index')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.putaway-rule.index')
            ->with('success', 'Đã xóa quy tắc thành công.');
    }
}
