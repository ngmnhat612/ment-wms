<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Category;
use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Master\CategoryRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class CategoryService
{
    use ChecksForeignKeyUsage;
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
        private readonly PutawayRuleService $putawayRuleService,
        private readonly ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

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
        try {
            return $this->runMasterTransaction(function () use ($data) {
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
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã danh mục đã tồn tại.');
            }

            throw $e;
        }
    }

    public function update(Category $category, array $data, ?int $expectedVersion = null): Category
    {
        try {
            $this->runMasterTransaction(function () use ($category, $data, $expectedVersion) {
                if ($this->hasDatabase() && $category->exists && $category->id) {
                    $this->locks()->lockCategories([(int) $category->id]);
                }
                $locked = $this->lockAndAssertVersion(
                    $category,
                    $expectedVersion,
                    'Danh mục vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );
                $target = $locked ?? $category;

                $this->categoryRepository->update($category, [
                    'code' => strtoupper(trim($data['code'])),
                    'name' => $data['name'],
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
                $this->bumpLockVersion($locked);

                $warehouseId = $this->defaultWarehouseIdOrNull();
                if ($warehouseId !== null) {
                    $this->putawayRuleService->syncForCategory(
                        $target->id,
                        $warehouseId,
                        isset($data['location_id']) ? (int) $data['location_id'] : null,
                    );
                } elseif (isset($data['location_id'])) {
                    throw new \RuntimeException('Chưa có kho nào trong hệ thống.');
                }
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã danh mục đã tồn tại.');
            }

            throw $e;
        }

        return $category->fresh();
    }

    public function delete(Category $category): void
    {
        try {
            $this->runMasterTransaction(function () use ($category) {
                if ($this->hasDatabase() && $category->exists && $category->id) {
                    $this->locks()->lockCategories([(int) $category->id]);
                }
                $locked = ($this->hasDatabase() && $category->exists && $category->id)
                    ? Category::query()->whereKey($category->id)->first()
                    : null;
                if ($this->hasDatabase() && $category->exists && ! $locked) {
                    return;
                }
                $target = $locked ?? $category;

                // Running inside DB::transaction ensures putaway_rules deletion rolls back cleanly if guardNotInUse throws (RC-06)
                $this->putawayRuleService->deleteForCategory($target->id);

                $this->guardNotInUse(
                    'categories',
                    'id',
                    $target->id,
                    'Danh mục',
                    $target->name,
                    ignoreTables: ['putaway_rules'],
                );

                $this->categoryRepository->delete($category);
            });
        } catch (Throwable $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException(
                    "Không thể xóa Danh mục \"{$category->name}\" vì đang được sử dụng. Vui lòng chuyển sang trạng thái Ngưng hoạt động thay vì xóa."
                );
            }

            throw $e;
        }
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->categoryRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }

    private function defaultWarehouseId(): int
    {
        return $this->defaultWarehouseIdOrNull()
            ?? throw new \RuntimeException('Chưa có kho nào trong hệ thống.');
    }

    private function defaultWarehouseIdOrNull(): ?int
    {
        $id = Warehouse::query()
            ->where('status', ActiveStatus::Active->value)
            ->orderBy('id')
            ->value('id')
            ?? Warehouse::query()->orderBy('id')->value('id');

        return $id !== null ? (int) $id : null;
    }
}
