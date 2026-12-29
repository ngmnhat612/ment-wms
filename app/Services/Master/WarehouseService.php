<?php

namespace App\Services\Master;

use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Master\EmployeeRepositoryInterface;
use App\Repositories\Contracts\Master\LocationRepositoryInterface;
use App\Repositories\Contracts\Master\WarehouseRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class WarehouseService
{
    use ChecksForeignKeyUsage;

    public function __construct(
        private readonly WarehouseRepositoryInterface $warehouseRepository,
        private readonly EmployeeRepositoryInterface $employeeRepository,
        private readonly CodeGeneratorService $codeGeneratorService,
        private readonly LocationRepositoryInterface $locationRepository,
    ) {}

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->warehouseRepository->search($filters);
    }

    public function totalCount(): int
    {
        return $this->warehouseRepository->totalCount();
    }

    public function activeCount(): int
    {
        return $this->warehouseRepository->activeCount();
    }

    public function getActive(): Collection
    {
        return $this->warehouseRepository->allActive();
    }

    public function activeEmployees(): Collection
    {
        return $this->employeeRepository->allActive();
    }

    public function create(array $data): Warehouse
    {
        $code = ! empty($data['code'])
            ? strtoupper(trim($data['code']))
            : $this->generateWarehouseCode();

        if ($this->locationRepository->codeExists('VIR-'.$code)) {
            throw new \RuntimeException(
                "Không dùng được mã kho \"{$code}\" vì mã vị trí gốc \"VIR-{$code}\" đã tồn tại."
            );
        }

        return DB::transaction(function () use ($data, $code) {
            $warehouse = $this->warehouseRepository->create([
                'code' => $code,
                'name' => $data['name'],
                'manager_id' => $data['manager_id'],
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'note' => $data['note'] ?? null,
                'status' => $data['status'],
            ]);

            $rootLocation = $warehouse->locations()->create([
                'code' => 'VIR-'.$warehouse->code,
                'name' => $warehouse->name,
                'type' => 2,
                'status' => 1,
            ]);

            $warehouse->update(['root_location_id' => $rootLocation->id]);

            return $warehouse->fresh();
        });
    }

    private function generateWarehouseCode(): string
    {
        $code = $this->codeGeneratorService->generateCode('warehouses', 'code', 'K', 4);

        while ($this->locationRepository->codeExists('VIR-'.$code)) {
            $code = 'K'.str_pad((int) substr($code, 1) + 1, 4, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    public function update(Warehouse $warehouse, array $data): Warehouse
    {
        $this->warehouseRepository->update($warehouse, [
            'name' => $data['name'],
            'manager_id' => $data['manager_id'],
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);

        return $warehouse->fresh();
    }

    public function delete(Warehouse $warehouse): void
    {
        if ($warehouse->hasChildren()) {
            throw new \RuntimeException(
                "Không thể xóa kho \"{$warehouse->name}\" vì có kho con."
            );
        }

        $this->guardNotInUse('warehouses', 'id', $warehouse->id, 'Kho', $warehouse->name);

        $this->warehouseRepository->delete($warehouse);
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->warehouseRepository->codeExists(
            strtoupper(trim($code)),
            $excludeId
        );
    }
}
