<?php

namespace App\Services\Master;

use App\Models\Master\Supplier;
use App\Repositories\Contracts\Master\SupplierRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class SupplierService
{
    use ChecksForeignKeyUsage;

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
    }

    public function update(Supplier $supplier, array $data): Supplier
    {
        $code = ! empty($data['code'])
            ? strtoupper(trim($data['code']))
            : $supplier->code;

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

        return $supplier->fresh();
    }

    public function delete(Supplier $supplier): void
    {
        $this->guardNotInUse('suppliers', 'id', $supplier->id, 'Nhà cung cấp', $supplier->name);

        $this->supplierRepository->delete($supplier);
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->supplierRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }
}
