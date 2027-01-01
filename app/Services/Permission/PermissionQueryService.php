<?php

namespace App\Services\Permission;

use App\Models\Master\Account;
use App\Models\Master\Department;
use App\Models\Master\Employee;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class PermissionQueryService
{
    public function configurableRoles(): Collection
    {
        return Role::whereIn('name', RoleDefaultService::ROLES)->orderBy('id')->get();
    }

    public function allDepartments(): Collection
    {
        return Department::orderBy('name')->get();
    }

    public function findRoleById(int $roleId): Role
    {
        return Role::findById($roleId, 'web');
    }

    public function findDepartmentOrFail(int $departmentId): Department
    {
        return Department::findOrFail($departmentId);
    }

    public function paginateAccounts(string $search = '', string $sort = '', string $dir = 'asc', int $perPage = 20): LengthAwarePaginator
    {
        $sortDir = in_array($dir, ['asc', 'desc'], true) ? $dir : 'asc';

        $query = Account::with('employee.department', 'roles')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('username', 'like', "%{$search}%")
                ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', "%{$search}%"))));

        if ($sort === 'employee') {
            $query->orderBy(
                Employee::select('name')
                    ->whereColumn('employees.id', 'accounts.employee_id')
                    ->limit(1),
                $sortDir
            );
        } elseif ($sort === 'department') {
            $query->orderBy(
                Employee::select('departments.name')
                    ->join('departments', 'departments.id', '=', 'employees.department_id')
                    ->whereColumn('employees.id', 'accounts.employee_id')
                    ->limit(1),
                $sortDir
            );
        } elseif ($sort === 'role') {
            $query->orderBy(
                DB::table('model_has_roles')
                    ->select('roles.name')
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereColumn('model_has_roles.model_id', 'accounts.id')
                    ->where('model_has_roles.model_type', Account::class)
                    ->limit(1),
                $sortDir
            );
        } elseif ($sort === 'username') {
            $query->orderBy('username', $sortDir);
        } else {
            $query->orderBy('username');
        }

        return $query->orderBy('accounts.id')->paginate($perPage)->withQueryString();
    }
}
