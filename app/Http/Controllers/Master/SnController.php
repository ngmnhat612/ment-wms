<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\Sn\StoreSnRequest;
use App\Http\Requests\Master\Sn\UpdateSnRequest;
use App\Models\Master\Sn;
use App\Services\Master\SnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SnController extends Controller
{
    public function __construct(
        private readonly SnService $snService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Sn::class);

        $filters = $request->only(['search', 'status', 'sort', 'dir']);

        foreach (['search'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = mb_substr($filters[$key], 0, 200);
            }
        }

        $sns = $this->snService->search($filters);

        return view('master.sn.index', compact('sns'));
    }

    public function show(Request $request, Sn $sn): View
    {
        Gate::authorize('view', $sn);

        $validated = $request->validate([
            'direction' => 'nullable|in:in,out',
            'search' => 'nullable|string|max:200',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'sort' => 'nullable|string|max:50',
            'dir' => 'nullable|in:asc,desc',
        ]);

        $filters = array_filter($validated, fn ($v) => $v !== null && $v !== '');

        $ledgers = $this->snService->getLedgerForSn($sn->id, $filters);

        return view('master.sn.show', [
            'sn' => $sn,
            'ledgers' => $ledgers,
            'direction' => $filters['direction'] ?? '',
            'search' => $filters['search'] ?? '',
            'dateFrom' => $filters['date_from'] ?? '',
            'dateTo' => $filters['date_to'] ?? '',
        ]);
    }

    public function serials(Request $request, Sn $sn): JsonResponse
    {
        Gate::authorize('view', $sn);

        $validated = $request->validate([
            'direction' => 'required|in:in,out',
            'line_id' => 'required|integer|min:1',
        ]);

        return response()->json(
            $this->snService->getLineSerials(
                $sn->id,
                $validated['direction'],
                (int) $validated['line_id'],
            )
        );
    }

    public function store(StoreSnRequest $request): RedirectResponse
    {
        Gate::authorize('create', Sn::class);

        try {
            $this->snService->create($request->validated());
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.sn.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.sn.index')
            ->with('success', "Đã thêm dự án \"{$request->name}\" thành công.");
    }

    public function update(UpdateSnRequest $request, Sn $sn): RedirectResponse
    {
        Gate::authorize('update', $sn);

        try {
            $expectedVersion = $request->filled('lock_version') ? $request->integer('lock_version') : null;
            $this->snService->update($sn, $request->validated(), $expectedVersion);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.sn.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.sn.index')
            ->with('success', "Đã cập nhật dự án \"{$sn->name}\" thành công.");
    }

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

    public function checkCode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Sn::class);

        $request->validate([
            'code' => 'required|string|max:20',
            'exclude_id' => 'nullable|integer',
        ]);

        $exists = $this->snService->codeExists(
            $request->string('code')->toString(),
            $request->integer('exclude_id') ?: null
        );

        return response()->json(['exists' => $exists]);
    }
}
