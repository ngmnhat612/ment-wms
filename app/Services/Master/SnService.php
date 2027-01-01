<?php

namespace App\Services\Master;

use App\Models\Master\Sn;
use App\Repositories\Contracts\Master\SnLedgerRepositoryInterface;
use App\Repositories\Contracts\Master\SnRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class SnService
{
    use ChecksForeignKeyUsage;
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly SnRepositoryInterface $snRepository,
        private readonly SnLedgerRepositoryInterface $snLedgerRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
    ) {}

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->snRepository->search($filters);
    }

    public function getActive(): Collection
    {
        return $this->snRepository->allActive();
    }

    public function getLedgerForSn(int $snId, array $filters): LengthAwarePaginator
    {
        return $this->snLedgerRepository->searchBySn($snId, $filters);
    }

    public function getLineSerials(int $snId, string $direction, int $lineId): array
    {
        return $this->snLedgerRepository->getLineSerials($snId, $direction, $lineId);
    }

    public function create(array $data): Sn
    {
        try {
            return $this->runMasterTransaction(function () use ($data) {
                $code = ! empty($data['code'])
                    ? trim($data['code'])
                    : $this->codeGeneratorService->generateCode('sns', 'code', 'DA', 4);

                return $this->snRepository->create([
                    'code' => $code,
                    'name' => $data['name'],
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã dự án đã tồn tại.');
            }

            throw $e;
        }
    }

    public function update(Sn $sn, array $data, ?int $expectedVersion = null): Sn
    {
        try {
            $this->runMasterTransaction(function () use ($sn, $data, $expectedVersion) {
                $locked = $this->lockAndAssertVersion(
                    $sn,
                    $expectedVersion,
                    'Dự án vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );

                $target = $locked ?? $sn;
                $code = ! empty($data['code']) ? trim($data['code']) : $target->code;

                $this->snRepository->update($sn, [
                    'code' => $code,
                    'name' => $data['name'],
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
                $this->bumpLockVersion($locked);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã dự án đã tồn tại.');
            }

            throw $e;
        }

        return $sn->fresh();
    }

    public function delete(Sn $sn): void
    {
        try {
            $this->runMasterTransaction(function () use ($sn) {
                $locked = ($this->hasDatabase() && $sn->exists)
                    ? Sn::query()->whereKey($sn->id)->lockForUpdate()->first()
                    : null;
                if ($this->hasDatabase() && $sn->exists && ! $locked) {
                    return;
                }
                $target = $locked ?? $sn;

                $this->guardNotInUse('sns', 'id', $target->id, 'Dự án', $target->name);

                $this->snRepository->delete($sn);
            });
        } catch (Throwable $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException(
                    "Không thể xóa Dự án \"{$sn->name}\" vì đang được sử dụng. Vui lòng chuyển sang trạng thái Ngưng hoạt động thay vì xóa."
                );
            }

            throw $e;
        }
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->snRepository->codeExists(
            trim($code),
            $excludeId
        );
    }
}
