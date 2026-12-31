<?php

namespace App\Services\StockMovement;

use App\Enums\DocumentStatus;
use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Enums\StockRotation;
use App\Enums\TrackingType;
use App\Models\Inventory\Serial;
use App\Models\Master\Location;
use App\Models\StockMovement\StockIssue;
use App\Repositories\Contracts\Inventory\LotRepositoryInterface;
use App\Repositories\Contracts\Inventory\StockRepositoryInterface;
use App\Repositories\Contracts\Master\ProductRepositoryInterface;
use App\Repositories\Contracts\StockMovement\StockIssueRepositoryInterface;
use App\Services\Concerns\AuditsDocumentChanges;
use App\Services\Concerns\HandlesDocumentConcurrency;
use App\Services\Concerns\NotifiesStockChanges;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use App\Services\Inventory\StockFrozenException;
use App\Services\Inventory\StockService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Throwable;

class StockIssueService
{
    use AuditsDocumentChanges;
    use HandlesDocumentConcurrency;
    use NotifiesStockChanges;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private StockIssueRepositoryInterface $issueRepository,
        private StockService $stockService,
        private ProductRepositoryInterface $productRepository,
        private LotRepositoryInterface $lotRepository,
        private StockRepositoryInterface $stockRepository,
        private ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    public function create(array $header, array $lineRows): StockIssue
    {
        $warehouseId = (int) $header['warehouse_id'];

        try {
            $saved = $this->runInTransaction(function () use ($header, $lineRows, $warehouseId) {
                $preparedLines = $this->prepareLineRows($lineRows);

                $locationIds = collect($preparedLines)
                    ->flatMap(fn ($l) => collect($l['details'] ?? [])->pluck('location_id'))
                    ->filter()
                    ->all();
                $this->assertLocationsInWarehouse($warehouseId, $locationIds);

                // Tier 1.1: warehouses -> Tier 3: lots/serials/stocks -> Tier 2: new stock_issue
                $this->stockService->assertNotFrozen($warehouseId, $locationIds);
                $this->stockService->lockStocksInOrder($warehouseId, $this->extractStockItemsFromPrepared($preparedLines));

                $issue = $this->auditedCreate('lines', function () use ($header, $preparedLines) {
                    $issue = $this->issueRepository->create([
                        'warehouse_id' => $header['warehouse_id'],
                        'stock_out_request_id' => $header['stock_out_request_id'] ?? null,
                        'code' => ($header['code'] ?? null) ?: $this->issueRepository->generateCode(),
                        'created_by' => Auth::id(),
                        'status' => DocumentStatus::Draft->value,
                        'note' => $header['note'] ?? null,
                        'issue_date' => $header['issue_date'],
                        'lock_version' => 1,
                    ]);

                    $this->issueRepository->replaceDetails($issue, $preparedLines);

                    $this->reserveLines($issue, $preparedLines);

                    return $issue;
                });

                return $issue->fresh();
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \DomainException('Mã phiếu xuất đã tồn tại. Vui lòng thử lại.');
            }

            throw $e;
        }

        $this->notifyStockChange(StockDocumentKind::Issue, StockDocumentAction::Created, $saved);

        return $saved;
    }

    public function update(
        StockIssue $issue,
        array $header,
        array $lineRows,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockIssue {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($issue->lock_version ?? 1));

        $saved = $this->runInTransaction(function () use ($issue, $header, $lineRows, $version, $enforcePolicy) {
            // Tier 1.1: lock warehouse BEFORE Tier 2 stock_issue row
            $warehouseId = (int) (StockIssue::query()->whereKey($issue->id)->value('warehouse_id') ?? $issue->warehouse_id);
            if ($warehouseId > 0) {
                $this->locks()->lockWarehouse($warehouseId);
            }

            $locked = $this->issueRepository->lockForUpdate((int) $issue->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('update', $locked, $enforcePolicy);
            $this->assertDraft($locked, 'chỉnh sửa');

            $locked->load('lines.details');
            $preparedLines = $this->prepareLineRows($lineRows);

            $locationIds = collect($preparedLines)
                ->flatMap(fn ($l) => collect($l['details'] ?? [])->pluck('location_id'))
                ->filter()
                ->all();
            $this->assertLocationsInWarehouse((int) $locked->warehouse_id, $locationIds);

            $this->stockService->assertNotFrozen((int) $locked->warehouse_id, $locationIds);

            $stockItems = array_merge(
                $this->extractStockItemsFromIssue($locked),
                $this->extractStockItemsFromPrepared($preparedLines)
            );
            $this->stockService->lockStocksInOrder((int) $locked->warehouse_id, $stockItems);

            $this->releaseIssue($locked);

            $this->auditedUpdate($locked, 'lines', function () use ($locked, $header, $preparedLines) {
                $this->issueRepository->update($locked, [
                    'stock_out_request_id' => $header['stock_out_request_id'] ?? null,
                    'note' => $header['note'] ?? null,
                    'issue_date' => $header['issue_date'],
                    'lock_version' => $this->nextLockVersion($locked),
                ]);

                $this->issueRepository->replaceDetails($locked, $preparedLines);

                $this->reserveLines($locked, $preparedLines);
            });

            return $locked->fresh();
        });

        $issue->refresh();
        $this->notifyStockChange(StockDocumentKind::Issue, StockDocumentAction::Updated, $saved);

        return $saved;
    }

    public function complete(
        StockIssue $issue,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): void {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($issue->lock_version ?? 1));

        $this->runInTransaction(function () use ($issue, $version, $enforcePolicy) {
            // Tier 1.1: lock warehouse BEFORE Tier 2 stock_issue row
            $warehouseId = (int) (StockIssue::query()->whereKey($issue->id)->value('warehouse_id') ?? $issue->warehouse_id);
            if ($warehouseId > 0) {
                $this->locks()->lockWarehouse($warehouseId);
            }

            $locked = $this->issueRepository->lockForUpdate((int) $issue->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('complete', $locked, $enforcePolicy);

            if ($locked->status !== DocumentStatus::Draft) {
                throw new \DomainException('Chỉ có thể duyệt phiếu đang ở trạng thái Nháp.');
            }

            $locked->load('lines.details', 'lines.product');

            if ($locked->lines->isEmpty()) {
                throw new \DomainException('Phiếu chưa có hàng hóa. Vui lòng thêm ít nhất một dòng.');
            }

            $this->assertNotFrozenForIssue($locked);
            $this->stockService->lockStocksInOrder((int) $locked->warehouse_id, $this->extractStockItemsFromIssue($locked));

            foreach ($locked->lines as $line) {
                $details = $line->details;
                $isSerialTracked = $details->count() > 1 || $details->first()?->serial_id;

                foreach ($details as $detail) {
                    $actualQty = (float) $detail->actual_qty;
                    $qty = $actualQty ?: (float) $line->expected_qty;
                    if ($qty <= 0) {
                        continue;
                    }

                    $reservedQty = $isSerialTracked
                        ? (float) ($detail->actual_qty ?: 1)
                        : (float) $line->expected_qty;
                    $this->releaseDetail($locked, $line, $detail, $reservedQty);

                    if (! $detail->lot_id) {
                        $product = $line->product;
                        $productLabel = $product ? "{$product->code} - {$product->name}" : "ID {$line->product_id}";
                        throw new \DomainException(
                            "Dòng vật tư {$productLabel} chưa xác định Lô để trừ tồn."
                        );
                    }

                    $this->stockService->decrease([
                        'warehouse_id' => $locked->warehouse_id,
                        'product_id' => $line->product_id,
                        'location_id' => $detail->location_id,
                        'quantity' => $qty,
                        'lot_id' => $detail->lot_id,
                        'serial_id' => $detail->serial_id,
                        'transaction_type' => StockService::TYPE_ISSUE,
                        'reference_id' => $locked->id,
                        'reference_type' => 'stock_issue',
                        'reference_code' => $locked->code,
                        'created_by' => Auth::id(),
                    ]);

                    $this->issueRepository->updateDetailActualQty($detail, $qty);
                }
            }

            $this->issueRepository->update($locked, [
                'status' => DocumentStatus::Completed->value,
                'approved_by' => Auth::id(),
                'lock_version' => $this->nextLockVersion($locked),
            ]);
        });

        $issue->refresh();
    }

    private function assertNotFrozenForIssue(StockIssue $issue): void
    {
        $locationIds = $issue->lines->flatMap(fn ($line) => $line->details->pluck('location_id'))->all();

        try {
            $this->stockService->assertNotFrozen((int) $issue->warehouse_id, $locationIds);
        } catch (StockFrozenException $e) {
            throw new \DomainException("Không thể duyệt phiếu xuất {$issue->code}: {$e->getMessage()}", 0, $e);
        }
    }

    public function cancel(
        StockIssue $issue,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): void {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($issue->lock_version ?? 1));

        $cancelled = $this->runInTransaction(function () use ($issue, $version, $enforcePolicy) {
            // Tier 1.1: lock warehouse BEFORE Tier 2 stock_issue row (without blocking frozen warehouse cancel)
            $warehouseId = (int) (StockIssue::query()->whereKey($issue->id)->value('warehouse_id') ?? $issue->warehouse_id);
            if ($warehouseId > 0) {
                $this->locks()->lockWarehouse($warehouseId);
            }

            $locked = $this->issueRepository->lockForUpdate((int) $issue->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('cancel', $locked, $enforcePolicy);

            if ($locked->status === DocumentStatus::Completed) {
                throw new \DomainException('Không thể hủy phiếu đã hoàn thành. Vui lòng tạo phiếu điều chỉnh.');
            }

            if ($locked->status === DocumentStatus::Cancelled) {
                throw new \DomainException('Phiếu đã được hủy trước đó.');
            }

            $locked->load('lines.details');
            $this->stockService->lockStocksInOrder((int) $locked->warehouse_id, $this->extractStockItemsFromIssue($locked));
            $this->releaseIssue($locked);

            return $this->issueRepository->update($locked, [
                'status' => DocumentStatus::Cancelled->value,
                'lock_version' => $this->nextLockVersion($locked),
            ]);
        });

        $issue->refresh();
        $this->notifyStockChange(StockDocumentKind::Issue, StockDocumentAction::Cancelled, $cancelled);
    }

    private function assertLocationsInWarehouse(int $warehouseId, array $locationIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $locationIds))));
        if ($ids === []) {
            return;
        }

        $invalid = Location::query()
            ->whereIn('id', $ids)
            ->where('warehouse_id', '!=', $warehouseId)
            ->exists();

        if ($invalid) {
            throw new \DomainException('Vị trí lấy hàng phải thuộc kho của phiếu xuất.');
        }
    }

    private function extractStockItemsFromPrepared(array $preparedLines): array
    {
        $items = [];
        foreach ($preparedLines as $line) {
            foreach ($line['details'] ?? [] as $detail) {
                $items[] = [
                    'product_id' => (int) $line['product_id'],
                    'lot_id' => ! empty($detail['lot_id']) ? (int) $detail['lot_id'] : null,
                    'location_id' => ! empty($detail['location_id']) ? (int) $detail['location_id'] : null,
                    'serial_id' => ! empty($detail['serial_id']) ? (int) $detail['serial_id'] : null,
                ];
            }
        }

        return $items;
    }

    private function extractStockItemsFromIssue(StockIssue $issue): array
    {
        $items = [];
        foreach ($issue->lines as $line) {
            foreach ($line->details as $detail) {
                $items[] = [
                    'product_id' => (int) $line->product_id,
                    'lot_id' => $detail->lot_id ? (int) $detail->lot_id : null,
                    'location_id' => $detail->location_id ? (int) $detail->location_id : null,
                    'serial_id' => $detail->serial_id ? (int) $detail->serial_id : null,
                ];
            }
        }

        return $items;
    }

    private function assertDraft(StockIssue $issue, string $action): void
    {
        if ($issue->status !== DocumentStatus::Draft) {
            throw new \DomainException("Chỉ có thể {$action} phiếu ở trạng thái Nháp.");
        }
    }

    private function reserveLines(StockIssue $issue, array $preparedLines): void
    {
        foreach ($preparedLines as $line) {
            $details = $line['details'] ?? [];
            if (empty($details)) {
                continue;
            }

            $isSerialTracked = count($details) > 1
                || ! empty($details[0]['serial_id'] ?? null);

            foreach ($details as $detail) {
                if (empty($detail['location_id']) || empty($detail['lot_id'])) {
                    continue;
                }

                $qty = $isSerialTracked
                    ? (float) ($detail['actual_qty'] ?? 1)
                    : (float) ($line['expected_qty'] ?? 0);

                if ($qty <= 0) {
                    continue;
                }

                $this->stockService->reserve([
                    'warehouse_id' => $issue->warehouse_id,
                    'product_id' => $line['product_id'],
                    'location_id' => $detail['location_id'],
                    'lot_id' => $detail['lot_id'],
                    'serial_id' => $detail['serial_id'] ?? null,
                    'quantity' => $qty,
                ]);
            }
        }
    }

    private function releaseIssue(StockIssue $issue): void
    {
        foreach ($issue->lines as $line) {
            $details = $line->details;
            if ($details->isEmpty()) {
                continue;
            }

            $isSerialTracked = $details->count() > 1 || $details->first()->serial_id;

            foreach ($details as $detail) {
                $qty = $isSerialTracked
                    ? (float) ($detail->actual_qty ?: 1)
                    : (float) $line->expected_qty;

                $this->releaseDetail($issue, $line, $detail, $qty);
            }
        }
    }

    private function releaseDetail(StockIssue $issue, $line, $detail, float $qty): void
    {
        if ($qty <= 0 || empty($detail->location_id) || empty($detail->lot_id)) {
            return;
        }

        $this->stockService->release([
            'warehouse_id' => $issue->warehouse_id,
            'product_id' => $line->product_id,
            'location_id' => $detail->location_id,
            'lot_id' => $detail->lot_id,
            'serial_id' => $detail->serial_id,
            'quantity' => $qty,
        ]);
    }

    private function prepareLineRows(array $lineRows): array
    {
        $rows = [];

        foreach ($lineRows as $line) {
            if (empty($line['product_id']) || empty($line['expected_qty'])) {
                continue;
            }

            $rows[] = [
                'product_id' => $line['product_id'],
                'uom_id' => $line['uom_id'],
                'sn_id' => ! empty($line['sn_id']) ? (int) $line['sn_id'] : null,
                'expected_qty' => $line['expected_qty'],
                'note' => $line['note'] ?? null,
                'details' => $this->prepareDetailRows($line),
            ];
        }

        return $rows;
    }

    private function prepareDetailRows(array $line): array
    {
        $productId = $line['product_id'];
        $product = $this->productRepository->findById($productId);

        $lotNumberInput = trim((string) ($line['lot_number'] ?? ''));
        $lotId = null;
        $lotNumber = null;

        if ($lotNumberInput !== '' && ctype_digit($lotNumberInput)) {
            $lot = $this->lotRepository->findByLotNumber((int) $lotNumberInput, (int) $productId);
            $lotId = $lot?->id;
            $lotNumber = $lot?->lot_number ?? (int) $lotNumberInput;
        }

        $commonAttrs = [
            'location_id' => $line['location_id'] ?? null,
            'receiver_id' => $line['receiver_id'] ?? null,
            'sub_warehouse' => $line['sub_warehouse'] ?? null,
            'note' => $line['note'] ?? null,
            'lot_number_snapshot' => $lotNumber,
        ];

        if (! $product?->isSerialTracked()) {
            return [array_merge($commonAttrs, [
                'lot_id' => $lotId,
                'serial_id' => null,
                'actual_qty' => is_numeric($line['actual_qty'] ?? null) ? $line['actual_qty'] : 0,
            ])];
        }

        $serialNumbers = collect(preg_split('/\s+/', trim((string) ($line['serial_numbers'] ?? ''))))
            ->filter(fn ($s) => $s !== '')
            ->unique()
            ->values();

        $rows = [];
        foreach ($serialNumbers as $serialNumber) {
            $serial = Serial::where('product_id', $productId)
                ->where('serial_number', $serialNumber)
                ->first();

            $rows[] = array_merge($commonAttrs, [
                'lot_id' => $lotId ?? $serial?->lot_id,
                'serial_id' => $serial?->id,
                'serial_number_snapshot' => $serialNumber,
                'actual_qty' => 1,
            ]);
        }

        return $rows;
    }

    public function getAvailableStockForIssue(int $productId, ?int $issueId = null): Collection
    {
        $product = $this->productRepository->findById($productId);
        $tracking = (int) ($product?->tracking_type?->value ?? TrackingType::Lot->value);
        $rotation = (int) ($product?->stock_rotation?->value ?? StockRotation::FIFO->value);

        $ownReserved = $issueId
            ? $this->stockRepository->ownReservedByLotLocation($issueId, $productId)
            : [];

        $groupKey = fn ($s) => $s->current_location_id.':'.$s->lot_id;
        $rawQty = fn ($s) => (float) $s->quantity - (float) $s->reserved_qty;

        $allStocks = $this->stockRepository->availableForIssue($productId);

        $rawTotals = $allStocks->groupBy($groupKey)->map(fn ($group) => $group->sum($rawQty));

        $lotTotals = $rawTotals->map(fn ($raw, $key) => $raw + ($ownReserved[$key] ?? 0));

        $stocks = $allStocks
            ->filter(fn ($s) => ($lotTotals[$groupKey($s)] ?? 0) > 0)
            ->values();

        $result = collect();

        foreach ($stocks as $s) {
            $lotKey = $groupKey($s);

            $baseRow = [
                'location_id' => $s->current_location_id,
                'location_code' => $s->currentLocation?->code ?? '?',
                'location_name' => $s->currentLocation?->name ?? '',
                'lot_id' => $s->lot_id,
                'lot_number' => $s->lot?->lot_number,
                'received_date' => $s->lot?->received_date?->format('Y-m-d'),
                'expiry_date' => $s->lot?->expiry_date?->format('Y-m-d'),
                'stock_rotation' => $rotation,
                'serial_id' => $s->serial_id,
                'serial_number' => $s->serial?->serial_number,
                'available_qty' => $tracking === TrackingType::LotAndSerial->value && $s->lot_id
                    ? ($lotTotals[$lotKey] ?? 0)
                    : $rawQty($s) + ($ownReserved[$lotKey] ?? 0),
            ];

            if ($tracking === TrackingType::LotAndSerial->value && $s->lot_id && ! $s->serial_id) {
                $serials = $this->stockRepository->serialsInStock($productId, $s->lot_id);
                if ($serials->isNotEmpty()) {
                    foreach ($serials as $serial) {
                        $result->push(array_merge($baseRow, [
                            'serial_id' => $serial->id,
                            'serial_number' => $serial->serial_number,
                        ]));
                    }

                    continue;
                }
            }

            $result->push($baseRow);
        }

        return $result->sort(function (array $a, array $b) use ($rotation) {
            $lotCmp = ((int) ($a['lot_number'] ?? 0)) <=> ((int) ($b['lot_number'] ?? 0));

            if ($rotation === StockRotation::FIFO->value) {
                $recCmp = ($a['received_date'] ?? '9999-12-31') <=> ($b['received_date'] ?? '9999-12-31');

                return $recCmp !== 0 ? $recCmp : $lotCmp;
            }

            if ($rotation === StockRotation::FEFO->value) {
                $expCmp = ($a['expiry_date'] ?? '9999-12-31') <=> ($b['expiry_date'] ?? '9999-12-31');
                if ($expCmp !== 0) {
                    return $expCmp;
                }
                $recCmp = ($a['received_date'] ?? '9999-12-31') <=> ($b['received_date'] ?? '9999-12-31');

                return $recCmp !== 0 ? $recCmp : $lotCmp;
            }

            return $lotCmp;
        })->values();
    }
}
