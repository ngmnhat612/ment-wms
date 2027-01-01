<?php

namespace App\Repositories\Eloquent\StockRequest;

use App\Models\StockRequest\StockInRequest;
use App\Models\StockRequest\StockInRequestDetail;
use App\Repositories\Contracts\StockRequest\StockInRequestRepositoryInterface;
use App\Services\Concurrency\SequenceGenerator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class StockInRequestRepository implements StockInRequestRepositoryInterface
{
    public function paginate(array $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = StockInRequest::query()
            ->with(['warehouse', 'createdBy.employee'])
            ->withCount('details');

        $this->applyFilters($query, $filters);

        return $query->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findWithDetails(int $id): ?StockInRequest
    {
        return StockInRequest::with([
            'warehouse', 'createdBy',
            'details.qcEmployee', 'details.requester',
        ])->find($id);
    }

    public function lockForUpdate(int $id): ?StockInRequest
    {
        return StockInRequest::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function create(array $headerData): StockInRequest
    {
        return StockInRequest::create($headerData);
    }

    public function update(StockInRequest $stockInRequest, array $headerData): StockInRequest
    {
        $stockInRequest->update($headerData);

        return $stockInRequest->fresh();
    }

    public function delete(StockInRequest $stockInRequest): bool
    {
        return (bool) $stockInRequest->delete();
    }

    public function replaceDetails(StockInRequest $stockInRequest, array $detailRows): void
    {
        $stockInRequest->details()->delete();

        foreach ($detailRows as $detail) {
            $detail['stock_in_request_id'] = $stockInRequest->id;
            StockInRequestDetail::create($detail);
        }
    }

    public function countByStatus(int $status): int
    {
        return StockInRequest::where('status', $status)->count();
    }

    public function generateCode(): string
    {
        $prefix = 'YCN-'.now()->format('Ym').'-';
        $seq = app(SequenceGenerator::class)->next(
            "stock_in_request:{$prefix}",
            function () use ($prefix): int {
                $last = StockInRequest::where('code', 'like', $prefix.'%')
                    ->orderByDesc('code')
                    ->value('code');

                return $last ? (int) substr((string) $last, -4) : 0;
            }
        );

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function allForMovementList(array $filters): Collection
    {
        $query = StockInRequest::query()
            ->with(['warehouse', 'createdBy.employee']);

        $this->applyFilters($query, $filters);

        return $query->orderByDesc('created_at')->get();
    }

    public function totalCount(): int
    {
        return StockInRequest::count();
    }

    private function applyFilters($query, array $filters): void
    {
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where('code', 'like', "%{$search}%");
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['date_from'])) {
            try {
                $query->where('created_at', '>=', Carbon::parse($filters['date_from'])->startOfDay()->format('Y-m-d H:i:s'));
            } catch (\Throwable) {
            }
        }

        if (! empty($filters['date_to'])) {
            try {
                $query->where('created_at', '<', Carbon::parse($filters['date_to'])->addDay()->startOfDay()->format('Y-m-d H:i:s'));
            } catch (\Throwable) {
            }
        }
    }
}
