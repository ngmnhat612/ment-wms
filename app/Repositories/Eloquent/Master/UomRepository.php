<?php

namespace App\Repositories\Eloquent\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Uom;
use App\Repositories\Contracts\Master\UomRepositoryInterface;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class UomRepository implements UomRepositoryInterface
{
    use TranslatesDatabaseExceptions;

    public function __construct(
        private readonly CodeGeneratorService $codeGeneratorService,
    ) {}

    public function search(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = Uom::query();

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        $sortable = ['code', 'name', 'note'];
        $sortBy = in_array($filters['sort'] ?? '', $sortable, true) ? $filters['sort'] : 'created_at';
        $sortDir = in_array($filters['dir'] ?? '', ['asc', 'desc'], true) ? $filters['dir'] : 'desc';

        return $query->orderBy($sortBy, $sortDir)->orderBy('id', $sortDir)->paginate($perPage)->withQueryString();
    }

    public function totalCount(): int
    {
        return Uom::count();
    }

    public function activeCount(): int
    {
        return Uom::where('status', ActiveStatus::Active->value)->count();
    }

    public function allActive(): Collection
    {
        return Uom::active()->orderBy('name')->get();
    }

    public function allOrdered(): Collection
    {
        return Uom::orderBy('name')->get();
    }

    public function create(array $data): Uom
    {
        return Uom::create($data);
    }

    public function update(Uom $uom, array $data): bool
    {
        return $uom->update($data);
    }

    public function delete(Uom $uom): bool
    {
        return $uom->delete();
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return Uom::where('code', $code)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->exists();
    }

    public function findOrCreateByName(string $name): Uom
    {
        $name = trim($name);

        return DB::transaction(function () use ($name): Uom {
            $existing = Uom::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            try {
                return Uom::create([
                    'code' => $this->codeGeneratorService->generateCode('uoms', 'code', 'DVT', 4),
                    'name' => $name,
                    'note' => null,
                    'status' => ActiveStatus::Active->value,
                    'lock_version' => 1,
                ]);
            } catch (Throwable $e) {
                if ($this->isUniqueViolation($e)) {
                    $existing = Uom::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
                    if ($existing) {
                        return $existing;
                    }
                }

                throw $e;
            }
        }, 3);
    }
}
