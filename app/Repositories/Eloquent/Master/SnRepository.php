<?php

namespace App\Repositories\Eloquent\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Sn;
use App\Repositories\Contracts\Master\SnRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class SnRepository implements SnRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = Sn::query();

        if (!empty($filters['search'])) {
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
        $sortBy   = in_array($filters['sort'] ?? '', $sortable, true) ? $filters['sort'] : 'created_at';
        $sortDir  = in_array($filters['dir'] ?? '', ['asc', 'desc'], true) ? $filters['dir'] : 'desc';

        return $query->orderBy($sortBy, $sortDir)->orderBy('id', $sortDir)->paginate($perPage)->withQueryString();
    }

    public function allActive(): Collection
    {
        return Sn::active()->orderBy('name')->get();
    }

    public function create(array $data): Sn
    {
        return Sn::create($data);
    }

    public function update(Sn $sn, array $data): bool
    {
        return $sn->update($data);
    }

    public function delete(Sn $sn): bool
    {
        return $sn->delete();
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return Sn::where('code', $code)
            ->when($excludeId, fn($q) => $q->where('id', '!=', $excludeId))
            ->exists();
    }
}
