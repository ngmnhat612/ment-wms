<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\UomConversion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface UomConversionRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function totalCount(): int;

    public function activeCount(): int;

    public function activeUoms(): Collection;

    /**
     * Đã tồn tại quy đổi đúng chiều from → to chưa (tùy chọn bỏ qua 1 id khi sửa).
     */
    public function existsPair(int $fromUomId, int $toUomId, ?int $ignoreId = null): bool;

    public function create(array $data): UomConversion;

    public function update(UomConversion $uomConversion, array $data): UomConversion;

    public function delete(UomConversion $uomConversion): bool;
}