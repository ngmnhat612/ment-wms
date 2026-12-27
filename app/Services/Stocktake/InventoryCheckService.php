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

        $this->assertNoActiveOverlap((int) $header['warehouse_id'], $scope, $locationIds);
        $this->assertNoUnresolvedDiscrepancy((int) $header['warehouse_id'], $scope, $locationIds);

        return DB::transaction(function () use ($header, $scope, $locationIds) {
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
                ]);

                $this->checkRepository->syncSelectedLocations(
                    $inventoryCheck,
                    $scope === InventoryCheckScope::ByArea ? $locationIds : []
                );
                $this->checkRepository->generateDetailsFromStock($inventoryCheck, $locationIds);

                return $inventoryCheck;
            });

            return $inventoryCheck;
        });
    }

    /**
     * Cập nhật thông tin phiếu kiểm kê còn Draft. Nếu $locationIds được
     * truyền vào (check_scope=ByArea), Chi tiết kiểm kê sẽ được TÁI SINH
     * HOÀN TOÀN theo Vị trí kiểm kê mới — xoá toàn bộ dòng cũ rồi generate
     * lại từ tồn kho hiện tại (giống hệt create()). An toàn vì phiếu Draft
     * chưa từng có số liệu đếm thực tế nào (chỉ InProgress mới đếm được).
     *
     * @param array<int> $locationIds Vị trí kiểm kê mới chọn — CHỈ có tác
     *  dụng khi check_scope=ByArea (bỏ qua nếu Toàn kho). Luôn được dùng để
     *  tái sinh lại Chi tiết kiểm kê, kể cả khi giống hệt lựa chọn cũ.
     */
    public function update(InventoryCheck $inventoryCheck, array $header, array $locationIds = []): InventoryCheck
    {
        $this->assertStatus($inventoryCheck, InventoryCheckStatus::Draft, 'chỉnh sửa');

        $scope = $header['check_scope'] instanceof InventoryCheckScope
            ? $header['check_scope']
            : InventoryCheckScope::from((int) $header['check_scope']);

        // Dùng location_ids MỚI (từ request) để kiểm tra trùng lặp — chính
        // xác hơn suy từ details cũ, vì giờ details sắp được tái sinh theo
        // giá trị mới này.
        $this->assertNoActiveOverlap(
            (int) $header['warehouse_id'],
            $scope,
            $scope === InventoryCheckScope::ByArea ? $locationIds : [],
            excludeCheckId: $inventoryCheck->id
        );

        return DB::transaction(function () use ($inventoryCheck, $header, $scope, $locationIds) {
            $this->auditedUpdate($inventoryCheck, 'selectedLocations', function () use ($inventoryCheck, $header, $scope, $locationIds) {
                $this->checkRepository->update($inventoryCheck, [
                    'warehouse_id' => $header['warehouse_id'],
                    'check_scope'  => $header['check_scope'],
                    'check_type'   => $header['check_type'],
                    'check_date'   => $header['check_date'],
                    'purpose'      => $header['purpose'] ?? null,
                    'note'         => $header['note'] ?? null,
                ]);

                // Tái sinh Chi tiết kiểm kê theo Vị trí kiểm kê MỚI. Áp dụng cho
                // cả 2 chiều chuyển đổi phạm vi (ByArea <-> EntireWarehouse),
                // không chỉ khi vẫn giữ ByArea — vì warehouse_id cũng có thể đã
                // đổi, khiến toàn bộ details cũ (thuộc kho khác) không còn hợp lệ.
                $this->checkRepository->syncSelectedLocations(
                    $inventoryCheck,
                    $scope === InventoryCheckScope::ByArea ? $locationIds : []
                );
                $this->checkRepository->deleteAllDetails($inventoryCheck);
                $this->checkRepository->generateDetailsFromStock($inventoryCheck, $scope === InventoryCheckScope::ByArea ? $locationIds : []);
            });

            return $inventoryCheck->fresh();
        });
    }

    /**
     * Draft -> InProgress. Cho phép thủ kho bắt đầu nhập số liệu đếm.
     * Tự động đóng băng kho (theo phạm vi của phiếu) để tránh sai lệch số liệu.
     *
     * Khóa dòng kho trước khi đổi trạng thái + đóng băng: StockFreezeGuard
     * khóa cùng dòng này trong transaction giao dịch tồn kho, nên giao dịch
     * đang chạy phải xong trước khi kiểm kê bắt đầu (và ngược lại).
     */
    public function start(InventoryCheck $inventoryCheck): InventoryCheck
    {
        $this->assertStatus($inventoryCheck, InventoryCheckStatus::Draft, 'bắt đầu kiểm kê');

        $unassigned = $inventoryCheck->details()->whereNull('assignment_id')->count();
        if ($unassigned > 0) {
            throw new \DomainException("Còn {$unassigned} dòng chưa gán người kiểm. Cần gán đủ người kiểm trước khi bắt đầu kiểm kê.");
        }

        return DB::transaction(function () use ($inventoryCheck) {
            $this->freezeRepository->lockWarehouse((int) $inventoryCheck->warehouse_id);

            $inventoryCheck->update(['status' => InventoryCheckStatus::InProgress->value]);

            $scope = $inventoryCheck->check_scope;

            $locationIds = [];

            if ($scope === InventoryCheckScope::ByArea) {
                // Vị trí đã chọn (gồm cả vị trí trống). Phiếu cũ tạo trước khi có
                // bảng này thì chưa có dòng nào -> dùng tạm vị trí trong chi tiết.
                $locationIds = $this->checkRepository->selectedLocationIds($inventoryCheck)
                    ?: $this->checkRepository->detailLocationIds($inventoryCheck);
            }

            // Phiếu Theo khu vực mà không còn vị trí nào thì giữ nguyên chi tiết:
            // sinh lại với danh sách rỗng sẽ lấy tồn của toàn kho.
            if ($scope === InventoryCheckScope::EntireWarehouse || $locationIds !== []) {
                $this->refreshSnapshot($inventoryCheck, $locationIds);
            }

            $this->freezeService->freeze($inventoryCheck, $scope->value, $locationIds);

            return $inventoryCheck->fresh();
        });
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
    public function updateDetails(InventoryCheck $inventoryCheck, array $rows): void
    {
        $this->assertStatus($inventoryCheck, InventoryCheckStatus::InProgress, 'cập nhật số liệu đếm');

        DB::transaction(function () use ($inventoryCheck, $rows) {
            $detailIds = array_column($rows, 'id');

            $details = $inventoryCheck->details()
                ->whereIn('id', $detailIds)
                ->get()
                ->keyBy('id');

            $old = $new = [];

            foreach ($rows as $row) {
                $detail = $details->get($row['id'] ?? null);

                if (! $detail) {
                    continue;
                }

                // Dùng chuỗi sentinel để phân biệt 3 trường hợp:
                //  - key 'actual_qty' KHÔNG tồn tại trong $row (kiểm kê Theo
                //    vị trí, form không gửi field này) -> giữ nguyên giá trị
                //    actual_qty đã lưu trước đó, KHÔNG ghi đè thành null.
                //  - $row['actual_qty'] === '' hoặc null (người dùng xóa
                //    trắng ô nhập, hoặc chưa nhập) -> lưu null.
                //  - có giá trị thật -> lưu giá trị đó.
                $actualQty = array_key_exists('actual_qty', $row) ? $row['actual_qty'] : '__NOT_SENT__';

                $actualQtyToSave = $actualQty === '__NOT_SENT__'
                    ? $detail->actual_qty
                    : (($actualQty !== '' && $actualQty !== null) ? $actualQty : null);

                $actualLocationId = (($row['actual_location_id'] ?? '') !== '')
                    ? $row['actual_location_id']
                    : $detail->actual_location_id;

                if (($row['actual_location_id'] ?? '') !== '') {
                    $this->assertValidActualLocation($inventoryCheck, (int) $actualLocationId);
                }

                $detail->fill([
                    'actual_qty'         => $actualQtyToSave,
                    'actual_location_id' => $actualLocationId,
                ]);

                foreach (array_keys($detail->getDirty()) as $field) {
                    $key = "dòng {$detail->id} · {$field}";
                    $old[$key] = $detail->getOriginal($field);
                    $new[$key] = $detail->getAttribute($field);
                }

                $detail->save();

                // diff_qty là computed column (storedAs) ở SQL Server — model
                // trong bộ nhớ KHÔNG tự cập nhật giá trị này sau update(),
                // nên phải refresh() để lấy đúng giá trị DB vừa tính lại.
                $detail->refresh();
            }

            if ($new) {
                $this->logCheck($inventoryCheck, 'counted', 'Nhập kết quả đếm', ['old' => $old, 'attributes' => $new]);
            }
        });
    }

    /**
     * InProgress -> Completed. Chốt số liệu kiểm kê thực tế.
     * Tự động mở toàn bộ đóng băng còn hiệu lực của phiếu (nếu có).
     *
     * B10: KHÔNG cho hoàn thành khi còn dòng chưa đếm (quy tắc "đã đếm" theo
     * check_type, xem InventoryCheckRepositoryInterface::uncountedDetails()).
     * Khóa dòng phiếu trong transaction rồi đọc lại trạng thái, để hai lần
     * bấm "Hoàn thành" đồng thời không chạy chồng nhau.
     */
    public function complete(InventoryCheck $inventoryCheck): InventoryCheck
    {
        $this->assertStatus($inventoryCheck, InventoryCheckStatus::InProgress, 'hoàn thành kiểm kê');

        return DB::transaction(function () use ($inventoryCheck) {
            $locked = $this->checkRepository->lockForUpdate((int) $inventoryCheck->id);

            if (! $locked) {
                throw new \DomainException('Không tìm thấy phiếu kiểm kê.');
            }

            $this->assertStatus($locked, InventoryCheckStatus::InProgress, 'hoàn thành kiểm kê');
            $this->assertAllCounted($locked);

            $activeFreeze = $locked->freezes()->whereNull('unfrozen_at')->first();

            if ($activeFreeze) {
                $this->freezeRepository->unfreeze($activeFreeze);
            }

            $hasDiscrepancy = $this->checkRepository->discrepancyDetails($locked)->isNotEmpty();

            $locked->update([
                'status' => ($hasDiscrepancy ? InventoryCheckStatus::Adjusting : InventoryCheckStatus::Completed)->value,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Gán (hoặc bỏ gán khi $employeeId = null) người đếm cho các dòng kiểm kê.
     * Dành cho A10. Chỉ cho phép khi phiếu Nháp hoặc Đang kiểm kê; người đếm
     * phải là nhân viên đang hoạt động và được phân công vào kho của phiếu.
     *
     * @param  array<int>  $detailIds  ID các dòng inventory_check_detail của phiếu này
     * @return int Số dòng đã cập nhật
     * @throws \DomainException
     */
    public function assignCounter(InventoryCheck $inventoryCheck, array $detailIds, ?int $employeeId): int
    {
        if ($inventoryCheck->status !== InventoryCheckStatus::Draft) {
            throw new \DomainException('Chỉ có thể gán người kiểm khi phiếu ở trạng thái Nháp.');
        }

        if ($employeeId !== null
            && ! $this->checkRepository->isActiveEmployeeInWarehouse($employeeId, (int) $inventoryCheck->warehouse_id)) {
            throw new \DomainException('Người kiểm phải là nhân viên bộ phận Kho đang hoạt động và được phân công vào kho của phiếu kiểm kê.');
        }

        return DB::transaction(function () use ($inventoryCheck, $detailIds, $employeeId) {
            $count = $this->checkRepository->assignCounter($inventoryCheck, $detailIds, $employeeId);

            if ($count > 0) {
                $this->logCheck($inventoryCheck, 'assigned', 'Giao người kiểm', [
                    'attributes' => ['employee_id' => $employeeId, 'detail_ids' => array_values($detailIds)],
                ]);
            }

            return $count;
        });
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
    public function cancel(InventoryCheck $inventoryCheck): InventoryCheck
    {
        if (! in_array($inventoryCheck->status, [InventoryCheckStatus::Draft, InventoryCheckStatus::InProgress], true)) {
            throw new \DomainException('Chỉ có thể hủy phiếu ở trạng thái Nháp hoặc Đang kiểm kê.');
        }

        return DB::transaction(function () use ($inventoryCheck) {
            $activeFreeze = $inventoryCheck->freezes()->whereNull('unfrozen_at')->first();

            if ($activeFreeze) {
                $this->freezeRepository->unfreeze($activeFreeze);
            }

            $inventoryCheck->update(['status' => InventoryCheckStatus::Cancelled->value]);

            return $inventoryCheck->fresh();
        });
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