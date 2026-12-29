<?php

namespace App\Services\StockMovement;

use App\Enums\DocumentStatus;
use App\Enums\LotSerialStatus;
use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Inventory\Stock;
use App\Models\StockMovement\StockIssueDetail;
use App\Models\StockMovement\StockReceipt;
use App\Models\StockMovement\StockReceiptDetail;
use App\Repositories\Contracts\Inventory\LotRepositoryInterface;
use App\Repositories\Contracts\Inventory\SerialRepositoryInterface;
use App\Repositories\Contracts\Master\ProductRepositoryInterface;
use App\Repositories\Contracts\StockMovement\StockReceiptRepositoryInterface;
use App\Services\Concerns\AuditsDocumentChanges;
use App\Services\Concerns\CodeGeneratorService;
use App\Services\Concerns\HandlesDocumentConcurrency;
use App\Services\Concerns\NotifiesStockChanges;
use App\Services\Inventory\StockFrozenException;
use App\Services\Inventory\StockService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StockReceiptService
{
    use AuditsDocumentChanges;
    use HandlesDocumentConcurrency;
    use NotifiesStockChanges;

    public function __construct(
        private StockReceiptRepositoryInterface $receiptRepository,
        private StockService $stockService,
        private ProductRepositoryInterface $productRepository,
        private LotRepositoryInterface $lotRepository,
        private SerialRepositoryInterface $serialRepository,
        private CodeGeneratorService $codeGenerator,
    ) {}

    public function create(array $header, array $lineRows): StockReceipt
    {
        $saved = $this->runInTransaction(function () use ($header, $lineRows) {
            $receipt = $this->auditedCreate('lines', function () use ($header, $lineRows) {
                $receipt = $this->receiptRepository->create([
                    'warehouse_id' => $header['warehouse_id'],
                    'stock_in_request_id' => $header['stock_in_request_id'] ?? null,
                    'code' => ($header['code'] ?? null) ?: $this->receiptRepository->generateCode(),
                    'created_by' => Auth::id(),
                    'status' => DocumentStatus::Draft->value,
                    'note' => $header['note'] ?? null,
                    'receipt_date' => $header['receipt_date'],
                    'lock_version' => 1,
                ]);

                $this->receiptRepository->replaceDetails($receipt, $this->prepareLineRows($lineRows, $receipt));

                return $receipt;
            });

            return $receipt->fresh();
        });

        $this->notifyStockChange(StockDocumentKind::Receipt, StockDocumentAction::Created, $saved);

        return $saved;
    }

    public function update(
        StockReceipt $receipt,
        array $header,
        array $lineRows,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockReceipt {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($receipt->lock_version ?? 1));

        $saved = $this->runInTransaction(function () use ($receipt, $header, $lineRows, $version, $enforcePolicy) {
            $locked = $this->receiptRepository->lockForUpdate((int) $receipt->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('update', $locked, $enforcePolicy);
            $this->assertDraft($locked, 'chỉnh sửa');

            $oldLotIds = $locked->details()->whereNotNull('lot_id')->pluck('lot_id')->unique()->all();
            $oldSerialIds = $locked->details()->whereNotNull('serial_id')->pluck('serial_id')->unique()->all();

            $this->auditedUpdate($locked, 'lines', function () use ($locked, $header, $lineRows) {
                $this->receiptRepository->update($locked, [
                    'stock_in_request_id' => $header['stock_in_request_id'] ?? null,
                    'note' => $header['note'] ?? null,
                    'receipt_date' => $header['receipt_date'],
                    'lock_version' => $this->nextLockVersion($locked),
                ]);

                $this->receiptRepository->replaceDetails($locked, $this->prepareLineRows($lineRows, $locked));
            });

            $this->releaseUnusedSerials($oldSerialIds);
            $this->releaseUnusedLots($oldLotIds);

            return $locked->fresh();
        });

        $receipt->refresh();
        $this->notifyStockChange(StockDocumentKind::Receipt, StockDocumentAction::Updated, $saved);

        return $saved;
    }

    public function approve(
        StockReceipt $receipt,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): void {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($receipt->lock_version ?? 1));

        $this->runInTransaction(function () use ($receipt, $version, $enforcePolicy) {
            $locked = $this->receiptRepository->lockForUpdate((int) $receipt->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('approve', $locked, $enforcePolicy);

            if ($locked->status !== DocumentStatus::Draft) {
                throw new \DomainException('Chỉ có thể duyệt phiếu đang ở trạng thái Nháp.');
            }

            $locked->load('lines.details');

            if ($locked->lines->isEmpty()) {
                throw new \DomainException('Phiếu chưa có hàng hóa. Vui lòng thêm ít nhất một dòng.');
            }

            $this->assertNotFrozenForReceipt($locked);

            $stockItems = [];
            foreach ($locked->lines as $line) {
                foreach ($line->details as $detail) {
                    $stockItems[] = [
                        'product_id' => (int) $line->product_id,
                        'lot_id' => $detail->lot_id ? (int) $detail->lot_id : null,
                        'location_id' => $detail->location_id ? (int) $detail->location_id : null,
                        'serial_id' => $detail->serial_id ? (int) $detail->serial_id : null,
                    ];
                }
            }
            $this->stockService->lockStocksInOrder((int) $locked->warehouse_id, $stockItems);

            foreach ($locked->lines as $line) {
                foreach ($line->details as $detail) {
                    $qty = $detail->actual_qty ?? $line->expected_qty;
                    if ($qty <= 0) {
                        continue;
                    }

                    $this->stockService->increase([
                        'warehouse_id' => $locked->warehouse_id,
                        'product_id' => $line->product_id,
                        'location_id' => $detail->location_id,
                        'quantity' => $qty,
                        'lot_id' => $detail->lot_id,
                        'serial_id' => $detail->serial_id,
                        'transaction_type' => StockService::TYPE_RECEIPT,
                        'reference_id' => $locked->id,
                        'reference_type' => 'stock_receipt',
                        'reference_code' => $locked->code,
                        'note' => "Nhập kho từ phiếu {$locked->code}",
                        'created_by' => Auth::id(),
                    ]);

                    $this->receiptRepository->updateDetailActualQty($detail, $qty);
                }
            }

            $this->receiptRepository->update($locked, [
                'status' => DocumentStatus::Completed,
                'approved_by' => Auth::id(),
                'lock_version' => $this->nextLockVersion($locked),
            ]);
        });

        $receipt->refresh();
    }

    private function assertNotFrozenForReceipt(StockReceipt $receipt): void
    {
        $locationIds = $receipt->lines->flatMap(fn ($line) => $line->details->pluck('location_id'))->all();

        try {
            $this->stockService->assertNotFrozen((int) $receipt->warehouse_id, $locationIds);
        } catch (StockFrozenException $e) {
            throw new \DomainException("Không thể duyệt phiếu nhập {$receipt->code}: {$e->getMessage()}", 0, $e);
        }
    }

    public function cancel(
        StockReceipt $receipt,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): void {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($receipt->lock_version ?? 1));

        $cancelled = $this->runInTransaction(function () use ($receipt, $version, $enforcePolicy) {
            $locked = $this->receiptRepository->lockForUpdate((int) $receipt->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('cancel', $locked, $enforcePolicy);

            if ($locked->status === DocumentStatus::Completed) {
                throw new \DomainException('Không thể hủy phiếu đã hoàn thành. Vui lòng tạo phiếu điều chỉnh.');
            }

            if ($locked->status === DocumentStatus::Cancelled) {
                throw new \DomainException('Phiếu đã được hủy trước đó.');
            }

            $lotIds = $locked->details()->whereNotNull('lot_id')->pluck('lot_id')->unique()->all();
            $serialIds = $locked->details()->whereNotNull('serial_id')->pluck('serial_id')->unique()->all();

            $updated = $this->receiptRepository->update($locked, [
                'status' => DocumentStatus::Cancelled->value,
                'lock_version' => $this->nextLockVersion($locked),
            ]);

            $this->releaseUnusedSerials($serialIds);
            $this->releaseUnusedLots($lotIds);

            return $updated;
        });

        $receipt->refresh();
        $this->notifyStockChange(StockDocumentKind::Receipt, StockDocumentAction::Cancelled, $cancelled);
    }

    private function assertDraft(StockReceipt $receipt, string $action): void
    {
        if ($receipt->status !== DocumentStatus::Draft) {
            throw new \DomainException("Chỉ có thể {$action} phiếu ở trạng thái Nháp.");
        }
    }

    private function releaseUnusedLots(array $lotIds): void
    {
        if (empty($lotIds)) {
            return;
        }

        foreach ($lotIds as $lotId) {
            $usedByActiveReceiptDetail = StockReceiptDetail::where('stock_receipt_detail.lot_id', $lotId)
                ->join('stock_receipt_line', 'stock_receipt_line.id', '=', 'stock_receipt_detail.stock_receipt_line_id')
                ->join('stock_receipt', 'stock_receipt.id', '=', 'stock_receipt_line.stock_receipt_id')
                ->where('stock_receipt.status', '!=', DocumentStatus::Cancelled->value)
                ->exists();

            $usedByActiveIssueDetail = StockIssueDetail::where('stock_issue_detail.lot_id', $lotId)
                ->join('stock_issue_line', 'stock_issue_line.id', '=', 'stock_issue_detail.stock_issue_line_id')
                ->join('stock_issue', 'stock_issue.id', '=', 'stock_issue_line.stock_issue_id')
                ->where('stock_issue.status', '!=', DocumentStatus::Cancelled->value)
                ->exists();

            $usedByCheckDetail = DB::table('inventory_check_detail')->where('lot_id', $lotId)->exists();
            $usedByAdjustDetail = DB::table('stock_adjustment_details')->where('lot_id', $lotId)->exists();
            $usedByStock = Stock::where('lot_id', $lotId)->exists();

            $usedBySerial = Serial::where('lot_id', $lotId)->exists();

            $stillUsed = $usedByActiveReceiptDetail || $usedByActiveIssueDetail || $usedByCheckDetail
                || $usedByAdjustDetail || $usedByStock || $usedBySerial;

            if (! $stillUsed) {
                Lot::where('id', $lotId)->delete();
            }
        }
    }

    private function releaseUnusedSerials(array $serialIds): void
    {
        if (empty($serialIds)) {
            return;
        }

        foreach ($serialIds as $serialId) {
            if ($this->isSerialSafeToRelease($serialId)) {
                Serial::where('id', $serialId)->delete();
            }
        }
    }

    private function reusableOldLot(int $oldLotId, int $productId, StockReceipt $receipt): ?Lot
    {
        $lot = Lot::where('id', $oldLotId)
            ->where('product_id', $productId)
            ->first();

        if (! $lot) {
            return null;
        }

        $usedElsewhere = StockReceiptDetail::where('lot_id', $oldLotId)
            ->whereNotExists(function ($sub) use ($receipt) {
                $sub->select(DB::raw(1))
                    ->from('stock_receipt_line')
                    ->whereColumn('stock_receipt_line.id', 'stock_receipt_detail.stock_receipt_line_id')
                    ->where('stock_receipt_line.stock_receipt_id', $receipt->id);
            })
            ->exists()
            || StockIssueDetail::where('lot_id', $oldLotId)->exists()
            || DB::table('inventory_check_detail')->where('lot_id', $oldLotId)->exists()
            || DB::table('stock_adjustment_details')->where('lot_id', $oldLotId)->exists()
            || Stock::where('lot_id', $oldLotId)->exists()
            || Serial::where('lot_id', $oldLotId)->exists();

        return $usedElsewhere ? null : $lot;
    }

    private function isSerialSafeToRelease(int $serialId): bool
    {
        $usedByActiveReceiptDetail = StockReceiptDetail::where('stock_receipt_detail.serial_id', $serialId)
            ->join('stock_receipt_line', 'stock_receipt_line.id', '=', 'stock_receipt_detail.stock_receipt_line_id')
            ->join('stock_receipt', 'stock_receipt.id', '=', 'stock_receipt_line.stock_receipt_id')
            ->where('stock_receipt.status', '!=', DocumentStatus::Cancelled->value)
            ->exists();

        $usedByActiveIssueDetail = StockIssueDetail::where('stock_issue_detail.serial_id', $serialId)
            ->join('stock_issue_line', 'stock_issue_line.id', '=', 'stock_issue_detail.stock_issue_line_id')
            ->join('stock_issue', 'stock_issue.id', '=', 'stock_issue_line.stock_issue_id')
            ->where('stock_issue.status', '!=', DocumentStatus::Cancelled->value)
            ->exists();

        $usedByCheckDetail = DB::table('inventory_check_detail')->where('serial_id', $serialId)->exists();
        $usedByAdjustDetail = DB::table('stock_adjustment_details')->where('serial_id', $serialId)->exists();
        $usedByStock = Stock::where('serial_id', $serialId)->exists();

        $usedElsewhere = $usedByActiveReceiptDetail || $usedByActiveIssueDetail
            || $usedByCheckDetail || $usedByAdjustDetail || $usedByStock;

        return ! $usedElsewhere;
    }

    private function prepareLineRows(array $lineRows, StockReceipt $receipt): array
    {

        $oldLotIdsOfThisReceipt = $receipt->exists
            ? $receipt->details()->whereNotNull('lot_id')->pluck('lot_id')->unique()->all()
            : [];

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
                'details' => $this->prepareDetailRows($line, $receipt, $oldLotIdsOfThisReceipt),
            ];
        }

        return $rows;
    }

    private function prepareDetailRows(array $line, StockReceipt $receipt, array $excludeLotIds = []): array
    {
        $productId = $line['product_id'];

        $product = $this->productRepository->findById($productId);

        $lotId = $line['lot_id'] ?? null;
        $lotNumberInput = trim((string) ($line['lot_number'] ?? ''));
        $oldLotId = ! empty($line['old_lot_id']) ? (int) $line['old_lot_id'] : null;
        $supplierId = $line['supplier_id'] ?? null;

        if (! $lotId) {
            if ($lotNumberInput === '') {

                $reusableLot = $oldLotId ? $this->reusableOldLot($oldLotId, $productId, $receipt) : null;

                if ($reusableLot) {
                    $lotNumber = $reusableLot->lot_number;
                    $lotCode = $reusableLot->lot_code;
                } else {

                    $generated = $this->generateUniqueLot($productId, $excludeLotIds);
                    $lotNumber = $generated['number'];
                    $lotCode = $generated['code'];
                }
            } else {
                $lotNumber = (int) $lotNumberInput;
                $lotCode = 'LO'.$lotNumber;
            }

            $lot = $this->lotRepository->firstOrCreate(
                $productId,
                $lotCode,
                [
                    'lot_number' => $lotNumber,
                    'supplier_id' => $supplierId,
                    'received_date' => $receipt->receipt_date,
                    'expiry_date' => $line['expiry_date'] ?? null,
                    'status' => LotSerialStatus::InStock,
                ]
            );
            $lotId = $lot->id;
        } else {

            $lotNumber = Lot::where('id', $lotId)->value('lot_number');
        }

        $lotProductId = Lot::where('id', $lotId)->value('product_id');
        if ((int) $lotProductId !== (int) $productId) {
            throw new \DomainException('Lô đã chọn không thuộc vật tư đang nhập ở dòng này.');
        }

        $commonAttrs = [
            'location_id' => $line['location_id'] ?? null,
            'receiver_id' => $line['receiver_id'] ?? null,
            'expiry_date' => $line['expiry_date'] ?? null,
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

            $serial = $this->serialRepository->firstOrCreate(
                $productId,
                $serialNumber,
                [
                    'lot_id' => $lotId,
                    'status' => LotSerialStatus::InStock,
                ]
            );

            $rows[] = array_merge($commonAttrs, [
                'lot_id' => $lotId,
                'serial_id' => $serial->id,

                'serial_number_snapshot' => $serialNumber,
                'actual_qty' => 1,
            ]);
        }

        return $rows;
    }

    private function generateUniqueLot(int $productId, array $excludeLotIds = []): array
    {
        do {
            $generated = $this->codeGenerator->generateLotCode($productId, 'LO', $excludeLotIds);
        } while (
            Lot::where('lot_number', $generated['number'])
                ->where('product_id', $productId)
                ->whereNotIn('id', $excludeLotIds)
                ->exists()
        );

        return $generated;
    }
}
