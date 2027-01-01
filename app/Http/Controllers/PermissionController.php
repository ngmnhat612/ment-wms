<?php

namespace App\Http\Controllers;

use App\Models\Master\Account;
use App\Services\Permission\PermissionOverrideService;
use App\Services\Permission\PermissionQueryService;
use App\Services\Permission\PermissionResolver;
use App\Services\Permission\RoleDefaultService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PermissionController extends Controller
{
    public function __construct(
        private readonly RoleDefaultService $defaults,
        private readonly PermissionOverrideService $overrides,
        private readonly PermissionQueryService $queryService,
    ) {}

    public function defaults(Request $request): View
    {
        Gate::authorize('permission.manage');

        $roles = $this->queryService->configurableRoles();
        $departments = $this->queryService->allDepartments();
        $role = $roles->firstWhere('id', (int) $request->query('role_id')) ?? $roles->first();
        $department = $departments->firstWhere('id', (int) $request->query('department_id')) ?? $departments->first();
        $ready = $role && $department;

        return view('permissions.defaults', [
            'roles' => $roles,
            'departments' => $departments,
            'role' => $role,
            'department' => $department,
            'editable' => $this->defaults->editable(),
            'current' => $ready ? $this->defaults->current($role, $department) : [],
            'affected' => $ready ? $this->defaults->affectedCount($role, $department) : 0,
        ]);
    }

    public function saveDefaults(Request $request): RedirectResponse
    {
        Gate::authorize('permission.manage');

        $data = $request->validate([
            'role_id' => ['required', 'exists:roles,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->attempt(fn () => $this->defaults->save(
            $request->user(),
            $this->queryService->findRoleById((int) $data['role_id']),
            $this->queryService->findDepartmentOrFail((int) $data['department_id']),
            $data['permissions'] ?? [],
            $data['reason'] ?? '',
        ), 'Đã lưu quyền mặc định.');
    }

    public function accounts(Request $request): View
    {
        Gate::authorize('permission.manage');

        return view('permissions.accounts', [
            'accounts' => $this->queryService->paginateAccounts(
                trim((string) $request->query('search')),
                (string) $request->query('sort', ''),
                (string) $request->query('dir', 'asc'),
            ),
        ]);
    }

    public function account(Account $account, PermissionResolver $resolver): View
    {
        Gate::authorize('permission.manage');

        return view('permissions.account', [
            'target' => $account->load('employee.department', 'roles'),
            'explain' => $resolver->explain($account),
        ]);
    }

    public function saveAccount(Request $request, Account $account): RedirectResponse
    {
        Gate::authorize('permission.manage');

        $data = $request->validate([
            'overrides' => ['required', 'array'],
            'overrides.*' => ['nullable', 'in:allow,deny'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->attempt(
            fn () => $this->overrides->apply($request->user(), $account, $data['overrides'], $data['reason'] ?? ''),
            'Đã lưu quyền riêng.',
        );
    }

    public function restoreAccount(Request $request, Account $account): RedirectResponse
    {
        Gate::authorize('permission.manage');

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        return $this->attempt(
            fn () => $this->overrides->restoreDefaults($request->user(), $account, $data['reason'] ?? ''),
            'Đã khôi phục quyền mặc định.',
        );
    }

    private function attempt(callable $action, string $success): RedirectResponse
    {
        try {
            $action();
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', $success);
    }
}
