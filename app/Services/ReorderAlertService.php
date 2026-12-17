<?php

namespace App\Services;

use App\Repositories\Contracts\Report\AlertReportRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ReorderAlertService
{
    public function __construct(
        private readonly AlertReportRepositoryInterface $repository,
    ) {}

    public function belowMin(array $filters = []): Collection
    {
        return $this->repository
            ->belowMin($this->warehouseId($filters), $this->categoryIds($filters))
            ->each(fn ($row) => $row->shortage = (float) $row->min_qty - (float) $row->qty)
            ->values();
    }

    /** Vật tư còn tồn và không xuất kho từ $days ngày trở lên. */
    public function slowMoving(array $filters = []): Collection
    {
        $days = (int) ($filters['days'] ?? config('reports.slow_moving_days'));

        return $this->repository
            ->stockedProducts($this->warehouseId($filters), $this->categoryIds($filters))
            ->each(function ($row) {
                // Chưa từng xuất thì tính từ lần nhập đầu tiên.
                $since = $row->last_issue_at ?? $row->first_receipt_at ?? $row->stocked_at;
                $row->idle_days = $since ? $this->daysBetween(Carbon::parse($since), Carbon::today()) : 0;
            })
            ->filter(fn ($row) => $row->idle_days >= $days)
            ->sortByDesc('idle_days')
            ->values();
    }

    /**
     * Lô còn tồn đã hết hạn hoặc sắp hết hạn.
     * Ngưỡng: số ngày người dùng nhập → products.alert_before_expiry → cấu hình.
     */
    public function nearExpiry(array $filters = []): Collection
    {
        $override = isset($filters['days']) ? (int) $filters['days'] : null;
        $default = (int) config('reports.near_expiry_days');
        $maxDays = $override ?? max($default, $this->repository->maxProductAlertDays());

        return $this->repository
            ->stockedLotsExpiringBy(
                Carbon::today()->addDays($maxDays)->toDateString(),
                $this->warehouseId($filters),
                $this->categoryIds($filters),
            )
            ->each(function ($row) use ($override, $default) {
                $row->threshold_days = $override ?? (int) ($row->alert_before_expiry ?? $default);
                $row->days_left = $this->daysBetween(Carbon::today(), Carbon::parse($row->expiry_date));
            })
            ->filter(fn ($row) => $row->days_left <= $row->threshold_days)
            ->sortBy('days_left')
            ->values();
    }

    public function filterOptions(): array
    {
        return [
            'warehouses' => $this->repository->warehouses(),
            'categories' => $this->repository->categories(),
        ];
    }

    private function daysBetween(Carbon $from, Carbon $to): int
    {
        return (int) round($from->startOfDay()->diffInDays($to->startOfDay(), false));
    }

    private function warehouseId(array $filters): ?int
    {
        return empty($filters['warehouse_id']) ? null : (int) $filters['warehouse_id'];
    }

    /** Danh mục được chọn cùng toàn bộ danh mục con. */
    private function categoryIds(array $filters): array
    {
        if (empty($filters['category_id'])) {
            return [];
        }

        $children = $this->repository->categories()->groupBy('parent_id');
        $ids = [];
        $queue = [(int) $filters['category_id']];

        while ($queue) {
            $id = array_shift($queue);

            if (in_array($id, $ids, true)) {
                continue;
            }

            $ids[] = $id;

            foreach ($children->get($id, []) as $child) {
                $queue[] = (int) $child->id;
            }
        }

        return $ids;
    }
}
