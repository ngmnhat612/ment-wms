<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\PutawayRule;
use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Master\PutawayRuleFormDataRepositoryInterface;
use App\Repositories\Contracts\Master\PutawayRuleRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class PutawayRuleService
{
    public function __construct(
        private readonly PutawayRuleRepositoryInterface $putawayRuleRepository,
        private readonly PutawayRuleFormDataRepositoryInterface $formDataRepository,
    ) {}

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
        return $this->putawayRuleRepository->create($data);
    }

    public function update(PutawayRule $rule, array $data): PutawayRule
    {
        $this->putawayRuleRepository->update($rule, $data);

        return $rule->fresh();
    }

    public function delete(PutawayRule $rule): void
    {
        $this->putawayRuleRepository->delete($rule);
    }

    public function syncForProduct(int $productId, int $warehouseId, ?int $locationId): void
    {
        $existing = $this->putawayRuleRepository->findByProductAndWarehouse($productId, $warehouseId);

        if ($existing) {
            $this->update($existing, ['location_id' => $locationId]);

            return;
        }

        $this->create([
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'category_id' => null,
            'location_id' => $locationId,
            'note' => null,
            'status' => ActiveStatus::Active,
        ]);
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
        $rule = PutawayRule::where('product_id', $productId)->first();
        if ($rule) {
            $this->delete($rule);
        }
    }

    public function syncForCategory(int $categoryId, int $warehouseId, ?int $locationId): void
    {
        $existing = $this->putawayRuleRepository->findByCategoryAndWarehouse($categoryId, $warehouseId);

        if ($existing) {
            $this->update($existing, ['location_id' => $locationId]);

            return;
        }

        $this->create([
            'warehouse_id' => $warehouseId,
            'product_id' => null,
            'category_id' => $categoryId,
            'location_id' => $locationId,
            'note' => null,
            'status' => ActiveStatus::Active,
        ]);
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
        $rule = PutawayRule::where('category_id', $categoryId)->first();
        if ($rule) {
            $this->delete($rule);
        }
    }
}
