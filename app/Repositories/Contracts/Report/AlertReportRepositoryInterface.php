<?php

namespace App\Repositories\Contracts\Report;

use Illuminate\Support\Collection;

interface AlertReportRepositoryInterface
{
    public function belowMin(?int $warehouseId, array $categoryIds): Collection;

    public function stockedProducts(?int $warehouseId, array $categoryIds): Collection;

    public function stockedLotsExpiringBy(string $date, ?int $warehouseId, array $categoryIds): Collection;

    public function maxProductAlertDays(): int;

    public function warehouses(): Collection;

    public function categories(): Collection;

    public function categoryTreeIds(?int $categoryId): array;
}
