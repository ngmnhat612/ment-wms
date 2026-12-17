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

    /**
     * Trang Cài đặt tài khoản của người đang đăng nhập.
     */
    public function edit(Request $request): View
    {
        $account  = $request->user();
        $employee = $account->employee;

        abort_if($employee === null, 404);

        $employee->loadMissing('department');

        return view('profile.edit', [
            'account'  => $account,
            'employee' => $employee,
        ]);
    }

    /**
     * Cập nhật họ tên, số điện thoại của chính tài khoản đang đăng nhập.
     * Không nhận ID từ request: đối tượng luôn lấy từ phiên đăng nhập.
     */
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
