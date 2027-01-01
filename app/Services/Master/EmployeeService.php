<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Account;
use App\Models\Master\Employee;
use App\Repositories\Contracts\Master\EmployeeRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use App\Services\Permission\PermissionResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Spatie\Permission\Models\Role;
use Throwable;

class EmployeeService
{
    use ChecksForeignKeyUsage;
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly EmployeeRepositoryInterface $employeeRepository,
        private readonly AccountService $accountService,
        private readonly CodeGeneratorService $codeGeneratorService,
        private readonly ?LockManager $lockManager = null,
        private readonly ?PermissionResolver $permissionResolver = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    private function flushPermissions(): void
    {
        ($this->permissionResolver ?? app(PermissionResolver::class))->flush();
    }

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->employeeRepository->search($filters);
    }

    public function getActive(): Collection
    {
        return $this->employeeRepository->allActive();
    }

    public function findWithAccountRoles(int $id): ?Employee
    {
        return Employee::with('account.roles')->find($id);
    }

    public function availableRoles(): SupportCollection
    {
        return Role::pluck('name');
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
        try {
            return $this->runMasterTransaction(function () use ($data) {
                $departmentId = ($data['department_id'] ?? null) ?: null;
                if ($this->hasDatabase() && $departmentId !== null) {
                    $this->locks()->lockDepartments([(int) $departmentId]);
                }

                $code = ! empty($data['code'])
                    ? strtoupper(trim($data['code']))
                    : $this->codeGeneratorService->generateCode('employees', 'code', 'NV', 4);

                return $this->employeeRepository->create([
                    'code' => $code,
                    'name' => $data['name'],
                    'unique_name' => $data['name'].' '.$code,
                    'phone_number' => $data['phone_number'] ?? null,
                    'department_id' => $departmentId,
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã nhân viên hoặc tên hiển thị đã tồn tại.');
            }
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException('Bộ phận được chọn không còn tồn tại.');
            }

            throw $e;
        }
    }

    public function update(Employee $employee, array $data, ?int $expectedVersion = null): Employee
    {
        if ((int) $data['status'] === ActiveStatus::Inactive->value && $this->isCurrentUser($employee)) {
            throw new \RuntimeException('Bạn không thể tự chuyển hồ sơ của mình sang Ngưng hoạt động.');
        }

        try {
            $this->runMasterTransaction(function () use ($employee, $data, $expectedVersion) {
                // Tier 1.3: ALWAYS lock employees BEFORE accounts and departments (eliminates RC-04 & AB-BA deadlocks)
                if ($this->hasDatabase() && $employee->exists && $employee->id) {
                    $this->locks()->lockEmployees([(int) $employee->id]);
                }

                $locked = $this->lockAndAssertVersion(
                    $employee,
                    $expectedVersion,
                    'Hồ sơ nhân viên vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );
                $target = $locked ?? $employee;

                $departmentId = array_key_exists('department_id', $data)
                    ? ($data['department_id'] ?: null)
                    : $target->department_id;

                $becomingInactive = (int) $data['status'] === ActiveStatus::Inactive->value;
                $account = $locked
                    ? Account::query()->where('employee_id', $locked->id)->first()
                    : $employee->account;

                if ($becomingInactive && $account && $account->is_protected) {
                    throw new \RuntimeException('Không thể ngưng hoạt động nhân viên gắn với tài khoản được bảo vệ.');
                }

                if ($becomingInactive && $account) {
                    $this->accountService->deactivate($account);
                }

                if ($this->hasDatabase() && $departmentId !== null) {
                    $this->locks()->lockDepartments([(int) $departmentId]);
                }

                $this->employeeRepository->update($employee, [
                    'name' => $data['name'],
                    'unique_name' => $data['name'].' '.$target->code,
                    'phone_number' => $data['phone_number'] ?? null,
                    'department_id' => $departmentId,
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
                $this->bumpLockVersion($locked);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Tên hiển thị nhân viên đã tồn tại.');
            }
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException('Bộ phận được chọn không còn tồn tại.');
            }

            throw $e;
        }

        $this->flushPermissions();

        return $employee->fresh();
    }

    public function updateProfile(Employee $employee, array $data, ?int $expectedVersion = null): Employee
    {
        $this->runMasterTransaction(function () use ($employee, $data, $expectedVersion) {
            if ($this->hasDatabase() && $employee->exists && $employee->id) {
                $this->locks()->lockEmployees([(int) $employee->id]);
            }
            $locked = $this->lockAndAssertVersion(
                $employee,
                $expectedVersion,
                'Hồ sơ vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
            );
            $target = $locked ?? $employee;

            $this->employeeRepository->update($employee, [
                'name' => $data['name'],
                'unique_name' => $data['name'].' '.$target->code,
                'phone_number' => $data['phone_number'] ?? null,
            ]);
            $this->bumpLockVersion($locked);
        });

        return $employee->fresh();
    }

    public function delete(Employee $employee): void
    {
        if ($this->isCurrentUser($employee)) {
            throw new \RuntimeException('Bạn không thể tự xóa hồ sơ của mình.');
        }

        try {
            $this->runMasterTransaction(function () use ($employee) {
                // Tier 1.3: ALWAYS lock employees BEFORE accounts (eliminates RC-04 AB-BA deadlock!)
                if ($this->hasDatabase() && $employee->exists && $employee->id) {
                    $this->locks()->lockEmployees([(int) $employee->id]);
                }
                $locked = ($this->hasDatabase() && $employee->exists && $employee->id)
                    ? Employee::query()->whereKey($employee->id)->first()
                    : null;

                if ($this->hasDatabase() && $employee->exists && ! $locked) {
                    return;
                }

                $target = $locked ?? $employee;
                $lockedAccount = $locked
                    ? Account::query()->where('employee_id', $locked->id)->lockForUpdate()->first()
                    : $employee->account;

                if ($lockedAccount?->is_protected) {
                    throw new \RuntimeException(
                        "Không thể xoá nhân viên \"{$target->name}\" vì tài khoản được bảo vệ."
                    );
                }

                if ($locked && $lockedAccount) {
                    $this->accountService->assertNotLastAdminForAccount($lockedAccount);
                }

                // Check FK usages BEFORE deleting account (ignore accounts since we delete it in the same tx)
                $this->guardNotInUse('employees', 'id', $target->id, 'Nhân viên', $target->name, ignoreTables: ['accounts']);

                if ($lockedAccount) {
                    $this->accountService->delete($lockedAccount);
                }

                $this->employeeRepository->delete($employee);
            });
        } catch (Throwable $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException(
                    "Không thể xóa nhân viên \"{$employee->name}\" vì đang được sử dụng bởi dữ liệu liên quan. "
                    .'Vui lòng chuyển sang trạng thái Ngưng hoạt động thay vì xóa.'
                );
            }

            throw $e;
        }

        $this->flushPermissions();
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
