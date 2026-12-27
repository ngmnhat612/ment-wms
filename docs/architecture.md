# Kiến trúc hệ thống — MenT WMS

Tài liệu mô tả kiến trúc tổng thể, tổ chức mã nguồn, mô hình dữ liệu, luồng nghiệp vụ cốt lõi, cơ chế phân quyền, thông báo thời gian thực, giao diện và chiến lược kiểm thử của **MenT WMS** (Hệ thống Quản lý Kho vật tư — MenT Automation).

---

## 1. Tổng quan & Công nghệ (Tech Stack)

MenT WMS được xây dựng theo kiến trúc **Modular Monolith** trên nền **Laravel 12** (server-rendered Blade + tăng cường tương tác bằng Vanilla JS/Vite), tối ưu cho mạng nội bộ (100% font & thư viện giao diện chạy offline).

| Thành phần | Công nghệ / Thư viện | Vai trò |
| :--- | :--- | :--- |
| **Backend** | PHP `^8.2`, Laravel `^12.0` | Framework chính, Routing, Eloquent ORM, Validation, Gate/Policy |
| **CSDL** | MySQL 8 / SQL Server (production), SQLite `:memory:` (test) | Lưu trữ dữ liệu quan hệ (49 migrations) |
| **Phân quyền** | `spatie/laravel-permission ^6.25` + `PermissionResolver` tùy biến | RBAC theo Chức vụ × Bộ phận + Ghi đè theo tài khoản (87 quyền) |
| **Nhật ký hệ thống** | `spatie/laravel-activitylog ^4.12` + `ActivityLogPresenter` | Audit trail tự động cho chứng từ, danh mục, phân quyền, xác thực |
| **Thời gian thực** | `laravel/reverb ^1.10`, `laravel-echo`, `pusher-js` | Đẩy thông báo nghiệp vụ kho theo thời gian thực qua WebSocket |
| **Xuất / Nhập dữ liệu** | `maatwebsite/excel ^3.1`, `barryvdh/laravel-dompdf ^3.1` | Xuất Excel theo chunk, nhập Excel phiếu yêu cầu, xuất PDF tiếng Việt (DejaVu) |
| **Mã vạch** | `picqer/php-barcode-generator ^3.2` | Sinh mã vạch in phiếu và tem vật tư |
| **Frontend & UI** | Vite `^7.0.7`, CoreUI Free `5.5.0`, Bootstrap 5, Chart.js | Giao diện Light Mode (Primary `#285658`), 16 component Blade `x-ui.*` |
| **Kiểm thử** | PHPUnit `^11.5` | Unit, Feature, End-to-End Flow, Ma trận phân quyền, UI Guardrails |

---

## 2. Kiến trúc phân tầng (Layered Architecture)

Mã nguồn tách biệt rõ trách nhiệm qua 5 tầng, trong đó **Service** nắm toàn bộ luật nghiệp vụ + transaction và giao tiếp với tầng dữ liệu thông qua **Repository Interface** (đăng ký IoC trong `AppServiceProvider`):

```mermaid
flowchart LR
    Client["Trình duyệt (Blade + CoreUI 5 + Vite JS)"]
    Routes["routes/web.php & channels.php"]
    Req["FormRequest Validation & Middleware"]
    Auth["Policy / Gate (PermissionResolver)"]
    Ctrl["Http/Controllers"]
    Svc["Services (Business Logic + DB::transaction)"]
    Repo["Repositories (Contracts → Eloquent)"]
    Model["Models & Enums"]
    DB[("Database")]
    RT["Reverb WebSocket & ActivityLog"]

    Client --> Routes --> Req --> Auth --> Ctrl --> Svc
    Svc --> Repo --> Model --> DB
    Svc --> RT --> Client
```

### Cấu trúc thư mục `app/`
- `app/Enums/` — 13 Backed Enum (`ActiveStatus`, `DocumentStatus`, `InventoryCheckStatus`, `InventoryCheckScope`, `InventoryCheckType`, `LedgerDirection`, `LedgerTransactionType`, `LocationType`, `LotSerialStatus`, `StockDocumentAction`, `StockDocumentKind`, `StockRotation`, `TrackingType`), mỗi Enum tự cấp `label()`, `badgeClass()` và `options()`.
- `app/Http/Controllers/` — Controller mỏng theo phân hệ (`Master`, `StockRequest`, `StockMovement`, `Inventory`, `Stocktake`, `Dashboard`, `Report`, `Permission`, `ActivityLog`).
- `app/Http/Requests/` — FormRequest kiểm tra đầu vào tách riêng theo từng thao tác Create/Update/Filter.
- `app/Policies/` — Policy kiểm tra quyền trên từng thực thể chứng từ/danh mục.
- `app/Services/` — Tầng nghiệp vụ lõi, xử lý transaction, khóa bi quan (`lockForUpdate`), ghi nhật ký sổ cái và phát sự kiện thông báo.
- `app/Repositories/Contracts/` & `Eloquent/` — Tách biệt truy vấn SQL/Eloquent khỏi tầng Service để dễ bảo trì và kiểm thử.
- `app/Exports/` — Các lớp xuất Excel đọc theo chunk (`WithCustomChunkSize`, `WithCustomValueBinder` chống công thức Excel).
- `app/Helpers/helpers.php` — Hàm tiện ích toàn cục (`format_qty()`, `format_date()`, `truncate_text()`).

---

## 3. Bản đồ phân hệ chức năng (Domain Modules)

| Phân hệ | Thành phần chính | Trách nhiệm |
| :--- | :--- | :--- |
| **Danh mục (Master Data)** | `Product`, `Category`, `Uom`, `Supplier`, `Location`, `Warehouse`, `Department`, `Employee`, `Account`, `Sn` (Dự án), `ReorderRule`, `PutawayRule` | Quản lý dữ liệu nền, cây vị trí kho cha–con, quy tắc Min–Max và gợi ý xếp hàng |
| **Yêu cầu Nhập / Xuất** | `StockInRequest`, `StockOutRequest`, `StockRequestController` | Lập yêu cầu nhập/xuất (hỗ trợ nhập từ Excel theo file mẫu), hoàn thành hoặc hủy |
| **Nhập / Xuất kho** | `StockReceipt`, `StockIssue`, `StockMovementController` | Lập phiếu nhập/xuất (độc lập hoặc kế thừa từ Yêu cầu), giữ chỗ (`reserved_qty`) khi tạo phiếu xuất nháp, duyệt/hoàn thành cập nhật tồn kho thật |
| **Tồn kho & Sổ cái** | `Stock`, `Lot`, `Serial`, `StockLedger`, `StockService`, `StockLedgerService` | Quản lý tồn kho theo `(kho, vật tư, lô, sê-ri, vị trí)`, chuyển vị trí nhanh (`CN-`), sổ cái biến động chỉ thêm (`append-only`) |
| **Kiểm kê & Điều chỉnh** | `InventoryCheck`, `InventoryCheckDetail`, `InventoryFreeze`, `StockAdjustment` | Kiểm kê toàn kho hoặc theo khu vực, đóng băng giao dịch phạm vi kiểm kê, giao người kiểm (bộ phận Kho), lập & duyệt phiếu điều chỉnh chênh lệch |
| **Báo cáo & Dashboard** | `DashboardService`, `ReportService`, `ReorderAlertService` | Dashboard việc cần làm & cảnh báo; Tổng hợp Nhập–Xuất–Tồn (Excel/PDF); Báo cáo Dưới định mức, Sắp hết hạn, Tồn đọng |
| **Phân quyền & Nhật ký** | `PermissionResolver`, `RoleDefaultService`, `PermissionOverrideService`, `ActivityLogService`, `ActivityLogPresenter` | Quản lý 87 quyền theo Chức vụ × Bộ phận + quyền riêng từng tài khoản; lưu và tra cứu lịch sử thay đổi toàn hệ thống |

---

## 4. Mô hình dữ liệu & Bất biến nghiệp vụ (Core Invariants)

### 4.1. Tồn kho (`stocks`) & Sổ cái (`stock_ledger`)
- **Định danh tồn kho:** Mỗi dòng `stocks` đại diện tồn tại của `(warehouse_id, product_id, lot_id, serial_id, current_location_id)`. Vật tư quản lý theo **Lô** có `serial_id = NULL`; quản lý theo **Sê-ri** có 1 dòng `stocks` riêng cho mỗi `serial_id` (`quantity = 1` khi còn trong kho, `0` khi đã xuất).
- **Giữ chỗ (`reserved_qty`):**
  - Khi tạo/sửa **Phiếu xuất Nháp**, `StockService::reserve()` tăng `reserved_qty`; khi hủy phiếu nháp hoặc giảm số lượng, `release()` trả lại `reserved_qty`.
  - Mọi giao dịch xuất/điều chỉnh giảm/chuyển vị trí đều khóa dòng tồn bằng `lockForUpdate()` và đảm bảo bất biến `0 <= reserved_qty <= quantity`.
- **Sổ cái `stock_ledger` (Append-only):**
  - Chỉ thêm mới, không bao giờ sửa/xóa; luôn được ghi trong cùng `DB::transaction()` với cập nhật `stocks`.
  - Chuyển vị trí (nhanh `CN-{yymmddHHmmss}-{4 ký tự}` hoặc qua điều chỉnh) ghi đúng 2 bút toán đối ứng (**Ra** tại vị trí cũ, **Vào** tại vị trí mới) cùng `transfer_group`, không tính vào tổng Nhập/Xuất của kho.
  - Trên màn hình **Nhật ký giao dịch** và **Dashboard**, các bút toán có sê-ri cùng chứng từ/nhóm chuyển được gộp hiển thị 1 dòng kèm nút mở Modal xem danh sách sê-ri (`GET /inventory/ledger/{id}/serials`), trong khi file xuất Excel giữ nguyên chi tiết từng sê-ri.

### 4.2. Vòng đời Kiểm kê, Đóng băng & Điều chỉnh

```mermaid
stateDiagram-v2
    [*] --> Draft: Tạo phiếu kiểm kê (sinh dòng tồn hiện tại)
    Draft --> Draft: Giao người kiểm (nhân viên bộ phận Kho)
    Draft --> InProgress: Bắt đầu (yêu cầu gán đủ người kiểm)\n→ Tạo InventoryFreeze đóng băng phạm vi
    Draft --> Cancelled: Hủy phiếu
    InProgress --> Adjusting: Hoàn thành (khi có dòng chênh lệch)\n→ Mở băng kho
    InProgress --> Completed: Hoàn thành (khi 100% dòng khớp)\n→ Mở băng kho
    InProgress --> Cancelled: Hủy phiếu → Mở băng kho
    Adjusting --> Completed: Tự động chuyển khi toàn bộ\ndòng lệch đã được duyệt điều chỉnh
```

- **Đóng băng kho (`InventoryFreeze`):** Khi phiếu kiểm kê ở trạng thái `Kiểm kê` (`InProgress`), `StockService` chặn mọi giao dịch nhập, xuất, chuyển vị trí chạm vào kho (nếu kiểm toàn kho) hoặc vào các vị trí thuộc phạm vi `inventory_freeze_details` (nếu kiểm theo khu vực).
- **Chống điều chỉnh trùng:** Mỗi dòng `inventory_check_detail` chỉ được gán vào tối đa 1 phiếu điều chỉnh đang hoạt động thông qua khóa điều kiện `locked_by_adjustment_id`; hủy phiếu điều chỉnh nháp sẽ giải phóng khóa này.

---

## 5. Hệ thống phân quyền & Bảo mật

### 5.1. Chuỗi quyết định quyền (`PermissionResolver`)
Toàn bộ **87 quyền** được khai báo tập trung tại `config/permission_catalog.php` và đồng bộ xuống bảng `permissions` bởi `PermissionCatalogSeeder`.

Khi kiểm tra quyền cho một tài khoản (`Account`), `PermissionResolver` áp dụng thứ tự ưu tiên chặt chẽ (có cache theo request và flush ngay khi quyền thay đổi):

```mermaid
flowchart TD
    A[Kiểm tra quyền P cho Account] --> B{P thuộc permission_catalog?}
    B -- Không --> Deny[Từ chối]
    B -- Có --> C{Account đang hoạt động?}
    C -- Bị khóa --> Deny
    C -- Hoạt động --> D{Role = Admin?}
    D -- Có --> Allow[Cho phép]
    D -- Không --> E{Quyền chỉ dành cho Admin?}
    E -- Có --> Deny
    E -- Không --> F{Có override riêng cho Account?}
    F -- allow --> Allow
    F -- deny --> Deny
    F -- Không có --> G{Role + Department mặc định có P?}
    G -- Có --> Allow
    G -- Không --> Deny
```

### 5.2. Lớp bảo vệ bổ sung
- **Ràng buộc nghiệp vụ trên Policy:** Ví dụ in phiếu nhập/xuất yêu cầu vừa có quyền xem vừa thuộc bộ phận `Kho` (hoặc `Admin`); sửa/hủy phiếu đã hoàn thành yêu cầu thêm quyền duyệt (`receipt.approve` / `issue.complete`).
- **Tài khoản hệ thống được bảo vệ (`is_protected`):** Không thể xóa hoặc khóa tài khoản Admin gốc; Admin không thể tự xóa/ngưng hoạt động hồ sơ nhân viên của chính mình.
- **Audit Log (`ActivityLog`):** Ghi nhận mọi thao tác tạo/sửa/xóa/duyệt/hủy/phân quyền/đăng nhập (tự động lọc bỏ các trường nhạy cảm như `password`, `token`, `secret`).

---

## 6. Thông báo thời gian thực (Realtime Notifications)

- Trait `NotifiesStockChanges` phát thông báo khi có thao tác trên Yêu cầu Nhập/Xuất và Phiếu Nhập/Xuất (bỏ qua nếu người thao tác chính là Quản lý Kho tự làm).
- Kênh lưu trữ: **Database** (`notifications` table) kết hợp **Broadcast** qua **Laravel Reverb** (`private-App.Models.Master.Account.{id}`).
- Phía trình duyệt (`resources/js/notifications.js`): lắng nghe Laravel Echo, cập nhật badge số chưa đọc trên chuông thông báo và hiển thị **CoreUI 5 Toast** ở góc dưới phải (tự ẩn sau 6 giây, bấm mở thẳng chứng từ). Nếu Reverb ngừng chạy, thao tác nghiệp vụ vẫn hoàn thành bình thường không bị gián đoạn.

---

## 7. Kiến trúc Giao diện & Design System

Tài liệu đặc tả trực tiếp tại [`docs/design-system.html`](design-system.html) và trang xem trước live tại `/dev/design-system` (môi trường `local`).

- **Nền tảng:** CoreUI Free `5.5.0` Light Mode, biến màu thương hiệu Primary `#285658` (`resources/css/tokens.css`), cỡ chữ cơ sở `0.875rem` (14px), font `system-ui` offline, số liệu căn thẳng bằng `tabular-nums`.
- **Thư viện 16 Blade Components (`resources/views/components/ui/`):** `page-header`, `stat-card` (`solid` & `icon`), `inline-filter`, `filter-bar`, `filter-button`, `section-card`, `status-badge`, `code`, `sort-th`, `row-actions`, `empty-state`, `pagination`, `form-field`, `form-errors`, `delete-modal`, `confirm-modal`.
- **3 Component tự xây chuẩn CoreUI 5 (thay thế bản Pro tính phí):**
  - **WMS Autocomplete + Combobox** (`resources/js/autocomplete.js`, `resources/css/autocomplete.css`): tìm kiếm không dấu tiếng Việt, tự nâng cấp cả `<select data-wms-autocomplete>` lẫn `<input list="...">`, menu portal trên `document.body` tránh bị cắt bởi `.table-responsive`.
  - **WMS Multi Select** (`resources/js/multi-select.js`, `resources/css/multi-select.css`): hỗ trợ cả chế độ chọn danh sách checkbox và tạo thẻ tự do (nhập hàng loạt sê-ri).
  - **WMS Data Grid** (`resources/js/datagrid.js`, `resources/css/datagrid.css`): tự động nâng cấp mọi bảng dữ liệu với header dính, kéo giãn độ rộng cột, ẩn/hiện cột, ghim cột trái/phải và menu tùy chọn cột `⋮`, lưu trạng thái theo từng trang trong `localStorage`.
- **Ràng buộc chất lượng UI (Guardrails):** Cấm `<style>`, cấm `style=""` inline trong Blade view (trừ mẫu in/PDF), cấm `window.confirm()`, cấm `Carbon::parse()` trực tiếp trong view, 100% Enum badge phải dùng kiểu `subtle`.

---

## 8. Chiến lược Kiểm thử (Testing Strategy)

Bộ kiểm thử chạy trên SQLite `:memory:` với `RefreshDatabase`, tổ chức theo 2 tầng chính:

- **`tests/Unit/`:** Kiểm thử độc lập các Service (Master Data, StockReceipt, InventoryCheck, ReorderRule...).
- **`tests/Feature/`:**
  - `Flow/` — Luồng nghiệp vụ đầu-cuối (Yêu cầu → Phiếu nhập → Tồn kho → Phiếu xuất → Sổ cái → Kiểm kê → Điều chỉnh → Báo cáo).
  - `Inventory/`, `Inbound/`, `Outbound/`, `Stocktake/`, `StocktakeOps/` — Đóng băng kho, giữ chỗ, sổ cái, chuyển vị trí nhanh `CN-`, gộp dòng sê-ri, chống điều chỉnh trùng.
  - `Permission/` — Ma trận đầy đủ 87 quyền × 6 nhóm người dùng (HTTP + hiển thị menu/nút trên HTML), bảng quyết định `PermissionResolver`, kiểm thử bảo mật & ràng buộc.
  - `Notification/` — Luồng gửi thông báo, ca phủ định và mốc biên.
  - `ActivityLog/`, `Reports/`, `Dashboard/`, `Validation/` — Kiểm thử audit trail, báo cáo Excel/PDF, giới hạn số lượng query (chống N+1), và toàn bộ quy tắc `FormRequest`.
  - `Ui/SharedComponentsTest.php` — Kiểm thử tự động 16 component `x-ui.*` và bộ quy tắc UI Guardrails trên toàn bộ Blade views.
