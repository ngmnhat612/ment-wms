<?php

namespace App\Repositories\Contracts\Master;

use App\Models\Master\Employee;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface EmployeeRepositoryInterface
{
    /**
     * Tìm kiếm + lọc danh sách nhân viên (có phân trang).
     */
    public function search(array $filters, int $perPage = 20): LengthAwarePaginator;

    /**
     * Lấy danh sách nhân viên đang active (dùng cho dropdown).
     */
    public function allActive(): Collection;

    /**
     * Đếm tổng số nhân viên.
     */
    public function countAll(): int;

    /**
     * Đếm số nhân viên đang active.
     */
    public function countActive(): int;

    /**
     * Đếm số nhân viên đã có tài khoản đăng nhập.
     */
    public function countWithAccount(): int;

    /**
     * Tạo mới nhân viên.
     */
    public function create(array $data): Employee;

    /**
     * Cập nhật nhân viên.
     */
    public function update(Employee $employee, array $data): bool;

    /**
     * Xóa mềm nhân viên.
     */
    public function delete(Employee $employee): bool;

    /**
     * Kiểm tra mã đã tồn tại chưa — dùng cho validate AJAX (blur) ở form Thêm/Sửa.
     */
    public function codeExists(string $code, ?int $excludeId = null): bool;

    /**
     * Lấy danh sách nhân viên đang active theo kho hàng (dùng cho dropdown).
     */
    public function activeByWarehouse(int $warehouseId): Collection;
}
