<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Services\Master\EmployeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function __construct(
        private readonly EmployeeService $employeeService,
    ) {}

    public function edit(Request $request): View
    {
        $account = $request->user();
        $employee = $account->employee;

        abort_if($employee === null, 404);

        $employee->loadMissing('department');

        return view('profile.edit', [
            'account' => $account,
            'employee' => $employee,
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $employee = $request->user()->employee;

        abort_if($employee === null, 404);

        $this->employeeService->updateProfile($employee, $request->validated());

        return redirect()
            ->route('profile.edit')
            ->with('success', 'Thông tin tài khoản đã được cập nhật.');
    }
}
