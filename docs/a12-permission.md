# A12 · Tổng hợp phân quyền

Đọc từ code `main` (`efd0022`), phần phân quyền do PR #74 đưa vào. Trạng thái: **chờ duyệt**.

## 1. Quyền được tính thế nào
`PermissionResolver` xét lần lượt, dừng ở dòng đầu tiên khớp:

1. Quyền không có trong `config/permission_catalog.php`, hoặc tài khoản bị khóa → từ chối.
2. Chức vụ Admin → cho phép.
3. Quyền `admin_only` → từ chối.
4. Quyền riêng của tài khoản: `deny` → từ chối, `allow` → cho phép.
5. Quyền mặc định theo cặp (chức vụ, bộ phận) trong bảng `role_department_permissions`.
6. Còn lại → từ chối. Nhân viên chưa có bộ phận không có quyền mặc định nào.

Policy vẫn giữ ràng buộc nghiệp vụ, kể cả với Admin (ví dụ: không tự xóa tài khoản của mình, không sửa tài khoản được bảo vệ).

## 2. Chặn ở đâu
- Server: `Gate::authorize` / Policy trong Controller; `RouteAuthorizationCoverageTest` báo lỗi nếu thêm route mà không kiểm quyền.
- Giao diện: `@can` ở sidebar và nút.
- Tài khoản bị khóa giữa phiên: middleware `EnsureAccountActive` đăng xuất ở request kế tiếp.
- `/dashboard` khi không có `dashboard.view`: chuyển sang trang Yêu cầu, nếu cũng không có quyền thì sang Hồ sơ kèm cảnh báo.
- Màn Phân quyền (`/permissions`, chỉ Admin): sửa quyền mặc định và quyền riêng, bắt buộc nhập lý do, ghi `activity_log`.

## 3. Ma trận mặc định
QLK = Quản lý Kho, NVK = Nhân viên Kho, QL/NV = Quản lý/Nhân viên bộ phận khác. Admin có mọi quyền. Bảng này là giá trị **seed**; Admin đã sửa trên giao diện thì DB mới là giá trị đang dùng.

| Quyền | Mã | QLK | NVK | QL | NV | Ghi chú |
|---|---|:-:|:-:|:-:|:-:|---|
| Xem dự án | `project.view` | ✓ | ✓ | ✓ | ✓ |  |
| Thêm dự án | `project.create` | ✓ | – | – | – |  |
| Sửa dự án | `project.edit` | ✓ | – | – | – |  |
| Xóa dự án | `project.delete` | ✓ | – | – | – |  |
| Xem vật tư | `product.view` | ✓ | ✓ | ✓ | ✓ |  |
| Thêm vật tư | `product.create` | ✓ | – | – | – |  |
| Sửa vật tư | `product.edit` | ✓ | – | – | – |  |
| Xóa vật tư | `product.delete` | ✓ | – | – | – |  |
| Xem danh mục vật tư | `category.view` | ✓ | ✓ | ✓ | ✓ |  |
| Thêm danh mục vật tư | `category.create` | ✓ | – | – | – |  |
| Sửa danh mục vật tư | `category.edit` | ✓ | – | – | – |  |
| Xóa danh mục vật tư | `category.delete` | ✓ | – | – | – |  |
| Xem quy tắc Min/Max | `reorder_rule.view` | ✓ | ✓ | ✓ | ✓ |  |
| Thêm quy tắc Min/Max | `reorder_rule.create` | ✓ | – | ✓ | – |  |
| Sửa quy tắc Min/Max | `reorder_rule.edit` | ✓ | – | ✓ | – |  |
| Xóa quy tắc Min/Max | `reorder_rule.delete` | ✓ | – | ✓ | – |  |
| Xem gợi ý vị trí | `putaway_rule.view` | ✓ | ✓ | ✓ | ✓ |  |
| Thêm gợi ý vị trí | `putaway_rule.create` | ✓ | – | – | – |  |
| Sửa gợi ý vị trí | `putaway_rule.edit` | ✓ | – | – | – |  |
| Xóa gợi ý vị trí | `putaway_rule.delete` | ✓ | – | – | – |  |
| Xem nhà cung cấp | `supplier.view` | ✓ | ✓ | ✓ | ✓ |  |
| Thêm nhà cung cấp | `supplier.create` | ✓ | – | – | – |  |
| Sửa nhà cung cấp | `supplier.edit` | ✓ | – | – | – |  |
| Xóa nhà cung cấp | `supplier.delete` | ✓ | – | – | – |  |
| Xem vị trí kho | `location.view` | ✓ | ✓ | ✓ | ✓ |  |
| Thêm vị trí kho | `location.create` | ✓ | – | – | – |  |
| Sửa vị trí kho | `location.edit` | ✓ | – | – | – |  |
| Xóa vị trí kho | `location.delete` | ✓ | – | – | – |  |
| Xem đơn vị tính | `uom.view` | ✓ | – | – | – |  |
| Thêm đơn vị tính | `uom.create` | ✓ | – | – | – |  |
| Sửa đơn vị tính | `uom.edit` | ✓ | – | – | – |  |
| Xóa đơn vị tính | `uom.delete` | ✓ | – | – | – |  |
| Xem thương hiệu | `brand.view` | ✓ | – | – | – | route đang ẩn (PR #76) |
| Thêm thương hiệu | `brand.create` | ✓ | – | – | – | route đang ẩn (PR #76) |
| Sửa thương hiệu | `brand.edit` | ✓ | – | – | – | route đang ẩn (PR #76) |
| Xóa thương hiệu | `brand.delete` | ✓ | – | – | – | route đang ẩn (PR #76) |
| Xem bộ phận | `department.view` | ✓ | – | – | – |  |
| Thêm bộ phận | `department.create` | ✓ | – | – | – |  |
| Sửa bộ phận | `department.edit` | ✓ | – | – | – |  |
| Xóa bộ phận | `department.delete` | ✓ | – | – | – |  |
| Xem kho hàng | `warehouse.view` | – | – | – | – | chỉ Admin |
| Thêm kho hàng | `warehouse.create` | – | – | – | – | chỉ Admin |
| Sửa kho hàng | `warehouse.edit` | – | – | – | – | chỉ Admin |
| Xóa kho hàng | `warehouse.delete` | – | – | – | – | chỉ Admin |
| Xem yêu cầu nhập/xuất | `stock_request.view` | ✓ | ✓ | ✓ | ✓ |  |
| Tạo yêu cầu nhập/xuất | `stock_request.create` | ✓ | – | ✓ | – |  |
| Sửa yêu cầu nhập/xuất | `stock_request.edit` | ✓ | – | ✓ | – |  |
| Hủy yêu cầu nhập/xuất | `stock_request.cancel` | ✓ | – | ✓ | – |  |
| Hoàn thành yêu cầu nhập/xuất | `stock_request.complete` | ✓ | – | ✓ | – |  |
| Xóa yêu cầu nhập/xuất | `stock_request.delete` | – | – | – | – | mặc định chỉ Admin |
| Xem phiếu nhập | `receipt.view` | ✓ | ✓ | ✓ | ✓ |  |
| Tạo phiếu nhập Nháp | `receipt.create` | ✓ | ✓ | – | – |  |
| Sửa phiếu nhập Nháp | `receipt.edit` | ✓ | ✓ | – | – |  |
| Hủy phiếu nhập Nháp | `receipt.cancel` | ✓ | ✓ | – | – |  |
| Duyệt phiếu nhập | `receipt.approve` | ✓ | – | – | – |  |
| Xem phiếu xuất | `issue.view` | ✓ | ✓ | ✓ | ✓ |  |
| Tạo phiếu xuất Nháp | `issue.create` | ✓ | ✓ | – | – |  |
| Sửa phiếu xuất Nháp | `issue.edit` | ✓ | ✓ | – | – |  |
| Hủy phiếu xuất Nháp | `issue.cancel` | ✓ | ✓ | – | – |  |
| Hoàn thành phiếu xuất | `issue.complete` | ✓ | – | – | – |  |
| Xem kiểm kê | `stocktake.view` | ✓ | ✓ | – | – |  |
| Tạo phiếu kiểm kê | `stocktake.create` | ✓ | – | – | – |  |
| Sửa phiếu kiểm kê | `stocktake.edit` | ✓ | – | – | – |  |
| Vận hành phiếu kiểm kê | `stocktake.manage` | ✓ | – | – | – |  |
| Hủy phiếu kiểm kê | `stocktake.cancel` | ✓ | – | – | – |  |
| Xuất Excel/PDF kiểm kê | `stocktake.export` | ✓ | – | – | – |  |
| Xem điều chỉnh tồn | `adjustment.view` | ✓ | ✓ | – | – |  |
| Tạo phiếu điều chỉnh | `adjustment.create` | ✓ | – | – | – |  |
| Sửa phiếu điều chỉnh | `adjustment.edit` | ✓ | – | – | – |  |
| Hoàn thành phiếu điều chỉnh | `adjustment.complete` | ✓ | – | – | – |  |
| Hủy phiếu điều chỉnh | `adjustment.cancel` | ✓ | – | – | – |  |
| Xem tồn kho | `inventory.view` | ✓ | ✓ | – | – |  |
| Đổi vị trí tồn | `inventory.relocate` | ✓ | – | – | – |  |
| Xem nhật ký giao dịch | `ledger.view` | ✓ | ✓ | – | – |  |
| Xuất nhật ký giao dịch | `ledger.export` | ✓ | – | – | – |  |
| Xem báo cáo | `report.view` | ✓ | ✓ | – | – |  |
| Xuất báo cáo | `report.export` | ✓ | – | – | – |  |
| Xem Dashboard | `dashboard.view` | ✓ | ✓ | – | – |  |
| Xem nhật ký hệ thống | `activity_log.view` | – | – | – | – | chỉ cấp riêng được, xem mục 6.1 |
| Xem nhân viên | `employee.view` | – | – | – | – | chỉ Admin |
| Thêm nhân viên | `employee.create` | – | – | – | – | chỉ Admin |
| Sửa nhân viên | `employee.edit` | – | – | – | – | chỉ Admin |
| Xóa nhân viên | `employee.delete` | – | – | – | – | chỉ Admin |
| Xem tài khoản | `account.view` | – | – | – | – | chỉ Admin |
| Thêm tài khoản | `account.create` | – | – | – | – | chỉ Admin |
| Sửa tài khoản | `account.edit` | – | – | – | – | chỉ Admin |
| Xóa tài khoản | `account.delete` | – | – | – | – | chỉ Admin |
| Quản lý phân quyền | `permission.manage` | – | – | – | – | chỉ Admin |

## 4. Triển khai lên CSDL đã có
```bash
php artisan migrate
php artisan db:seed --class=PermissionCatalogSeeder
```
Chưa chạy seeder thì mọi tài khoản không phải Admin đều không có quyền. README trên `main` chưa ghi bước này (bổ sung ở A8).

Bộ phận tạo mới chưa có quyền mặc định cho đến khi Admin cấu hình hoặc chạy lại seeder.

## 5. Ngoài phạm vi hiện tại
- Không phân quyền theo từng kho (`EnsureWarehouseAccess` đang rỗng).
- Người nhận thông báo xác định theo chức vụ Quản lý + bộ phận Kho, không theo quyền (`StockNotificationRecipients`); cấp/chặn quyền riêng không đổi danh sách nhận.
- Các quyền độc lập với nhau: cấp `receipt.create` mà chặn `receipt.view` thì tạo được nhưng không xem được phiếu.

## 6. Điểm cần chốt
| # | Hiện trạng | Đề xuất |
|---|---|---|
| 6.1 | `activity_log.view` không đặt làm mặc định được, nhưng Admin vẫn cấp riêng được cho người khác. Tiêu chí A4 ghi "Chỉ Admin xem được". | Thêm `'admin_only' => true` cho quyền này (file của B, 1 dòng). |
| 6.2 | Người không có quyền gửi form **thiếu/sai** dữ liệu nhận 302 kèm lỗi nhập liệu thay vì 403 (FormRequest kiểm tra trước Controller). Không ghi dữ liệu; gửi dữ liệu hợp lệ thì nhận 403. | Giữ nguyên, ghi là giới hạn đã biết. Sửa thì phải thêm `authorize()` ở nhiều FormRequest, nên gộp vào A11. |
