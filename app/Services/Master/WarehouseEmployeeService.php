<?php

namespace App\Services\Master;

use App\Models\Master\WarehouseEmployee;
use App\Repositories\Contracts\Master\WarehouseEmployeeRepositoryInterface;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use Throwable;

class WarehouseEmployeeService
{
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly WarehouseEmployeeRepositoryInterface $warehouseEmployeeRepository,
        private readonly ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    public function assign(array $data): WarehouseEmployee
    {
        $this->warehouseEmployeeRepository->findWarehouseOrFail($data['warehouse_id']);

        try {
            return $this->runMasterTransaction(function () use ($data) {
                // Tier 1.1: lock warehouse FIRST to serialize primary-flag mutations
                if ($this->hasDatabase()) {
                    $this->locks()->lockWarehouse((int) $data['warehouse_id']);
                    $this->locks()->lockEmployees([(int) $data['employee_id']]);
                }

                if (! empty($data['is_primary'])) {
                    $this->warehouseEmployeeRepository->clearPrimaryForWarehouse($data['warehouse_id']);
                }

                return $this->warehouseEmployeeRepository->create([
                    'warehouse_id' => $data['warehouse_id'],
                    'employee_id' => $data['employee_id'],
                    'is_primary' => (bool) ($data['is_primary'] ?? false),
                ]);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Nhân viên này đã được phân công vào kho.');
            }

            throw $e;
        }
    }

    public function updatePrimary(WarehouseEmployee $warehouseEmployee, array $data, ?int $expectedVersion = null): WarehouseEmployee
    {
        $isPrimary = (bool) ($data['is_primary'] ?? false);

        return $this->runMasterTransaction(function () use ($warehouseEmployee, $isPrimary, $expectedVersion) {
            // Tier 1.1: lock warehouse FIRST
            if ($this->hasDatabase() && $warehouseEmployee->warehouse_id) {
                $this->locks()->lockWarehouse((int) $warehouseEmployee->warehouse_id);
            }

            $locked = $this->lockAndAssertVersion(
                $warehouseEmployee,
                $expectedVersion,
                'Phân công kho vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
            );
            $target = $locked ?? $warehouseEmployee;

            if ($isPrimary) {
                $this->warehouseEmployeeRepository->clearPrimaryForWarehouseExcept(
                    $target->warehouse_id,
                    $target->id,
                );
            }

            $updated = $this->warehouseEmployeeRepository->update($warehouseEmployee, [
                'is_primary' => $isPrimary,
            ]);
            $this->bumpLockVersion($locked);

            return $updated;
        });
    }

    public function unassign(WarehouseEmployee $warehouseEmployee): bool
    {
        return $this->runMasterTransaction(function () use ($warehouseEmployee) {
            if ($this->hasDatabase() && $warehouseEmployee->warehouse_id) {
                $this->locks()->lockWarehouse((int) $warehouseEmployee->warehouse_id);
            }
            if ($this->hasDatabase() && $warehouseEmployee->exists && $warehouseEmployee->id) {
                $locked = WarehouseEmployee::query()->whereKey($warehouseEmployee->id)->lockForUpdate()->first();
                if (! $locked) {
                    return false;
                }
            }

            return $this->warehouseEmployeeRepository->delete($warehouseEmployee);
        });
    }
}
