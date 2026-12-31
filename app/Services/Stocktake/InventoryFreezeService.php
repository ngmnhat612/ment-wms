<?php

namespace App\Services\Stocktake;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryFreeze;
use App\Repositories\Contracts\Stocktake\InventoryFreezeRepositoryInterface;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class InventoryFreezeService
{
    use TranslatesDatabaseExceptions;

    public function __construct(
        private InventoryFreezeRepositoryInterface $freezeRepository,
        private ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    public function freeze(InventoryCheck $inventoryCheck, int $freezeScope, array $locationIds = []): InventoryFreeze
    {
        try {
            return DB::transaction(function () use ($inventoryCheck, $freezeScope, $locationIds) {
                // Tier 1.1: warehouses -> Tier 2: inventory_check -> inventory_freeze
                $warehouseId = (int) (InventoryCheck::query()->whereKey($inventoryCheck->id)->value('warehouse_id') ?? $inventoryCheck->warehouse_id);
                if ($warehouseId > 0) {
                    $this->locks()->lockWarehouse($warehouseId);
                }

                $lockedCheck = InventoryCheck::query()->whereKey($inventoryCheck->id)->lockForUpdate()->first();
                if (! $lockedCheck || $lockedCheck->status !== InventoryCheckStatus::InProgress) {
                    throw new \DomainException('Chỉ có thể đóng băng kho khi phiếu đang ở trạng thái Đang kiểm kê.');
                }

                if ($this->freezeRepository->hasActiveFreeze($lockedCheck)) {
                    throw new \DomainException('Phiếu kiểm kê này đang có một đóng băng còn hiệu lực.');
                }

                $freeze = $this->freezeRepository->create([
                    'check_id' => $lockedCheck->id,
                    'warehouse_id' => $lockedCheck->warehouse_id,
                    'check_type' => $freezeScope,
                    'frozen_by' => Auth::id(),
                    'frozen_at' => now(),
                    'unfrozen_at' => null,
                ]);

                $this->freezeRepository->createDetails($freeze, $this->buildDetailRows($freezeScope, $locationIds));

                return $freeze;
            }, 3);
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \DomainException('Phiếu kiểm kê này đang có một đóng băng còn hiệu lực.');
            }

            throw $e;
        }
    }

    private function buildDetailRows(int $freezeScope, array $locationIds): array
    {
        if ($freezeScope === InventoryCheckScope::EntireWarehouse->value) {
            return [['freeze_scope' => $freezeScope, 'location_id' => null]];
        }

        $ids = array_values(array_unique(array_map('intval', array_filter($locationIds))));

        return array_map(
            fn (int $id) => ['freeze_scope' => $freezeScope, 'location_id' => $id],
            $ids
        );
    }

    public function unfreeze(InventoryFreeze $freeze): InventoryFreeze
    {
        return DB::transaction(function () use ($freeze) {
            // Tier 1.1: warehouses -> Tier 2: inventory_check -> inventory_freeze
            $warehouseId = (int) (InventoryFreeze::query()->whereKey($freeze->id)->value('warehouse_id') ?? $freeze->warehouse_id);
            if ($warehouseId > 0) {
                $this->locks()->lockWarehouse($warehouseId);
            }

            if ($freeze->check_id) {
                InventoryCheck::query()->whereKey($freeze->check_id)->lockForUpdate()->first();
            }

            $locked = InventoryFreeze::query()->whereKey($freeze->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isActive()) {
                throw new \DomainException('Đóng băng này đã được mở trước đó.');
            }

            return $this->freezeRepository->unfreeze($locked);
        }, 3);
    }
}
