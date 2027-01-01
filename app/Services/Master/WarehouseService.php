<?php

namespace App\Services\Master;

use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Master\EmployeeRepositoryInterface;
use App\Repositories\Contracts\Master\LocationRepositoryInterface;
use App\Repositories\Contracts\Master\WarehouseRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class WarehouseService
{
    use ChecksForeignKeyUsage;
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly WarehouseRepositoryInterface $warehouseRepository,
        private readonly EmployeeRepositoryInterface $employeeRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
        private readonly LocationRepositoryInterface $locationRepository,
        private readonly ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->warehouseRepository->search($filters);
    }

    public function totalCount(): int
    {
        return $this->warehouseRepository->totalCount();
    }

    public function activeCount(): int
    {
        return $this->warehouseRepository->activeCount();
    }

    public function getActive(): Collection
    {
        return $this->warehouseRepository->allActive();
    }

    public function activeEmployees(): Collection
    {
        return $this->employeeRepository->allActive();
    }

    public function create(array $data): Warehouse
    {
        try {
            return $this->runMasterTransaction(function () use ($data) {
                if ($this->hasDatabase() && ! empty($data['manager_id'])) {
                    $this->locks()->lockEmployees([(int) $data['manager_id']]);
                }

                $code = ! empty($data['code'])
                    ? strtoupper(trim($data['code']))
                    : $this->generateWarehouseCode();

                if ($this->locationRepository->codeExists('VIR-'.$code)) {
                    throw new \RuntimeException(
                        "Không dùng được mã kho \"{$code}\" vì mã vị trí gốc \"VIR-{$code}\" đã tồn tại."
                    );
                }

                $warehouse = $this->warehouseRepository->create([
                    'code' => $code,
                    'name' => $data['name'],
                    'manager_id' => $data['manager_id'],
                    'phone' => $data['phone'] ?? null,
                    'address' => $data['address'] ?? null,
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);

                $rootLocation = $warehouse->locations()->create([
                    'code' => 'VIR-'.$warehouse->code,
                    'name' => $warehouse->name,
                    'type' => 2,
                    'status' => 1,
                ]);

                $warehouse->update(['root_location_id' => $rootLocation->id]);

                return $warehouse->fresh();
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã kho hoặc mã vị trí gốc đã tồn tại.');
            }
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException('Nhân viên quản lý kho không còn tồn tại.');
            }

            throw $e;
        }
    }

    private function generateWarehouseCode(): string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = $this->codeGeneratorService->generateCode('warehouses', 'code', 'K', 4);
            if (! $this->locationRepository->codeExists('VIR-'.$code)) {
                return $code;
            }
        }

        throw new \RuntimeException('Không thể sinh mã kho duy nhất.');
    }

    public function update(Warehouse $warehouse, array $data, ?int $expectedVersion = null): Warehouse
    {
        try {
            $this->runMasterTransaction(function () use ($warehouse, $data, $expectedVersion) {
                if ($this->hasDatabase() && $warehouse->exists) {
                    $this->locks()->lockWarehouse($warehouse->id);
                    if (! empty($data['manager_id'])) {
                        $this->locks()->lockEmployees([(int) $data['manager_id']]);
                    }
                }

                $locked = $this->lockAndAssertVersion(
                    $warehouse,
                    $expectedVersion,
                    'Thông tin kho vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );

                $this->warehouseRepository->update($warehouse, [
                    'name' => $data['name'],
                    'manager_id' => $data['manager_id'],
                    'phone' => $data['phone'] ?? null,
                    'address' => $data['address'] ?? null,
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
                $this->bumpLockVersion($locked);
            });
        } catch (Throwable $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException('Nhân viên quản lý kho không còn tồn tại.');
            }

            throw $e;
        }

        return $warehouse->fresh();
    }

    public function delete(Warehouse $warehouse): void
    {
        try {
            $this->runMasterTransaction(function () use ($warehouse) {
                if ($this->hasDatabase() && $warehouse->exists) {
                    $this->locks()->lockWarehouse($warehouse->id);
                }
                $locked = ($this->hasDatabase() && $warehouse->exists)
                    ? Warehouse::query()->whereKey($warehouse->id)->first()
                    : null;
                if ($this->hasDatabase() && $warehouse->exists && ! $locked) {
                    return;
                }
                $target = $locked ?? $warehouse;

                if ($target->hasChildren()) {
                    throw new \RuntimeException(
                        "Không thể xóa kho \"{$target->name}\" vì có kho con."
                    );
                }

                $hasNonRootLocations = $this->hasDatabase() && $target->locations()
                    ->when($target->root_location_id, fn ($q) => $q->where('id', '!=', $target->root_location_id))
                    ->exists();

                if ($hasNonRootLocations) {
                    $this->guardNotInUse('warehouses', 'id', $target->id, 'Kho', $target->name);
                } else {
                    if ($target->root_location_id) {
                        $this->guardNotInUse('locations', 'id', (int) $target->root_location_id, 'Kho', $target->name, ['warehouses']);
                    }

                    $this->guardNotInUse('warehouses', 'id', $target->id, 'Kho', $target->name, ['locations']);

                    if ($target->root_location_id) {
                        $rootLocationId = (int) $target->root_location_id;
                        $target->update(['root_location_id' => null]);
                        $target->locations()->whereKey($rootLocationId)->delete();
                    }
                }

                $this->warehouseRepository->delete($warehouse);
            });
        } catch (Throwable $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException(
                    "Không thể xóa Kho \"{$warehouse->name}\" vì đang được sử dụng. Vui lòng chuyển sang trạng thái Ngưng hoạt động thay vì xóa."
                );
            }

            throw $e;
        }
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->warehouseRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }
}
