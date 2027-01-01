<?php

namespace App\Services\Master;

use App\Enums\LocationType;
use App\Models\Inventory\Stock;
use App\Models\Master\Location;
use App\Repositories\Contracts\Master\LocationRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class LocationService
{
    use ChecksForeignKeyUsage;
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly LocationRepositoryInterface $locationRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
        private readonly ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->locationRepository->search($filters);
    }

    public function totalCount(): int
    {
        return $this->locationRepository->totalCount();
    }

    public function activeCount(): int
    {
        return $this->locationRepository->activeCount();
    }

    public function internalCount(): int
    {
        return $this->locationRepository->internalCount();
    }

    public function getParentOptions(): Collection
    {
        return $this->locationRepository->getParentOptions();
    }

    public function getActiveWarehouses(): Collection
    {
        return $this->locationRepository->getActiveWarehouses();
    }

    public function getTreeRoots(): Collection
    {
        $all = $this->locationRepository->allForTree();

        return $all->whereNull('parent_id')->values();
    }

    public function create(array $data): Location
    {
        $type = $data['type'] ?? LocationType::Internal->value;
        $this->guardVirtualParent($type, $data['parent_id'] ?? null);

        try {
            return $this->runMasterTransaction(function () use ($data, $type) {
                if ($this->hasDatabase() && ! empty($data['warehouse_id'])) {
                    $this->locks()->lockWarehouse((int) $data['warehouse_id']);
                }
                if ($this->hasDatabase() && ! empty($data['parent_id'])) {
                    $this->locks()->lockLocations([(int) $data['parent_id']]);
                }

                $warehouseId = ! empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : null;
                $parentId = ($type == LocationType::Internal->value && ! empty($data['parent_id']))
                    ? (int) $data['parent_id']
                    : null;

                if ($parentId !== null) {
                    $this->guardParentInSameWarehouse($parentId, $warehouseId);
                }

                $code = ! empty($data['code'])
                    ? strtoupper(trim($data['code']))
                    : $this->codeGeneratorService->generateCode('locations', 'code', 'VT', 4);

                return $this->locationRepository->create([
                    'parent_id' => $parentId,
                    'warehouse_id' => $warehouseId,
                    'code' => $code,
                    'name' => $data['name'],
                    'type' => $type,
                    'status' => $data['status'],
                    'note' => $data['note'] ?? null,
                ]);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã vị trí đã tồn tại.');
            }
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException('Kho hoặc vị trí cha không còn tồn tại.');
            }

            throw $e;
        }
    }

    public function update(Location $location, array $data, ?int $expectedVersion = null): Location
    {
        try {
            $this->runMasterTransaction(function () use ($location, $data, $expectedVersion) {
                if ($this->hasDatabase() && $location->exists) {
                    // Tier 1.1: lock warehouse(s) FIRST to serialize all tree hierarchy mutations (eliminates RC-07 cycle!)
                    $warehouseIds = array_filter([
                        $location->warehouse_id ? (int) $location->warehouse_id : null,
                        ! empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : null,
                    ]);
                    $this->locks()->lockWarehouses($warehouseIds);

                    // Tier 1.2: lock involved location rows in ascending ID order
                    $this->locks()->lockLocations([
                        (int) $location->id,
                        ! empty($data['parent_id']) ? (int) $data['parent_id'] : null,
                    ]);
                }

                $locked = $this->lockAndAssertVersion(
                    $location,
                    $expectedVersion,
                    'Vị trí vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );
                $target = $locked ?? $location;

                $type = (int) ($data['type'] ?? $target->type->value);
                $this->guardVirtualParent($type, $data['parent_id'] ?? null);

                $newWarehouseId = ! empty($data['warehouse_id']) ? (int) $data['warehouse_id'] : null;
                $newParentId = ($type === LocationType::Internal->value && ! empty($data['parent_id']))
                    ? (int) $data['parent_id']
                    : null;

                if ($this->hasDatabase() && $target->exists && $this->locationRepository->isRootLocation($target)) {
                    if (
                        $type !== LocationType::Virtual->value
                        || $newParentId !== null
                        || (int) $newWarehouseId !== (int) $target->warehouse_id
                        || (int) $data['status'] !== ActiveStatus::Active->value
                    ) {
                        throw new \RuntimeException('Không thể thay đổi loại, kho, vị trí cha hoặc ngưng hoạt động vị trí gốc của kho.');
                    }
                }

                if ($locked && $locked->warehouse_id !== null && $newWarehouseId !== (int) $locked->warehouse_id) {
                    if ($this->locationRepository->hasChildren($target)) {
                        throw new \RuntimeException('Không thể chuyển vị trí sang kho khác vì đang có vị trí con.');
                    }
                    if (Stock::query()->where('current_location_id', $locked->id)->exists()) {
                        throw new \RuntimeException('Không thể chuyển vị trí sang kho khác vì đang có tồn kho tại vị trí này.');
                    }
                }

                if ($newParentId !== null) {
                    $this->guardParentInSameWarehouse($newParentId, $newWarehouseId);
                    $this->guardCircularParent($target, $newParentId);
                }

                $this->locationRepository->update($location, [
                    'parent_id' => $newParentId,
                    'warehouse_id' => $newWarehouseId,
                    'code' => strtoupper(trim($data['code'])),
                    'name' => $data['name'],
                    'type' => $type,
                    'status' => $data['status'],
                    'note' => $data['note'] ?? null,
                ]);
                $this->bumpLockVersion($locked);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã vị trí đã tồn tại.');
            }
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException('Kho hoặc vị trí cha không còn tồn tại.');
            }

            throw $e;
        }

        return $location->fresh();
    }

    public function delete(Location $location): void
    {
        try {
            $this->runMasterTransaction(function () use ($location) {
                if ($this->hasDatabase() && $location->exists) {
                    if ($location->warehouse_id) {
                        $this->locks()->lockWarehouse((int) $location->warehouse_id);
                    }
                    $this->locks()->lockLocations([$location->id]);
                }

                $locked = ($this->hasDatabase() && $location->exists)
                    ? Location::query()->whereKey($location->id)->first()
                    : null;
                if ($this->hasDatabase() && $location->exists && ! $locked) {
                    return;
                }
                $target = $locked ?? $location;

                if ($this->locationRepository->hasChildren($location)) {
                    throw new \RuntimeException(
                        "Không thể xóa \"{$target->name}\" vì có vị trí con."
                    );
                }

                if ($this->locationRepository->isRootLocation($location)) {
                    throw new \RuntimeException(
                        "Không thể xóa vị trí gốc của kho \"{$target->name}\"."
                    );
                }

                $this->guardNotInUse('locations', 'id', $target->id, 'Vị trí', $target->name);

                $this->locationRepository->delete($location);
            });
        } catch (Throwable $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException(
                    "Không thể xóa Vị trí \"{$location->name}\" vì đang được sử dụng. Vui lòng chuyển sang trạng thái Ngưng hoạt động thay vì xóa."
                );
            }

            throw $e;
        }
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->locationRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }

    private function guardVirtualParent(int|string|null $type, mixed $parentId): void
    {
        if ((int) $type === LocationType::Virtual->value && ! empty($parentId)) {
            throw new \RuntimeException(
                'Vị trí ảo (Virtual) không thể có vị trí cha.'
            );
        }
    }

    private function guardParentInSameWarehouse(int $parentId, ?int $warehouseId): void
    {
        if (! $this->hasDatabase() || $warehouseId === null) {
            return;
        }

        $parentWarehouseId = Location::query()->whereKey($parentId)->value('warehouse_id');
        if ($parentWarehouseId !== null && (int) $parentWarehouseId !== $warehouseId) {
            throw new \RuntimeException('Vị trí cha phải thuộc cùng kho hàng.');
        }
    }

    private function guardCircularParent(Location $location, int $newParentId): void
    {
        if ($newParentId === $location->id) {
            throw new \RuntimeException(
                'Không thể chọn chính vị trí này làm vị trí cha.'
            );
        }

        $descendantIds = $this->locationRepository->getDescendantIds($location);

        if (in_array($newParentId, $descendantIds, true)) {
            throw new \RuntimeException(
                'Không thể chọn vị trí con làm vị trí cha.'
            );
        }
    }
}
