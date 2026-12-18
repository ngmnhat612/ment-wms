<?php

namespace App\Repositories\Contracts\Stocktake;

use App\Models\Stocktake\InventoryCheck;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface InventoryCheckRepositoryInterface
{
    /**
     * Lấy danh sách phiếu kiểm kê có phân trang, kèm filter.
     * $filters có thể chứa: search, check_scope, status, date_from, date_to.
     * Trả về kèm sẵn các cột phái sinh (created_by, created_by_code, lines_count,
     * active_freeze) để view index không cần N+1 query.
     */
    public function paginateForList(array $filters, int $perPage = 20): LengthAwarePaginator;

    public function findWithDetails(int $id): ?InventoryCheck;

    public function create(array $headerData): InventoryCheck;

    public function update(InventoryCheck $inventoryCheck, array $headerData): InventoryCheck;

    /**
     * Sinh sẵn các dòng InventoryCheckDetail dựa trên phạm vi kiểm kê,
     * bằng cách join bảng `stocks` hiện có của kho.
     * $locationIds chỉ dùng khi check_scope = ByArea.
     */
    public function generateDetailsFromStock(InventoryCheck $inventoryCheck, array $locationIds = []): int;

    /**
     * Xoá toàn bộ InventoryCheckDetail hiện có của phiếu — dùng trước khi
     * gọi lại generateDetailsFromStock() để tái sinh Chi tiết kiểm kê theo
     * Vị trí kiểm kê MỚI khi Sửa phiếu còn Draft (xem
     * InventoryCheckService::update()). Phiếu Draft chưa từng có ai đếm số
     * liệu thực tế (đếm chỉ diễn ra ở InProgress qua updateDetails()), nên
     * xoá thẳng KHÔNG làm mất dữ liệu actual_qty/actual_location_id nào.
     */
    public function deleteAllDetails(InventoryCheck $inventoryCheck): void;

    /**
     * ID vị trí (distinct) đang có trong chi tiết phiếu — chỉ gồm vị trí có
     * tồn lúc sinh chi tiết, KHÔNG phải toàn bộ vị trí người dùng đã chọn.
     *
     * @return int[]
     */
    public function detailLocationIds(InventoryCheck $inventoryCheck): array;

    /**
     * Thay toàn bộ vị trí đã chọn của phiếu (Theo khu vực). Mảng rỗng = xoá hết.
     *
     * @param array<int> $locationIds
     */
    public function syncSelectedLocations(InventoryCheck $inventoryCheck, array $locationIds): void;

    /**
     * Vị trí người dùng đã chọn khi tạo/sửa phiếu (gồm cả vị trí trống).
     *
     * @return int[]
     */
    public function selectedLocationIds(InventoryCheck $inventoryCheck): array;

    public function generateCode(): string;

    public function countByStatus(int $status): int;

    /**
     * Tìm các dòng chênh lệch ÂM (diff_qty < 0, tức đếm thực tế ít hơn sổ
     * sách) thuộc phiếu kiểm kê đã Hoàn thành, tại đúng (product_id,
     * system_location_id, lot_id) đang được thao tác, mà CHƯA có phiếu điều
     * chỉnh nào đã Hoàn thành xử lý — dùng để CẢNH BÁO (không chặn) khi
     * Xuất/Nhập kho tại vị trí đó, tránh tồn kho hiển thị sai do quên điều
     * chỉnh sau kiểm kê.
     *
     * @param array<int,array{product_id:int,location_id:int,lot_id:?int}> $lines
     * @return \Illuminate\Support\Collection<int, array{
     *     product_id:int, location_id:int, lot_id:?int,
     *     check_code:string, diff_qty:float,
     * }>
     */
    public function unresolvedShortages(array $lines): \Illuminate\Support\Collection;

    /**
     * Tìm 1 phiếu kiểm kê Draft/InProgress ĐANG XUNG ĐỘT phạm vi với phiếu
     * SẮP tạo (cùng kho), theo quy tắc:
     *  - Nếu đã có phiếu Draft/InProgress bất kỳ với check_scope=Toàn kho
     *    -> luôn xung đột (không được tạo thêm phiếu nào khác).
     *  - Nếu phiếu SẮP tạo là Toàn kho -> xung đột với BẤT KỲ phiếu
     *    Draft/InProgress nào khác đang có (Toàn kho hay Theo khu vực).
     *  - Nếu cả 2 đều Theo khu vực -> xung đột nếu location_ids của 2 bên
     *    "cùng nhánh" với nhau (1 bên là tổ tiên hoặc hậu duệ của bên kia,
     *    kể cả trùng y hệt) — xem $newLocationIds.
     *
     * "Khu vực" của phiếu ĐÃ TỒN TẠI được suy ra từ system_location_id
     * distinct trong inventory_check_detail của phiếu đó (không có bảng
     * lưu location_ids gốc riêng).
     *
     * @param array<int> $newLocationIds ID location vừa chọn cho phiếu sắp
     *  tạo — RỖNG nếu check_scope=Toàn kho (không cần dùng đến).
     * @param int|null $excludeCheckId Loại trừ 1 phiếu cụ thể khỏi so sánh
     *  — dùng khi kiểm tra lại chính phiếu đang sửa (update()).
     */
    /**
     * Tìm 1 phiếu kiểm kê ĐÃ HOÀN THÀNH có dòng chênh lệch (số lượng hoặc
     * vị trí) nằm trong phạm vi $locationIds (đã bung con cháu) mà CHƯA
     * được xử lý xong bởi phiếu điều chỉnh nào đã Hoàn thành — dùng để
     * chặn tạo phiếu kiểm kê MỚI đụng vào vị trí đang "treo" chênh lệch.
     *
     * "Chưa xử lý xong" nghĩa là: dòng có hasDifference()=true HOẶC lệch
     * vị trí, và KHÔNG có StockAdjustmentDetail nào trỏ tới nó thuộc 1
     * StockAdjustment đã Completed. Dòng có phiếu điều chỉnh đang Draft
     * hoặc đã Cancelled vẫn tính là CHƯA xử lý xong (đây chính là tình
     * huống 2 phiếu kiểm kê tạo 2 phiếu điều chỉnh Draft mâu thuẫn nhau
     * cho cùng 1 vị trí — cần chặn TỪ GỐC, không cho tạo phiếu kiểm kê
     * thứ 2 khi phiếu thứ 1 còn treo).
     *
     * @param array<int> $locationIds Rỗng nếu $scope=Toàn kho (không lọc
     *  theo vị trí, coi như phạm vi là toàn bộ kho).
     */
    public function findUnresolvedDiscrepancyCheck(
        int $warehouseId,
        \App\Enums\InventoryCheckScope $scope,
        array $locationIds = []
    ): ?InventoryCheck;

    // ===== B10 =====

    /**
     * Khóa dòng phiếu kiểm kê (lockForUpdate) và trả về bản đọc MỚI nhất.
     * Chỉ có tác dụng khi gọi trong DB::transaction.
     */
    public function lockForUpdate(int $id): ?InventoryCheck;

    /**
     * Các dòng "chưa đếm" của phiếu, theo đúng quy tắc của view lines-table:
     *  - Số lượng: actual_qty NULL
     *  - Vị trí: actual_location_id NULL
     *  - Cả hai: thiếu một trong hai
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Stocktake\InventoryCheckDetail>
     */
    public function uncountedDetails(InventoryCheck $inventoryCheck, ?int $limit = null): \Illuminate\Support\Collection;

    public function countUncountedDetails(InventoryCheck $inventoryCheck): int;

    /**
     * Gán (hoặc bỏ gán khi $employeeId = null) người đếm cho các dòng của
     * phiếu. Chỉ tác động lên dòng thuộc $inventoryCheck.
     *
     * @param  array<int>  $detailIds
     * @return int Số dòng đã cập nhật.
     */
    public function assignCounter(InventoryCheck $inventoryCheck, array $detailIds, ?int $employeeId): int;

    /**
     * Các dòng có chênh lệch của phiếu.
     *  - 'quantity': đã đếm và diff_qty != 0
     *  - 'location': actual_location_id và system_location_id đều có và khác nhau
     *  - 'all'     : một trong hai
     *
     * @return \Illuminate\Support\Collection<int, \App\Models\Stocktake\InventoryCheckDetail>
     */
    public function discrepancyDetails(InventoryCheck $inventoryCheck, string $type = 'all'): \Illuminate\Support\Collection;

    /** Nhân viên đang hoạt động và được phân công vào kho (bảng warehouse_employees). */
    public function isActiveEmployeeInWarehouse(int $employeeId, int $warehouseId): bool;

    public function findLocation(int $id): ?\App\Models\Master\Location;
}