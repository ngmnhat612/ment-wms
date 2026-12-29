<?php

namespace App\Services\Master;

use App\Models\Master\Sn;
use App\Repositories\Contracts\Master\SnLedgerRepositoryInterface;
use App\Repositories\Contracts\Master\SnRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class SnService
{
    use ChecksForeignKeyUsage;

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
        $code = ! empty($data['code'])
            ? trim($data['code'])
            : $this->codeGeneratorService->generateCode('sns', 'code', 'DA', 4);

        return $this->snRepository->create([
            'code' => $code,
            'name' => $data['name'],
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);
    }

    public function update(Sn $sn, array $data): Sn
    {
        $this->snRepository->update($sn, [
            'code' => trim($data['code']),
            'name' => $data['name'],
            'note' => $data['note'] ?? null,
            'status' => $data['status'],
        ]);

        return $sn->fresh();
    }

    public function delete(Sn $sn): void
    {
        $this->guardNotInUse('sns', 'id', $sn->id, 'Dự án', $sn->name);

        $this->snRepository->delete($sn);
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->snRepository->codeExists(
            trim($code),
            $excludeId
        );
    }
}
