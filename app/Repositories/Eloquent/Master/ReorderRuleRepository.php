<?php

namespace App\Repositories\Eloquent\Master;

use App\Enums\ActiveStatus;
use App\Models\Master\Employee;
use App\Models\Master\Product;
use App\Models\Master\ReorderRule;
use App\Repositories\Contracts\Master\ReorderRuleRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ReorderRuleRepository implements ReorderRuleRepositoryInterface
{
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = ReorderRule::with(['product', 'warehouse', 'employee']);

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->whereHas('product', fn($p) =>
                    $p->where('code', 'like', "%{$search}%")
                      ->orWhere('name', 'like', "%{$search}%")
                )->orWhereHas('warehouse', fn($w) =>
                    $w->where('name', 'like', "%{$search}%")
                      ->orWhere('code', 'like', "%{$search}%")
                );
            });
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('reorder_rules.status', $filters['status']);
        }

        $sortReq = $filters['sort'] ?? '';
        $sortDir = in_array($filters['dir'] ?? '', ['asc', 'desc'], true) ? $filters['dir'] : 'desc';

        if ($sortReq === 'code') {
            $query->orderBy(
                Product::select('code')->whereColumn('products.id', 'reorder_rules.product_id'),
                $sortDir
            );
        } elseif ($sortReq === 'product_name') {
            $query->orderBy(
                Product::select('name')->whereColumn('products.id', 'reorder_rules.product_id'),
                $sortDir
            );
        } elseif ($sortReq === 'employee') {
            $query->orderBy(
                Employee::select('name')->whereColumn('employees.id', 'reorder_rules.employee_id'),
                $sortDir
            );
        } else {
            $sortable = ['min_qty', 'max_qty', 'note'];
            $sortBy   = in_array($sortReq, $sortable, true) ? $sortReq : 'created_at';
            $query->orderBy($sortBy, $sortDir);
        }

        return $query->orderBy('reorder_rules.id', $sortDir)->paginate($perPage)->withQueryString();
    }

    public function totalCount(): int
    {
        return ReorderRule::count();
    }

    public function activeCount(): int
    {
        return ReorderRule::where('status', ActiveStatus::Active->value)->count();
    }

    public function create(array $data): ReorderRule
    {
        return ReorderRule::create($data);
    }

    public function update(ReorderRule $rule, array $data): bool
    {
        return $rule->update($data);
    }

    public function delete(ReorderRule $rule): bool
    {
        return $rule->delete();
    }

    public function findByProductAndWarehouse(int $productId, int $warehouseId): ?ReorderRule
    {
        return ReorderRule::where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->first();
    }

    public function deleteByProduct(int $productId): void
    {
        // Xóa từng model để phát sự kiện ghi nhật ký.
        ReorderRule::where('product_id', $productId)->get()->each->delete();
    }
}
