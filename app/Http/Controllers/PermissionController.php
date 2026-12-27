<?php

namespace App\Http\Controllers;

use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use App\Services\Permission\PermissionOverrideService;
use App\Services\Permission\PermissionResolver;
use App\Services\Permission\RoleDefaultService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/** Màn hình Phân quyền, chỉ Admin. */
class PermissionController extends Controller
{
    public function __construct(
        private readonly RoleDefaultService $defaults,
        private readonly PermissionOverrideService $overrides,
    ) {}

    public function defaults(Request $request): View
    {
        Gate::authorize('permission.manage');

        $roles = Role::whereIn('name', RoleDefaultService::ROLES)->orderBy('id')->get();
        $departments = Department::orderBy('name')->get();
        $role = $roles->firstWhere('id', (int) $request->query('role_id')) ?? $roles->first();
        $department = $departments->firstWhere('id', (int) $request->query('department_id')) ?? $departments->first();
        $ready = $role && $department;

        return view('permissions.defaults', [
            'roles' => $roles, 'departments' => $departments, 'role' => $role, 'department' => $department,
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
            Role::findById((int) $data['role_id'], 'web'),
            Department::findOrFail($data['department_id']),
            $data['permissions'] ?? [],
            $data['reason'] ?? '',
        ), 'Đã lưu quyền mặc định.');
    }

    public function accounts(Request $request): View
    {
        Gate::authorize('permission.manage');

        $search = trim((string) $request->query('search'));
        $sortReq = (string) $request->query('sort', '');
        $sortDir = in_array($request->query('dir'), ['asc', 'desc'], true) ? $request->query('dir') : 'asc';

        $query = Account::with('employee.department', 'roles')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('username', 'like', "%{$search}%")
                ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', "%{$search}%"))));

        if ($sortReq === 'employee') {
            $query->orderBy(
                Employee::select('name')
                    ->whereColumn('employees.id', 'accounts.employee_id')
                    ->limit(1),
                $sortDir
            );
        } elseif ($sortReq === 'department') {
            $query->orderBy(
                Employee::select('departments.name')
                    ->join('departments', 'departments.id', '=', 'employees.department_id')
                    ->whereColumn('employees.id', 'accounts.employee_id')
                    ->limit(1),
                $sortDir
            );
        } elseif ($sortReq === 'role') {
            $query->orderBy(
                \Illuminate\Support\Facades\DB::table('model_has_roles')
                    ->select('roles.name')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereColumn('model_has_roles.model_id', 'accounts.id')
                    ->where('model_has_roles.model_type', Account::class)
                    ->limit(1),
                $sortDir
            );
        } elseif ($sortReq === 'username') {
            $query->orderBy('username', $sortDir);
        } else {
            $query->orderBy('username');
        }

        return view('permissions.accounts', [
            'accounts' => $query->orderBy('accounts.id')->paginate(20)->withQueryString(),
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
