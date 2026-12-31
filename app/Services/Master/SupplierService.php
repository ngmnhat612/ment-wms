<?php

namespace App\Services\Master;

use App\Models\Master\Supplier;
use App\Repositories\Contracts\Master\SupplierRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\RunsMasterTransaction;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Throwable;

class SupplierService
{
    use ChecksForeignKeyUsage;
    use RunsMasterTransaction;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly SupplierRepositoryInterface $supplierRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
    ) {}

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->supplierRepository->search($filters);
    }

    public function totalCount(): int
    {
        return $this->supplierRepository->totalCount();
    }

    public function activeCount(): int
    {
        return $this->supplierRepository->activeCount();
    }

    public function create(array $data): Supplier
    {
        try {
            return $this->runMasterTransaction(function () use ($data) {
                $code = ! empty($data['code'])
                    ? strtoupper(trim($data['code']))
                    : $this->codeGeneratorService->generateCode('suppliers', 'code', 'NCC', 4);

                return $this->supplierRepository->create([
                    'code' => $code,
                    'name' => $data['name'],
                    'tax_code' => $data['tax_code'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'email' => $data['email'] ?? null,
                    'address' => $data['address'] ?? null,
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã nhà cung cấp đã tồn tại.');
            }

            throw $e;
        }
    }

    public function update(Supplier $supplier, array $data, ?int $expectedVersion = null): Supplier
    {
        try {
            $this->runMasterTransaction(function () use ($supplier, $data, $expectedVersion) {
                $locked = $this->lockAndAssertVersion(
                    $supplier,
                    $expectedVersion,
                    'Nhà cung cấp vừa được người khác cập nhật. Vui lòng tải lại trang và thử lại.'
                );
                $target = $locked ?? $supplier;

                $code = ! empty($data['code'])
                    ? strtoupper(trim($data['code']))
                    : $target->code;

                $this->supplierRepository->update($supplier, [
                    'code' => $code,
                    'name' => $data['name'],
                    'tax_code' => $data['tax_code'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'email' => $data['email'] ?? null,
                    'address' => $data['address'] ?? null,
                    'note' => $data['note'] ?? null,
                    'status' => $data['status'],
                ]);
                $this->bumpLockVersion($locked);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \RuntimeException('Mã nhà cung cấp đã tồn tại.');
            }

            throw $e;
        }

        return $supplier->fresh();
    }

    public function delete(Supplier $supplier): void
    {
        try {
            $this->runMasterTransaction(function () use ($supplier) {
                $locked = ($this->hasDatabase() && $supplier->exists)
                    ? Supplier::query()->whereKey($supplier->id)->lockForUpdate()->first()
                    : null;
                if ($this->hasDatabase() && $supplier->exists && ! $locked) {
                    return;
                }
                $target = $locked ?? $supplier;

                $this->guardNotInUse('suppliers', 'id', $target->id, 'Nhà cung cấp', $target->name);

                $this->supplierRepository->delete($supplier);
            });
        } catch (Throwable $e) {
            if ($this->isForeignKeyViolation($e)) {
                throw new \RuntimeException(
                    "Không thể xóa Nhà cung cấp \"{$supplier->name}\" vì đang được sử dụng. Vui lòng chuyển sang trạng thái Ngưng hoạt động thay vì xóa."
                );
            }

            throw $e;
        }
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->supplierRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }
}
