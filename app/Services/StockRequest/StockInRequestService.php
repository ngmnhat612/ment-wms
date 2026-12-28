<?php

namespace App\Services\StockRequest;

use App\Enums\DocumentStatus;
use App\Enums\StockDocumentAction;
use App\Enums\StockDocumentKind;
use App\Models\StockRequest\StockInRequest;
use App\Repositories\Contracts\StockRequest\StockInRequestRepositoryInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class StockInRequestService
{
    use \App\Services\Concerns\AuditsDocumentChanges;
    use \App\Services\Concerns\HandlesDocumentConcurrency;
    use \App\Services\Concerns\NotifiesStockChanges;

    public function __construct(
        private StockInRequestRepositoryInterface $repository,
    ) {}

    /**
     * Tạo mới phiếu yêu cầu nhập kho (trạng thái mặc định: Draft).
     */
    public function create(array $headerData, array $detailRows): StockInRequest
    {
        $saved = $this->runInTransaction(function () use ($headerData, $detailRows) {
            $headerData['created_by']   = $headerData['created_by'] ?? Auth::id();
            $headerData['status']       = DocumentStatus::Draft;
            $headerData['code']         = $headerData['code'] ?? $this->repository->generateCode();
            $headerData['lock_version'] = 1;

            $stockInRequest = $this->auditedCreate('details', function () use ($headerData, $detailRows) {
                $stockInRequest = $this->repository->create($headerData);

                $this->repository->replaceDetails($stockInRequest, $detailRows);

                return $stockInRequest;
            });

            return $this->repository->findWithDetails($stockInRequest->id);
        });

        $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Created, $saved);

        return $saved;
    }

    /**
     * Cập nhật phiếu (chỉ cho phép khi đang ở trạng thái Draft).
     */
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

            $headerData['lock_version'] = $this->nextLockVersion($locked);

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

    /**
     * Đánh dấu phiếu hoàn thành. Chỉ phiếu Draft mới được hoàn thành.
     */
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

            return $this->repository->update($locked, [
                'status'       => DocumentStatus::Completed,
                'lock_version' => $this->nextLockVersion($locked),
            ]);
        });

        $stockInRequest->refresh();
        $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Completed, $completed);

        return $completed;
    }

    /**
     * Hủy phiếu. Không cho hủy phiếu đã hoàn thành hoặc đã hủy.
     */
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
                'status'       => DocumentStatus::Cancelled,
                'lock_version' => $this->nextLockVersion($locked),
            ]);
        });

        $stockInRequest->refresh();
        $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Cancelled, $cancelled);

        return $cancelled;
    }

    /**
     * Xóa phiếu. Chỉ cho phép xóa phiếu ở trạng thái Nháp.
     */
    public function delete(
        StockInRequest $stockInRequest,
        ?int $expectedVersion = null,
        bool $requireVersion = false,
        bool $enforcePolicy = false
    ): bool {
        $version = $requireVersion ? $expectedVersion : ($expectedVersion ?? (int) ($stockInRequest->lock_version ?? 1));

        $snapshot = null;
        $deleted  = $this->runInTransaction(function () use ($stockInRequest, $version, $enforcePolicy, &$snapshot) {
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
