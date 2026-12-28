<?php

namespace App\Services\Stocktake;

use App\Enums\InventoryCheckScope;
use App\Enums\InventoryCheckStatus;
use App\Models\Stocktake\InventoryCheck;
use App\Repositories\Contracts\Stocktake\InventoryCheckRepositoryInterface;
use App\Repositories\Contracts\Stocktake\InventoryFreezeRepositoryInterface;
use App\Services\Concerns\CodeGeneratorService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InventoryCheckService
{
    use \App\Services\Concerns\AuditsDocumentChanges;
    use \App\Services\Concerns\HandlesDocumentConcurrency;

    public function __construct(
        private InventoryCheckRepositoryInterface $checkRepository,
        private InventoryFreezeRepositoryInterface $freezeRepository,
        private InventoryFreezeService $freezeService,
        private CodeGeneratorService $codeGenerator,
    ) {}

    /**
     * Tạo phiếu kiểm kê mới (luôn ở trạng thái Draft) và sinh sẵn các dòng
     * detail dựa trên tồn kho hiện có (bảng `stocks`), theo phạm vi đã chọn.
     */
    public function create(array $header, array $locationIds = []): InventoryCheck
    {
        $scope = $header['check_scope'] instanceof InventoryCheckScope
            ? $header['check_scope']
            : InventoryCheckScope::from((int) $header['check_scope']);

        return $this->runInTransaction(function () use ($header, $scope, $locationIds) {
            $this->freezeRepository->lockWarehouse((int) $header['warehouse_id']);

            $this->assertNoActiveOverlap((int) $header['warehouse_id'], $scope, $locationIds);
            $this->assertNoUnresolvedDiscrepancy((int) $header['warehouse_id'], $scope, $locationIds);

            $inventoryCheck = $this->auditedCreate('selectedLocations', function () use ($header, $scope, $locationIds) {
                $inventoryCheck = $this->checkRepository->create([
                    'warehouse_id' => $header['warehouse_id'],
                    'code'         => $header['code'] ?? '' ?: $this->checkRepository->generateCode(),
                    'check_scope'  => $header['check_scope'],
                    'check_type'   => $header['check_type'],
                    'created_by'   => Auth::id(),
                    'status'       => InventoryCheckStatus::Draft->value,
                    'check_date'   => $header['check_date'],
                    'purpose'      => $header['purpose'] ?? null,
                    'note'         => $header['note'] ?? null,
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
            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('update', $locked, $enforcePolicy);
            $this->assertStatus($locked, InventoryCheckStatus::Draft, 'chỉnh sửa');

            $warehouseIds = array_values(array_unique([(int) $locked->warehouse_id, (int) $header['warehouse_id']]));
            sort($warehouseIds);
            foreach ($warehouseIds as $wid) {
                $this->freezeRepository->lockWarehouse($wid);
            }

            $this->assertNoActiveOverlap(
                (int) $header['warehouse_id'],
                $scope,
                $scope === InventoryCheckScope::ByArea ? $locationIds : [],
                excludeCheckId: $locked->id
            );

            $this->auditedUpdate($locked, 'selectedLocations', function () use ($locked, $header, $scope, $locationIds) {
                $this->checkRepository->update($locked, [
                    'warehouse_id' => $header['warehouse_id'],
                    'check_scope'  => $header['check_scope'],
                    'check_type'   => $header['check_type'],
                    'check_date'   => $header['check_date'],
                    'purpose'      => $header['purpose'] ?? null,
                    'note'         => $header['note'] ?? null,
                    'lock_version' => $this->nextLockVersion($locked),
                ]);

                $this->checkRepository->syncSelectedLocations(
                    $locked,
                    $scope === InventoryCheckScope::ByArea ? $locationIds : []
                );
                $this->checkRepository->deleteAllDetails($locked);
                $this->checkRepository->generateDetailsFromStock($locked, $scope === InventoryCheckScope::ByArea ? $locationIds : []);
            });

            return $locked->fresh();
        });

        $inventoryCheck->refresh();

        return $updated;
    }

    /**
     * Draft -> InProgress. Thứ tự khóa: phiếu (inventory_check) → kho (warehouses).
     */
    public function start(
        InventoryCheck $inventoryCheck,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): InventoryCheck {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($inventoryCheck->lock_version ?? 1));

        $started = $this->runInTransaction(function () use ($inventoryCheck, $version, $enforcePolicy) {
            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('manage', $locked, $enforcePolicy);
            $this->assertStatus($locked, InventoryCheckStatus::Draft, 'bắt đầu kiểm kê');

            $unassigned = $locked->details()->whereNull('assignment_id')->count();
            if ($unassigned > 0) {
                throw new \DomainException("Còn {$unassigned} dòng chưa gán người kiểm. Cần gán đủ người kiểm trước khi bắt đầu kiểm kê.");
            }

            $this->freezeRepository->lockWarehouse((int) $locked->warehouse_id);

            $locked->update([
                'status'       => InventoryCheckStatus::InProgress->value,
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

    /**
     * Chụp lại tồn hệ thống ngay khi bắt đầu kiểm kê (gọi sau khi đã khóa kho),
     * vì tồn có thể đã đổi từ lúc tạo phiếu Nháp. Dòng trùng (vật tư, lô, sê-ri,
     * vị trí) được cập nhật tại chỗ để giữ ID, người đếm và ghi chú; dòng hết
     * tồn bị bỏ, tồn mới phát sinh được thêm dòng.
     *
     * @param array<int> $locationIds
     */
    private function refreshSnapshot(InventoryCheck $inventoryCheck, array $locationIds): void
    {
        $key = fn ($d) => implode(':', [$d->product_id, $d->lot_id, $d->serial_id, $d->system_location_id]);
        $old = $inventoryCheck->details()->get()->keyBy($key);

        // Sinh bản chụp mới bên cạnh các dòng cũ rồi đối chiếu.
        $this->checkRepository->generateDetailsFromStock($inventoryCheck, $locationIds);
        $fresh = $inventoryCheck->details()->whereNotIn('id', $old->pluck('id'))->get();

        foreach ($fresh as $detail) {
            $previous = $old->pull($key($detail));

            if ($previous) {
                $previous->update(['system_qty' => $detail->system_qty, 'uom_id' => $detail->uom_id]);
                $detail->delete();
            }
        }

        $inventoryCheck->details()->whereIn('id', $old->pluck('id'))->delete();
    }

    /**
     * Lưu số liệu đếm thực tế (actual_qty và/hoặc actual_location_id) cho từng dòng,
     * tùy theo loại kiểm kê (Quantity/Location/Both) mà form chỉ gửi lên field tương ứng.
     * Field không được gửi (rỗng) sẽ giữ nguyên giá trị đã lưu trước đó.
     * Chỉ cho phép khi phiếu đang InProgress.
     * $rows: mảng ['id' => detail_id, 'actual_qty' => ?float, 'actual_location_id' => ?int]
     *
     * LƯU Ý: với kiểm kê "Theo vị trí" (check_type = Location), form CHỈ
     * gửi actual_location_id — key 'actual_qty' hoàn toàn KHÔNG có trong
     * $row (không phải rỗng, mà là thiếu hẳn key). Toàn bộ truy cập vào
     * $row['actual_qty'] và $row['id'] phải dùng ?? thay vì truy cập trực
     * tiếp, nếu không PHP 8 sẽ ném ErrorException "Undefined array key".
     */
    public function updateDetails(
        InventoryCheck $inventoryCheck,
        array $rows,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): void {
        $this->runInTransaction(function () use ($inventoryCheck, $rows, $requireVersion, $enforcePolicy) {
            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);
            if (! $locked) {
                throw new \DomainException('Không tìm thấy phiếu kiểm kê.');
            }

            $this->authorizeLocked('manage', $locked, $enforcePolicy);
            $this->assertStatus($locked, InventoryCheckStatus::InProgress, 'cập nhật số liệu đếm');

            // Lọc bỏ các dòng người dùng không hề chỉnh sửa (dirty === '0') khi form gửi cả bảng,
            // để hai người đếm hai dòng khác nhau không chặn nhau.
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
                return;
            }

            $detailIds = array_values(array_unique(array_map(fn ($r) => (int) $r['id'], $candidateRows)));
            sort($detailIds);

            $details = $locked->details()
                ->whereIn('id', $detailIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $old = $new = [];
            $anyRowSaved = false;

            foreach ($candidateRows as $row) {
                $detail = $details->get((int) $row['id']);

                if (! $detail) {
                    continue;
                }

                $hasRowVersion = array_key_exists('lock_version', $row) && $row['lock_version'] !== '' && $row['lock_version'] !== null;
                $rowVersion    = $hasRowVersion ? (int) $row['lock_version'] : null;

                if ($requireVersion || $hasRowVersion) {
                    $this->assertLockVersion($detail, $rowVersion);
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
                    'actual_qty'         => $actualQtyToSave,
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
                // Yêu cầu 3: sửa bảng chi tiết cũng phải tăng phiên bản của phiếu cha.
                $locked->update(['lock_version' => $this->nextLockVersion($locked)]);
            }

            if ($new) {
                $this->logCheck($locked, 'counted', 'Nhập kết quả đếm', ['old' => $old, 'attributes' => $new]);
            }
        });

        $inventoryCheck->refresh();
    }

    /**
     * InProgress -> Completed / Adjusting. Thứ tự khóa: phiếu (inventory_check) → kho (warehouses).
     */
    public function complete(
        InventoryCheck $inventoryCheck,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): InventoryCheck {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($inventoryCheck->lock_version ?? 1));

        $completed = $this->runInTransaction(function () use ($inventoryCheck, $version, $enforcePolicy) {
            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('manage', $locked, $enforcePolicy);
            $this->assertStatus($locked, InventoryCheckStatus::InProgress, 'hoàn thành kiểm kê');

            $this->freezeRepository->lockWarehouse((int) $locked->warehouse_id);
            $this->assertAllCounted($locked);

            $activeFreeze = $locked->freezes()->whereNull('unfrozen_at')->first();

            if ($activeFreeze) {
                $this->freezeRepository->unfreeze($activeFreeze);
            }

            $hasDiscrepancy = $this->checkRepository->discrepancyDetails($locked)->isNotEmpty();

            $locked->update([
                'status'       => ($hasDiscrepancy ? InventoryCheckStatus::Adjusting : InventoryCheckStatus::Completed)->value,
                'lock_version' => $this->nextLockVersion($locked),
            ]);

            return $locked->fresh();
        });

        $inventoryCheck->refresh();

        return $completed;
    }

    /**
     * Gán (hoặc bỏ gán khi $employeeId = null) người đếm cho các dòng kiểm kê.
     */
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

    /**
     * Các dòng kiểm kê có chênh lệch. Dành cho A10.
     *
     * @param  string  $type  'all' (mặc định) | 'quantity' | 'location'
     * @return \Illuminate\Support\Collection<int, \App\Models\Stocktake\InventoryCheckDetail>
     */
    public function getDiscrepancyDetails(InventoryCheck $inventoryCheck, string $type = 'all'): \Illuminate\Support\Collection
    {
        if (! in_array($type, ['all', 'quantity', 'location'], true)) {
            throw new \InvalidArgumentException("Loại chênh lệch không hợp lệ: {$type}.");
        }

        return $this->checkRepository->discrepancyDetails($inventoryCheck, $type);
    }

    /**
     * Báo rõ số dòng chưa đếm (kèm vài vật tư đầu tiên) và chặn hoàn thành.
     */
    private function assertAllCounted(InventoryCheck $inventoryCheck): void
    {
        $missing = $this->checkRepository->countUncountedDetails($inventoryCheck);

        if ($missing === 0) {
            return;
        }

        $sample = $this->checkRepository->uncountedDetails($inventoryCheck, 5)
            ->map(fn ($d) => $d->product?->name ?? ('#' . $d->product_id))
            ->unique()
            ->implode(', ');

        throw new \DomainException(
            "Không thể hoàn thành kiểm kê: còn {$missing} dòng chưa đếm"
            . ($sample !== '' ? " (ví dụ: {$sample})" : '')
            . '. Vui lòng nhập đủ số liệu cho mọi dòng rồi hoàn thành lại.'
        );
    }

    /**
     * Vị trí thực tế phải là vị trí thực (nội bộ) thuộc đúng kho của phiếu.
     * Chặn ở server: danh sách chọn trên form hiện liệt kê vị trí của mọi kho.
     */
    private function assertValidActualLocation(InventoryCheck $inventoryCheck, int $locationId): void
    {
        $location = $this->checkRepository->findLocation($locationId);

        if (! $location || ! $location->isInternal()
            || (int) $location->warehouse_id !== (int) $inventoryCheck->warehouse_id) {
            throw new \DomainException('Vị trí thực tế phải là vị trí thực thuộc kho của phiếu kiểm kê.');
        }
    }

    /**
     * Hủy phiếu — chỉ cho phép khi Draft hoặc InProgress.
     * Tự động mở toàn bộ đóng băng còn hiệu lực của phiếu (nếu có).
     */
    public function cancel(
        InventoryCheck $inventoryCheck,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): InventoryCheck {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($inventoryCheck->lock_version ?? 1));

        $cancelled = $this->runInTransaction(function () use ($inventoryCheck, $version, $enforcePolicy) {
            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('cancel', $locked, $enforcePolicy);

            if (! in_array($locked->status, [InventoryCheckStatus::Draft, InventoryCheckStatus::InProgress], true)) {
                throw new \DomainException('Chỉ có thể hủy phiếu ở trạng thái Nháp hoặc Đang kiểm kê.');
            }

            $this->freezeRepository->lockWarehouse((int) $locked->warehouse_id);

            $activeFreeze = $locked->freezes()->whereNull('unfrozen_at')->first();

            if ($activeFreeze) {
                $this->freezeRepository->unfreeze($activeFreeze);
            }

            $locked->update([
                'status'       => InventoryCheckStatus::Cancelled->value,
                'lock_version' => $this->nextLockVersion($locked),
            ]);

            return $locked->fresh();
        });

        $inventoryCheck->refresh();

        return $cancelled;
    }

    private function assertStatus(InventoryCheck $inventoryCheck, InventoryCheckStatus $expected, string $action): void
    {
        if ($inventoryCheck->status !== $expected) {
            throw new \DomainException("Chỉ có thể {$action} khi phiếu đang ở trạng thái \"{$expected->label()}\".");
        }
    }

    /**
     * Chặn tạo/sửa phiếu kiểm kê nếu phạm vi bị TRÙNG với 1 phiếu khác đang
     * Draft/InProgress trong cùng kho — xem quy tắc đầy đủ tại
     * InventoryCheckRepositoryInterface::findActiveOverlap().
     */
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
            . "(phạm vi: {$conflictingScopeLabel}, trạng thái: {$conflicting->status->label()}). "
            . 'Vui lòng hoàn thành hoặc hủy phiếu đó trước khi tạo phiếu mới cho cùng khu vực.'
        );
    }

    /**
     * Chặn tạo phiếu kiểm kê MỚI nếu phạm vi đã chọn còn "treo" chênh lệch
     * (số lượng hoặc vị trí) từ 1 phiếu kiểm kê ĐÃ HOÀN THÀNH trước đó mà
     * CHƯA được điều chỉnh xong (chưa có phiếu điều chỉnh Hoàn thành nào
     * xử lý dòng đó) — xem quy tắc đầy đủ tại
     * InventoryCheckRepositoryInterface::findUnresolvedDiscrepancyCheck().
     *
     * Đây là lớp chặn RIÊNG với assertNoActiveOverlap() (chỉ xét phiếu
     * kiểm kê Draft/InProgress): trường hợp này xảy ra khi phiếu kiểm kê
     * gốc ĐÃ Hoàn thành xong xuôi (không còn "Draft/InProgress" để
     * assertNoActiveOverlap() phát hiện), nhưng phiếu điều chỉnh phát sinh
     * từ nó vẫn còn Draft (hoặc đã bị Hủy) — nếu không chặn ở đây, người
     * dùng có thể tạo tiếp 1 phiếu kiểm kê MỚI cho đúng vị trí đó, dẫn tới
     * 2 phiếu điều chỉnh Draft song song mang dữ liệu MÂU THUẪN nhau (ví
     * dụ: phiếu điều chỉnh A ghi -10, phiếu điều chỉnh B ghi +10 cho cùng
     * 1 vật tư/lô/vị trí).
     */
    private function assertNoUnresolvedDiscrepancy(int $warehouseId, InventoryCheckScope $scope, array $locationIds): void
    {
        $unresolvedCheck = $this->checkRepository->findUnresolvedDiscrepancyCheck($warehouseId, $scope, $locationIds);

        if (! $unresolvedCheck) {
            return;
        }

        throw new \DomainException(
            "Không thể tạo phiếu kiểm kê: khu vực đã chọn còn chênh lệch CHƯA được điều chỉnh xong từ phiếu "
            . "\"{$unresolvedCheck->code}\" (đã Hoàn thành). Vui lòng hoàn thành phiếu điều chỉnh tương ứng "
            . '(hoặc kiểm tra lại phiếu điều chỉnh đang Nháp/Đã hủy liên quan) trước khi tạo phiếu kiểm kê mới cho khu vực này.'
        );
    }
}