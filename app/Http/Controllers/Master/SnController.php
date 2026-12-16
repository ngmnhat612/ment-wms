<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\Sn\StoreSnRequest;
use App\Http\Requests\Master\Sn\UpdateSnRequest;
use App\Models\Master\Sn;
use App\Services\Master\SnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SnController extends Controller
{
    public function __construct(
        private readonly SnService $snService,
    ) {}

    // ===== INDEX =====

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Sn::class);

        $filters = $request->only(['search', 'status', 'sort', 'dir']);

        $sns = $this->snService->search($filters);

        return view('master.sn.index', compact('sns'));
    }

    // ===== SHOW =====

    /**
     * Chi tiết Dự án — danh sách Vật tư đã Nhập/Xuất cho dự án này
     * (gộp từ phiếu Nhập kho + phiếu Xuất kho đã Hoàn thành).
     */
    public function show(Request $request, Sn $sn): View
    {
        Gate::authorize('view', $sn);

        $filters = $request->only(['direction', 'search', 'date_from', 'date_to']);

        $ledgers = $this->snService->getLedgerForSn($sn->id, $filters);

        return view('master.sn.show', [
            'sn'        => $sn,
            'ledgers'   => $ledgers,
            'direction' => $filters['direction'] ?? '',
            'search'    => $filters['search'] ?? '',
            'dateFrom'  => $filters['date_from'] ?? '',
            'dateTo'    => $filters['date_to'] ?? '',
        ]);
    }

    // ===== STORE =====

    public function store(StoreSnRequest $request): RedirectResponse
    {
        Gate::authorize('create', Sn::class);

        try {
            $this->snService->create($request->validated());
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.sn.index')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.sn.index')
            ->with('success', "Đã thêm dự án \"{$request->name}\" thành công.");
    }

    // ===== UPDATE =====

    public function update(UpdateSnRequest $request, Sn $sn): RedirectResponse
    {
        Gate::authorize('update', $sn);

        try {
            $this->snService->update($sn, $request->validated());
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.sn.index')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.sn.index')
            ->with('success', "Đã cập nhật dự án \"{$sn->name}\" thành công.");
    }

    // ===== DESTROY =====

    public function destroy(Sn $sn): RedirectResponse
    {
        Gate::authorize('delete', $sn);

        $name = $sn->name;

        try {
            $this->snService->delete($sn);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.sn.index')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.sn.index')
            ->with('success', "Đã xóa dự án \"{$name}\" thành công.");
    }
}