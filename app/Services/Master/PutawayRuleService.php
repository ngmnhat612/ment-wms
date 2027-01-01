<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\PutawayRule;
use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Master\PutawayRuleFormDataRepositoryInterface;
use App\Repositories\Contracts\Master\PutawayRuleRepositoryInterface;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class PutawayRuleService
{
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly PutawayRuleRepositoryInterface $putawayRuleRepository,
        private readonly PutawayRuleFormDataRepositoryInterface $formDataRepository,
        private readonly ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->putawayRuleRepository->search($filters);
    }

    public function totalCount(): int
    {
        return $this->putawayRuleRepository->totalCount();
    }

    public function activeCount(): int
    {
        return $this->putawayRuleRepository->activeCount();
    }

    public function activeProducts(): Collection
    {
        return $this->formDataRepository->activeProducts();
    }

    public function allProducts(): Collection
    {
        return $this->formDataRepository->allProducts();
    }

    public function activeCategories(): Collection
    {
        return $this->formDataRepository->activeCategories();
    }

    public function allCategories(): Collection
    {
        return $this->formDataRepository->allCategories();
    }

    public function activeInternalLocations(): Collection
    {
        return $this->formDataRepository->activeInternalLocations();
    }

    public function allInternalLocations(): Collection
    {
        return $this->formDataRepository->allInternalLocations();
    }

    public function defaultWarehouse(): ?Warehouse
    {
        return $this->formDataRepository->defaultWarehouse();
    }

    public function create(array $data): PutawayRule
    {
        try {
            return $this->runMasterTransaction(function () use ($data) {
                if ($this->hasDatabase()) {
                    if (! empty($data['product_id'])) {
                        $this->locks()->lockProducts([(int) $data['product_id']]);
                    } elseif (! empty($data['category_id'])) {
                        $this->locks()->lockCategories([(int) $data['category_id']]);
                    }
                }

                return $this->putawayRuleRepository->create($data);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Quy tắc gợi ý vị trí cho vật tư/danh mục này tại kho đã tồn tại.');
            }

            throw $e;
        }
    }

    public function update(PutawayRule $rule, array $data, ?int $expectedVersion = null): PutawayRule
    {
        try {
            $this->runMasterTransaction(function () use ($rule, $data, $expectedVersion) {
                if ($this->hasDatabase()) {
                    $productIds = array_filter([$rule->product_id, $data['product_id'] ?? null]);
                    $categoryIds = array_filter([$rule->category_id, $data['category_id'] ?? null]);
                    if ($productIds !== []) {
                        $this->locks()->lockProducts($productIds);
                    }
                    if ($categoryIds !== []) {
                        $this->locks()->lockCategories($categoryIds);
                    }
                }

                $locked = $this->lockAndAssertVersion(
                    $rule,
                    $expectedVersion,
                    'Quy tắc gợi ý vị trí vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );

                $this->putawayRuleRepository->update($rule, $data);
                $this->bumpLockVersion($locked);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Quy tắc gợi ý vị trí cho vật tư/danh mục này tại kho đã tồn tại.');
            }

            throw $e;
        }

        return $rule->fresh();
    }

    public function delete(PutawayRule $rule): void
    {
        $this->runMasterTransaction(function () use ($rule) {
            if ($this->hasDatabase() && $rule->exists && $rule->id) {
                $locked = PutawayRule::query()->whereKey($rule->id)->lockForUpdate()->first();
                if (! $locked) {
                    return;
                }
            }

            $this->putawayRuleRepository->delete($rule);
        });
    }

    public function syncForProduct(int $productId, int $warehouseId, ?int $locationId): void
    {
        $this->runMasterTransaction(function () use ($productId, $warehouseId, $locationId) {
            if ($this->hasDatabase()) {
                $this->locks()->lockProducts([$productId]);
            }

            $existing = $this->putawayRuleRepository->findByProductAndWarehouse($productId, $warehouseId);

            if ($existing) {
                $locked = $this->lockAndAssertVersion($existing, null, 'Quy tắc gợi ý vị trí không còn tồn tại.');
                if ($locationId === null) {
                    $this->putawayRuleRepository->delete($existing);
                } else {
                    $this->putawayRuleRepository->update($existing, ['location_id' => $locationId]);
                    $this->bumpLockVersion($locked);
                }

                return;
            }

            if ($locationId === null) {
                return;
            }

            try {
                $this->putawayRuleRepository->create([
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'category_id' => null,
                    'location_id' => $locationId,
                    'note' => null,
                    'status' => ActiveStatus::Active,
                ]);
            } catch (Throwable $e) {
                if (! $this->isUniqueViolation($e)) {
                    throw $e;
                }

                $existing = $this->putawayRuleRepository->findByProductAndWarehouse($productId, $warehouseId);
                if ($existing) {
                    $locked = $this->lockAndAssertVersion($existing, null, 'Quy tắc gợi ý vị trí không còn tồn tại.');
                    $this->putawayRuleRepository->update($existing, ['location_id' => $locationId]);
                    $this->bumpLockVersion($locked);
                }
            }
        });
    }

    public function syncForNewProduct(int $productId, ?int $categoryId, int $warehouseId, ?int $locationId): void
    {
        if ($locationId === null && $categoryId !== null) {
            $categoryRule = $this->putawayRuleRepository->findByCategoryAndWarehouse($categoryId, $warehouseId);

            if ($categoryRule && $categoryRule->location_id !== null) {
                return;
            }
        }

        $this->syncForProduct($productId, $warehouseId, $locationId);
    }

    public function deleteForProduct(int $productId): void
    {
        PutawayRule::where('product_id', $productId)->orderBy('id')->lockForUpdate()->get()
            ->each(fn (PutawayRule $rule) => $this->putawayRuleRepository->delete($rule));
    }

    public function syncForCategory(int $categoryId, int $warehouseId, ?int $locationId): void
    {
        $this->runMasterTransaction(function () use ($categoryId, $warehouseId, $locationId) {
            if ($this->hasDatabase()) {
                $this->locks()->lockCategories([$categoryId]);
            }

            $existing = $this->putawayRuleRepository->findByCategoryAndWarehouse($categoryId, $warehouseId);

            if ($existing) {
                $locked = $this->lockAndAssertVersion($existing, null, 'Quy tắc gợi ý vị trí không còn tồn tại.');
                if ($locationId === null) {
                    $this->putawayRuleRepository->delete($existing);
                } else {
                    $this->putawayRuleRepository->update($existing, ['location_id' => $locationId]);
                    $this->bumpLockVersion($locked);
                }

                return;
            }

            if ($locationId === null) {
                return;
            }

            try {
                $this->putawayRuleRepository->create([
                    'warehouse_id' => $warehouseId,
                    'product_id' => null,
                    'category_id' => $categoryId,
                    'location_id' => $locationId,
                    'note' => null,
                    'status' => ActiveStatus::Active,
                ]);
            } catch (Throwable $e) {
                if (! $this->isUniqueViolation($e)) {
                    throw $e;
                }

                $existing = $this->putawayRuleRepository->findByCategoryAndWarehouse($categoryId, $warehouseId);
                if ($existing) {
                    $locked = $this->lockAndAssertVersion($existing, null, 'Quy tắc gợi ý vị trí không còn tồn tại.');
                    $this->putawayRuleRepository->update($existing, ['location_id' => $locationId]);
                    $this->bumpLockVersion($locked);
                }
            }
        });
    }

    public function syncForNewCategory(int $categoryId, int $warehouseId, ?int $locationId): void
    {
        if ($locationId === null) {
            return;
        }

        $this->syncForCategory($categoryId, $warehouseId, $locationId);
    }

    public function deleteForCategory(int $categoryId): void
    {
        PutawayRule::where('category_id', $categoryId)->orderBy('id')->lockForUpdate()->get()
            ->each(fn (PutawayRule $rule) => $this->putawayRuleRepository->delete($rule));
    }
}
