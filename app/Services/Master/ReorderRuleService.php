<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\ReorderRule;
use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Master\ReorderRuleFormDataRepositoryInterface;
use App\Repositories\Contracts\Master\ReorderRuleRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class ReorderRuleService
{
    private ?int $defaultWarehouseId = null;

    public function __construct(
        private readonly ReorderRuleRepositoryInterface $reorderRuleRepository,
        private readonly ReorderRuleFormDataRepositoryInterface $formDataRepository,
    ) {}

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->reorderRuleRepository->search($filters);
    }

    public function totalCount(): int
    {
        return $this->reorderRuleRepository->totalCount();
    }

    public function activeCount(): int
    {
        return $this->reorderRuleRepository->activeCount();
    }

    public function activeProducts(): Collection
    {
        return $this->formDataRepository->activeProducts();
    }

    public function allProducts(): Collection
    {
        return $this->formDataRepository->allProducts();
    }

    public function activeNonAdminEmployees(): Collection
    {
        return $this->formDataRepository->activeNonAdminEmployees();
    }

    public function allNonAdminEmployees(): Collection
    {
        return $this->formDataRepository->allNonAdminEmployees();
    }

    public function defaultWarehouse(): ?Warehouse
    {
        return $this->formDataRepository->defaultWarehouse();
    }

    public function create(array $data): ReorderRule
    {
        return $this->reorderRuleRepository->create($data);
    }

    public function update(ReorderRule $rule, array $data): ReorderRule
    {
        $this->reorderRuleRepository->update($rule, $data);

        return $rule->fresh();
    }

    public function delete(ReorderRule $rule): void
    {
        $this->reorderRuleRepository->delete($rule);
    }

    public function syncForProduct(int $productId, int $warehouseId, int $minQty, int $maxQty): void
    {
        $existing = $this->reorderRuleRepository->findByProductAndWarehouse($productId, $warehouseId);

        if ($existing) {
            $this->update($existing, [
                'min_qty' => $minQty,
                'max_qty' => $maxQty,
            ]);

            return;
        }

        $this->create([
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'employee_id' => null,
            'min_qty' => $minQty,
            'max_qty' => $maxQty,
            'note' => null,
            'status' => ActiveStatus::Active,
        ]);
    }

    public function syncForNewProduct(int $productId, int $warehouseId, int $minQty, int $maxQty): void
    {
        if ($minQty === 0 && $maxQty === 0) {
            return;
        }

        $this->syncForProduct($productId, $warehouseId, $minQty, $maxQty);
    }

    public function deleteForProduct(int $productId): void
    {
        $this->reorderRuleRepository->deleteByProduct($productId);
    }

    public function defaultWarehouseId(): int
    {
        if ($this->defaultWarehouseId === null) {
            $this->defaultWarehouseId = Warehouse::query()->value('id')
                ?? throw new \RuntimeException('Chưa có kho nào trong hệ thống.');
        }

        return $this->defaultWarehouseId;
    }
}
