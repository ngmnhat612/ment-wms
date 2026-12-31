<?php

namespace App\Services\StockRequest;

use App\Enums\DocumentStatus;
use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Models\StockRequest\StockOutRequest;
use App\Repositories\Contracts\StockRequest\StockOutRequestRepositoryInterface;
use App\Services\Concerns\AuditsDocumentChanges;
use App\Services\Concerns\HandlesDocumentConcurrency;
use App\Services\Concerns\NotifiesStockChanges;
use App\Services\Concerns\TranslatesDatabaseExceptions;
use Illuminate\Support\Facades\Auth;
use Throwable;

class StockOutRequestService
{
    use AuditsDocumentChanges;
    use HandlesDocumentConcurrency;
    use NotifiesStockChanges;
    use TranslatesDatabaseExceptions;

    public function __construct(
        private StockOutRequestRepositoryInterface $repository,
    ) {}

    public function create(array $headerData, array $detailRows): StockOutRequest
    {
        try {
            $saved = $this->runInTransaction(function () use ($headerData, $detailRows) {
                $headerData['created_by'] = $headerData['created_by'] ?? Auth::id();
                $headerData['status'] = DocumentStatus::Draft;
                $headerData['code'] = $headerData['code'] ?? $this->repository->generateCode();
                $headerData['request_date'] = ! empty($headerData['request_date']) ? $headerData['request_date'] : now()->toDateString();
                $headerData['lock_version'] = 1;

                $stockOutRequest = $this->auditedCreate('details', function () use ($headerData, $detailRows) {
                    $stockOutRequest = $this->repository->create($headerData);

                    $this->repository->replaceDetails($stockOutRequest, $detailRows);

                    return $stockOutRequest;
                });

                return $this->repository->findWithDetails($stockOutRequest->id);
            });
        } catch (Throwable $e) {
            if ($this->isUniqueViolation($e)) {
                throw new \DomainException('Mã phiếu yêu cầu xuất đã tồn tại. Vui lòng thử lại.');
            }

            throw $e;
        }

        $this->notifyStockChange(StockDocumentKind::StockOutRequest, StockDocumentAction::Created, $saved);

        return $saved;
    }

    public function update(
        StockOutRequest $stockOutRequest,
        array $headerData,
        array $detailRows,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockOutRequest {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($stockOutRequest->lock_version ?? 1));

        $saved = $this->runInTransaction(function () use ($stockOutRequest, $headerData, $detailRows, $version, $enforcePolicy) {
            $locked = $this->repository->lockForUpdate((int) $stockOutRequest->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('update', $locked, $enforcePolicy);

            if ($locked->status !== DocumentStatus::Draft) {
                throw new \DomainException('Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');
            }

            if (array_key_exists('request_date', $headerData) && empty($headerData['request_date'])) {
                unset($headerData['request_date']);
            }
            $headerData['lock_version'] = $this->nextLockVersion($locked);

            $this->auditedUpdate($locked, 'details', function () use ($locked, $headerData, $detailRows) {
                $this->repository->update($locked, $headerData);
                $this->repository->replaceDetails($locked, $detailRows);
            });

            return $this->repository->findWithDetails($locked->id);
        });

        $stockOutRequest->refresh();
        $this->notifyStockChange(StockDocumentKind::StockOutRequest, StockDocumentAction::Updated, $saved);

        return $saved;
    }

    public function complete(
        StockOutRequest $stockOutRequest,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockOutRequest {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($stockOutRequest->lock_version ?? 1));

        $completed = $this->runInTransaction(function () use ($stockOutRequest, $version, $enforcePolicy) {
            $locked = $this->repository->lockForUpdate((int) $stockOutRequest->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('complete', $locked, $enforcePolicy);

            if ($locked->status !== DocumentStatus::Draft) {
                throw new \DomainException('Chỉ có thể hoàn thành phiếu ở trạng thái Nháp.');
            }

            return $this->repository->update($locked, [
                'status' => DocumentStatus::Completed,
                'lock_version' => $this->nextLockVersion($locked),
            ]);
        });

        $stockOutRequest->refresh();
        $this->notifyStockChange(StockDocumentKind::StockOutRequest, StockDocumentAction::Completed, $completed);

        return $completed;
    }

    public function cancel(
        StockOutRequest $stockOutRequest,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): StockOutRequest {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($stockOutRequest->lock_version ?? 1));

        $cancelled = $this->runInTransaction(function () use ($stockOutRequest, $version, $enforcePolicy) {
            $locked = $this->repository->lockForUpdate((int) $stockOutRequest->id);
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

        $stockOutRequest->refresh();
        $this->notifyStockChange(StockDocumentKind::StockOutRequest, StockDocumentAction::Cancelled, $cancelled);

        return $cancelled;
    }

    public function delete(
        StockOutRequest $stockOutRequest,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): bool {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($stockOutRequest->lock_version ?? 1));

        $snapshot = null;
        $deleted = $this->runInTransaction(function () use ($stockOutRequest, $version, $enforcePolicy, &$snapshot) {
            $locked = $this->repository->lockForUpdate((int) $stockOutRequest->id);
            $this->assertLockVersion($locked, $version);
            $this->authorizeLocked('delete', $locked, $enforcePolicy);

            if ($locked->status !== DocumentStatus::Draft) {
                throw new \DomainException('Chỉ có thể xóa phiếu ở trạng thái Nháp.');
            }

            $snapshot = $locked;

            return $this->repository->delete($locked);
        });

        if ($deleted && $snapshot) {
            $this->notifyStockChange(StockDocumentKind::StockOutRequest, StockDocumentAction::Deleted, $snapshot);
        }

        return $deleted;
    }
}
