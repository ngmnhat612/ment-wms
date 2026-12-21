<?php

namespace App\Repositories\Eloquent\Master;

use App\Models\Master\Employee;
use App\Repositories\Contracts\Master\EmployeeRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class EmployeeRepository implements EmployeeRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = Employee::with(['account', 'department']);

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%")
                  ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        if (!empty($filters['department_id'])) {
            $query->where('department_id', $filters['department_id']);
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage)->withQueryString();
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
            ->when($excludeId, fn($q) => $q->where('id', '!=', $excludeId))
            ->exists();
    }

    public function activeByWarehouse(int $warehouseId): Collection
    {
        return Employee::query()
            ->active()
            ->whereHas('warehouses', fn ($q) => $q->where('warehouses.id', $warehouseId))
            ->orderBy('name')
            ->get();
    }
}
