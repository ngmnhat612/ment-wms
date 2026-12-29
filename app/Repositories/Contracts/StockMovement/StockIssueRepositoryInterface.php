<?php

namespace App\Repositories\Contracts\StockMovement;

use App\Models\StockMovement\StockIssue;
use App\Models\StockMovement\StockIssueDetail;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface StockIssueRepositoryInterface
{
    public function paginate(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function findWithDetails(int $id): ?StockIssue;

    public function lockForUpdate(int $id): ?StockIssue;

    public function create(array $headerData): StockIssue;

    public function update(StockIssue $issue, array $headerData): StockIssue;

    public function replaceDetails(StockIssue $issue, array $lineRows): void;

    public function countByStatus(int $status): int;

    public function generateCode(): string;

    public function allForMovementList(array $filters): Collection;

    public function updateDetailActualQty(StockIssueDetail $detail, float $qty): void;

    public function totalCount(): int;

    public function reservedQtyByLotLocation(int $issueId, int $productId): array;
}
