<?php

namespace App\Services\Master;

use App\Models\Master\Brand;
use App\Repositories\Contracts\Master\BrandRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class BrandService
{
    use ChecksForeignKeyUsage;
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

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
        try {
            return $this->runMasterTransaction(function () use ($data) {
                $code = ! empty($data['code'])
                    ? strtoupper(trim($data['code']))
                    : $this->codeGeneratorService->generateCode('brands', 'code', 'TH', 4);

                return $this->brandRepository->create([
                    'code' => $code,
                    'name' => $data['name'],
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã thương hiệu đã tồn tại.');
            }

            throw $e;
        }
    }

    public function update(Brand $brand, array $data, ?int $expectedVersion = null): Brand
    {
        try {
            $this->runMasterTransaction(function () use ($brand, $data, $expectedVersion) {
                $locked = $this->lockAndAssertVersion(
                    $brand,
                    $expectedVersion,
                    'Thương hiệu vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );

                $this->brandRepository->update($brand, [
                    'code' => strtoupper(trim($data['code'])),
                    'name' => $data['name'],
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
                $this->bumpLockVersion($locked);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã thương hiệu đã tồn tại.');
            }

            throw $e;
        }

        return $brand->fresh();
    }

    public function delete(Brand $brand): void
    {
        try {
            $this->runMasterTransaction(function () use ($brand) {
                $locked = ($this->hasDatabase() && $brand->exists)
                    ? Brand::query()->whereKey($brand->id)->lockForUpdate()->first()
                    : null;
                if ($this->hasDatabase() && $brand->exists && ! $locked) {
                    return;
                }
                $target = $locked ?? $brand;

                $this->guardNotInUse('brands', 'id', $target->id, 'Thương hiệu', $target->name);

                $this->brandRepository->delete($brand);
            });
        } catch (Throwable $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException(
                    "Không thể xóa Thương hiệu \"{$brand->name}\" vì đang được sử dụng. Vui lòng chuyển sang trạng thái Ngưng hoạt động thay vì xóa."
                );
            }

            throw $e;
        }
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->brandRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }
}
