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
        // Trang đích chung sau đăng nhập và của route "/": tài khoản không có quyền Dashboard chuyển về Trang chủ.
        $account = auth()->user();

        if ($account->cannot('dashboard.view')) {
            return redirect()->route('home');
        }

        return view('dashboard.index', ['summary' => $this->service->getSummary()]);
    }

    public function home(): View
    {
        $account = auth()->user()->loadMissing(['employee.department', 'roles']);
        $hour    = (int) now()->format('H');

        $greeting = match (true) {
            $hour < 12 => 'Chào buổi sáng',
            $hour < 18 => 'Chào buổi chiều',
            default    => 'Chào buổi tối',
        };

        $navPermissions = [
            'dashboard.view', 'stock_request.view', 'receipt.view', 'issue.view', 'stocktake.view',
            'inventory.view', 'ledger.view', 'project.view', 'product.view', 'category.view',
            'reorder_rule.view', 'putaway_rule.view', 'supplier.view', 'location.view',
            'report.view', 'uom.view', 'department.view', 'employee.view',
            'permission.manage', 'activity_log.view',
        ];

        $hasAnyMenu = collect($navPermissions)->contains(fn (string $p) => $account->can($p));

        return view('home.index', [
            'greeting'       => $greeting,
            'displayName'    => $account->employee?->name ?? $account->username,
            'roleName'       => $account->roles->first()?->name,
            'departmentName' => $account->employee?->department?->name,
            'hasAnyMenu'     => $hasAnyMenu,
        ]);
    }
}
