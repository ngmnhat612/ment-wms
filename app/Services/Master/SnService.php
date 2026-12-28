<?php

namespace App\Services\Master;

use App\Models\Master\Sn;
use App\Repositories\Contracts\Master\SnLedgerRepositoryInterface;
use App\Repositories\Contracts\Master\SnRepositoryInterface;
use App\Services\Concerns\ChecksForeignKeyUsage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use App\Services\Concerns\CodeGeneratorService;

class SnService
{
    use ChecksForeignKeyUsage;

    public function __construct(
        private readonly SnRepositoryInterface $snRepository,
        private readonly SnLedgerRepositoryInterface $snLedgerRepository,
        private readonly CodeGeneratorService  $codeGeneratorService,
    ) {}

    // ===== READ =====

    public function search(array $filters): LengthAwarePaginator
    {
        return $this->snRepository->search($filters);
    }

    /**
     * Lấy dự án active — dùng cho dropdown trong các module khác.
     */
    public function getActive(): Collection
    {
        return $this->snRepository->allActive();
    }

    /**
     * Danh sách Vật tư đã Nhập/Xuất (đã Hoàn thành) của 1 Dự án — gộp từ
     * phiếu Nhập kho + phiếu Xuất kho, dùng cho màn "Chi tiết dự án"
     * (SnController::show).
     */
    public function getLedgerForSn(int $snId, array $filters): LengthAwarePaginator
    {
        return $this->snLedgerRepository->searchBySn($snId, $filters);
    }

    public function getLineSerials(int $snId, string $direction, int $lineId): array
    {
        return $this->snLedgerRepository->getLineSerials($snId, $direction, $lineId);
    }

    // ===== WRITE =====

    /**
     * Tạo mới dự án.
     */
    public function create(array $data): Sn
    {
        $code = !empty($data['code'])
            ? trim($data['code'])
            : $this->codeGeneratorService->generateCode('sns', 'code', 'DA', 4);

        return $this->snRepository->create([
            'code'   => $code,
            'name'   => $data['name'],
            'note'   => $data['note'] ?? null,
            'status' => $data['status'],
        ]);
    }

    /**
     * Cập nhật dự án.
     */
    public function update(Sn $sn, array $data): Sn
    {
        $this->snRepository->update($sn, [
            'code'   => trim($data['code']),
            'name'   => $data['name'],
            'note'   => $data['note'] ?? null,
            'status' => $data['status'],
        ]);

        return $sn->fresh();
    }

    /**
     * Xóa cứng dự án.
     *
     * Trước đây hàm này xóa thẳng không kiểm tra gì — vá lại tương tự Brand.
     *
     * @throws \RuntimeException khi đang được sử dụng bởi bảng khác.
     */
    public function delete(Sn $sn): void
    {
        $this->guardNotInUse('sns', 'id', $sn->id, 'Dự án', $sn->name);

        $this->snRepository->delete($sn);
    }

    /**
     * Kiểm tra mã đã tồn tại chưa — dùng cho validate AJAX (blur) ở form Thêm/Sửa.
     * Chuẩn hoá code giống lúc lưu (chỉ trim, KHÔNG uppercase) để so sánh nhất
     * quán. Khác các module khác (employee, category...): mã dự án cho phép
     * chữ thường và có ý nghĩa riêng nên "abc_01" và "ABC_01" được coi là
     * 2 mã khác nhau (theo yêu cầu công ty).
     */
    public function codeExists(string $code, ?int $excludeId = null): bool
    {
        return $this->snRepository->codeExists(
            trim($code),
            $excludeId
        );
    }
}
