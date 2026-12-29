<?php

namespace App\Services\Master;

use App\Models\Master\Category;
use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Master\CategoryRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class CategoryService
{
    use ChecksForeignKeyUsage;

    public function __construct(
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
        private readonly PutawayRuleService $putawayRuleService,
    ) {}

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->categoryRepository->search($filters);
    }

    public function totalCount(): int
    {
        return $this->categoryRepository->totalCount();
    }

    public function activeCount(): int
    {
        return $this->categoryRepository->activeCount();
    }

    public function getActive(): Collection
    {
        return $this->categoryRepository->allActive();
    }

    public function getAllIncludingInactive(): Collection
    {
        return $this->categoryRepository->allOrdered();
    }

    public function getParentOptions(): Collection
    {
        return $this->categoryRepository->getParentOptions();
    }

    public function activeInternalLocations(): Collection
    {
        return $this->putawayRuleService->activeInternalLocations();
    }

    public function create(array $data): Category
    {
        $code = ! empty($data['code'])
            ? strtoupper(trim($data['code']))
            : $this->codeGeneratorService->generateCode('categories', 'code', 'DM', 4);

        $category = $this->categoryRepository->create([
            'code' => $code,
            'name' => $data['name'],
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);

        if (isset($data['location_id'])) {
            $this->putawayRuleService->syncForNewCategory(
                $category->id,
                $this->defaultWarehouseId(),
                (int) $data['location_id'],
            );
        }

        return $category;
    }

    public function update(Category $category, array $data): Category
    {
        $this->categoryRepository->update($category, [
            'code' => strtoupper(trim($data['code'])),
            'name' => $data['name'],
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);

        $this->putawayRuleService->syncForCategory(
            $category->id,
            $this->defaultWarehouseId(),
            isset($data['location_id']) ? (int) $data['location_id'] : null,
        );

        return $category->fresh();
    }

    public function delete(Category $category): void
    {
        $this->putawayRuleService->deleteForCategory($category->id);

        $this->guardNotInUse('categories', 'id', $category->id, 'Danh mục', $category->name);

        $this->categoryRepository->delete($category);
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->categoryRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }

    private function guardCircularParent(Category $category, int $newParentId): void
    {
        if ($newParentId === $category->id) {
            throw new \RuntimeException(
                'Không thể chọn chính danh mục này làm danh mục cha.'
            );
        }

        $descendantIds = $this->categoryRepository->getDescendantIds($category);

        if (in_array($newParentId, $descendantIds)) {
            throw new \RuntimeException(
                'Không thể chọn danh mục con làm danh mục cha.'
            );
        }
    }

    private function defaultWarehouseId(): int
    {
        static $id = null;

        if ($id === null) {
            $id = Warehouse::query()->value('id')
                ?? throw new \RuntimeException('Chưa có kho nào trong hệ thống.');
        }

        return $id;
    }
}
