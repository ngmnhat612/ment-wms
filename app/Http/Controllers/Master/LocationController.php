<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\Location\StoreLocationRequest;
use App\Http\Requests\Master\Location\UpdateLocationRequest;
use App\Models\Master\Location;
use App\Services\Master\LocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class LocationController extends Controller
{
    public function __construct(
        private readonly LocationService $locationService,
    ) {}

    // ===== INDEX =====

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Location::class);

        $filters = $request->only(['search', 'status', 'sort', 'dir']);

        // Chặn input tìm kiếm quá dài (phòng trường hợp gọi trực tiếp qua URL,
        // bỏ qua giới hạn maxlength phía frontend)
        foreach (['search'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = mb_substr($filters[$key], 0, 200);
            }
        }

        $locations     = $this->locationService->search($filters);
        $totalCount    = $this->locationService->totalCount();
        $activeCount   = $this->locationService->activeCount();
        $internalCount = $this->locationService->internalCount();
        $treeRoots     = $this->locationService->getTreeRoots();
        $parentOptions = $this->locationService->getParentOptions();
        $defaultParentId = $parentOptions->first(fn ($p) => $p->isVirtual())?->id;
        $warehouses    = $this->locationService->getActiveWarehouses();

        return view('master.location.index', compact(
            'locations', 'totalCount', 'activeCount', 'internalCount',
            'parentOptions', 'treeRoots', 'warehouses', 'defaultParentId'
        ));
    }

    // ===== STORE =====

    public function store(StoreLocationRequest $request): RedirectResponse
    {
        Gate::authorize('create', Location::class);

        try {
            $this->locationService->create($request->validated());
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.location.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.location.index')
            ->with('success', "Đã thêm vị trí \"{$request->name}\" thành công.");
    }

    // ===== UPDATE =====

    public function update(UpdateLocationRequest $request, Location $location): RedirectResponse
    {
        Gate::authorize('update', $location);

        try {
            $this->locationService->update($location, $request->validated());
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.location.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.location.index')
            ->with('success', "Đã cập nhật vị trí \"{$location->name}\" thành công.");
    }

    // ===== DESTROY =====

    public function destroy(Location $location): RedirectResponse
    {
        Gate::authorize('delete', $location);

        $name = $location->name;

        try {
            $this->locationService->delete($location);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.location.index')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.location.index')
            ->with('success', "Đã xóa vị trí \"{$name}\" thành công.");
    }

    // ===== CHECK CODE (AJAX, dùng lúc blur ở form Thêm/Sửa) =====

    public function checkCode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Location::class);

        $request->validate([
            'code'       => 'required|string|max:20',
            'exclude_id' => 'nullable|integer',
        ]);

        $exists = $this->locationService->codeExists(
            $request->string('code')->toString(),
            $request->integer('exclude_id') ?: null
        );

        return response()->json(['exists' => $exists]);
    }
}
