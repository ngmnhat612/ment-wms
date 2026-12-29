<?php

namespace App\Services\Master;

use App\Models\Master\Uom;
use App\Repositories\Contracts\Master\UomRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class UomService
{
    use ChecksForeignKeyUsage;

    public function __construct(
        private readonly UomRepositoryInterface $uomRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
    ) {}

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->uomRepository->search($filters);
    }

    public function totalCount(): int
    {
        return $this->uomRepository->totalCount();
    }

    public function activeCount(): int
    {
        return $this->uomRepository->activeCount();
    }

    public function getActive(): Collection
    {
        return $this->uomRepository->allActive();
    }

    public function getAllIncludingInactive(): Collection
    {
        return $this->uomRepository->allOrdered();
    }

    public function create(array $data): Uom
    {
        $code = ! empty($data['code'])
            ? strtoupper(trim($data['code']))
            : $this->codeGeneratorService->generateCode('uoms', 'code', 'DVT', 4);

        return $this->uomRepository->create([
            'code' => $code,
            'name' => $data['name'],
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);
    }

    public function update(Uom $uom, array $data): Uom
    {
        $this->uomRepository->update($uom, [
            'code' => strtoupper(trim($data['code'])),
            'name' => $data['name'],
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);

        return $uom->fresh();
    }

    public function delete(Uom $uom): void
    {
        $this->guardNotInUse('uoms', 'id', $uom->id, 'Đơn vị tính', $uom->name);

        $this->uomRepository->delete($uom);
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->uomRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }
}
