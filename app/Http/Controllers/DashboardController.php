<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $service) {}

    public function index(): View|RedirectResponse
    {
        // Trang đích chung sau đăng nhập và của route "/": người không có quyền được chuyển đi.
        $account = auth()->user();

        if ($account->cannot('dashboard.view')) {
            return $account->can('stock_request.view')
                ? redirect()->route('stock-requests.index')
                : redirect()->route('profile.edit')
                    ->with('warning', 'Tài khoản chưa được phân quyền. Vui lòng liên hệ Admin để được gán bộ phận.');
        }

        return view('dashboard.index', ['summary' => $this->service->getSummary()]);
    }
}
