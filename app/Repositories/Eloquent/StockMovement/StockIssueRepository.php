<?php

namespace App\Repositories\Eloquent\StockMovement;

use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockIssueDetail;
use App\Models\StockMovement\StockIssueLine;
use App\Repositories\Contracts\StockMovement\StockIssueRepositoryInterface;
use App\Services\Concurrency\SequenceGenerator;
use Illuminate\Support\Collection;

class StockIssueRepository implements StockIssueRepositoryInterface
{
    public function findWithDetails(int $id): ?StockIssue
    {
        return StockIssue::with([
            'createdBy.employee', 'approvedBy.employee', 'stockOutRequest',
            'lines.product.uom', 'lines.product.category',
            'lines.uom', 'lines.sn',
            'lines.details.location', 'lines.details.lot',
            'lines.details.serial', 'lines.details.receiver',
        ])->find($id);
    }

    public function lockForUpdate(int $id): ?StockIssue
    {
        return StockIssue::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function create(array $headerData): StockIssue
    {
        return StockIssue::create($headerData);
    }

    public function update(StockIssue $issue, array $headerData): StockIssue
    {
        $issue->update($headerData);

        return $issue->fresh();
    }

    public function replaceDetails(StockIssue $issue, array $lineRows): void
    {
        $issue->lines()->delete();

        foreach ($lineRows as $line) {
            $detailRows = $line['details'] ?? [];
            unset($line['details']);

            $line['stock_issue_id'] = $issue->id;
            $createdLine = StockIssueLine::create($line);

            foreach ($detailRows as $detail) {
                $detail['stock_issue_line_id'] = $createdLine->id;
                StockIssueDetail::create($detail);
            }
        }
    }

    public function countByStatus(int $status): int
    {
        return StockIssue::where('status', $status)->count();
    }

    public function generateCode(): string
    {
        $prefix = 'XK-'.now()->format('Ym').'-';
        $seq = app(SequenceGenerator::class)->next(
            "stock_issue:{$prefix}",
            function () use ($prefix): int {
                $last = StockIssue::where('code', 'like', $prefix.'%')
                    ->orderByDesc('code')
                    ->value('code');

                return $last ? (int) substr((string) $last, -4) : 0;
            }
        );

        return $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    public function allForMovementList(array $filters): Collection
    {
        $query = StockIssue::query()
            ->with(['createdBy.employee', 'approvedBy.employee', 'stockOutRequest']);

        $this->applyFilters($query, $filters);

        return $query->orderByDesc('created_at')->get();
    }

    private function applyFilters($query, array $filters): void
    {
        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhereHas('stockOutRequest', function ($r) use ($search) {
                        $r->where('code', 'like', "%{$search}%");
                    });
            });
        }

        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['date_from'])) {
            $query->where('issue_date', '>=', $filters['date_from']);
        }

        if (! empty($filters['date_to'])) {
            $query->where('issue_date', '<=', $filters['date_to']);
        }
    }

    public function updateDetailActualQty(StockIssueDetail $detail, float $qty): void
    {
        $detail->update(['actual_qty' => $qty]);
    }

    public function totalCount(): int
    {
        return StockIssue::count();
    }
}
