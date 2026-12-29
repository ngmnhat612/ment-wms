<?php

namespace App\Services\Master;

use App\Models\Master\Brand;
use App\Repositories\Contracts\Master\BrandRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class BrandService
{
    use ChecksForeignKeyUsage;

    public function __construct(
        private readonly BrandRepositoryInterface $brandRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
    ) {}

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->brandRepository->search($filters);
    }

    public function getActive(): Collection
    {
        return $this->brandRepository->allActive();
    }

    public function create(array $data): Brand
    {
        $code = ! empty($data['code'])
            ? strtoupper(trim($data['code']))
            : $this->codeGeneratorService->generateCode('brands', 'code', 'TH', 4);

        return $this->brandRepository->create([
            'code' => $code,
            'name' => $data['name'],
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);
    }

    public function update(Brand $brand, array $data): Brand
    {
        $this->brandRepository->update($brand, [
            'code' => strtoupper(trim($data['code'])),
            'name' => $data['name'],
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);

        return $brand->fresh();
    }

    public function delete(Brand $brand): void
    {
        $this->guardNotInUse('brands', 'id', $brand->id, 'Thương hiệu', $brand->name);

        $this->brandRepository->delete($brand);
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->brandRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }
}
