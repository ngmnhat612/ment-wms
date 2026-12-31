<?php

namespace App\Services\Master;

use App\Models\Master\Uom;
use App\Repositories\Contracts\Master\UomRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class UomService
{
    use ChecksForeignKeyUsage;
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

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
        try {
            return $this->runMasterTransaction(function () use ($data) {
                $code = ! empty($data['code'])
                    ? strtoupper(trim($data['code']))
                    : $this->codeGeneratorService->generateCode('uoms', 'code', 'DVT', 4);

                return $this->uomRepository->create([
                    'code' => $code,
                    'name' => trim($data['name']),
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã hoặc tên đơn vị tính đã tồn tại.');
            }

            throw $e;
        }
    }

    public function update(Uom $uom, array $data, ?int $expectedVersion = null): Uom
    {
        try {
            $this->runMasterTransaction(function () use ($uom, $data, $expectedVersion) {
                $locked = $this->lockAndAssertVersion(
                    $uom,
                    $expectedVersion,
                    'Đơn vị tính vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );

                $this->uomRepository->update($uom, [
                    'code' => strtoupper(trim($data['code'])),
                    'name' => trim($data['name']),
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
                $this->bumpLockVersion($locked);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã hoặc tên đơn vị tính đã tồn tại.');
            }

            throw $e;
        }

        return $uom->fresh();
    }

    public function delete(Uom $uom): void
    {
        try {
            $this->runMasterTransaction(function () use ($uom) {
                $locked = ($this->hasDatabase() && $uom->exists)
                    ? Uom::query()->whereKey($uom->id)->lockForUpdate()->first()
                    : null;
                if ($this->hasDatabase() && $uom->exists && ! $locked) {
                    return;
                }
                $target = $locked ?? $uom;

                $this->guardNotInUse('uoms', 'id', $target->id, 'Đơn vị tính', $target->name);

                $this->uomRepository->delete($uom);
            });
        } catch (Throwable $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException(
                    "Không thể xóa Đơn vị tính \"{$uom->name}\" vì đang được sử dụng. Vui lòng chuyển sang trạng thái Ngưng hoạt động thay vì xóa."
                );
            }

            throw $e;
        }
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->uomRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }
}
