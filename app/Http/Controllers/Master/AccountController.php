<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Master\Account\StoreAccountRequest;
use App\Http\Requests\Master\Account\UpdateAccountRequest;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Services\Master\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AccountController extends Controller
{
    public function __construct(
        private readonly AccountService $accountService,
    ) {}

    public function checkUsername(Request $request): JsonResponse
    {
        Gate::authorize('create', Account::class);

        $request->validate([
            'username' => 'required|string|max:100',
        ]);

        $exists = $this->accountService->usernameExists(
            $request->string('username')->toString()
        );

        return response()->json(['exists' => $exists]);
    }

    public function store(StoreAccountRequest $request, Employee $employee): RedirectResponse
    {
        Gate::authorize('create', Account::class);

        try {
            $this->accountService->create($employee, $request->validated());
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.employee.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.employee.index')
            ->with('success', "Đã tạo tài khoản cho nhân viên \"{$employee->name}\" thành công.");
    }

    public function update(UpdateAccountRequest $request, Employee $employee): RedirectResponse
    {
        $account = $employee->account()->firstOrFail();

        Gate::authorize('update', $account);

        try {
            $expectedVersion = $request->filled('lock_version') ? $request->integer('lock_version') : null;
            $this->accountService->update($account, $request->validated(), $expectedVersion);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.employee.index')
                ->withInput()
                ->withErrors(['form' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.employee.index')
            ->with('success', "Đã cập nhật tài khoản của \"{$employee->name}\" thành công.");
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        $account = $employee->account()->firstOrFail();

        Gate::authorize('delete', $account);

        $name = $employee->name;

        try {
            $this->accountService->delete($account);
        } catch (\RuntimeException $e) {
            return redirect()
                ->route('master.employee.index')
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('master.employee.index')
            ->with('success', "Đã xóa tài khoản của \"{$name}\". Hồ sơ nhân viên vẫn được giữ lại.");
    }
}
