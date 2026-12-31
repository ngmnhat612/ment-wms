<?php

namespace App\Repositories\Eloquent\Master;

use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Repositories\Contracts\Master\EmployeeRepositoryInterface;
use App\Rules\ReservedWarehouseDepartmentName;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class EmployeeRepository implements EmployeeRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = Employee::with(['account.roles', 'department']);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['department_id'])) {
            $query->where('department_id', $filters['department_id']);
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        $sortReq = $filters['sort'] ?? '';
        $sortDir = in_array($filters['dir'] ?? '', ['asc', 'desc'], true) ? $filters['dir'] : 'desc';

        if ($sortReq === 'username') {
            $query->orderBy(
                Account::select('username')
                    ->whereColumn('accounts.employee_id', 'employees.id')
                    ->limit(1),
                $sortDir
            );
        } elseif ($sortReq === 'role') {
            $query->orderBy(
                Account::select('roles.name')
                    ->join('model_has_roles', fn ($join) => $join
                        ->on('model_has_roles.model_id', '=', 'accounts.id')
                        ->where('model_has_roles.model_type', Account::class))
                    ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->whereColumn('accounts.employee_id', 'employees.id')
                    ->limit(1),
                $sortDir
            );
        } else {
            $sortable = ['code', 'name', 'note'];
            $sortBy = in_array($sortReq, $sortable, true) ? $sortReq : 'created_at';
            $query->orderBy($sortBy, $sortDir);
        }

        return $query->orderBy('employees.id', $sortDir)->paginate($perPage)->withQueryString();
    }

    public function allActive(): Collection
    {
        return Employee::active()->orderBy('name')->get();
    }

    public function countAll(): int
    {
        return Employee::count();
    }

    public function countActive(): int
    {
        return Employee::where('status', 1)->count();
    }

    public function countWithAccount(): int
    {
        return Employee::has('account')->count();
    }

    public function create(array $data): Employee
    {
        return Employee::create($data);
    }

    public function update(Employee $employee, array $data): bool
    {
        return $employee->update($data);
    }

    public function delete(Employee $employee): bool
    {
        return $employee->delete();
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return Employee::where('code', $code)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->exists();
    }

    public function activeByWarehouse(int $warehouseId): Collection
    {
        return Employee::query()
            ->active()
            ->whereHas('department', fn ($q) => $q->where('name', ReservedWarehouseDepartmentName::NAME))
            ->whereHas('warehouses', fn ($q) => $q->where('warehouses.id', $warehouseId))
            ->orderBy('code')
            ->orderBy('name')
            ->get();
    }
}
