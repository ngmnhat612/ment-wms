<?php

namespace App\Services\Stocktake;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Exceptions\DocumentConflictException;
use App\Models\Stocktake\InventoryCheck;
use App\Repositories\Contracts\Stocktake\InventoryCheckRepositoryInterface;
use App\Repositories\Contracts\Stocktake\InventoryFreezeRepositoryInterface;
use App\Services\Concerns\AuditsDocumentChanges;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\HandlesDocumentConcurrency;
use App\Services\Concerns\NotifiesStockChanges;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Concurrency\LockManager;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Throwable;

class InventoryCheckService
{
    use AuditsDocumentChanges;
    use HandlesDocumentConcurrency;
    use NotifiesStockChanges;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private InventoryCheckRepositoryInterface $checkRepository,
        private InventoryFreezeRepositoryInterface $freezeRepository,
        private InventoryFreezeService $freezeService,
        private CodeGeneratorService $codeGenerator,
        private ?LockManager $lockManager = null,
    ) {}

    private function locks(): LockManager
    {
        return $this->lockManager ?? app(LockManager::class);
    }

    public function create(array $header, array $locationIds = []): InventoryCheck
    {
        $scope = $header['check_scope'] instanceof InventoryCheckScope
            ? $header['check_scope']
            : InventoryCheckScope::from((int) $header['check_scope']);

        try {
            $created = $this->runInTransaction(function () use ($header, $scope, $locationIds) {
                // Tier 1.1: warehouses
                $this->locks()->lockWarehouse((int) $header['warehouse_id']);

                $this->assertNoActiveOverlap((int) $header['warehouse_id'], $scope, $locationIds);
                $this->assertNoUnresolvedDiscrepancy((int) $header['warehouse_id'], $scope, $locationIds);

                $inventoryCheck = $this->auditedCreate('selectedLocations', function () use ($header, $scope, $locationIds) {
                    $inventoryCheck = $this->checkRepository->create([
                        'warehouse_id' => $header['warehouse_id'],
                        'code' => ($header['code'] ?? '') ?: $this->checkRepository->generateCode(),
                        'check_scope' => $header['check_scope'],
                        'check_type' => $header['check_type'],
                        'created_by' => Auth::id(),
                        'status' => InventoryCheckStatus::Draft->value,
                        'check_date' => $header['check_date'],
                        'purpose' => $header['purpose'] ?? null,
                        'note' => $header['note'] ?? null,
                        'lock_version' => 1,
                    ]);

                    $this->checkRepository->syncSelectedLocations(
                        $inventoryCheck,
                        $scope === InventoryCheckScope::ByArea ? $locationIds : []
                    );
                    $this->checkRepository->generateDetailsFromStock($inventoryCheck, $locationIds);

                    return $inventoryCheck;
                });

                return $inventoryCheck->fresh();
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \DomainException('Mã phiếu kiểm kê đã tồn tại. Vui lòng thử lại.');
            }

            throw $e;
        }

        $this->notifyStockChange(StockDocumentKind::Stocktake, StockDocumentAction::Created, $created);

        return $created;
    }

    public function update(
        InventoryCheck $inventoryCheck,
        array $header,
        array $locationIds = [],
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): InventoryCheck {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($inventoryCheck->lock_version ?? 1));

        $scope = $header['check_scope'] instanceof InventoryCheckScope
            ? $header['check_scope']
            : InventoryCheckScope::from((int) $header['check_scope']);

        $updated = $this->runInTransaction(function () use ($inventoryCheck, $header, $scope, $locationIds, $version, $enforcePolicy) {
            // Tier 1.1: lock warehouses (ASC) BEFORE Tier 2 inventory_check row
            $currentWarehouseId = (int) (InventoryCheck::query()->whereKey($inventoryCheck->id)->value('warehouse_id') ?? $inventoryCheck->warehouse_id);
            $lockedWarehouseIds = array_values(array_unique(array_filter([$currentWarehouseId, (int) $header['warehouse_id']])));
            sort($lockedWarehouseIds);
            $this->locks()->lockWarehouses($lockedWarehouseIds);

            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);
            $this->assertLockVersion($locked, $version);
            if (! in_array((int) $locked->warehouse_id, $lockedWarehouseIds, true)) {
                throw new DocumentConflictException;
            }
            $this->authorizeLocked('update', $locked, $enforcePolicy);
            $this->assertStatus($locked, InventoryCheckStatus::Draft, 'chỉnh sửa');

            $effectiveLocations = $scope === InventoryCheckScope::ByArea ? $locationIds : [];

            $this->assertNoActiveOverlap(
                (int) $header['warehouse_id'],
                $scope,
                $effectiveLocations,
                excludeCheckId: $locked->id
            );
            $this->assertNoUnresolvedDiscrepancy((int) $header['warehouse_id'], $scope, $effectiveLocations);

            $this->auditedUpdate($locked, 'selectedLocations', function () use ($locked, $header, $effectiveLocations) {
                $this->checkRepository->update($locked, [
                    'warehouse_id' => $header['warehouse_id'],
                    'check_scope' => $header['check_scope'],
                    'check_type' => $header['check_type'],
                    'check_date' => $header['check_date'],
                    'purpose' => $header['purpose'] ?? null,
                    'note' => $header['note'] ?? null,
                    'lock_version' => $this->nextLockVersion($locked),
                ]);

                $this->checkRepository->syncSelectedLocations($locked, $effectiveLocations);
                $this->checkRepository->deleteAllDetails($locked);
                $this->checkRepository->generateDetailsFromStock($locked, $effectiveLocations);
            });

            return $locked->fresh();
        });

        $inventoryCheck->refresh();
        $this->notifyStockChange(StockDocumentKind::Stocktake, StockDocumentAction::Updated, $updated);

        return $updated;
    }

    public function start(
        InventoryCheck $inventoryCheck,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): InventoryCheck {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($inventoryCheck->lock_version ?? 1));

        $started = $this->runInTransaction(function () use ($inventoryCheck, $version, $enforcePolicy) {
            // Tier 1.1: lock warehouse BEFORE Tier 2 inventory_check row
            $warehouseId = (int) (InventoryCheck::query()->whereKey($inventoryCheck->id)->value('warehouse_id') ?? $inventoryCheck->warehouse_id);
            if ($warehouseId > 0) {
                $this->locks()->lockWarehouse($warehouseId);
            }

            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('manage', $locked, $enforcePolicy);
            $this->assertStatus($locked, InventoryCheckStatus::Draft, 'bắt đầu kiểm kê');

            $unassigned = $locked->details()->whereNull('assignment_id')->count();
            if ($unassigned > 0) {
                throw new \DomainException("Còn {$unassigned} dòng chưa gán người kiểm. Cần gán đủ người kiểm trước khi bắt đầu kiểm kê.");
            }

            $locked->update([
                'status' => InventoryCheckStatus::InProgress->value,
                'lock_version' => $this->nextLockVersion($locked),
            ]);

            $scope = $locked->check_scope;
            $locationIds = [];

            if ($scope === InventoryCheckScope::ByArea) {
                $locationIds = $this->checkRepository->selectedLocationIds($locked)
                    ?: $this->checkRepository->detailLocationIds($locked);
            }

            if ($scope === InventoryCheckScope::EntireWarehouse || $locationIds !== []) {
                $this->refreshSnapshot($locked, $locationIds);
            }

            $this->freezeService->freeze($locked, $scope->value, $locationIds);

            return $locked->fresh();
        });

        $inventoryCheck->refresh();

        return $started;
    }

    private function refreshSnapshot(InventoryCheck $inventoryCheck, array $locationIds): void
    {
        $key = fn ($d) => implode(':', [$d->product_id, $d->lot_id, $d->serial_id, $d->system_location_id]);
        $oldCollection = $inventoryCheck->details()->get();
        $old = $oldCollection->keyBy($key);

        // Preserve counter assignment by location (or fallback counter from existing assigned lines)
        // so newly arrived stock rows added during start() are never left unassigned.
        $assignmentByLocation = [];
        $fallbackAssignmentId = null;
        foreach ($oldCollection as $existing) {
            if ($existing->assignment_id !== null) {
                $fallbackAssignmentId ??= (int) $existing->assignment_id;
                if ($existing->system_location_id !== null && ! isset($assignmentByLocation[(int) $existing->system_location_id])) {
                    $assignmentByLocation[(int) $existing->system_location_id] = (int) $existing->assignment_id;
                }
            }
        }

        $this->checkRepository->generateDetailsFromStock($inventoryCheck, $locationIds);
        $fresh = $inventoryCheck->details()->whereNotIn('id', $old->pluck('id'))->get();

        foreach ($fresh as $detail) {
            $previous = $old->pull($key($detail));

            if ($previous) {
                $previous->update(['system_qty' => $detail->system_qty, 'uom_id' => $detail->uom_id]);
                $detail->delete();
            } else {
                $inheritedCounter = ($detail->system_location_id !== null ? ($assignmentByLocation[(int) $detail->system_location_id] ?? null) : null)
                    ?? $fallbackAssignmentId;
                if ($inheritedCounter !== null) {
                    $detail->update(['assignment_id' => $inheritedCounter]);
                }
            }
        }

        $inventoryCheck->details()->whereIn('id', $old->pluck('id'))->delete();
    }

    public function updateDetails(
        InventoryCheck $inventoryCheck,
        array $rows,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): void {
        $anySaved = $this->runInTransaction(function () use ($inventoryCheck, $rows, $requireVersion, $enforcePolicy) {
            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);
            if (! $locked) {
                throw new \DomainException('Không tìm thấy phiếu kiểm kê.');
            }

            $candidateRows = array_values(array_filter($rows, function ($row) {
                if (! is_array($row) || empty($row['id'])) {
                    return false;
                }

                if (array_key_exists('dirty', $row) && (string) $row['dirty'] === '0') {
                    return false;
                }

                return true;
            }));

            if ($candidateRows === []) {
                $this->authorizeLocked('recordCount', $locked, $enforcePolicy);
                $this->assertStatus($locked, InventoryCheckStatus::InProgress, 'cập nhật số liệu đếm');

                return false;
            }

            $detailIds = array_values(array_unique(array_map(fn ($r) => (int) $r['id'], $candidateRows)));
            sort($detailIds);

            $details = $locked->details()
                ->whereIn('id', $detailIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Validate row lock_version BEFORE policy check so concurrent counter reassignment yields 409 instead of 403
            foreach ($candidateRows as $row) {
                $detail = $details->get((int) $row['id']);
                if (! $detail) {
                    continue;
                }

                $hasRowVersion = array_key_exists('lock_version', $row) && $row['lock_version'] !== '' && $row['lock_version'] !== null;
                $rowVersion = $hasRowVersion ? (int) $row['lock_version'] : null;

                if ($requireVersion || $hasRowVersion) {
                    $this->assertLockVersion($detail, $rowVersion);
                }
            }

            $this->authorizeLocked('recordCount', $locked, $enforcePolicy);
            $this->assertStatus($locked, InventoryCheckStatus::InProgress, 'cập nhật số liệu đếm');

            if ($enforcePolicy && Auth::check() && ! Auth::user()->can('stocktake.manage')) {
                $employeeId = Auth::user()->employee_id;
                foreach ($candidateRows as $row) {
                    $detail = $details->get((int) $row['id']);
                    if ($detail && ($employeeId === null || (int) $detail->assignment_id !== (int) $employeeId)) {
                        throw new AuthorizationException(
                            'Bạn chỉ có thể nhập số liệu đếm cho các dòng được phân công cho mình.'
                        );
                    }
                }
            }

            $old = $new = [];
            $anyRowSaved = false;

            foreach ($candidateRows as $row) {
                $detail = $details->get((int) $row['id']);

                if (! $detail) {
                    continue;
                }

                $actualQty = array_key_exists('actual_qty', $row) ? $row['actual_qty'] : '__NOT_SENT__';

                $actualQtyToSave = $actualQty === '__NOT_SENT__'
                    ? $detail->actual_qty
                    : (($actualQty !== '' && $actualQty !== null) ? $actualQty : null);

                $actualLocationId = (($row['actual_location_id'] ?? '') !== '')
                    ? $row['actual_location_id']
                    : $detail->actual_location_id;

                if (($row['actual_location_id'] ?? '') !== '') {
                    $this->assertValidActualLocation($locked, (int) $actualLocationId);
                }

                $detail->fill([
                    'actual_qty' => $actualQtyToSave,
                    'actual_location_id' => $actualLocationId,
                ]);

                $dirtyFields = array_keys($detail->getDirty());
                foreach ($dirtyFields as $field) {
                    $key = "dòng {$detail->id} · {$field}";
                    $old[$key] = $detail->getOriginal($field);
                    $new[$key] = $detail->getAttribute($field);
                }

                if ($dirtyFields !== []) {
                    $detail->lock_version = $this->nextLockVersion($detail);
                    $detail->save();
                    $detail->refresh();
                    $anyRowSaved = true;
                }
            }

            if ($anyRowSaved) {
                $locked->update(['lock_version' => $this->nextLockVersion($locked)]);
            }

            if ($new) {
                $this->logCheck($locked, 'counted', 'Nhập kết quả đếm', ['old' => $old, 'attributes' => $new]);
            }

            return $anyRowSaved;
        });

        $inventoryCheck->refresh();

        if ($anySaved) {
            $this->notifyStockChange(StockDocumentKind::Stocktake, StockDocumentAction::Updated, $inventoryCheck);
        }
    }

    public function complete(
        InventoryCheck $inventoryCheck,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): InventoryCheck {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($inventoryCheck->lock_version ?? 1));

        $completed = $this->runInTransaction(function () use ($inventoryCheck, $version, $enforcePolicy) {
            // Tier 1.1: lock warehouse BEFORE Tier 2 inventory_check row
            $warehouseId = (int) (InventoryCheck::query()->whereKey($inventoryCheck->id)->value('warehouse_id') ?? $inventoryCheck->warehouse_id);
            if ($warehouseId > 0) {
                $this->locks()->lockWarehouse($warehouseId);
            }

            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('manage', $locked, $enforcePolicy);
            $this->assertStatus($locked, InventoryCheckStatus::InProgress, 'hoàn thành kiểm kê');

            $this->assertAllCounted($locked);

            $activeFreeze = $locked->freezes()->whereNull('unfrozen_at')->lockForUpdate()->first();

            if ($activeFreeze) {
                $this->freezeRepository->unfreeze($activeFreeze);
            }

            $hasDiscrepancy = $this->checkRepository->discrepancyDetails($locked)->isNotEmpty();

            $locked->update([
                'status' => ($hasDiscrepancy ? InventoryCheckStatus::Adjusting : InventoryCheckStatus::Completed)->value,
                'lock_version' => $this->nextLockVersion($locked),
            ]);

            return $locked->fresh();
        });

        $inventoryCheck->refresh();

        return $completed;
    }

    public function assignCounter(
        InventoryCheck $inventoryCheck,
        array $detailIds,
        ?int $employeeId,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): int {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($inventoryCheck->lock_version ?? 1));

        $count = $this->runInTransaction(function () use ($inventoryCheck, $detailIds, $employeeId, $version, $enforcePolicy) {
            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('manage', $locked, $enforcePolicy);

            if ($locked->status !== InventoryCheckStatus::Draft) {
                throw new \DomainException('Chỉ có thể gán người kiểm khi phiếu ở trạng thái Nháp.');
            }

            if ($employeeId !== null
                && ! $this->checkRepository->isActiveEmployeeInWarehouse($employeeId, (int) $locked->warehouse_id)) {
                throw new \DomainException('Người kiểm phải là nhân viên bộ phận Kho đang hoạt động và được phân công vào kho của phiếu kiểm kê.');
            }

            $sortedIds = array_values(array_unique(array_map('intval', $detailIds)));
            sort($sortedIds);

            $locked->details()->whereIn('id', $sortedIds)->orderBy('id')->lockForUpdate()->get(['id']);

            $updatedCount = $this->checkRepository->assignCounter($locked, $sortedIds, $employeeId);

            if ($updatedCount > 0) {
                $locked->details()->whereIn('id', $sortedIds)->increment('lock_version');
                $locked->update(['lock_version' => $this->nextLockVersion($locked)]);

                $this->logCheck($locked, 'assigned', 'Giao người kiểm', [
                    'attributes' => ['employee_id' => $employeeId, 'detail_ids' => $sortedIds],
                ]);
            }

            return $updatedCount;
        });

        $inventoryCheck->refresh();

        return $count;
    }

    private function logCheck(InventoryCheck $check, string $event, string $verb, array $properties): void
    {
        activity('stocktake')
            ->performedOn($check)
            ->event($event)
            ->withProperties($properties)
            ->tap(fn ($log) => $log->description = $check->activityDescription($verb))
            ->log($event);
    }

    public function getDiscrepancyDetails(InventoryCheck $inventoryCheck, string $type = 'all'): Collection
    {
        if (! in_array($type, ['all', 'quantity', 'location'], true)) {
            throw new \InvalidArgumentException("Loại chênh lệch không hợp lệ: {$type}.");
        }

        return $this->checkRepository->discrepancyDetails($inventoryCheck, $type);
    }

    private function assertAllCounted(InventoryCheck $inventoryCheck): void
    {
        $missing = $this->checkRepository->countUncountedDetails($inventoryCheck);

        if ($missing === 0) {
            return;
        }

        $sample = $this->checkRepository->uncountedDetails($inventoryCheck, 5)
            ->map(fn ($d) => $d->product?->name ?? ('#'.$d->product_id))
            ->unique()
            ->implode(', ');

        throw new \DomainException(
            "Không thể hoàn thành kiểm kê: còn {$missing} dòng chưa đếm"
            .($sample !== '' ? " (ví dụ: {$sample})" : '')
            .'. Vui lòng nhập đủ số liệu cho mọi dòng rồi hoàn thành lại.'
        );
    }

    private function assertValidActualLocation(InventoryCheck $inventoryCheck, int $locationId): void
    {
        $location = $this->checkRepository->findLocation($locationId);

        if (! $location || ! $location->isInternal()
            || (int) $location->warehouse_id !== (int) $inventoryCheck->warehouse_id) {
            throw new \DomainException('Vị trí thực tế phải là vị trí thực thuộc kho của phiếu kiểm kê.');
        }
    }

    public function cancel(
        InventoryCheck $inventoryCheck,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): InventoryCheck {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($inventoryCheck->lock_version ?? 1));

        $cancelled = $this->runInTransaction(function () use ($inventoryCheck, $version, $enforcePolicy) {
            // Tier 1.1: lock warehouse BEFORE Tier 2 inventory_check row
            $warehouseId = (int) (InventoryCheck::query()->whereKey($inventoryCheck->id)->value('warehouse_id') ?? $inventoryCheck->warehouse_id);
            if ($warehouseId > 0) {
                $this->locks()->lockWarehouse($warehouseId);
            }

            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('cancel', $locked, $enforcePolicy);

            if (! in_array($locked->status, [InventoryCheckStatus::Draft, InventoryCheckStatus::InProgress], true)) {
                throw new \DomainException('Chỉ có thể hủy phiếu ở trạng thái Nháp hoặc Đang kiểm kê.');
            }

            $activeFreeze = $locked->freezes()->whereNull('unfrozen_at')->lockForUpdate()->first();

            if ($activeFreeze) {
                $this->freezeRepository->unfreeze($activeFreeze);
            }

            $locked->update([
                'status' => InventoryCheckStatus::Cancelled->value,
                'lock_version' => $this->nextLockVersion($locked),
            ]);

            return $locked->fresh();
        });

        $inventoryCheck->refresh();
        $this->notifyStockChange(StockDocumentKind::Stocktake, StockDocumentAction::Cancelled, $cancelled);

        return $cancelled;
    }

    private function assertStatus(InventoryCheck $inventoryCheck, InventoryCheckStatus $expected, string $action): void
    {
        if ($inventoryCheck->status !== $expected) {
            throw new \DomainException("Chỉ có thể {$action} khi phiếu đang ở trạng thái \"{$expected->label()}\".");
        }
    }

    private function assertNoActiveOverlap(
        int $warehouseId,
        InventoryCheckScope $scope,
        array $locationIds,
        ?int $excludeCheckId = null
    ): void {
        $conflicting = $this->checkRepository->findActiveOverlap($warehouseId, $scope, $locationIds, $excludeCheckId);

        if (! $conflicting) {
            return;
        }

        $conflictingScopeLabel = $conflicting->check_scope->label();

        throw new \DomainException(
            "Không thể tạo phiếu kiểm kê: khu vực đã chọn đang trùng với phiếu \"{$conflicting->code}\" "
            ."(phạm vi: {$conflictingScopeLabel}, trạng thái: {$conflicting->status->label()}). "
            .'Vui lòng hoàn thành hoặc hủy phiếu đó trước khi tạo phiếu mới cho cùng khu vực.'
        );
    }

    private function assertNoUnresolvedDiscrepancy(int $warehouseId, InventoryCheckScope $scope, array $locationIds): void
    {
        $unresolvedCheck = $this->checkRepository->findUnresolvedDiscrepancyCheck($warehouseId, $scope, $locationIds);

        if (! $unresolvedCheck) {
            return;
        }

        throw new \DomainException(
            'Không thể tạo phiếu kiểm kê: khu vực đã chọn còn chênh lệch CHƯA được điều chỉnh xong từ phiếu '
            ."\"{$unresolvedCheck->code}\" (đã Hoàn thành). Vui lòng hoàn thành phiếu điều chỉnh tương ứng "
            .'(hoặc kiểm tra lại phiếu điều chỉnh đang Nháp/Đã hủy liên quan) trước khi tạo phiếu kiểm kê mới cho khu vực này.'
        );
    }
}
