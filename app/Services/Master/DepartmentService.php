<?php

namespace App\Services\Master;

use App\Models\Master\Department;
use App\Repositories\Contracts\Master\DepartmentRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class DepartmentService
{
    use ChecksForeignKeyUsage;

    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
    ) {}

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->departmentRepository->search($filters);
    }

    public function getActive(): Collection
    {
        return $this->departmentRepository->allActive();
    }

    public function getAllIncludingInactive(): Collection
    {
        return $this->departmentRepository->allOrdered();
    }

    public function create(array $data): Department
    {
        $code = ! empty($data['code'])
            ? strtoupper(trim($data['code']))
            : $this->codeGeneratorService->generateCode('departments', 'code', 'BP', 4);

        return $this->departmentRepository->create([
            'code' => $code,
            'name' => $data['name'],
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);
    }

    public function update(Department $department, array $data): Department
    {
        $this->departmentRepository->update($department, [
            'code' => strtoupper(trim($data['code'])),
            'name' => $data['name'],
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);

        return $department->fresh();
    }

    public function delete(Department $department): void
    {

        $this->guardNotInUse('departments', 'id', $department->id, 'Bộ phận', $department->name, ['role_department_permissions']);

        $this->departmentRepository->delete($department);
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->departmentRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }
}
