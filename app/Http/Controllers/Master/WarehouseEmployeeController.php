<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\WarehouseEmployee\StoreWarehouseEmployeeRequest;
use App\Http\Requests\Master\WarehouseEmployee\UpdateWarehouseEmployeeRequest;
use App\Models\Master\WarehouseEmployee;
use App\Services\Master\WarehouseEmployeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class WarehouseEmployeeController extends Controller
{
    public function __construct(
        private readonly WarehouseEmployeeService $warehouseEmployeeService,
    ) {}

    public function store(StoreWarehouseEmployeeRequest $request): RedirectResponse
    {
        Gate::authorize('create', WarehouseEmployee::class);

        try {
            $this->warehouseEmployeeService->assign($request->validated());
        } catch (\RuntimeException $e) {
            return redirect()->route('master.warehouse.index')
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()->route('master.warehouse.index')
            ->with('success', 'Đã gán nhân viên vào kho thành công.');
    }

    public function update(UpdateWarehouseEmployeeRequest $request, WarehouseEmployee $warehouse_employee): RedirectResponse
    {
        Gate::authorize('update', $warehouse_employee);

        try {
            $expectedVersion = $request->filled('lock_version') ? $request->integer('lock_version') : null;
            $this->warehouseEmployeeService->updatePrimary($warehouse_employee, $request->validated(), $expectedVersion);
        } catch (\RuntimeException $e) {
            return redirect()->route('master.warehouse.index')
                ->withInput()
                ->with('error', $e->getMessage());
        }

        return redirect()->route('master.warehouse.index')
            ->with('success', 'Đã cập nhật phân công kho thành công.');
    }

    public function destroy(WarehouseEmployee $warehouse_employee): RedirectResponse
    {
        Gate::authorize('delete', $warehouse_employee);

        try {
            $this->warehouseEmployeeService->unassign($warehouse_employee);
        } catch (\RuntimeException $e) {
            return redirect()->route('master.warehouse.index')
                ->with('error', $e->getMessage());
        }

        return redirect()->route('master.warehouse.index')
            ->with('success', 'Đã hủy gán nhân viên khỏi kho.');
    }
}
