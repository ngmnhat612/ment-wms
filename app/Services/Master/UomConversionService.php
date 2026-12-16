<?php

namespace App\Services\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\UomConversion;
use App\Repositories\Contracts\Master\UomConversionRepositoryInterface;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class UomConversionService
{
    public function __construct(
        private readonly UomConversionRepositoryInterface $uomConversionRepository,
    ) {}

    // ===== READ =====

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->uomConversionRepository->search($filters);
    }

    public function totalCount(): int
    {
        return $this->uomConversionRepository->totalCount();
    }

    public function activeCount(): int
    {
        return $this->uomConversionRepository->activeCount();
    }

    public function activeUoms(): Collection
    {
        return $this->uomConversionRepository->activeUoms();
    }

    /**
     * Danh sách ĐVT cho dropdown: các ĐVT đang hoạt động, cộng thêm các ĐVT
     * (kể cả đã ngưng) đang được dùng bởi những dòng quy đổi trong trang hiện tại,
     * để mở form Sửa vẫn chọn lại đúng đơn vị cũ.
     */
    public function uomOptions(iterable $conversions): Collection
    {
        $options = $this->uomConversionRepository->activeUoms();

        $extra = collect($conversions)
            ->flatMap(fn (UomConversion $c) => [$c->fromUom, $c->toUom])
            ->filter(fn ($uom) => $uom !== null && $uom->status !== ActiveStatus::Active)
            ->unique('id');

        return $options->concat($extra)->sortBy('name')->values();
    }

    // ===== WRITE =====

    /**
     * @throws DomainException khi nguồn = đích, hoặc cặp đơn vị đã có quy đổi (thuận hoặc ngược).
     */
    public function create(array $data): UomConversion
    {
        return DB::transaction(function () use ($data) {
            $this->assertPairAvailable((int) $data['from_uom_id'], (int) $data['to_uom_id']);

            return $this->uomConversionRepository->create($data);
        });
    }

    /**
     * @throws DomainException khi nguồn = đích, hoặc cặp đơn vị đã có quy đổi (thuận hoặc ngược).
     */
    public function update(UomConversion $uomConversion, array $data): UomConversion
    {
        return DB::transaction(function () use ($uomConversion, $data) {
            $this->assertPairAvailable(
                (int) $data['from_uom_id'],
                (int) $data['to_uom_id'],
                $uomConversion->id,
            );

            return $this->uomConversionRepository->update($uomConversion, $data);
        });
    }

    /**
     * Xóa cứng, giống các master data khác. Không bảng nào tham chiếu uom_conversions.
     */
    public function delete(UomConversion $uomConversion): bool
    {
        return $this->uomConversionRepository->delete($uomConversion);
    }

    // ===== RULES =====

    /**
     * Mỗi cặp đơn vị chỉ có 1 quy đổi. Chiều ngược được UomConversion::convert()
     * tự suy ra (đích → nguồn = 1 / hệ số) nên không cho tạo thêm để tránh mâu thuẫn.
     */
    private function assertPairAvailable(int $fromUomId, int $toUomId, ?int $ignoreId = null): void
    {
        if ($fromUomId === $toUomId) {
            throw new DomainException('Đơn vị nguồn và đích không được giống nhau.');
        }

        if ($this->uomConversionRepository->existsPair($fromUomId, $toUomId, $ignoreId)) {
            throw new DomainException('Quy đổi giữa hai đơn vị này đã tồn tại.');
        }

        if ($this->uomConversionRepository->existsPair($toUomId, $fromUomId, $ignoreId)) {
            throw new DomainException(
                'Đã có quy đổi theo chiều ngược lại (đích → nguồn). '
                . 'Hệ thống tự suy ra chiều ngược nên không cần tạo thêm; hãy sửa quy đổi hiện có.'
            );
        }
    }
}
