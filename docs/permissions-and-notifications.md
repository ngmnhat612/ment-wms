# Ma trận Phân quyền & Quy tắc Thông báo - MenT WMS

Tài liệu tổng hợp ma trận phân quyền mặc định (87 quyền theo `config/permission_catalog.php`) và danh sách các sự kiện thông báo gửi tới **Quản lý Kho**.

---

## 1. Ma trận phân quyền mặc định

### Nguyên tắc áp dụng
- **Admin**: luôn toàn quyền (không thể bị chặn bởi ghi đè).
- **Chưa có bộ phận / Tài khoản bị khóa**: không có quyền mặc định.
- **Ghi đè theo tài khoản (`allow` / `deny`)**: áp dụng cho từng tài khoản riêng lẻ và ưu tiên hơn quyền mặc định theo Chức vụ × Bộ phận (không áp dụng cho nhóm `admin_only`).
- **Quy ước viết tắt**:
  - `qlk`: Quản lý, bộ phận **Kho**
  - `nvk`: Nhân viên, bộ phận **Kho**
  - `ql`: Quản lý, bộ phận **khác**
  - `nv`: Nhân viên, bộ phận **khác**

### Bảng phân quyền chi tiết

| Phân hệ / Nhóm quyền | Mã quyền | Admin | QL Kho (`qlk`) | NV Kho (`nvk`) | QL khác (`ql`) | NV khác (`nv`) |
| :--- | :--- | :---: | :---: | :---: | :---: | :---: |
| **Dashboard** - Xem | `dashboard.view` | Có | Có | Không | Không | Không |
| **Yêu cầu Nhập/Xuất** - Xem / Tạo / Sửa / Import / Tải mẫu | `stock_request.view`, `stock_request.create`, `stock_request.edit` | Có | Có | Có | Có | Có |
| **Yêu cầu Nhập/Xuất** - Hủy / Hoàn thành | `stock_request.cancel`, `stock_request.complete` | Có | Có | Không | Có | Không |
| **Phiếu nhập** - Xem / In phiếu (bộ phận Kho hoặc Admin) | `receipt.view` | Có | Có | Có | Có (chỉ xem) | Có (chỉ xem) |
| **Phiếu nhập** - Tạo / Sửa Nháp | `receipt.create`, `receipt.edit` | Có | Có | Có | Không | Không |
| **Phiếu nhập** - Duyệt / Hủy | `receipt.approve`, `receipt.cancel` | Có | Có | Không | Không | Không |
| **Phiếu xuất** - Xem / In phiếu (bộ phận Kho hoặc Admin) | `issue.view` | Có | Có | Có | Có (chỉ xem) | Có (chỉ xem) |
| **Phiếu xuất** - Tạo / Sửa Nháp | `issue.create`, `issue.edit` | Có | Có | Có | Không | Không |
| **Phiếu xuất** - Duyệt / Hủy | `issue.complete`, `issue.cancel` | Có | Có | Không | Không | Không |
| **Kiểm kê** - Xem / In phiếu (bộ phận Kho hoặc Admin) | `stocktake.view` | Có | Có | Có | Không | Không |
| **Kiểm kê** - Tạo / Sửa / Nhập số đếm (khi được gán) | `stocktake.create`, `stocktake.edit` | Có | Có | Có | Không | Không |
| **Kiểm kê** - Bắt đầu / Hoàn thành / Hủy / Xuất Excel-PDF | `stocktake.manage`, `stocktake.cancel`, `stocktake.export` | Có | Có | Không | Không | Không |
| **Điều chỉnh tồn** - Xem / Tạo / Sửa | `adjustment.view`, `adjustment.create`, `adjustment.edit` | Có | Có | Có | Không | Không |
| **Điều chỉnh tồn** - Duyệt / Hủy | `adjustment.complete`, `adjustment.cancel` | Có | Có | Không | Không | Không |
| **Tồn kho hiện tại** - Xem | `inventory.view` | Có | Có | Có | Có | Có |
| **Tồn kho hiện tại** - Chuyển vị trí | `inventory.relocate` | Có | Có | Không | Không | Không |
| **Nhật ký giao dịch** - Xem / Xuất Excel | `ledger.view`, `ledger.export` | Có | Có | Không | Không | Không |
| **Báo cáo** - Xem / Xuất Excel-PDF | `report.view`, `report.export` | Có | Có | Không | Không | Không |
| **Dự án (SN)** - Xem / Xem chi tiết | `project.view` | Có | Có | Có | Có | Có |
| **Dự án (SN)** - Thêm / Sửa / Xóa | `project.create`, `project.edit`, `project.delete` | Có | Có | Không | Không | Không |
| **Master Data** (Vật tư, Danh mục, Gợi ý vị trí nhập, NCC, Vị trí kho, ĐVT, Bộ phận; *Thương hiệu `brand.*` giữ trong catalog nhưng route `/master/brand` đang ẩn 404*) - Xem | `*.view` | Có | Có | Có | Có | Có |
| **Master Data** (các danh mục trên) - Thêm / Sửa / Xóa | `*.create`, `*.edit`, `*.delete` | Có | Có | Không | Không | Không |
| **Gán Min/Max** - Xem | `reorder_rule.view` | Có | Có | Có | Có | Có |
| **Gán Min/Max** - Thêm / Sửa / Xóa | `reorder_rule.create`, `reorder_rule.edit`, `reorder_rule.delete` | Có | Có | Không | Có | Không |
| **Nhân viên** - Xem | `employee.view` | Có | Có | Không | Không | Không |
| **Nhân viên** - Thêm / Sửa / Xóa (`admin_only`) | `employee.create`, `employee.edit`, `employee.delete` | Có | Không | Không | Không | Không |
| **Kho hàng** (`admin_only`) | `warehouse.view`, `warehouse.create`, `warehouse.edit`, `warehouse.delete` | Có | Không | Không | Không | Không |
| **Tài khoản** (`admin_only`) | `account.view`, `account.create`, `account.edit`, `account.delete` | Có | Không | Không | Không | Không |
| **Phân quyền** (`admin_only`) | `permission.manage` | Có | Không | Không | Không | Không |
| **Nhật ký hệ thống** (`admin_only`) | `activity_log.view` | Có | Không | Không | Không | Không |

### Ràng buộc bổ sung ở tầng Policy
- **In phiếu nhập / phiếu xuất / phiếu kiểm kê**: yêu cầu vừa có quyền xem (`receipt.view` / `issue.view` / `stocktake.view`) vừa thuộc bộ phận **Kho** (hoặc **Admin**).
- **Danh sách Nhập/Xuất (`/stock-movements`)**: cho phép truy cập khi có ít nhất 1 trong 2 quyền `receipt.view` hoặc `issue.view`, và chỉ hiển thị loại chứng từ tương ứng với quyền được cấp.
- **Nhập số đếm kiểm kê (`recordCount`)**: Quản lý Kho / Admin (`stocktake.manage`) nhập được toàn bộ dòng; **Nhân viên Kho** (`stocktake.edit`) chỉ được phép xem form nhập và lưu số liệu cho đúng các dòng có `assignment_id` gán cho mình.
- **Hoàn thành Yêu cầu nhập có Mã mới**: nếu phiếu có khai báo vật tư mới (`new_product_code`), người hoàn thành cần có thêm quyền `product.create`.
- **Điều hướng sau đăng nhập**: tài khoản không có quyền `dashboard.view` được đưa về trang chủ `/home`.

---

## 2. Quy tắc Thông báo cho Quản lý Kho

### Đối tượng nhận & Kênh gửi
- **Người nhận**: tài khoản đang hoạt động, có chức vụ **Quản lý** và thuộc bộ phận **Kho**.
- **Loại trừ**:
  - **Admin** không nhận thông báo chuông.
  - Nếu chính Quản lý Kho là người thực hiện thao tác thì **không tự nhận** thông báo của chính mình.
- **Kênh gửi**:
  - Lưu vào bảng `notifications` (hiển thị trên biểu tượng chuông ở thanh header).
  - Đẩy realtime qua **Laravel Reverb** (kênh private `App.Models.Master.Account.{id}`, hiển thị CoreUI 5 Toast góc dưới phải).
  - Tự động dọn thông báo **đã đọc quá 90 ngày** lúc `02:00` hằng ngày qua lệnh `notifications:prune`.

### Danh sách sự kiện sinh thông báo

| Loại chứng từ | Hành động sinh thông báo | Hành động KHÔNG sinh thông báo |
| :--- | :--- | :--- |
| **Yêu cầu nhập kho** (`StockInRequest`) | Tạo mới · Cập nhật · Hoàn thành · Hủy *(route xóa đã tắt)* | - |
| **Yêu cầu xuất kho** (`StockOutRequest`) | Tạo mới · Cập nhật · Hoàn thành · Hủy *(route xóa đã tắt)* | - |
| **Phiếu nhập kho** (`StockReceipt`) | Tạo Nháp · Cập nhật · Hủy | Duyệt phiếu nhập |
| **Phiếu xuất kho** (`StockIssue`) | Tạo Nháp · Cập nhật · Hủy | Duyệt phiếu xuất |
| **Phiếu kiểm kê** (`InventoryCheck`) | Tạo mới · Cập nhật / Nhập số đếm · Hủy | Bắt đầu · Hoàn thành · Giao người kiểm |
| **Phiếu điều chỉnh** (`StockAdjustment`) | Tạo mới · Cập nhật · Hủy | Duyệt phiếu điều chỉnh |

> Các thao tác **Danh mục** (Master Data) không phát thông báo chuông; mọi thay đổi đều được ghi nhận đầy đủ trong **Nhật ký hệ thống** (`ActivityLog`).
