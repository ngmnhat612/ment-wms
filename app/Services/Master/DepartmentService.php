<?php

namespace App\Services\Master;

use App\Models\Master\Department;
use App\Repositories\Contracts\Master\DepartmentRepositoryInterface;
use App\Rules\ReservedWarehouseDepartmentName;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class DepartmentService
{
    use ChecksForeignKeyUsage;
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly DepartmentRepositoryInterface $departmentRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
        private readonly ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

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
        try {
            return $this->runMasterTransaction(function () use ($data) {
                $this->guardReservedWarehouseName($data['name']);

                $code = ! empty($data['code'])
                    ? strtoupper(trim($data['code']))
                    : $this->codeGeneratorService->generateCode('departments', 'code', 'BP', 4);

                return $this->departmentRepository->create([
                    'code' => $code,
                    'name' => trim($data['name']),
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã bộ phận hoặc tên bộ phận mặc định đã tồn tại.');
            }

            throw $e;
        }
    }

    public function update(Department $department, array $data, ?int $expectedVersion = null): Department
    {
        try {
            $this->runMasterTransaction(function () use ($department, $data, $expectedVersion) {
                if ($this->hasDatabase() && $department->exists && $department->id) {
                    $this->locks()->lockDepartments([(int) $department->id]);
                }
                $locked = $this->lockAndAssertVersion(
                    $department,
                    $expectedVersion,
                    'Bộ phận vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );
                $target = $locked ?? $department;
                $name = trim($data['name']);
                $this->guardReservedWarehouseName($name, $target);

                $code = ! empty($data['code'])
                    ? strtoupper(trim($data['code']))
                    : $target->code;

                $this->departmentRepository->update($department, [
                    'code' => $code,
                    'name' => $name,
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
                $this->bumpLockVersion($locked);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã bộ phận hoặc tên bộ phận mặc định đã tồn tại.');
            }

            throw $e;
        }

        return $department->fresh();
    }

    public function delete(Department $department): void
    {
        try {
            $this->runMasterTransaction(function () use ($department) {
                if ($this->hasDatabase() && $department->exists && $department->id) {
                    $this->locks()->lockDepartments([(int) $department->id]);
                }
                $locked = ($this->hasDatabase() && $department->exists && $department->id)
                    ? Department::query()->whereKey($department->id)->first()
                    : null;
                if ($this->hasDatabase() && $department->exists && ! $locked) {
                    return;
                }
                $target = $locked ?? $department;

                if ($target->name === ReservedWarehouseDepartmentName::NAME) {
                    throw new \RuntimeException(
                        'Không thể xóa bộ phận Kho vì hệ thống phân quyền đang dựa vào bộ phận này.'
                    );
                }

                $this->guardNotInUse('departments', 'id', $target->id, 'Bộ phận', $target->name, [
                    'role_department_permissions',
                    'role_department_permission_states',
                ]);

                $this->departmentRepository->delete($department);
            });
        } catch (Throwable $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException(
                    "Không thể xóa Bộ phận \"{$department->name}\" vì đang được sử dụng. Vui lòng chuyển sang trạng thái Ngưng hoạt động thay vì xóa."
                );
            }

            throw $e;
        }
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->departmentRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }

    private function guardReservedWarehouseName(string $name, ?Department $current = null): void
    {
        if (! $this->hasDatabase()) {
            return;
        }

        if ($current?->name === ReservedWarehouseDepartmentName::NAME) {
            if ($name !== ReservedWarehouseDepartmentName::NAME) {
                throw new \RuntimeException('Không được đổi tên bộ phận Kho vì hệ thống phân quyền đang dựa vào tên này.');
            }

            return;
        }

        if (mb_strtolower(trim($name)) === mb_strtolower(ReservedWarehouseDepartmentName::NAME)) {
            $exists = Department::query()
                ->where('name', ReservedWarehouseDepartmentName::NAME)
                ->when($current?->id, fn ($q, $id) => $q->where('id', '!=', $id))
                ->lockForUpdate()
                ->exists();

            if ($exists) {
                throw new \RuntimeException('Tên "Kho" đã được dùng cho bộ phận Kho.');
            }
        }
    }
}
