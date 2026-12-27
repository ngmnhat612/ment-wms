<?php

namespace App\Repositories\Eloquent\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Category;
use App\Models\Master\PutawayRule;
use App\Repositories\Contracts\Master\CategoryRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class CategoryRepository implements CategoryRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = Category::with(['parent', 'putawayRule.destinationLocation']);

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
        $sortReq  = $filters['sort'] ?? '';
        $sortDir  = in_array($filters['dir'] ?? '', ['asc', 'desc'], true) ? $filters['dir'] : 'desc';

        if ($sortReq === 'location') {
            $query->orderBy(
                PutawayRule::select('locations.code')
                    ->join('locations', 'locations.id', '=', 'putaway_rules.location_id')
                    ->whereColumn('putaway_rules.category_id', 'categories.id')
                    ->limit(1),
                $sortDir
            );
        } else {
            $sortBy = in_array($sortReq, $sortable, true) ? $sortReq : 'created_at';
            $query->orderBy($sortBy, $sortDir);
        }

        return $query->orderBy('id', $sortDir)->paginate($perPage)->withQueryString();
    }

    public function totalCount(): int
    {
        return Category::count();
    }

    public function activeCount(): int
    {
        return Category::where('status', ActiveStatus::Active->value)->count();
    }

    public function allActive(): Collection
    {
        return Category::active()->orderBy('name')->get();
    }

    public function allOrdered(): Collection
    {
        return Category::orderBy('name')->get();
    }

    public function getParentOptions(): Collection
    {
        return Category::where('status', ActiveStatus::Active->value)
            ->orderBy('name')
            ->get();
    }

    public function create(array $data): Category
    {
        return Category::create($data);
    }

    public function update(Category $category, array $data): bool
    {
        return $category->update($data);
    }

    public function delete(Category $category): bool
    {
        return $category->delete();
    }

    public function hasChildren(Category $category): bool
    {
        return $category->children()->exists();
    }

    public function getDescendantIds(Category $category): array
    {
        $ids      = [];
        $children = $category->children()->select('id')->get();

        foreach ($children as $child) {
            $ids[] = $child->id;
            // Load đệ quy: eager-load children của child để tránh N+1
            $childFull = Category::with('children')->find($child->id);
            if ($childFull) {
                $ids = array_merge($ids, $this->getDescendantIds($childFull));
            }
        }

        return $ids;
    }

    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return Category::where('code', $code)
            ->when($excludeId, fn($q) => $q->where('id', '!=', $excludeId))
            ->exists();
    }
}
