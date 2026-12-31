<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\ReorderRule;
use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Master\ReorderRuleFormDataRepositoryInterface;
use App\Repositories\Contracts\Master\ReorderRuleRepositoryInterface;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class ReorderRuleService
{
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly ReorderRuleRepositoryInterface $reorderRuleRepository,
        private readonly ReorderRuleFormDataRepositoryInterface $formDataRepository,
        private readonly ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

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
        try {
            return $this->runMasterTransaction(function () use ($data) {
                if ($this->hasDatabase() && ! empty($data['product_id'])) {
                    $this->locks()->lockProducts([(int) $data['product_id']]);
                }

                return $this->reorderRuleRepository->create($data);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Quy tắc định mức Min-Max cho vật tư này tại kho đã tồn tại.');
            }

            throw $e;
        }
    }

    public function update(ReorderRule $rule, array $data, ?int $expectedVersion = null): ReorderRule
    {
        try {
            $this->runMasterTransaction(function () use ($rule, $data, $expectedVersion) {
                if ($this->hasDatabase()) {
                    $productIds = array_filter([$rule->product_id, $data['product_id'] ?? null]);
                    if ($productIds !== []) {
                        $this->locks()->lockProducts($productIds);
                    }
                }

                $locked = $this->lockAndAssertVersion(
                    $rule,
                    $expectedVersion,
                    'Quy tắc định mức vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );

                $this->reorderRuleRepository->update($rule, $data);
                $this->bumpLockVersion($locked);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Quy tắc định mức Min-Max cho vật tư này tại kho đã tồn tại.');
            }

            throw $e;
        }

        return $rule->fresh();
    }

    public function delete(ReorderRule $rule): void
    {
        $this->runMasterTransaction(function () use ($rule) {
            if ($this->hasDatabase() && $rule->exists && $rule->id) {
                $locked = ReorderRule::query()->whereKey($rule->id)->lockForUpdate()->first();
                if (! $locked) {
                    return;
                }
            }

            $this->reorderRuleRepository->delete($rule);
        });
    }

    public function syncForProduct(int $productId, int $warehouseId, int|float $minQty, int|float $maxQty): void
    {
        $this->runMasterTransaction(function () use ($productId, $warehouseId, $minQty, $maxQty) {
            if ($this->hasDatabase()) {
                $this->locks()->lockProducts([$productId]);
            }

            $existing = $this->reorderRuleRepository->findByProductAndWarehouse($productId, $warehouseId);

            if ($existing) {
                $locked = $this->lockAndAssertVersion($existing, null, 'Quy tắc định mức không còn tồn tại.');
                $this->reorderRuleRepository->update($existing, [
                    'min_qty' => $minQty,
                    'max_qty' => $maxQty,
                ]);
                $this->bumpLockVersion($locked);

                return;
            }

            if ((float) $minQty == 0.0 && (float) $maxQty == 0.0) {
                return;
            }

            try {
                $this->reorderRuleRepository->create([
                    'product_id' => $productId,
                    'warehouse_id' => $warehouseId,
                    'employee_id' => null,
                    'min_qty' => $minQty,
                    'max_qty' => $maxQty,
                    'note' => null,
                    'status' => ActiveStatus::Active,
                ]);
            } catch (Throwable $e) {
                if (! $this->isUniqueViolation($e)) {
                    throw $e;
                }

                $existing = $this->reorderRuleRepository->findByProductAndWarehouse($productId, $warehouseId);
                if ($existing) {
                    $locked = $this->lockAndAssertVersion($existing, null, 'Quy tắc định mức không còn tồn tại.');
                    $this->reorderRuleRepository->update($existing, [
                        'min_qty' => $minQty,
                        'max_qty' => $maxQty,
                    ]);
                    $this->bumpLockVersion($locked);
                }
            }
        });
    }

    public function syncForNewProduct(int $productId, int $warehouseId, int|float $minQty, int|float $maxQty): void
    {
        if ((float) $minQty == 0.0 && (float) $maxQty == 0.0) {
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
        return Warehouse::query()
            ->where('status', ActiveStatus::Active->value)
            ->orderBy('id')
            ->value('id')
            ?? Warehouse::query()->orderBy('id')->value('id')
            ?? throw new \RuntimeException('Chưa có kho nào trong hệ thống.');
    }
}
