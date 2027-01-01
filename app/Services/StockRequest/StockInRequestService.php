<?php

namespace App\Services\StockRequest;

use App\Enums\ActiveStatus;
use App\Enums\DocumentStatus;
use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Enums\StockRotation;
use App\Enums\TrackingType;
use App\Models\Inventory\Lot;
use App\Models\Master\Product;
use App\Models\StockRequest\StockInRequest;
use App\Repositories\Contracts\StockRequest\StockInRequestRepositoryInterface;
use App\Services\Concerns\AuditsDocumentChanges;
use App\Services\Concerns\HandlesDocumentConcurrency;
use App\Services\Concerns\NotifiesStockChanges;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use App\Services\Master\ProductService;
use Illuminate\Support\Facades\Auth;
use Throwable;

class StockInRequestService
{
    use AuditsDocumentChanges;
    use HandlesDocumentConcurrency;
    use NotifiesStockChanges;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private StockInRequestRepositoryInterface $repository,
        private ProductService $productService,
    ) {}

    public function create(array $headerData, array $detailRows): StockInRequest
    {
        try {
            $saved = $this->runInTransaction(function () use ($headerData, $detailRows) {
                $headerData['created_by'] = $headerData['created_by'] ?? Auth::id();
                $headerData['status'] = DocumentStatus::Draft;
                $headerData['code'] = $headerData['code'] ?? $this->repository->generateCode();
                $headerData['request_date'] = ! empty($headerData['request_date']) ? $headerData['request_date'] : now()->toDateString();
                $headerData['lock_version'] = 1;

                $this->assertNoDuplicateLotsInWarehouse($detailRows);

                $stockInRequest = $this->auditedCreate('details', function () use ($headerData, $detailRows) {
                    $stockInRequest = $this->repository->create($headerData);

                    $this->repository->replaceDetails($stockInRequest, $detailRows);

                    return $stockInRequest;
                });

                return $this->repository->findWithDetails($stockInRequest->id);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \DomainException('Mã phiếu yêu cầu nhập đã tồn tại. Vui lòng thử lại.');
            }

            throw $e;
        }

        $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Created, $saved);

        return $saved;
    }

    public function update(
        StockInRequest $stockInRequest,
        array $headerData,
        array $detailRows,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockInRequest {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($stockInRequest->lock_version ?? 1));

        $saved = $this->runInTransaction(function () use ($stockInRequest, $headerData, $detailRows, $version, $enforcePolicy) {
            $locked = $this->repository->lockForUpdate((int) $stockInRequest->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('update', $locked, $enforcePolicy);

            if ($locked->status !== DocumentStatus::Draft) {
                throw new \DomainException('Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');
            }

            if (array_key_exists('request_date', $headerData) && empty($headerData['request_date'])) {
                unset($headerData['request_date']);
            }
            $headerData['lock_version'] = $this->nextLockVersion($locked);

            $this->assertNoDuplicateLotsInWarehouse($detailRows);

            $this->auditedUpdate($locked, 'details', function () use ($locked, $headerData, $detailRows) {
                $this->repository->update($locked, $headerData);
                $this->repository->replaceDetails($locked, $detailRows);
            });

            return $this->repository->findWithDetails($locked->id);
        });

        $stockInRequest->refresh();
        $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Updated, $saved);

        return $saved;
    }

    public function complete(
        StockInRequest $stockInRequest,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockInRequest {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($stockInRequest->lock_version ?? 1));

        $completed = $this->runInTransaction(function () use ($stockInRequest, $version, $enforcePolicy) {
            $locked = $this->repository->lockForUpdate((int) $stockInRequest->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('complete', $locked, $enforcePolicy);

            if ($locked->status !== DocumentStatus::Draft) {
                throw new \DomainException('Chỉ có thể hoàn thành phiếu ở trạng thái Nháp.');
            }

            $this->createNewProductsIfAny($locked);

            return $this->repository->update($locked, [
                'status' => DocumentStatus::Completed,
                'lock_version' => $this->nextLockVersion($locked),
            ]);
        });

        $stockInRequest->refresh();
        $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Completed, $completed);

        return $completed;
    }

    private function assertNoDuplicateLotsInWarehouse(array $detailRows): void
    {
        $productCodes = [];
        foreach ($detailRows as $row) {
            $code = trim((string) ($row['product_code'] ?? ''));
            $lotInput = trim((string) ($row['lot_number'] ?? ''));
            if ($code !== '' && $lotInput !== '' && ctype_digit($lotInput)) {
                $productCodes[strtoupper($code)] = $code;
            }
        }

        if ($productCodes === []) {
            return;
        }

        $products = Product::query()
            ->whereIn('code', array_values($productCodes))
            ->get(['id', 'code'])
            ->keyBy(fn (Product $p) => strtoupper($p->code));

        if ($products->isEmpty()) {
            return;
        }

        $existingLots = Lot::query()
            ->whereIn('product_id', $products->pluck('id')->all())
            ->get(['product_id', 'lot_number'])
            ->map(fn (Lot $l) => $l->product_id.':'.$l->lot_number)
            ->flip()
            ->all();

        foreach ($detailRows as $i => $row) {
            $code = trim((string) ($row['product_code'] ?? ''));
            $lotInput = trim((string) ($row['lot_number'] ?? ''));
            if ($code === '' || $lotInput === '' || ! ctype_digit($lotInput)) {
                continue;
            }

            $product = $products->get(strtoupper($code));
            $lotInt = (int) $lotInput;

            if ($product && isset($existingLots[$product->id.':'.$lotInt])) {
                $line = $i + 1;
                throw new \DomainException(
                    "Dòng {$line}: Số Lô \"{$lotInt}\" của vật tư \"{$product->code}\" đã tồn tại trong kho."
                );
            }
        }
    }

    private function createNewProductsIfAny(StockInRequest $locked): void
    {
        $locked->loadMissing('details');

        $newProductLines = $locked->details->filter(function ($d) {
            return trim((string) $d->product_code) === ''
                && trim((string) $d->new_product_code) !== '';
        });

        if ($newProductLines->isEmpty()) {
            return;
        }

        if (! Auth::user()?->can('product.create')) {
            throw new \DomainException(
                'Phiếu có khai báo vật tư mới - bạn cần quyền tạo vật tư để hoàn thành phiếu này.'
            );
        }

        $toCreate = [];

        foreach ($newProductLines as $index => $detail) {
            $code = strtoupper(trim((string) $detail->new_product_code));
            $name = trim((string) $detail->product_name);
            $spec = trim((string) ($detail->product_specification ?? ''));
            $uom = trim((string) $detail->uom_name);

            if ($name === '' || $uom === '') {
                throw new \DomainException(
                    "Mã mới \"{$code}\" thiếu Tên vật tư hoặc ĐVT, không thể tạo vật tư mới."
                );
            }

            if ($this->productService->codeExists($code)) {
                throw new \DomainException(
                    "Không thể hoàn thành: Mã mới \"{$code}\" đã tồn tại trong danh mục vật tư."
                );
            }

            if (isset($toCreate[$code])) {
                if (
                    mb_strtolower($toCreate[$code]['name']) !== mb_strtolower($name)
                    || mb_strtolower($toCreate[$code]['uom_name']) !== mb_strtolower($uom)
                ) {
                    throw new \DomainException(
                        "Không thể hoàn thành: Mã mới \"{$code}\" bị lặp trong phiếu nhưng khác Tên vật tư hoặc ĐVT."
                    );
                }

                continue;
            }

            $toCreate[$code] = [
                'code' => $code,
                'name' => $name,
                'specification' => $spec !== '' ? $spec : null,
                'uom_name' => $uom,
                'category_id' => null,
                'tracking_type' => TrackingType::Lot->value,
                'stock_rotation' => StockRotation::FIFO->value,
                'status' => ActiveStatus::Active->value,
            ];
        }

        foreach ($toCreate as $code => $payload) {
            try {
                $this->productService->create($payload);
            } catch (\RuntimeException $e) {
                $message = $e->getMessage() === 'Mã vật tư đã tồn tại.'
                    ? "Không thể hoàn thành: Mã mới \"{$code}\" đã tồn tại trong danh mục vật tư."
                    : "Không thể hoàn thành tạo vật tư \"{$code}\": {$e->getMessage()}";

                throw new \DomainException($message, 0, $e);
            } catch (Throwable $e) {
                if ($this->isUniqueViolation($e)) {
                    throw new \DomainException(
                        "Không thể hoàn thành: Mã mới \"{$code}\" đã tồn tại trong danh mục vật tư."
                    );
                }

                throw $e;
            }
        }
    }

    public function cancel(
        StockInRequest $stockInRequest,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockInRequest {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($stockInRequest->lock_version ?? 1));

        $cancelled = $this->runInTransaction(function () use ($stockInRequest, $version, $enforcePolicy) {
            $locked = $this->repository->lockForUpdate((int) $stockInRequest->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('cancel', $locked, $enforcePolicy);

            if ($locked->status === DocumentStatus::Cancelled) {
                throw new \DomainException('Phiếu đã được hủy trước đó.');
            }

            if ($locked->status === DocumentStatus::Completed) {
                throw new \DomainException('Không thể hủy phiếu đã hoàn thành.');
            }

            return $this->repository->update($locked, [
                'status' => DocumentStatus::Cancelled,
                'lock_version' => $this->nextLockVersion($locked),
            ]);
        });

        $stockInRequest->refresh();
        $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Cancelled, $cancelled);

        return $cancelled;
    }

    public function delete(
        StockInRequest $stockInRequest,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): bool {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($stockInRequest->lock_version ?? 1));

        $snapshot = null;
        $deleted = $this->runInTransaction(function () use ($stockInRequest, $version, $enforcePolicy, &$snapshot) {
            $locked = $this->repository->lockForUpdate((int) $stockInRequest->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('delete', $locked, $enforcePolicy);

            if ($locked->status !== DocumentStatus::Draft) {
                throw new \DomainException('Chỉ có thể xóa phiếu ở trạng thái Nháp.');
            }

            $snapshot = $locked;

            return $this->repository->delete($locked);
        });

        if ($deleted && $snapshot) {
            $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Deleted, $snapshot);
        }

        return $deleted;
    }
}
