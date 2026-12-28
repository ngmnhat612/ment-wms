<?php

namespace App\Services\StockMovement;

use App\Enums\DocumentStatus;
use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Enums\TrackingType;
use App\Models\Inventory\Serial;
use App\Models\StockMovement\StockIssue;
use App\Repositories\Contracts\Inventory\LotRepositoryInterface;
use App\Repositories\Contracts\Inventory\StockRepositoryInterface;
use App\Repositories\Contracts\Master\ProductRepositoryInterface;
use App\Repositories\Contracts\StockMovement\StockIssueRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\Inventory\StockFrozenException;
use App\Services\Inventory\StockService;

class StockIssueService
{
    use \App\Services\Concerns\AuditsDocumentChanges;
    use \App\Services\Concerns\HandlesDocumentConcurrency;
    use \App\Services\Concerns\NotifiesStockChanges;

    public function __construct(
        private StockIssueRepositoryInterface $issueRepository,
        private StockService $stockService,
        private ProductRepositoryInterface $productRepository,
        private LotRepositoryInterface $lotRepository,
        private StockRepositoryInterface $stockRepository,
    ) {}

    /**
     * Tạo phiếu xuất mới (luôn ở trạng thái Draft).
     * $lineRows: mảng lines[], mỗi line = 1 hàng UI (FLAT), gồm
     * product_id/uom_id/expected_qty + location_id/receiver_id/actual_qty/
     * lot_number/serial_numbers (chuỗi space-separated nếu là Lô+Sê-ri).
     * prepareLineRows() sẽ tự tách serial_numbers thành nhiều dòng detail con.
     *
     * Ngay khi tạo Draft, mọi dòng vật tư có xác định được lot_id/location_id
     * đều được GIỮ CHỖ (reserved_qty += expected_qty, tức số lượng "Xuất")
     * qua StockService::reserve(), để tồn kho hiển thị đúng là "Đang giữ"
     * thay vì vẫn khả dụng cho phiếu khác. lot_number giờ là BẮT BUỘC ở UI
     * và StockIssueRequest (rule 'required'), nên location_id + lot_id luôn
     * có sẵn ở đây. StockIssueRequest đã validate trước rằng Lô đã chọn
     * (tại Vị trí đã chọn) đủ tồn khả dụng cho expected_qty.
     */
    public function create(array $header, array $lineRows): StockIssue
    {
        $saved = $this->runInTransaction(function () use ($header, $lineRows) {
            $preparedLines = $this->prepareLineRows($lineRows);

            // Thứ tự khóa: kho → tồn (theo id tăng dần).
            $locationIds = collect($preparedLines)
                ->flatMap(fn ($l) => collect($l['details'] ?? [])->pluck('location_id'))
                ->filter()
                ->all();
            $this->stockService->assertNotFrozen((int) $header['warehouse_id'], $locationIds);
            $this->stockService->lockStocksInOrder((int) $header['warehouse_id'], $this->extractStockItemsFromPrepared($preparedLines));

            $issue = $this->auditedCreate('lines', function () use ($header, $preparedLines) {
                $issue = $this->issueRepository->create([
                    'warehouse_id'         => $header['warehouse_id'],
                    'stock_out_request_id' => $header['stock_out_request_id'] ?? null,
                    'code'                 => ($header['code'] ?? null) ?: $this->issueRepository->generateCode(),
                    'created_by'           => Auth::id(),
                    'status'               => DocumentStatus::Draft->value,
                    'note'                 => $header['note'] ?? null,
                    'issue_date'           => $header['issue_date'],
                    'lock_version'         => 1,
                ]);

                $this->issueRepository->replaceDetails($issue, $preparedLines);

                $this->reserveLines($issue, $preparedLines);

                return $issue;
            });

            return $issue->fresh();
        });

        $this->notifyStockChange(StockDocumentKind::Issue, StockDocumentAction::Created, $saved);

        return $saved;
    }

    /**
     * Cập nhật phiếu Draft. Thứ tự khóa: phiếu (stock_issue) → kho → tồn (theo id tăng dần).
     */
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
                    'note'                 => $header['note'] ?? null,
                    'issue_date'           => $header['issue_date'],
                    'lock_version'         => $this->nextLockVersion($locked),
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

    /**
     * Draft → Completed. Thứ tự khóa: phiếu (stock_issue) → kho → tồn (theo id tăng dần).
     */
    public function complete(
        StockIssue $issue,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): void {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($issue->lock_version ?? 1));

        $this->runInTransaction(function () use ($issue, $version, $enforcePolicy) {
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

            // A9: kiểm tra đóng băng kiểm kê lúc duyệt phiếu (khóa warehouses trước stocks).
            $this->assertNotFrozenForIssue($locked);
            $this->stockService->lockStocksInOrder((int) $locked->warehouse_id, $this->extractStockItemsFromIssue($locked));

            foreach ($locked->lines as $line) {
                $details = $line->details;
                $isSerialTracked = $details->count() > 1 || $details->first()?->serial_id;

                foreach ($details as $detail) {
                    $actualQty = (float) $detail->actual_qty;
                    $qty = $actualQty ?: (float) $line->expected_qty;
                    if ($qty <= 0) continue;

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
                        'warehouse_id'     => $locked->warehouse_id,
                        'product_id'       => $line->product_id,
                        'location_id'      => $detail->location_id,
                        'quantity'         => $qty,
                        'lot_id'           => $detail->lot_id,
                        'serial_id'        => $detail->serial_id,
                        'transaction_type' => StockService::TYPE_ISSUE,
                        'reference_id'     => $locked->id,
                        'reference_type'   => 'stock_issue',
                        'reference_code'   => $locked->code,
                        'created_by'       => Auth::id(),
                    ]);

                    $this->issueRepository->updateDetailActualQty($detail, $qty);
                }
            }

            $this->issueRepository->update($locked, [
                'status'       => DocumentStatus::Completed->value,
                'approved_by'  => Auth::id(),
                'lock_version' => $this->nextLockVersion($locked),
            ]);
        });

        $issue->refresh();
    }

    /**
     * A9: chặn duyệt phiếu xuất khi kho/vị trí xuất hàng đang đóng băng.
     * Thông báo nêu mã phiếu xuất và mã phiếu kiểm kê đang giữ băng.
     */
    private function assertNotFrozenForIssue(StockIssue $issue): void
    {
        $locationIds = $issue->lines->flatMap(fn ($line) => $line->details->pluck('location_id'))->all();

        try {
            $this->stockService->assertNotFrozen((int) $issue->warehouse_id, $locationIds);
        } catch (StockFrozenException $e) {
            throw new \DomainException("Không thể duyệt phiếu xuất {$issue->code}: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Hủy phiếu. Chỉ Draft mới được hủy. Phiếu Draft đã giữ chỗ (reserved_qty)
     * ngay từ lúc tạo/sửa, nên khi hủy PHẢI release để trả lại tồn khả dụng
     * cho các phiếu khác — không còn đúng như trước (Draft "chưa từng đụng
     * tồn kho" chỉ còn áp dụng cho quantity thật, không áp dụng cho reserved_qty).
     */
    public function cancel(
        StockIssue $issue,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): void {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($issue->lock_version ?? 1));

        $cancelled = $this->runInTransaction(function () use ($issue, $version, $enforcePolicy) {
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
                'status'       => DocumentStatus::Cancelled->value,
                'lock_version' => $this->nextLockVersion($locked),
            ]);
        });

        $issue->refresh();
        $this->notifyStockChange(StockDocumentKind::Issue, StockDocumentAction::Cancelled, $cancelled);
    }

    /** @return array<int, array{product_id:int, lot_id:?int, location_id:?int, serial_id:?int}> */
    private function extractStockItemsFromPrepared(array $preparedLines): array
    {
        $items = [];
        foreach ($preparedLines as $line) {
            foreach ($line['details'] ?? [] as $detail) {
                $items[] = [
                    'product_id'  => (int) $line['product_id'],
                    'lot_id'      => ! empty($detail['lot_id']) ? (int) $detail['lot_id'] : null,
                    'location_id' => ! empty($detail['location_id']) ? (int) $detail['location_id'] : null,
                    'serial_id'   => ! empty($detail['serial_id']) ? (int) $detail['serial_id'] : null,
                ];
            }
        }

        return $items;
    }

    /** @return array<int, array{product_id:int, lot_id:?int, location_id:?int, serial_id:?int}> */
    private function extractStockItemsFromIssue(StockIssue $issue): array
    {
        $items = [];
        foreach ($issue->lines as $line) {
            foreach ($line->details as $detail) {
                $items[] = [
                    'product_id'  => (int) $line->product_id,
                    'lot_id'      => $detail->lot_id ? (int) $detail->lot_id : null,
                    'location_id' => $detail->location_id ? (int) $detail->location_id : null,
                    'serial_id'   => $detail->serial_id ? (int) $detail->serial_id : null,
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

    /**
     * Giữ chỗ (reserve) cho toàn bộ dòng CHA (line) vừa được tạo cho 1 phiếu
     * Draft, theo số lượng Xuất (expected_qty) — KHÔNG dùng actual_qty, vì
     * actual_qty chỉ được xác nhận chính xác ở bước Complete. reserved_qty ở
     * giai đoạn Draft phản ánh đúng ý nghĩa "đang giữ chỗ cho số lượng dự kiến
     * xuất", đúng yêu cầu nghiệp vụ: Chọn Vật tư + nhập Xuất + chọn Vị trí ->
     * giữ chỗ.
     *
     * Với hàng theo Lô+Sê-ri, mỗi detail đã tách sẵn actual_qty=1/serial nên
     * tổng theo lot_id đúng bằng expected_qty (đã validate ở StockIssueRequest)
     * — reserve theo TỪNG detail (mỗi serial 1 lần) là đúng.
     * Với hàng không serial, chỉ có 1 detail — reserve theo expected_qty của
     * line (không phải actual_qty, có thể null/khác khi còn Draft).
     *
     * Chỉ reserve được dòng nào xác định đủ location_id + lot_id (bắt buộc để
     * StockService xác định đúng dòng `stocks`); dòng thiếu thông tin (ví dụ
     * chưa chọn vị trí/lô) sẽ được bỏ qua và chỉ giữ chỗ khi hoàn tất chỉnh sửa.
     */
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

                // Serial: mỗi detail = 1 serial = 1 đơn vị. Không serial: 1 detail
                // duy nhất, giữ chỗ đúng bằng expected_qty của line (số Xuất).
                $qty = $isSerialTracked
                    ? (float) ($detail['actual_qty'] ?? 1)
                    : (float) ($line['expected_qty'] ?? 0);

                if ($qty <= 0) {
                    continue;
                }

                $this->stockService->reserve([
                    'product_id'  => $line['product_id'],
                    'location_id' => $detail['location_id'],
                    'lot_id'      => $detail['lot_id'],
                    'serial_id'   => $detail['serial_id'] ?? null,
                    'quantity'    => $qty,
                ]);
            }
        }
    }

    /**
     * Bỏ giữ chỗ (release) cho toàn bộ dòng detail hiện có của 1 phiếu Draft
     * (dùng khi update/delete/cancel), dựa trên dữ liệu ĐANG có trong DB
     * (quan hệ lines.details đã được load trước khi gọi). Đối xứng với
     * reserveLines(): hàng theo Sê-ri release theo actual_qty=1/detail, hàng
     * không Sê-ri release theo expected_qty của line (khớp với lượng đã
     * reserve() lúc Draft, không phải actual_qty có thể khác/null).
     */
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

    /**
     * Bỏ giữ chỗ cho đúng 1 dòng detail, bỏ qua an toàn nếu thiếu location_id
     * hoặc lot_id (dòng đó chưa từng được reserve() thành công).
     */
    private function releaseDetail(StockIssue $issue, $line, $detail, float $qty): void
    {
        if ($qty <= 0 || empty($detail->location_id) || empty($detail->lot_id)) {
            return;
        }

        $this->stockService->release([
            'product_id'  => $line->product_id,
            'location_id' => $detail->location_id,
            'lot_id'      => $detail->lot_id,
            'serial_id'   => $detail->serial_id,
            'quantity'    => $qty,
        ]);
    }

    /**
     * Tầng CHA: chuẩn hóa từng dòng vật tư (line, = 1 hàng UI).
     */
    private function prepareLineRows(array $lineRows): array
    {
        $rows = [];

        foreach ($lineRows as $line) {
            if (empty($line['product_id']) || empty($line['expected_qty'])) {
                continue;
            }

            $rows[] = [
                'product_id'   => $line['product_id'],
                'uom_id'       => $line['uom_id'],
                'sn_id'        => ! empty($line['sn_id']) ? (int) $line['sn_id'] : null,
                'expected_qty' => $line['expected_qty'],
                'note'         => $line['note'] ?? null,
                'details'      => $this->prepareDetailRows($line),
            ];
        }

        return $rows;
    }

    /**
     * Tầng CON: resolve lot_id/serial_id THẬT (đã có sẵn trong hệ thống) cho
     * 1 line, TÁCH chuỗi serial_numbers (space-separated) thành nhiều dòng
     * detail — mỗi serial 1 dòng, actual_qty=1/dòng — khi sản phẩm là
     * LotAndSerial. Khác StockReceiptService: KHÔNG tạo mới Lô/Sê-ri, chỉ
     * tìm lô/serial đã tồn tại (vì issue chỉ được xuất hàng đã có tồn kho —
     * đã validate sự tồn tại này ở StockIssueRequest).
     */
    private function prepareDetailRows(array $line): array
    {
        $productId = $line['product_id'];
        $product   = $this->productRepository->findById($productId);

        $lotNumberInput = trim((string) ($line['lot_number'] ?? ''));
        $lotId = null;
        $lotNumber = null;

        if ($lotNumberInput !== '' && ctype_digit($lotNumberInput)) {
            $lot = $this->lotRepository->findByLotNumber((int) $lotNumberInput, (int) $productId);
            $lotId = $lot?->id;
            $lotNumber = $lot?->lot_number ?? (int) $lotNumberInput;
        }

        $commonAttrs = [
            'location_id'         => $line['location_id'] ?? null,
            'receiver_id'         => $line['receiver_id'] ?? null,
            'sub_warehouse'       => $line['sub_warehouse'] ?? null,
            'note'                => $line['note'] ?? null,
            'lot_number_snapshot' => $lotNumber,
        ];

        // Sản phẩm KHÔNG theo Sê-ri: 1 dòng detail duy nhất, actual_qty nhập tay.
        if (! $product?->isSerialTracked()) {
            return [array_merge($commonAttrs, [
                'lot_id'     => $lotId,
                'serial_id'  => null,
                'actual_qty' => is_numeric($line['actual_qty'] ?? null) ? $line['actual_qty'] : 0,
            ])];
        }

        // Sản phẩm theo Lô + Sê-ri: tách chuỗi "SN001 SN002 SN003" thành
        // N dòng detail, mỗi dòng 1 serial (đã có sẵn), actual_qty = 1/dòng.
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
                'lot_id'                 => $lotId ?? $serial?->lot_id,
                'serial_id'              => $serial?->id,
                'serial_number_snapshot' => $serialNumber,
                'actual_qty'             => 1,
            ]);
        }

        return $rows;
    }

/**
     * Tồn khả dụng (vị trí + lô + serial) của 1 sản phẩm, dùng cho AJAX gợi ý
     * Vị trí -> Lô -> Sê-ri ở form Phiếu xuất (StockIssueController::stockLocations()).
     *
     * Đây là NGHIỆP VỤ (quyết định khi nào "bung" 1 dòng tồn theo Lô thành
     * nhiều dòng theo từng Sê-ri, dựa trên tracking_type của sản phẩm), nên
     * đặt ở Service Layer — Controller chỉ gọi và trả JSON, không tự xử lý
     * (Rule #3: mọi nghiệp vụ phải đi qua Service Layer).
     *
     * LƯU Ý QUAN TRỌNG về own_reserved: đây là đại lượng THEO NHÓM
     * (location_id, lot_id) — lượng mà CHÍNH phiếu đang sửa ($issueId) đang
     * giữ chỗ ở nhóm đó, cần cộng lại vào available_qty để không tự chặn
     * chính mình. Với sản phẩm Lô+Sê-ri, 1 nhóm (location, lot) có thể gồm
     * NHIỀU dòng Stock con (1 dòng/serial). own_reserved PHẢI được cộng
     * ĐÚNG 1 LẦN vào tổng của cả nhóm — TUYỆT ĐỐI không cộng vào từng dòng
     * Stock con rồi sum lại, vì sẽ bị nhân lên N lần (N = số serial trong
     * nhóm), gây hiển thị sai available_qty (BUG ĐÃ GẶP: Khu C tồn thực 13
     * nhưng hiển thị 17 khi sửa phiếu, do own_reserved=1 của phiếu bị cộng
     * lặp vào từng dòng serial trước khi gộp tổng Lô).
     * Cách khắc phục: tính riêng $rawTotals (SUM quantity-reserved theo
     * nhóm, CHƯA có own_reserved), rồi cộng own_reserved đúng 1 lần theo
     * key nhóm để ra $lotTotals — không dùng closure per-row cho việc này.
     *
     * @return Collection<int, array{
     *     location_id:int, location_code:string, location_name:string,
     *     lot_id:int, lot_number:?string, expiry_date:?string,
     *     serial_id:?int, serial_number:?string, available_qty:float,
     * }>
     */
    public function getAvailableStockForIssue(int $productId, ?int $issueId = null): Collection
    {
        $product  = $this->productRepository->findById($productId);
        $tracking = (int) ($product?->tracking_type?->value ?? TrackingType::Lot->value);

        // own_reserved: lượng CHÍNH phiếu đang sửa ($issueId) đang giữ chỗ,
        // gộp theo (location_id, lot_id) — dữ liệu thô do Repository trả về,
        // Service quyết định cách áp dụng (Rule #3).
        $ownReserved = $issueId
            ? $this->stockRepository->ownReservedByLotLocation($issueId, $productId)
            : [];

        $groupKey = fn ($s) => $s->current_location_id . ':' . $s->lot_id;
        $rawQty   = fn ($s) => (float) $s->quantity - (float) $s->reserved_qty;

        $allStocks = $this->stockRepository->availableForIssue($productId);

        // Tổng RAW (quantity - reserved) theo từng NHÓM (location, lot) —
        // CHƯA cộng own_reserved. Tính theo nhóm để tránh nhân own_reserved
        // lên nhiều lần khi nhóm có nhiều dòng con (nhiều serial).
        $rawTotals = $allStocks->groupBy($groupKey)->map(fn ($group) => $group->sum($rawQty));

        // available_qty THẬT của từng nhóm = raw total + own_reserved,
        // own_reserved cộng ĐÚNG 1 LẦN cho cả nhóm (không theo từng dòng con).
        $lotTotals = $rawTotals->map(fn ($raw, $key) => $raw + ($ownReserved[$key] ?? 0));

        $stocks = $allStocks
            ->filter(fn ($s) => ($lotTotals[$groupKey($s)] ?? 0) > 0)
            ->values();

        $result = collect();

        foreach ($stocks as $s) {
            $lotKey = $groupKey($s);

            $baseRow = [
                'location_id'   => $s->current_location_id,
                'location_code' => $s->currentLocation?->code ?? '?',
                'location_name' => $s->currentLocation?->name ?? '',
                'lot_id'        => $s->lot_id,
                'lot_number'    => $s->lot?->lot_number,
                'expiry_date'   => $s->lot?->expiry_date?->format('Y-m-d'),
                'serial_id'     => $s->serial_id,
                'serial_number' => $s->serial?->serial_number,
                // Lô+Sê-ri: available_qty là tổng CHUNG của cả nhóm
                // (location+lot), gán như nhau cho mọi dòng serial "bung"
                // ra từ Lô đó. Lô-only (không serial): dùng giá trị riêng
                // của chính dòng đó (raw + own_reserved của nhóm).
                'available_qty' => $tracking === TrackingType::LotAndSerial->value && $s->lot_id
                    ? ($lotTotals[$lotKey] ?? 0)
                    : $rawQty($s) + ($ownReserved[$lotKey] ?? 0),
            ];

            // Trường hợp legacy: 1 dòng Lô gộp (serial_id NULL) cần bung ra
            // nhiều dòng serial ảo — giữ lại để tương thích dữ liệu cũ.
            if ($tracking === TrackingType::LotAndSerial->value && $s->lot_id && ! $s->serial_id) {
                $serials = $this->stockRepository->serialsInStock($productId, $s->lot_id);
                if ($serials->isNotEmpty()) {
                    foreach ($serials as $serial) {
                        $result->push(array_merge($baseRow, [
                            'serial_id'     => $serial->id,
                            'serial_number' => $serial->serial_number,
                        ]));
                    }
                    continue;
                }
            }

            $result->push($baseRow);
        }

        return $result->values();
    }
}
