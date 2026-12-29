<?php

namespace App\Services\Master;

use App\Enums\LocationType;
use App\Models\Master\Location;
use App\Repositories\Contracts\Master\LocationRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class LocationService
{
    use ChecksForeignKeyUsage;

    public function __construct(
        private readonly LocationRepositoryInterface $locationRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
    ) {}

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
        $this->guardVirtualParent($data);

        $code = ! empty($data['code'])
            ? strtoupper(trim($data['code']))
            : $this->codeGeneratorService->generateCode('locations', 'code', 'VT', 4);

        $type = $data['type'] ?? LocationType::Internal->value;

        return $this->locationRepository->create([
            'parent_id' => ($type == 1) ? ($data['parent_id'] ?? null) : null,
            'warehouse_id' => $data['warehouse_id'] ?? null,
            'code' => $code,
            'name' => $data['name'],
            'type' => $type,
            'status' => $data['status'],
            'note' => $data['note'] ?? null,
        ]);
    }

    public function update(Location $location, array $data): Location
    {
        $type = $data['type'] ?? $location->type->value;

        $this->guardVirtualParent($data);

        if (! empty($data['parent_id'])) {
            $this->guardCircularParent($location, (int) $data['parent_id']);
        }

        $this->locationRepository->update($location, [
            'parent_id' => ($type == 1) ? ($data['parent_id'] ?? null) : null,
            'warehouse_id' => $data['warehouse_id'] ?? null,
            'code' => strtoupper(trim($data['code'])),
            'name' => $data['name'],
            'type' => $type,
            'status' => $data['status'],
            'note' => $data['note'] ?? null,
        ]);

        return $location->fresh();
    }

    public function delete(Location $location): void
    {
        if ($this->locationRepository->hasChildren($location)) {
            throw new \RuntimeException(
                "Không thể xóa \"{$location->name}\" vì có vị trí con."
            );
        }

        if ($this->locationRepository->isRootLocation($location)) {
            throw new \RuntimeException(
                "Không thể xóa vị trí gốc của kho \"{$location->name}\"."
            );
        }

        $this->guardNotInUse('locations', 'id', $location->id, 'Vị trí', $location->name);

        $this->locationRepository->delete($location);
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->locationRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }

    private function guardVirtualParent(array $data): void
    {
        if (($data['type'] ?? null) == 2 && ! empty($data['parent_id'])) {
            throw new \RuntimeException(
                'Vị trí ảo (Virtual) không thể có vị trí cha.'
            );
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

        if (in_array($newParentId, $descendantIds)) {
            throw new \RuntimeException(
                'Không thể chọn vị trí con làm vị trí cha.'
            );
        }
    }
}
