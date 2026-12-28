<?php

namespace App\Services\Stocktake;

use App\Enums\DocumentStatus;
use App\Enums\InventoryCheckStatus;
use App\Enums\InventoryCheckType;
use App\Enums\LotSerialStatus;
use App\Enums\TrackingType;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\Stocktake\InventoryCheck;
use App\Models\Stocktake\InventoryCheckDetail;
use App\Models\Stocktake\StockAdjustment;
use App\Models\Stocktake\StockAdjustmentDetail;
use App\Repositories\Contracts\Inventory\SerialRepositoryInterface;
use App\Repositories\Contracts\Stocktake\StockAdjustmentRepositoryInterface;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Inventory\StockService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StockAdjustmentService
{
    use \App\Services\Concerns\AuditsDocumentChanges;
    use \App\Services\Concerns\HandlesDocumentConcurrency;

    public function __construct(
        private StockAdjustmentRepositoryInterface $adjustmentRepository,
        private SerialRepositoryInterface $serialRepository,
        private StockService $stockService,
        private CodeGeneratorService $codeGenerator,
    ) {}

    /**
     * Tạo phiếu điều chỉnh (Draft) từ các dòng InventoryCheckDetail đã chọn
     * (phải thuộc đúng $inventoryCheck và có chênh lệch SỐ LƯỢNG và/hoặc
     * chênh lệch VỊ TRÍ). KHÔNG cập nhật tồn kho ở bước này — chỉ ghi lại
     * các dòng cần điều chỉnh; tồn kho chỉ thay đổi khi complete().
     *
     * NHẤT QUÁN ĐIỀU CHỈNH: mỗi dòng InventoryCheckDetail chỉ được thuộc
     * về ĐÚNG 1 phiếu điều chỉnh tại một thời điểm (Draft hoặc Completed
     * đều tính là "đang bị khóa"). Việc khóa được đánh dấu ngay tại bước
     * tạo Draft này (không đợi đến complete()), để chặn 2 phiếu Draft
     * khác nhau cùng chọn trùng 1 dòng — nếu không chặn, khi cả 2 phiếu
     * đều được Duyệt sẽ cộng/trừ tồn kho 2 lần cho cùng 1 chênh lệch
     * thực tế. Xem thêm cancel()/update() để biết khi nào khóa được mở.
     *
     * GỘP 2 LOẠI CHÊNH LỆCH: với phiếu kiểm kê check_type=Cả 2, 1 dòng có
     * thể vừa lệch SỐ LƯỢNG (diff_qty != 0) vừa lệch VỊ TRÍ
     * (actual_location_id != system_location_id) — cả 2 được xử lý CÙNG
     * LÚC trong complete() (xem đó). Điều kiện chọn dòng ở đây do đó KHÔNG
     * còn giới hạn diff_qty != 0 như trước — bất kỳ dòng nào có MỘT trong
     * hai loại chênh lệch đều hợp lệ để đưa vào phiếu.
     *
     * @param array<int,array<int>>    $existingSerialIds Với dòng gộp Lô+Sê-ri
     *  bị THIẾU (diff_qty < 0): serial_id (đã tồn tại trong lô) được chọn để
     *  loại bỏ khỏi tồn. Khoá là check_detail_id.
     * @param array<int,array<string>> $newSerialNumbers Với dòng gộp Lô+Sê-ri
     *  bị THỪA (diff_qty > 0): mã sê-ri MỚI (chưa tồn tại trong hệ thống,
     *  gõ tự do qua chip input) sẽ được tạo và cộng vào lô. Khoá là
     *  check_detail_id.
     * @param array<int,numeric> $actualQtyOverrides Tồn thực tế được người
     *  dùng SỬA TAY ngay tại form điều chỉnh (khác giá trị đã kiểm kê).
     *  Khoá là check_detail_id; dòng không có mặt trong mảng này giữ
     *  nguyên actual_qty gốc. Giá trị này ĐÈ lên actual_qty/diff_qty gốc
     *  xuyên suốt toàn bộ luồng (kể cả tính requiredSerialCount), và được
     *  ghi ngược lại InventoryCheckDetail để đồng bộ card "Chi tiết kiểm
     *  kê" — xem applyActualOverrides().
     * @param array<int,int> $actualLocationOverrides Vị trí thực tế được
     *  sửa tay, cùng cơ chế với $actualQtyOverrides.
     */
    public function create(InventoryCheck $inventoryCheck, array $header, array $detailIds, array $existingSerialIds = [], array $newSerialNumbers = [], array $actualQtyOverrides = [], array $actualLocationOverrides = []): StockAdjustment
    {
        $detailIds = array_values(array_unique(array_map('intval', $detailIds)));
        sort($detailIds);

        return $this->runInTransaction(function () use ($inventoryCheck, $header, $detailIds, $existingSerialIds, $newSerialNumbers, $actualQtyOverrides, $actualLocationOverrides) {
            // Thứ tự khóa: phiếu cha (inventory_check) → dòng kiểm kê (id tăng dần).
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

            $expandedDetails = $this->expandLotSerialDetails($checkDetails, $existingSerialIds, $newSerialNumbers, $lockedCheck->check_type);

            $adjustment = $this->auditedCreate('details', function () use ($lockedCheck, $header, $expandedDetails) {
                $adjustment = $this->adjustmentRepository->create([
                    'warehouse_id'    => $lockedCheck->warehouse_id,
                    'code'            => $header['code'] ?? $this->adjustmentRepository->generateCode(),
                    'check_id'        => $lockedCheck->id,
                    'created_by'      => Auth::id(),
                    'status'          => DocumentStatus::Draft->value,
                    'adjustment_date' => $header['adjustment_date'],
                    'note'            => $header['note'] ?? null,
                    'lock_version'    => 1,
                ]);

                $this->adjustmentRepository->createDetailsFromCheckDetails($adjustment, $expandedDetails);

                return $adjustment;
            });

            $this->claimOrFail($checkDetails->pluck('id')->all(), (int) $adjustment->id);

            return $adjustment->fresh();
        });
    }

    /**
     * Xác nhận điều chỉnh — bước DUY NHẤT thực sự cập nhật tồn kho, thông
     * qua StockService (Rule #4 — không ghi trực tiếp lên bảng `stocks`).
     *
     * Với mỗi dòng, 2 hành động ĐỘC LẬP với nhau (1 dòng có thể cần cả 2,
     * ví dụ phiếu kiểm kê check_type=Cả 2):
     *  - diff_qty != 0        -> increase()/decrease() tại vị trí thực tế
     *    (giữ nguyên logic cũ, không đổi).
     *  - actual_location_id khác system_location_id (bất kể diff_qty) ->
     *    relocate() CHUYỂN tồn kho vật lý từ system_location_id sang
     *    actual_location_id — không cộng/trừ số lượng, dùng lại đúng
     *    StockService::relocate() (đã dùng chung với chức năng "Chỉnh sửa
     *    vị trí" ở màn Tồn kho).
     *
     * Thứ tự thực hiện: relocate TRƯỚC, increase/decrease SAU — vì
     * increase()/decrease() thao tác trên dòng stock tại
     * actual_location_id (vị trí ĐÍCH sau khi đã relocate); nếu làm
     * ngược lại, increase() có thể tạo nhầm 1 dòng stock mới tại vị trí
     * thực tế trong khi dòng gốc ở vị trí hệ thống vẫn còn số lượng cũ
     * chưa được relocate, dẫn tới sai lệch tạm thời giữa 2 dòng.
     *
     * Không cần xử lý gì thêm với locked_by_adjustment_id ở đây — dòng đã
     * bị khóa từ lúc create()/update() (Draft), complete() chỉ đổi trạng
     * thái phiếu và cập nhật tồn kho thật.
     */
    public function complete(
        StockAdjustment $adjustment,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockAdjustment {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($adjustment->lock_version ?? 1));

        $completed = $this->runInTransaction(function () use ($adjustment, $version, $enforcePolicy) {
            // Thứ tự khóa thống nhất: phiếu cha (inventory_check) → phiếu (stock_adjustment) → kho → tồn (id tăng dần).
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
                'product_id'  => (int) $d->product_id,
                'lot_id'      => $d->lot_id ? (int) $d->lot_id : null,
                'location_id' => ($d->actual_location_id ?? $d->system_location_id) ? (int) ($d->actual_location_id ?? $d->system_location_id) : null,
                'serial_id'   => $d->serial_id ? (int) $d->serial_id : null,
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
                            'product_id'       => $detail->product_id,
                            'lot_id'           => $detail->lot_id,
                            'from_location_id' => $detail->system_location_id,
                            'to_location_id'   => $detail->actual_location_id,
                            'reference_id'     => $locked->id,
                            'reference_type'   => 'stock_adjustment',
                            'reference_code'   => $locked->code,
                            'note'             => $detail->note ?: $locked->note,
                        ]);

                        $relocated[$key] = true;
                    }
                }

                $diff = (float) $detail->diff_qty;

                if (abs($diff) < 0.0001) {
                    continue;
                }

                $params = [
                    'warehouse_id'     => $locked->warehouse_id,
                    'product_id'       => $detail->product_id,
                    'location_id'      => $detail->actual_location_id ?? $detail->system_location_id,
                    'lot_id'           => $detail->lot_id,
                    'serial_id'        => $detail->serial_id,
                    'quantity'         => abs($diff),
                    'transaction_type' => StockService::TYPE_ADJUSTMENT,
                    'reference_id'     => $locked->id,
                    'reference_type'   => 'stock_adjustment',
                    'reference_code'   => $locked->code,
                    'created_by'       => Auth::id(),
                    'note'             => $detail->note ?: $locked->note,
                ];

                if ($diff > 0) {
                    $this->stockService->increase($params);
                } else {
                    $this->stockService->decrease($params);
                }
            }

            $locked->update([
                'status'       => DocumentStatus::Completed->value,
                'approved_by'  => Auth::id(),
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

    /**
     * Khi toàn bộ dòng chênh lệch của phiếu kiểm kê đã được điều chỉnh xong
     * (thuộc các phiếu điều chỉnh đã Duyệt/Completed), tự động chuyển trạng thái
     * phiếu kiểm kê từ Điều chỉnh (Adjusting) sang Hoàn thành (Completed).
     */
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
                'status'       => InventoryCheckStatus::Completed->value,
                'lock_version' => $this->nextLockVersion($lockedCheck),
            ]);
        }
    }

    /**
     * Hủy phiếu điều chỉnh — chỉ cho phép khi còn Draft (chưa cập nhật tồn kho).
     *
     *  1. MỞ KHÓA lại toàn bộ dòng InventoryCheckDetail đang bị khóa bởi
     *     phiếu này, để các dòng đó có thể được chọn lại ở phiếu điều
     *     chỉnh khác.
     *  2. GIỮ NGUYÊN StockAdjustmentDetail của phiếu (KHÔNG xoá) — dùng
     *     làm lịch sử hiển thị lại trên show.blade.php khi phiếu đã
     *     Cancelled (bảng "Chi tiết điều chỉnh tồn kho" đọc trực tiếp
     *     $adjustment->details, không lọc theo status).
     *  3. DỌN DẸP Serial "thừa" (diff_qty > 0) đã được tạo mới ngay tại
     *     bước Lưu Draft (xem expandLotSerialDetails()) — các sê-ri này
     *     CHƯA từng cộng vào tồn kho thật (chỉ complete() mới làm việc
     *     đó), nên khi Hủy phải xoá hẳn, tránh để lại sê-ri "mồ côi"
     *     không gắn với lô/tồn kho nào thật sự. VÌ StockAdjustmentDetail
     *     của CHÍNH phiếu này vẫn còn tồn tại (bước 2), không thể tái sử
     *     dụng releaseUnusedSerials() nguyên bản (nó sẽ luôn thấy record
     *     của chính phiếu này và không bao giờ xoá) — dùng biến thể loại
     *     trừ $adjustment->id khỏi điều kiện "còn dùng".
     *
     * CỐ Ý KHÔNG rollback actual_qty/actual_location_id đã bị sửa tay
     * (nếu có) trên InventoryCheckDetail về giá trị trước đó — hệ thống
     * hiện chưa lưu snapshot gốc, và theo quyết định nghiệp vụ, Hủy phiếu
     * điều chỉnh không kéo theo hoàn tác thay đổi đã ghi nhận ở bước kiểm
     * kê thực tế.
     */
    public function cancel(
        StockAdjustment $adjustment,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockAdjustment {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($adjustment->lock_version ?? 1));

        $cancelled = $this->runInTransaction(function () use ($adjustment, $version, $enforcePolicy) {
            // Thứ tự khóa: phiếu cha (inventory_check) → phiếu (stock_adjustment).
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

            // Trả khóa: dòng kiểm kê có thể được chọn lại ở phiếu điều chỉnh mới.
            $this->adjustmentRepository->releaseCheckDetails((int) $locked->id);

            $locked->update([
                'status'       => DocumentStatus::Cancelled->value,
                'lock_version' => $this->nextLockVersion($locked),
            ]);

            $this->releaseUnusedSerialsExcludingAdjustment($newlyCreatedSerialIds, $locked->id);

            return $locked->fresh();
        });

        $adjustment->refresh();

        return $cancelled;
    }

    private function assertDraft(StockAdjustment $adjustment): void
    {
        if ($adjustment->status !== DocumentStatus::Draft) {
            throw new \DomainException('Chỉ có thể thao tác trên phiếu điều chỉnh ở trạng thái Nháp.');
        }
    }

    /**
     * Chiếm các dòng kiểm kê cho phiếu bằng UPDATE có điều kiện. Số dòng chiếm
     * được phải bằng số dòng yêu cầu; nếu không (có request khác vừa chiếm)
     * ném DomainException để transaction rollback — không bao giờ có 2 phiếu
     * điều chỉnh còn hiệu lực cho cùng 1 dòng.
     *
     * @param array<int> $checkDetailIds
     */
    private function claimOrFail(array $checkDetailIds, int $adjustmentId): void
    {
        $checkDetailIds = array_values(array_unique(array_map('intval', $checkDetailIds)));

        if ($this->adjustmentRepository->claimCheckDetails($checkDetailIds, $adjustmentId) !== count($checkDetailIds)) {
            throw new \DomainException(
                'Một số dòng kiểm kê vừa được phiếu điều chỉnh khác sử dụng. Vui lòng tải lại trang và chọn lại.'
            );
        }
    }

    /**
     * Mọi vị trí thực tế khác vị trí hệ thống phải là vị trí thực thuộc kho
     * của phiếu kiểm kê (xem assertActualLocationInWarehouse()).
     */
    private function assertActualLocations(InventoryCheck $inventoryCheck, $checkDetails): void
    {
        foreach ($checkDetails as $detail) {
            if ($detail->actual_location_id !== null
                && (int) $detail->actual_location_id !== (int) $detail->system_location_id) {
                $this->assertActualLocationInWarehouse((int) $inventoryCheck->warehouse_id, (int) $detail->actual_location_id);
            }
        }
    }

    /**
     * Chặn điều chỉnh vị trí sang kho khác / vị trí ảo (phía B của AB-003;
     * chặn ở StockService::relocate() là BA-008 do A làm).
     */
    private function assertActualLocationInWarehouse(int $warehouseId, int $locationId): void
    {
        $location = $this->adjustmentRepository->findLocation($locationId);

        if (! $location || ! $location->isInternal() || (int) $location->warehouse_id !== $warehouseId) {
            throw new \DomainException('Vị trí thực tế phải là vị trí thực thuộc kho của phiếu kiểm kê.');
        }
    }

    /**
     * Cập nhật phiếu điều chỉnh còn ở trạng thái Draft — thay thế toàn bộ
     * danh sách dòng chênh lệch và thông tin header (adjustment_date, note).
     *
     * Vì update() có thể BỎ BỚT hoặc THÊM MỚI dòng so với lần lưu trước,
     * ta phải: (1) mở khóa toàn bộ dòng cũ đang thuộc phiếu này trước khi
     * kiểm tra, để không tự đụng chính mình; (2) kiểm tra lock với danh
     * sách dòng MỚI được chọn; (3) khóa lại đúng danh sách mới sau khi lưu
     * thành công.
     */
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
        $version   = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($adjustment->lock_version ?? 1));
        $detailIds = array_values(array_unique(array_map('intval', $detailIds)));
        sort($detailIds);

        $updated = $this->runInTransaction(function () use ($adjustment, $header, $detailIds, $existingSerialIds, $newSerialNumbers, $actualQtyOverrides, $actualLocationOverrides, $version, $enforcePolicy) {
            // Thứ tự khóa thống nhất: phiếu cha (inventory_check) → phiếu (stock_adjustment) → chi tiết kiểm kê (id tăng dần).
            $inventoryCheck = $this->adjustmentRepository->lockInventoryCheck((int) $adjustment->check_id)
                ?? throw new \DomainException('Không tìm thấy phiếu kiểm kê gốc.');

            $locked = $this->adjustmentRepository->lockAdjustment((int) $adjustment->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('update', $locked, $enforcePolicy);
            $this->assertDraft($locked);

            // Mở khóa toàn bộ dòng cũ đang thuộc phiếu này — tránh phiếu
            // đang sửa tự chặn chính mình ở bước kiểm tra lock bên dưới.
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

            $expandedDetails = $this->expandLotSerialDetails($checkDetails, $existingSerialIds, $newSerialNumbers, $inventoryCheck->check_type);

            $this->auditedUpdate($locked, 'details', function () use ($locked, $header, $expandedDetails) {
                $locked->update([
                    'adjustment_date' => $header['adjustment_date'],
                    'note'            => $header['note'] ?? null,
                    'lock_version'    => $this->nextLockVersion($locked),
                ]);

                $this->adjustmentRepository->deleteDetails($locked);
                $this->adjustmentRepository->createDetailsFromCheckDetails($locked, $expandedDetails);
            });

            $this->releaseUnusedSerials($oldNewlyCreatedSerialIds);

            $this->claimOrFail($checkDetails->pluck('id')->all(), (int) $locked->id);

            return $locked->fresh('details');
        });

        $adjustment->refresh();

        return $updated;
    }

    /**
     * Dựng thông báo lỗi liệt kê các dòng đã bị khóa bởi phiếu điều chỉnh
     * khác, kèm mã phiếu đang khóa để người dùng biết cần xử lý ở đâu.
     */
    private function buildLockedMessage($alreadyLocked): string
    {
        $lines = $alreadyLocked->map(function ($d) {
            $productName = $d->product?->name ?? 'N/A';
            $lotCode     = $d->lot?->lot_code ?? '-';
            $adjCode     = $d->lockedByAdjustment?->code ?? ('#' . $d->locked_by_adjustment_id);

            return "{$productName} (Lô {$lotCode}) — đã thuộc phiếu {$adjCode}";
        })->implode('; ');

        return "Các dòng sau đã được điều chỉnh ở phiếu khác: {$lines}.";
    }

    /**
     * Áp giá trị Vị trí thực tế / Tồn thực tế do người dùng SỬA TAY ngay
     * tại form điều chỉnh lên từng $checkDetails, đồng thời GHI NGƯỢC LẠI
     * bảng inventory_check_detail để card "Chi tiết kiểm kê" (trang kiểm
     * kê gốc) luôn phản ánh đúng giá trị mới nhất.
     *
     * QUAN TRỌNG:
     *  - diff_qty là CỘT TÍNH TOÁN (computed column, xem migration
     *    inventory_check_detail) theo công thức actual_qty - system_qty —
     *    chỉ cần update actual_qty, diff_qty tự khớp lại, KHÔNG update
     *    diff_qty trực tiếp (SQL Server sẽ báo lỗi cột computed).
     *  - Trả về Collection MỚI (không mutate $checkDetails gốc) với các
     *    thuộc tính actual_qty/actual_location_id/diff_qty đã cập nhật
     *    trong bộ nhớ, để expandLotSerialDetails() và
     *    createDetailsFromCheckDetails() đọc đúng giá trị mới ngay trong
     *    cùng transaction mà không cần round-trip DB lại.
     *  - $checkType QUYẾT ĐỊNH cột nào được phép sửa, tương ứng đúng loại
     *    phiếu kiểm kê gốc — CHẶN Ở SERVER, không chỉ dựa vào input
     *    disabled phía client (form.blade.php chỉ disable cho UX, không
     *    đủ để tin cậy vì request có thể bị giả mạo):
     *      Quantity (chỉ kiểm số lượng) -> bỏ qua actualLocationOverrides
     *      Location (chỉ kiểm vị trí)   -> bỏ qua actualQtyOverrides
     *      Both                         -> áp dụng cả 2 như bình thường
     *
     * @param array<int,numeric> $actualQtyOverrides      keyed by check_detail_id
     * @param array<int,int>     $actualLocationOverrides keyed by check_detail_id
     */
    private function applyActualOverrides($checkDetails, array $actualQtyOverrides, array $actualLocationOverrides, InventoryCheckType $checkType): \Illuminate\Support\Collection
    {
        if ($checkType === InventoryCheckType::Quantity) {
            $actualLocationOverrides = [];
        } elseif ($checkType === InventoryCheckType::Location) {
            $actualQtyOverrides = [];
        }

        if (empty($actualQtyOverrides) && empty($actualLocationOverrides)) {
            return $checkDetails instanceof \Illuminate\Support\Collection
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
                // B10: chỉ ghi cột THỰC SỰ đổi. Trước đây luôn ghi actual_qty
                // = (float) NULL = 0, nên sửa tay vị trí của phiếu "Theo vị
                // trí" (actual_qty NULL, không đếm số lượng) biến thành đếm
                // 0 và sinh chênh lệch -tồn, duyệt sẽ trừ tồn sai.
                $changes = [];

                if ($qtyChanged) {
                    $changes['actual_qty'] = $newActualQty;
                }

                if ($locationChanged) {
                    $changes['actual_location_id'] = $newActualLocationId;
                }

                // Ghi thẳng xuống DB ngay — diff_qty (computed) tự tính lại.
                InventoryCheckDetail::where('id', $detail->id)->update($changes);

                // Cập nhật lại object trong bộ nhớ để các bước sau (bung
                // Lô+Sê-ri, ghi StockAdjustmentDetail) dùng đúng giá trị mới
                // mà không cần load lại từ DB.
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

    /**
     * "Bung" các dòng InventoryCheckDetail đại diện cho CẢ LÔ (theo dõi
     * Lô+Sê-ri, serial_id = null) thành nhiều dòng tương đương — mỗi dòng
     * ứng với 1 sê-ri cụ thể — để giữ nguyên cơ chế
     * StockAdjustmentService::complete() (trừ/cộng CHÍNH XÁC theo serial_id).
     *
     * - diff_qty < 0 (THIẾU): dùng $existingSerialIds — sê-ri ĐÃ CÓ SẴN
     *   trong lô, được người dùng chọn để loại bỏ khỏi tồn.
     * - diff_qty > 0 (THỪA): dùng $newSerialNumbers — mã sê-ri MỚI (gõ tự
     *   do), sẽ được firstOrCreate() ngay tại bước Lưu (Draft) — tương tự
     *   nguyên tắc ở StockReceiptService — rồi cộng vào lô khi complete().
     *
     * Các dòng bình thường (theo Lô, hoặc đã có sẵn serial_id) giữ nguyên.
     *
     * $checkType: phiếu kiểm kê theo VỊ TRÍ (Location) không hề kiểm số
     * lượng, nên KHÔNG BAO GIỜ bung Lô+Sê-ri ở đây, kể cả khi dữ liệu gốc
     * (bất thường/lịch sử cũ) có diff_qty != 0 — coi mọi dòng là "bình
     * thường", giữ nguyên, không đòi hỏi existing_serial_ids/
     * new_serial_numbers. Đây là lớp chặn THỨ 2 ở server (lớp 1 là
     * applyActualOverrides() không cho sửa actual_qty với loại phiếu này),
     * phòng trường hợp dữ liệu actual_qty gốc trong DB tự nó đã lệch.
     */
    private function expandLotSerialDetails($checkDetails, array $existingSerialIds, array $newSerialNumbers, InventoryCheckType $checkType): \Illuminate\Support\Collection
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
            $requiredCount = (int) abs($diff);

            if ($diff < 0) {
                // ── THIẾU: chọn sê-ri có sẵn trong lô để loại bỏ ──────────
                $selectedSerialIds = array_map('intval', $existingSerialIds[$detail->id] ?? []);

                if (count($selectedSerialIds) !== $requiredCount) {
                    throw new \DomainException(
                        "Vật tư {$detail->product?->name} (Lô {$detail->lot?->lot_code}): "
                        . "cần chọn đúng {$requiredCount} sê-ri bị thiếu, hiện đã chọn " . count($selectedSerialIds) . '.'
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
                        . 'một hoặc nhiều sê-ri đã chọn không thuộc lô này.'
                    );
                }

                foreach ($selectedSerialIds as $serialId) {
                    $result->push($this->buildExpandedDetail($detail, $serialId, systemQty: 1, actualQty: 0));
                }

                continue;
            }

            // ── THỪA: tạo sê-ri mới rồi cộng vào lô ──────────────────────
            $serialNumbers = array_values(array_unique(array_filter(
                $newSerialNumbers[$detail->id] ?? [],
                fn ($sn) => trim((string) $sn) !== ''
            )));

            if (count($serialNumbers) !== $requiredCount) {
                throw new \DomainException(
                    "Vật tư {$detail->product?->name} (Lô {$detail->lot?->lot_code}): "
                    . "cần nhập đúng {$requiredCount} sê-ri thừa, hiện đã nhập " . count($serialNumbers) . '.'
                );
            }

            // Loại trừ sê-ri đã thuộc SẴN lô này ($detail->lot_id) khỏi
            // kiểm tra trùng — khi CHỈNH SỬA phiếu điều chỉnh mà không đổi
            // gì, các mã sê-ri người dùng gõ lại chính là sê-ri ĐÃ được
            // Serial::create() ở lần Lưu trước (xem firstOrCreate() bên
            // dưới), nên "trùng" ở đây là trùng với CHÍNH NÓ — hợp lệ,
            // không phải lỗi. Chỉ báo lỗi khi mã trùng với sê-ri thuộc lô
            // hoặc sản phẩm KHÁC (cùng pattern với StockReceiptService —
            // xem SerialRepository::findExistingSerialNumbers()).
            $conflictingSerialNumbers = $this->serialRepository->findExistingSerialNumbers(
                $detail->product_id,
                $serialNumbers,
                excludeLotIds: [$detail->lot_id]
            );

            if ($conflictingSerialNumbers->isNotEmpty()) {
                throw new \DomainException(
                    "Vật tư {$detail->product?->name} (Lô {$detail->lot?->lot_code}): "
                    . 'mã sê-ri "' . $conflictingSerialNumbers->implode('", "')
                    . '" đã tồn tại ở lô/sản phẩm khác, vui lòng dùng mã khác.'
                );
            }

            foreach ($serialNumbers as $serialNumber) {
                // firstOrCreate theo (product_id, serial_number): nếu sê-ri
                // này đã tồn tại VÀ thuộc đúng lô hiện tại (trường hợp Sửa
                // phiếu không đổi gì), trả về bản ghi CŨ thay vì tạo trùng
                // — an toàn vì đã loại trừ mọi trường hợp trùng với lô/sản
                // phẩm khác ở bước kiểm tra phía trên.
                $serial = $this->serialRepository->firstOrCreate(
                    $detail->product_id,
                    $serialNumber,
                    [
                        'lot_id' => $detail->lot_id,
                        'status' => LotSerialStatus::InStock,
                    ]
                );

                $result->push($this->buildExpandedDetail($detail, $serial->id, systemQty: 0, actualQty: 1));
            }
        }

        return $result;
    }

    /**
     * Nhân bản 1 dòng InventoryCheckDetail gộp thành 1 dòng ứng với đúng 1
     * sê-ri cụ thể — replicate() giữ nguyên mọi thuộc tính khác (vị trí,
     * uom, note...), chỉ đổi serial_id + qty. CỐ Ý giữ lại $detail->id gốc
     * (ghi đè sau replicate) vì createDetailsFromCheckDetails() chỉ đọc
     * ->id để ghi vào cột check_detail_id — nhiều dòng cùng trỏ về 1
     * check_detail_id gốc là đúng ý đồ (1 lô -> N sê-ri -> N dòng
     * StockAdjustmentDetail).
     */
    private function buildExpandedDetail($detail, int $serialId, float $systemQty, float $actualQty)
    {
        $expanded = $detail->replicate();
        $expanded->id = $detail->id;
        $expanded->serial_id  = $serialId;
        $expanded->system_qty = $systemQty;
        $expanded->actual_qty = $actualQty;

        return $expanded;
    }

    /**
     * Xoá các Serial trong $serialIds nếu KHÔNG còn được tham chiếu bởi bất
     * kỳ StockAdjustmentDetail nào khác (kể cả của phiếu khác) — dùng khi
     * update() thay đổi/loại bỏ mã sê-ri "thừa" đã nhập ở lần lưu trước,
     * tương tự nguyên tắc releaseUnusedSerials() bên StockReceiptService.
     */
    private function releaseUnusedSerials(array $serialIds): void
    {
        if (empty($serialIds)) {
            return;
        }

        foreach (array_unique($serialIds) as $serialId) {
            $stillUsed = StockAdjustmentDetail::where('serial_id', $serialId)->exists()
                || Stock::where('serial_id', $serialId)->exists();

            if (! $stillUsed) {
                Serial::where('id', $serialId)->delete();
            }
        }
    }

    /**
     * Biến thể của releaseUnusedSerials() dùng riêng cho cancel(): bỏ qua
     * (loại trừ) các StockAdjustmentDetail thuộc CHÍNH $excludeAdjustmentId
     * khi kiểm tra "còn được tham chiếu ở đâu khác không" — cần thiết vì
     * cancel() KHÔNG xoá StockAdjustmentDetail (giữ lại làm lịch sử hiển
     * thị trên show.blade.php), nên nếu dùng bản gốc, điều kiện "còn dùng"
     * sẽ luôn đúng do chính record của phiếu đang bị Hủy, khiến Serial
     * "thừa" không bao giờ được dọn dẹp.
     */
    private function releaseUnusedSerialsExcludingAdjustment(array $serialIds, int $excludeAdjustmentId): void
    {
        if (empty($serialIds)) {
            return;
        }

        foreach (array_unique($serialIds) as $serialId) {
            $stillUsed = StockAdjustmentDetail::where('serial_id', $serialId)
                    ->where('stock_adjustment_id', '!=', $excludeAdjustmentId)
                    ->exists()
                || Stock::where('serial_id', $serialId)->exists();

            if (! $stillUsed) {
                Serial::where('id', $serialId)->delete();
            }
        }
    }
}