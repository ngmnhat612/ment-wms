<?php

namespace App\Http\Controllers\Master;

use App\Enums\ActiveStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Master\Employee\StoreEmployeeRequest;
use App\Http\Requests\Master\Employee\UpdateEmployeeRequest;
use App\Models\Master\Employee;
use App\Services\Master\DepartmentService;
use App\Services\Master\EmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function __construct(
        private readonly EmployeeService $employeeService,
        private readonly DepartmentService $departmentService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Employee::class);

        $filters = $request->only(['search', 'department_id', 'status', 'sort', 'dir']);

        foreach (['search'] as $key) {
            if (isset($filters[$key])) {
                $filters[$key] = mb_substr($filters[$key], 0, 200);
            }
        }

        $employees = $this->employeeService->search($filters);
        $departmentsAllIds = $this->departmentService->getAllIncludingInactive();
        $departments = $departmentsAllIds
            ->filter(fn ($department) => $department->status === ActiveStatus::Active)
            ->values();
        $roles = $this->employeeService->availableRoles();

        $accountReopen = null;
        $errorBag = $request->session()->get('errors');
        if ($errorBag && $errorBag->hasAny(['username', 'password', 'password_confirmation', 'new_password', 'new_password_confirmation', 'role', 'account_status'])) {
            $errEmployeeId = $request->old('employee_id');
            $errEmployee = $errEmployeeId
                ? $this->employeeService->findWithAccountRoles((int) $errEmployeeId)
                : null;
            $errAccount = $errEmployee?->account;

            $accountReopen = [
                'employee_id' => $errEmployeeId ? (int) $errEmployeeId : null,
                'employee_name' => $errEmployee->name ?? '',
                'employee_code' => $errEmployee->code ?? '',
                'account' => $errAccount ? [
                    'username' => $errAccount->username,
                    'role' => $request->old('role', $errAccount->getRoleNames()->first()),
                    'status' => (int) $request->old('account_status', $errAccount->status->value ?? 1),
                    'lock_version' => $request->old('lock_version', (int) ($errAccount->lock_version ?? 1)),
                ] : null,
            ];
        }

        return view('master.employee.index', compact(
            'employees', 'departments', 'departmentsAllIds', 'roles', 'accountReopen'
        ));
    }

    public function store(StoreEmployeeRequest $request): RedirectResponse
    {
        Gate::authorize('create', Employee::class);

        try {
            $this->employeeService->create($request->validated());
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.employee.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.employee.index')
            ->with('success', "Đã thêm nhân viên \"{$request->name}\" thành công.");
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('update', $employee);

        try {
            $expectedVersion = $request->filled('lock_version') ? $request->integer('lock_version') : null;
            $this->employeeService->update($employee, $request->validated(), $expectedVersion);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.employee.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.employee.index')
            ->with('success', "Đã cập nhật nhân viên \"{$employee->name}\" thành công.");
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        Gate::authorize('delete', $employee);

        $name = $employee->name;
        $hadAccount = $employee->account()->exists();

        try {
            $this->employeeService->delete($employee);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.employee.index')
                ->with('error', $e->getMessage());
        }

        $message = $hadAccount
            ? "Đã xóa nhân viên \"{$name}\" và tài khoản đăng nhập liên quan."
            : "Đã xóa nhân viên \"{$name}\" thành công.";

        return redirect()
            ->route('master.employee.index')
            ->with('success', $message);
    }

    public function checkCode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Employee::class);

        $request->validate([
            'code' => 'required|string|max:20',
            'exclude_id' => 'nullable|integer',
        ]);

        $exists = $this->employeeService->codeExists(
            $request->string('code')->toString(),
            $request->integer('exclude_id') ?: null
        );

        return response()->json(['exists' => $exists]);
    }
}
