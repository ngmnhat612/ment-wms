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
    use \App\Services\Concerns\NotifiesStockChanges;

    public function __construct(
        private StockInRequestRepositoryInterface $repository,
    ) {}

    /**
     * Tạo mới phiếu yêu cầu nhập kho (trạng thái mặc định: Draft).
     */
    public function create(array $headerData, array $detailRows): StockInRequest
    {
        $saved = DB::transaction(function () use ($headerData, $detailRows) {
            $headerData['created_by'] = $headerData['created_by'] ?? Auth::id();
            $headerData['status']     = DocumentStatus::Draft;
            $headerData['code']       = $headerData['code'] ?? $this->repository->generateCode();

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
    public function update(StockInRequest $stockInRequest, array $headerData, array $detailRows): StockInRequest
    {
        if ($stockInRequest->status !== DocumentStatus::Draft) {
            throw new \DomainException('Chỉ có thể chỉnh sửa phiếu ở trạng thái Nháp.');
        }

        $saved = DB::transaction(function () use ($stockInRequest, $headerData, $detailRows) {
            $this->auditedUpdate($stockInRequest, 'details', function () use ($stockInRequest, $headerData, $detailRows) {
                $this->repository->update($stockInRequest, $headerData);
                $this->repository->replaceDetails($stockInRequest, $detailRows);
            });

            return $this->repository->findWithDetails($stockInRequest->id);
        });

        $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Updated, $saved);

        return $saved;
    }

    /**
     * Đánh dấu phiếu hoàn thành. Chỉ phiếu Draft mới được hoàn thành.
     */
    public function complete(StockInRequest $stockInRequest): StockInRequest
    {
        if ($stockInRequest->status !== DocumentStatus::Draft) {
            throw new \DomainException('Chỉ có thể hoàn thành phiếu ở trạng thái Nháp.');
        }

        $this->repository->update($stockInRequest, ['status' => DocumentStatus::Completed]);

        $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Completed, $stockInRequest);

        return $stockInRequest->fresh();
    }

    /**
     * Hủy phiếu. Không cho hủy phiếu đã hoàn thành hoặc đã hủy.
     */
    public function cancel(StockInRequest $stockInRequest): StockInRequest
    {
        if ($stockInRequest->status === DocumentStatus::Cancelled) {
            throw new \DomainException('Phiếu đã được hủy trước đó.');
        }

        if ($stockInRequest->status === DocumentStatus::Completed) {
            throw new \DomainException('Không thể hủy phiếu đã hoàn thành.');
        }

        $this->repository->update($stockInRequest, ['status' => DocumentStatus::Cancelled]);

        $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Cancelled, $stockInRequest);

        return $stockInRequest->fresh();
    }

    /**
     * Xóa phiếu. Chỉ cho phép xóa phiếu ở trạng thái Nháp.
     */
    public function delete(StockInRequest $stockInRequest): bool
    {
        if ($stockInRequest->status !== DocumentStatus::Draft) {
            throw new \DomainException('Chỉ có thể xóa phiếu ở trạng thái Nháp.');
        }

        $deleted = $this->repository->delete($stockInRequest);

        if ($deleted) {
            $this->notifyStockChange(StockDocumentKind::StockInRequest, StockDocumentAction::Deleted, $stockInRequest);
        }

        return $deleted;
    }
}
