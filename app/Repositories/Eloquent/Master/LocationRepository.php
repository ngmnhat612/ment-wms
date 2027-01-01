<?php

namespace App\Repositories\Eloquent\Master;

use App\Enums\ActiveStatus;
use App\Enums\LocationType;
use App\Models\Master\Location;
use App\Models\Master\Warehouse;
use App\Repositories\Contracts\Master\LocationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class LocationRepository implements LocationRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = Location::with(['parent', 'warehouse'])
            ->where('type', LocationType::Internal->value);

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['warehouse_id'])) {
            $query->where('warehouse_id', $filters['warehouse_id']);
        }

        if (isset($filters['parent_id'])) {
            if ($filters['parent_id'] === 'root') {
                $query->whereNull('parent_id');
            } elseif ($filters['parent_id']) {
                $query->where('parent_id', $filters['parent_id']);
            }
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('locations.status', $filters['status']);
        }

        $sortReq = $filters['sort'] ?? '';
        $sortDir = in_array($filters['dir'] ?? '', ['asc', 'desc'], true) ? $filters['dir'] : 'desc';

        if ($sortReq === 'parent') {
            $query->orderBy(
                Location::from('locations as parent_loc')
                    ->select('parent_loc.code')
                    ->whereColumn('parent_loc.id', 'locations.parent_id')
                    ->limit(1),
                $sortDir
            );
        } elseif (in_array($sortReq, ['code', 'name', 'note'], true)) {
            $query->orderBy('locations.'.$sortReq, $sortDir);
        } else {
            $query->orderByDesc('locations.created_at');
        }

        return $query->orderBy('locations.id', $sortDir)->paginate($perPage)->withQueryString();
    }

    public function totalCount(): int
    {
        return Location::count();
    }

    public function activeCount(): int
    {
        return Location::where('status', ActiveStatus::Active->value)->count();
    }

    public function internalCount(): int
    {
        return Location::where('type', LocationType::Internal->value)->count();
    }

    public function getParentOptions(): Collection
    {
        $virtualRoots = Location::where('type', LocationType::Virtual->value)
            ->where('status', ActiveStatus::Active->value)
            ->orderBy('warehouse_id')
            ->orderBy('code')
            ->get();

        $internals = Location::where('type', LocationType::Internal->value)
            ->where('status', ActiveStatus::Active->value)
            ->orderBy('code')
            ->get();

        $byParent = $internals->groupBy(fn ($loc) => (string) ($loc->parent_id ?? ''));
        $ordered = collect();
        $visited = [];

        $visit = function ($parentId, int $depth) use (&$visit, $byParent, &$ordered, &$visited) {
            foreach ($byParent->get((string) ($parentId ?? ''), collect()) as $node) {
                if (isset($visited[$node->id])) {
                    continue;
                }
                $visited[$node->id] = true;
                $node->depth = $depth;
                $ordered->push($node);
                $visit($node->id, $depth + 1);
            }
        };

        foreach ($virtualRoots as $virtualRoot) {
            $virtualRoot->depth = 0;
            $ordered->push($virtualRoot);
            $visited[$virtualRoot->id] = true;
            $visit($virtualRoot->id, 1);
        }

        // Also include active internal locations whose parent is null or inactive/missing
        foreach ($internals as $node) {
            if (! isset($visited[$node->id])) {
                $visited[$node->id] = true;
                $node->depth = 0;
                $ordered->push($node);
                $visit($node->id, 1);
            }
        }

        return new Collection($ordered->all());
    }

    public function getActiveWarehouses(): Collection
    {
        return Warehouse::where('status', ActiveStatus::Active->value)
            ->orderBy('name')
            ->get();
    }

    public function allForTree(): Collection
    {
        return Location::with('children')
            ->orderBy('type')
            ->orderBy('code')
            ->get();
    }

    public function allOrdered(): Collection
    {
        return Location::orderBy('code')->get();
    }

    public function allInternalOrdered(): Collection
    {
        return Location::where('type', LocationType::Internal->value)
            ->orderBy('code')
            ->get();
    }

    public function internalByWarehouse(int $warehouseId): Collection
    {
        return Location::where('type', LocationType::Internal->value)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('code')
            ->get();
    }

    public function create(array $data): Location
    {
        return Location::create($data);
    }

    public function update(Location $location, array $data): bool
    {
        return $location->update($data);
    }

    public function delete(Location $location): bool
    {
        return $location->delete();
    }

    public function hasChildren(Location $location): bool
    {
        return $location->children()->exists();
    }

    public function isRootLocation(Location $location): bool
    {
        return $location->warehouseAsRoot()->exists();
    }

    public function getDescendantIds(Location $location): array
    {
        $rows = Location::query()
            ->whereNotNull('parent_id')
            ->get(['id', 'parent_id']);

        $childrenByParent = [];
        foreach ($rows as $row) {
            $childrenByParent[(int) $row->parent_id][] = (int) $row->id;
        }

        $visited = [$location->id => true];
        $queue = [$location->id];
        $descendants = [];

        while ($queue !== []) {
            $current = array_shift($queue);
            foreach ($childrenByParent[$current] ?? [] as $childId) {
                if (isset($visited[$childId])) {
                    continue;
                }
                $visited[$childId] = true;
                $descendants[] = $childId;
                $queue[] = $childId;
            }
        }

        return $descendants;
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return Location::where('code', $code)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->exists();
    }
}
