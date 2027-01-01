<?php

namespace App\Services\Stocktake;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Enums\LotSerialStatus;
use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Enums\TrackingType;
use App\Models\Inventory\Serial;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Models\Stocktake\StockAdjustment;
use App\Repositories\Contracts\Inventory\SerialRepositoryInterface;
use App\Repositories\Contracts\Stocktake\StockAdjustmentRepositoryInterface;
use App\Services\Concerns\AuditsDocumentChanges;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\HandlesDocumentConcurrency;
use App\Services\Concerns\NotifiesStockChanges;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use App\Services\Inventory\LotSerialCleanupService;
use App\Services\Inventory\StockService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class StockAdjustmentService
{
    use AuditsDocumentChanges;
    use HandlesDocumentConcurrency;
    use NotifiesStockChanges;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private StockAdjustmentRepositoryInterface $adjustmentRepository,
        private SerialRepositoryInterface $serialRepository,
        private StockService $stockService,
        private CodeGeneratorService $codeGenerator,
        private ?LockManager $lockManager = null,
        private ?LotSerialCleanupService $cleanupService = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    private function cleaner(): LotSerialCleanupService
    {
        return $this->cleanupService ?? app(LotSerialCleanupService::class);
    }

    public function create(InventoryCheck $inventoryCheck, array $header, array $detailIds, array $existingSerialIds = [], array $newSerialNumbers = [], array $actualQtyOverrides = [], array $actualLocationOverrides = []): StockAdjustment
    {
        $detailIds = array_values(array_unique(array_map('intval', $detailIds)));
        sort($detailIds);

        try {
            $created = $this->runInTransaction(function () use ($inventoryCheck, $header, $detailIds, $existingSerialIds, $newSerialNumbers, $actualQtyOverrides, $actualLocationOverrides) {
                $lockedCheck = $this->adjustmentRepository->lockInventoryCheck((int) $inventoryCheck->id);

                if (! $lockedCheck || ! in_array($lockedCheck->status, [InventoryCheckStatus::Adjusting, InventoryCheckStatus::Completed], true)) {
                    throw new \DomainException('Chỉ có thể tạo phiếu điều chỉnh từ phiếu kiểm kê đã chốt số liệu.');
                }

                $checkDetails = $this->adjustmentRepository->lockDifferenceDetails($lockedCheck, $detailIds);

                if ($checkDetails->isEmpty()) {
                    throw new \DomainException('Không có dòng chênh lệch hợp lệ nào được chọn để điều chỉnh.');
                }

                $alreadyLocked = $checkDetails->whereNotNull('locked_by_adjustment_id');
                if ($alreadyLocked->isNotEmpty()) {
                    throw new \DomainException($this->buildLockedMessage($alreadyLocked));
                }

                $checkDetails = $this->applyActualOverrides($checkDetails, $actualQtyOverrides, $actualLocationOverrides, $lockedCheck->check_type);
                $this->assertActualLocations($lockedCheck, $checkDetails);

                $expandedDetails = $this->expandLotSerialDetails($checkDetails, $existingSerialIds, $newSerialNumbers, $lockedCheck->check_type, null);

                $adjustment = $this->auditedCreate('details', function () use ($lockedCheck, $header, $expandedDetails) {
                    $adjustment = $this->adjustmentRepository->create([
                        'warehouse_id' => $lockedCheck->warehouse_id,
                        'code' => ($header['code'] ?? '') ?: $this->adjustmentRepository->generateCode(),
                        'check_id' => $lockedCheck->id,
                        'created_by' => Auth::id(),
                        'status' => DocumentStatus::Draft->value,
                        'adjustment_date' => $header['adjustment_date'],
                        'note' => $header['note'] ?? null,
                        'lock_version' => 1,
                    ]);

                    $this->adjustmentRepository->createDetailsFromCheckDetails($adjustment, $expandedDetails);

                    return $adjustment;
                });

                $this->claimOrFail($checkDetails->pluck('id')->all(), (int) $adjustment->id);

                return $adjustment->fresh();
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \DomainException('Mã phiếu điều chỉnh hoặc mã sê-ri đã tồn tại. Vui lòng thử lại.');
            }

            throw $e;
        }

        $this->notifyStockChange(StockDocumentKind::Adjustment, StockDocumentAction::Created, $created, (int) $created->check_id);

        return $created;
    }

    public function complete(
        StockAdjustment $adjustment,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockAdjustment {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($adjustment->lock_version ?? 1));

        $completed = $this->runInTransaction(function () use ($adjustment, $version, $enforcePolicy) {
            // Tier 1.1: lock warehouse BEFORE Tier 2 (inventory_check -> stock_adjustment)
            $warehouseId = (int) (StockAdjustment::query()->whereKey($adjustment->id)->value('warehouse_id') ?? $adjustment->warehouse_id);
            if ($warehouseId > 0) {
                $this->locks()->lockWarehouse($warehouseId);
            }

            $lockedCheck = $this->adjustmentRepository->lockInventoryCheck((int) $adjustment->check_id);
            $locked = $this->adjustmentRepository->lockAdjustment((int) $adjustment->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('complete', $locked, $enforcePolicy);
            $this->assertDraft($locked);

            $locked->load('details');

            $locationIds = $locked->details
                ->flatMap(fn ($d) => [$d->system_location_id, $d->actual_location_id])
                ->filter()
                ->all();
            $this->stockService->assertNotFrozen((int) $locked->warehouse_id, $locationIds);

            $stockItems = $locked->details->map(fn ($d) => [
                'product_id' => (int) $d->product_id,
                'lot_id' => $d->lot_id ? (int) $d->lot_id : null,
                'location_id' => ($d->actual_location_id ?? $d->system_location_id) ? (int) ($d->actual_location_id ?? $d->system_location_id) : null,
                'serial_id' => $d->serial_id ? (int) $d->serial_id : null,
            ])->all();
            $this->stockService->lockStocksInOrder((int) $locked->warehouse_id, $stockItems);

            $relocated = [];

            foreach ($locked->details as $detail) {
                $needsRelocate = $detail->actual_location_id !== null
                    && $detail->system_location_id !== null
                    && (int) $detail->actual_location_id !== (int) $detail->system_location_id;

                if ($needsRelocate) {
                    $key = implode(':', [$detail->product_id, $detail->lot_id, $detail->system_location_id, $detail->actual_location_id]);

                    if (! isset($relocated[$key])) {
                        $this->assertActualLocationInWarehouse((int) $locked->warehouse_id, (int) $detail->actual_location_id);

                        $this->stockService->relocate([
                            'product_id' => $detail->product_id,
                            'lot_id' => $detail->lot_id,
                            'from_location_id' => $detail->system_location_id,
                            'to_location_id' => $detail->actual_location_id,
                            'reference_id' => $locked->id,
                            'reference_type' => 'stock_adjustment',
                            'reference_code' => $locked->code,
                            'note' => $detail->note ?: $locked->note,
                        ]);

                        $relocated[$key] = true;
                    }
                }

                $diff = (float) $detail->diff_qty;

                if (abs($diff) < 0.0001) {
                    continue;
                }

                $params = [
                    'warehouse_id' => $locked->warehouse_id,
                    'product_id' => $detail->product_id,
                    'location_id' => $detail->actual_location_id ?? $detail->system_location_id,
                    'lot_id' => $detail->lot_id,
                    'serial_id' => $detail->serial_id,
                    'quantity' => abs($diff),
                    'transaction_type' => StockService::TYPE_ADJUSTMENT,
                    'reference_id' => $locked->id,
                    'reference_type' => 'stock_adjustment',
                    'reference_code' => $locked->code,
                    'created_by' => Auth::id(),
                    'note' => $detail->note ?: $locked->note,
                ];

                if ($diff > 0) {
                    $this->stockService->increase($params);
                } else {
                    $this->stockService->decrease($params);
                }
            }

            $locked->update([
                'status' => DocumentStatus::Completed->value,
                'approved_by' => Auth::id(),
                'lock_version' => $this->nextLockVersion($locked),
            ]);

            if ($lockedCheck) {
                $this->syncInventoryCheckStatusAfterAdjustment($lockedCheck);
            }

            return $locked->fresh();
        });

        $adjustment->refresh();

        return $completed;
    }

    private function syncInventoryCheckStatusAfterAdjustment(InventoryCheck $lockedCheck): void
    {
        if ($lockedCheck->status !== InventoryCheckStatus::Adjusting) {
            return;
        }

        $hasUnresolved = InventoryCheckDetail::query()
            ->where('inventory_check_id', $lockedCheck->id)
            ->where(function ($q) {
                $q->whereRaw('diff_qty != 0')
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('actual_location_id')
                            ->whereNotNull('system_location_id')
                            ->whereColumn('actual_location_id', '!=', 'system_location_id');
                    });
            })
            ->whereDoesntHave('adjustmentDetail', fn ($q) => $q
                ->whereHas('adjustment', fn ($q2) => $q2
                    ->where('status', DocumentStatus::Completed)))
            ->exists();

        if (! $hasUnresolved) {
            $lockedCheck->update([
                'status' => InventoryCheckStatus::Completed->value,
                'lock_version' => $this->nextLockVersion($lockedCheck),
            ]);
        }
    }

    public function cancel(
        StockAdjustment $adjustment,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockAdjustment {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($adjustment->lock_version ?? 1));
        $newlyCreatedSerialIds = [];

        $cancelled = $this->runInTransaction(function () use ($adjustment, $version, $enforcePolicy, &$newlyCreatedSerialIds) {
            $this->adjustmentRepository->lockInventoryCheck((int) $adjustment->check_id);

            $locked = $this->adjustmentRepository->lockAdjustment((int) $adjustment->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('cancel', $locked, $enforcePolicy);
            $this->assertDraft($locked);

            $newlyCreatedSerialIds = $locked->details()
                ->whereNotNull('serial_id')
                ->whereHas('checkDetail', fn ($q) => $q->whereRaw('diff_qty > 0'))
                ->pluck('serial_id')
                ->all();

            // Lock detail rows in ascending ID order before releasing claim
            InventoryCheckDetail::query()
                ->where('locked_by_adjustment_id', $locked->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $this->adjustmentRepository->releaseCheckDetails((int) $locked->id);

            $locked->update([
                'status' => DocumentStatus::Cancelled->value,
                'lock_version' => $this->nextLockVersion($locked),
            ]);

            return $locked->fresh();
        });

        // Post-commit safe cleanup checks ALL referencing tables under serial lock
        $this->cleaner()->cleanup($newlyCreatedSerialIds, []);

        $adjustment->refresh();
        $this->notifyStockChange(StockDocumentKind::Adjustment, StockDocumentAction::Cancelled, $cancelled, (int) $cancelled->check_id);

        return $cancelled;
    }

    private function assertDraft(StockAdjustment $adjustment): void
    {
        if ($adjustment->status !== DocumentStatus::Draft) {
            throw new \DomainException('Chỉ có thể thao tác trên phiếu điều chỉnh ở trạng thái Nháp.');
        }
    }

    private function claimOrFail(array $checkDetailIds, int $adjustmentId): void
    {
        $checkDetailIds = array_values(array_unique(array_map('intval', $checkDetailIds)));

        if ($this->adjustmentRepository->claimCheckDetails($checkDetailIds, $adjustmentId) !== count($checkDetailIds)) {
            throw new \DomainException(
                'Một số dòng kiểm kê vừa được phiếu điều chỉnh khác sử dụng. Vui lòng tải lại trang và chọn lại.'
            );
        }
    }

    private function assertActualLocations(InventoryCheck $inventoryCheck, $checkDetails): void
    {
        foreach ($checkDetails as $detail) {
            if ($detail->actual_location_id !== null
                && (int) $detail->actual_location_id !== (int) $detail->system_location_id) {
                $this->assertActualLocationInWarehouse((int) $inventoryCheck->warehouse_id, (int) $detail->actual_location_id);
            }
        }
    }

    private function assertActualLocationInWarehouse(int $warehouseId, int $locationId): void
    {
        $location = $this->adjustmentRepository->findLocation($locationId);

        if (! $location || ! $location->isInternal() || (int) $location->warehouse_id !== $warehouseId) {
            throw new \DomainException('Vị trí thực tế phải là vị trí thực thuộc kho của phiếu kiểm kê.');
        }
    }

    public function update(
        StockAdjustment $adjustment,
        array $header,
        array $detailIds,
        array $existingSerialIds = [],
        array $newSerialNumbers = [],
        array $actualQtyOverrides = [],
        array $actualLocationOverrides = [],
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockAdjustment {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($adjustment->lock_version ?? 1));
        $detailIds = array_values(array_unique(array_map('intval', $detailIds)));
        sort($detailIds);
        $oldNewlyCreatedSerialIds = [];

        $updated = $this->runInTransaction(function () use ($adjustment, $header, $detailIds, $existingSerialIds, $newSerialNumbers, $actualQtyOverrides, $actualLocationOverrides, $version, $enforcePolicy, &$oldNewlyCreatedSerialIds) {
            $inventoryCheck = $this->adjustmentRepository->lockInventoryCheck((int) $adjustment->check_id)
                ?? throw new \DomainException('Không tìm thấy phiếu kiểm kê gốc.');

            $locked = $this->adjustmentRepository->lockAdjustment((int) $adjustment->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('update', $locked, $enforcePolicy);
            $this->assertDraft($locked);

            // Lock previously claimed detail rows in ascending ID order before releasing
            InventoryCheckDetail::query()
                ->where('locked_by_adjustment_id', $locked->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $this->adjustmentRepository->releaseCheckDetails((int) $locked->id);

            $checkDetails = $this->adjustmentRepository->lockDifferenceDetails($inventoryCheck, $detailIds);

            if ($checkDetails->isEmpty()) {
                throw new \DomainException('Không có dòng chênh lệch hợp lệ nào được chọn để điều chỉnh.');
            }

            $alreadyLocked = $checkDetails->whereNotNull('locked_by_adjustment_id');
            if ($alreadyLocked->isNotEmpty()) {
                throw new \DomainException($this->buildLockedMessage($alreadyLocked));
            }

            $oldNewlyCreatedSerialIds = $locked->details()
                ->whereNotNull('serial_id')
                ->whereHas('checkDetail', fn ($q) => $q->whereRaw('diff_qty > 0'))
                ->pluck('serial_id')
                ->all();

            $checkDetails = $this->applyActualOverrides($checkDetails, $actualQtyOverrides, $actualLocationOverrides, $inventoryCheck->check_type);
            $this->assertActualLocations($inventoryCheck, $checkDetails);

            $expandedDetails = $this->expandLotSerialDetails($checkDetails, $existingSerialIds, $newSerialNumbers, $inventoryCheck->check_type, (int) $locked->id);

            $this->auditedUpdate($locked, 'details', function () use ($locked, $header, $expandedDetails) {
                $locked->update([
                    'adjustment_date' => $header['adjustment_date'],
                    'note' => $header['note'] ?? null,
                    'lock_version' => $this->nextLockVersion($locked),
                ]);

                $this->adjustmentRepository->deleteDetails($locked);
                $this->adjustmentRepository->createDetailsFromCheckDetails($locked, $expandedDetails);
            });

            $this->claimOrFail($checkDetails->pluck('id')->all(), (int) $locked->id);

            return $locked->fresh('details');
        });

        // Post-commit safe cleanup checks ALL referencing tables under serial lock
        $this->cleaner()->cleanup($oldNewlyCreatedSerialIds, []);

        $adjustment->refresh();
        $this->notifyStockChange(StockDocumentKind::Adjustment, StockDocumentAction::Updated, $updated, (int) $updated->check_id);

        return $updated;
    }

    private function buildLockedMessage($alreadyLocked): string
    {
        $lines = $alreadyLocked->map(function ($d) {
            $productName = $d->product?->name ?? 'N/A';
            $lotCode = $d->lot?->lot_code ?? '-';
            $adjCode = $d->lockedByAdjustment?->code ?? ('#'.$d->locked_by_adjustment_id);

            return "{$productName} (Lô {$lotCode}) - đã thuộc phiếu {$adjCode}";
        })->implode('; ');

        return "Các dòng sau đã được điều chỉnh ở phiếu khác: {$lines}.";
    }

    private function applyActualOverrides($checkDetails, array $actualQtyOverrides, array $actualLocationOverrides, InventoryCheckType $checkType): Collection
    {
        if ($checkType === InventoryCheckType::Quantity) {
            $actualLocationOverrides = [];
        } elseif ($checkType === InventoryCheckType::Location) {
            $actualQtyOverrides = [];
        }

        if (empty($actualQtyOverrides) && empty($actualLocationOverrides)) {
            return $checkDetails instanceof Collection
                ? $checkDetails
                : collect($checkDetails);
        }

        return collect($checkDetails)->map(function ($detail) use ($actualQtyOverrides, $actualLocationOverrides) {
            $newActualQty = array_key_exists($detail->id, $actualQtyOverrides) && $actualQtyOverrides[$detail->id] !== null && $actualQtyOverrides[$detail->id] !== ''
                ? (float) $actualQtyOverrides[$detail->id]
                : (float) $detail->actual_qty;

            $newActualLocationId = array_key_exists($detail->id, $actualLocationOverrides) && $actualLocationOverrides[$detail->id] !== null && $actualLocationOverrides[$detail->id] !== ''
                ? (int) $actualLocationOverrides[$detail->id]
                : $detail->actual_location_id;

            $qtyChanged = abs($newActualQty - (float) $detail->actual_qty) > 0.0001;
            $locationChanged = (int) $newActualLocationId !== (int) $detail->actual_location_id;

            if ($qtyChanged || $locationChanged) {
                $changes = [
                    'lock_version' => DB::raw('lock_version + 1'),
                    'updated_at' => now(),
                ];

                if ($qtyChanged) {
                    $changes['actual_qty'] = $newActualQty;
                }

                if ($locationChanged) {
                    $changes['actual_location_id'] = $newActualLocationId;
                }

                InventoryCheckDetail::where('id', $detail->id)->update($changes);
                $detail->lock_version = ((int) ($detail->lock_version ?? 1)) + 1;

                if ($qtyChanged) {
                    $detail->actual_qty = $newActualQty;
                    $detail->diff_qty = $newActualQty - (float) $detail->system_qty;
                }

                if ($locationChanged) {
                    $detail->actual_location_id = $newActualLocationId;
                }
            }

            return $detail;
        });
    }

    private function expandLotSerialDetails($checkDetails, array $existingSerialIds, array $newSerialNumbers, InventoryCheckType $checkType, ?int $excludeAdjustmentId = null): Collection
    {
        $result = collect();

        foreach ($checkDetails as $detail) {
            $isLotSerialGroup = $checkType !== InventoryCheckType::Location
                && $detail->serial_id === null
                && $detail->product?->tracking_type === TrackingType::LotAndSerial;

            if (! $isLotSerialGroup) {
                $result->push($detail);

                continue;
            }

            $diff = (float) $detail->diff_qty;
            if (abs($diff) < 0.0001) {
                $result->push($detail);

                continue;
            }

            $requiredCount = (int) abs($diff);

            if ($diff < 0) {
                $selectedSerialIds = array_map('intval', $existingSerialIds[$detail->id] ?? []);

                if (count($selectedSerialIds) !== $requiredCount) {
                    throw new \DomainException(
                        "Vật tư {$detail->product?->name} (Lô {$detail->lot?->lot_code}): "
                        ."cần chọn đúng {$requiredCount} sê-ri bị thiếu, hiện đã chọn ".count($selectedSerialIds).'.'
                    );
                }

                $validSerialIds = Serial::query()
                    ->where('lot_id', $detail->lot_id)
                    ->whereIn('id', $selectedSerialIds)
                    ->pluck('id')
                    ->all();

                if (count($validSerialIds) !== $requiredCount) {
                    throw new \DomainException(
                        "Vật tư {$detail->product?->name} (Lô {$detail->lot?->lot_code}): "
                        .'một hoặc nhiều sê-ri đã chọn không thuộc lô này.'
                    );
                }

                foreach ($selectedSerialIds as $serialId) {
                    $result->push($this->buildExpandedDetail($detail, $serialId, systemQty: 1, actualQty: 0));
                }

                continue;
            }

            $serialNumbers = array_values(array_unique(array_filter(
                $newSerialNumbers[$detail->id] ?? [],
                fn ($sn) => trim((string) $sn) !== ''
            )));

            if (count($serialNumbers) !== $requiredCount) {
                throw new \DomainException(
                    "Vật tư {$detail->product?->name} (Lô {$detail->lot?->lot_code}): "
                    ."cần nhập đúng {$requiredCount} sê-ri thừa, hiện đã nhập ".count($serialNumbers).'.'
                );
            }

            $conflictingSerialNumbers = $this->serialRepository->findExistingSerialNumbers(
                $detail->product_id,
                $serialNumbers,
                excludeLotIds: [$detail->lot_id]
            );

            if ($conflictingSerialNumbers->isNotEmpty()) {
                throw new \DomainException(
                    "Vật tư {$detail->product?->name} (Lô {$detail->lot?->lot_code}): "
                    .'mã sê-ri "'.$conflictingSerialNumbers->implode('", "')
                    .'" đã tồn tại ở lô/sản phẩm khác, vui lòng dùng mã khác.'
                );
            }

            foreach ($serialNumbers as $serialNumber) {
                $serial = $this->serialRepository->createOrAttachForLot(
                    (int) $detail->product_id,
                    (int) $detail->lot_id,
                    $serialNumber,
                    [
                        'lot_id' => $detail->lot_id,
                        'status' => LotSerialStatus::InStock,
                    ],
                    excludeAdjustmentId: $excludeAdjustmentId,
                );

                $result->push($this->buildExpandedDetail($detail, $serial->id, systemQty: 0, actualQty: 1));
            }
        }

        return $result;
    }

    public function availableSerialsByLot(InventoryCheck $inventoryCheck): array
    {
        $lotIds = $inventoryCheck->details
            ->filter(fn ($d) => $d->serial_id === null
                && $d->product?->tracking_type === TrackingType::LotAndSerial)
            ->pluck('lot_id')
            ->unique()
            ->filter()
            ->values();

        if ($lotIds->isEmpty()) {
            return [];
        }

        return Serial::query()
            ->whereIn('lot_id', $lotIds)
            ->inStock()
            ->orderBy('serial_number')
            ->get(['id', 'lot_id', 'serial_number'])
            ->groupBy('lot_id')
            ->map(fn ($serials) => $serials->map(fn ($s) => [
                'id' => $s->id,
                'serial_number' => $s->serial_number,
            ])->values()->all())
            ->all();
    }

    private function buildExpandedDetail($detail, int $serialId, float $systemQty, float $actualQty)
    {
        $expanded = $detail->replicate();
        $expanded->id = $detail->id;
        $expanded->serial_id = $serialId;
        $expanded->system_qty = $systemQty;
        $expanded->actual_qty = $actualQty;

        return $expanded;
    }
}
