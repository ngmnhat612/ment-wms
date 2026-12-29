<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Employee;
use App\Repositories\Contracts\Master\EmployeeRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class EmployeeService
{
    use ChecksForeignKeyUsage;

    public function __construct(
        private readonly EmployeeRepositoryInterface $employeeRepository,
        private readonly AccountService $accountService,
        private readonly CodeGeneratorService $codeGeneratorService,
    ) {}

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->employeeRepository->search($filters);
    }

    public function getActive(): Collection
    {
        return $this->employeeRepository->allActive();
    }

    public function totalCount(): int
    {
        return $this->employeeRepository->countAll();
    }

    public function activeCount(): int
    {
        return $this->employeeRepository->countActive();
    }

    public function accountCount(): int
    {
        return $this->employeeRepository->countWithAccount();
    }

    public function create(array $data): Employee
    {
        $code = ! empty($data['code'])
            ? strtoupper(trim($data['code']))
            : $this->codeGeneratorService->generateCode('employees', 'code', 'NV', 4);

        return $this->employeeRepository->create([
            'code' => $code,
            'name' => $data['name'],
            'unique_name' => $data['name'].' '.$code,
            'phone_number' => $data['phone_number'] ?? null,
            'department_id' => ($data['department_id'] ?? null) ?: null,
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);
    }

    public function update(Employee $employee, array $data): Employee
    {
        if ((int) $data['status'] === ActiveStatus::Inactive->value && $this->isCurrentUser($employee)) {
            throw new \RuntimeException('Bạn không thể tự chuyển hồ sơ của mình sang Ngưng hoạt động.');
        }

        DB::transaction(function () use ($employee, $data) {

            $departmentId = array_key_exists('department_id', $data)
                ? ($data['department_id'] ?: null)
                : $employee->department_id;

            $this->employeeRepository->update($employee, [
                'name' => $data['name'],
                'unique_name' => $data['name'].' '.$employee->code,
                'phone_number' => $data['phone_number'] ?? null,
                'department_id' => $departmentId,
                'note' => $data['note'] ?? null,
                'status' => $data['status'],
            ]);

            $becomingInactive = (int) $data['status'] === ActiveStatus::Inactive->value;

            if ($becomingInactive && $employee->account && ! $employee->account->is_protected) {
                $this->accountService->deactivate($employee->account);
            }
        });

        return $employee->fresh();
    }

    public function updateProfile(Employee $employee, array $data): Employee
    {
        $this->employeeRepository->update($employee, [
            'name' => $data['name'],
            'unique_name' => $data['name'].' '.$employee->code,
            'phone_number' => $data['phone_number'] ?? null,
        ]);

        return $employee->fresh();
    }

    public function delete(Employee $employee): void
    {
        if ($this->isCurrentUser($employee)) {
            throw new \RuntimeException('Bạn không thể tự xóa hồ sơ của mình.');
        }

        if ($employee->account?->is_protected) {
            throw new \RuntimeException(
                "Không thể xoá nhân viên \"{$employee->name}\" vì tài khoản được bảo vệ."
            );
        }

        DB::transaction(function () use ($employee) {

            if ($employee->account) {
                $this->accountService->delete($employee->account);
            }

            $this->guardNotInUse('employees', 'id', $employee->id, 'Nhân viên', $employee->name);

            $this->employeeRepository->delete($employee);
        });
    }

    private function isCurrentUser(Employee $employee): bool
    {
        return $employee->exists && auth()->user()?->employee_id === $employee->id;
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->employeeRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }
}
