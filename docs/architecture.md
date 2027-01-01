# Kiến trúc hệ thống — MenT WMS

Tài liệu mô tả kiến trúc tổng thể, tổ chức mã nguồn, mô hình dữ liệu, luồng nghiệp vụ cốt lõi, cơ chế phân quyền, thông báo thời gian thực, giao diện và chiến lược kiểm thử của **MenT WMS** (Hệ thống Quản lý Kho vật tư — MenT Automation).

---

## 1. Tổng quan & Công nghệ (Tech Stack)

MenT WMS được xây dựng theo kiến trúc **Modular Monolith** trên nền **Laravel 12** (server-rendered Blade + tăng cường tương tác bằng Vanilla JS/Vite), tối ưu cho mạng nội bộ (100% font & thư viện giao diện chạy offline).

| Thành phần | Công nghệ / Thư viện | Vai trò |
| :--- | :--- | :--- |
| **Backend** | PHP `^8.2` (`8.2.37+`), Laravel `12.78` | Framework chính, Routing, Eloquent ORM (`Model::preventLazyLoading` ngoài production), Validation, Gate/Policy, `SecurityHeaders`, `TrustProxies`, `GET /health` |
| **CSDL** | SQL Server (production), SQLite `:memory:` (test) | Lưu trữ dữ liệu quan hệ (58 migrations + `DemoWorkflowSeeder` đầy đủ luồng demo) |
| **Phân quyền** | `spatie/laravel-permission ^6.25` + `PermissionResolver` tùy biến | RBAC theo Chức vụ × Bộ phận + Ghi đè theo tài khoản (87 quyền) |
| **Nhật ký hệ thống** | `spatie/laravel-activitylog ^4.12` + `ActivityLogPresenter` | Audit trail tự động cho chứng từ, danh mục, phân quyền, xác thực |
| **Thời gian thực** | `laravel/reverb ^1.10`, `laravel-echo`, `pusher-js` | Đẩy thông báo nghiệp vụ kho theo thời gian thực qua WebSocket |
| **Xuất / Nhập dữ liệu** | `maatwebsite/excel ^3.1`, `barryvdh/laravel-dompdf ^3.1` | Xuất Excel theo chunk, nhập Excel phiếu yêu cầu, xuất PDF tiếng Việt (DejaVu) |
| **Mã vạch** | `picqer/php-barcode-generator ^3.2` | Sinh mã vạch in phiếu và tem vật tư |
| **Frontend & UI** | Vite `^7.0.7`, CoreUI Free `5.5.0`, Bootstrap 5, Chart.js | Giao diện Light Mode (Primary `#285658`), 34 component Blade `x-ui.*` |
| **Kiểm thử** | PHPUnit `^11.5` | Unit, Feature, End-to-End Flow, Ma trận phân quyền, UI Guardrails |

---

## 2. Kiến trúc phân tầng (Layered Architecture)

Mã nguồn tách biệt rõ trách nhiệm qua 5 tầng, trong đó **Service** nắm toàn bộ luật nghiệp vụ + transaction cho các luồng ghi dữ liệu, và các **Repository Interface** (đăng ký IoC trong `RepositoryServiceProvider`) cung cấp truy vấn đọc/ghi tái sử dụng cho Controller và Service:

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
| **Danh mục (Master Data)** | `Product`, `Category`, `Uom`, `Supplier`, `Location`, `Warehouse`, `Department`, `Employee`, `Account`, `Sn` (Dự án), `ReorderRule`, `PutawayRule` | Quản lý dữ liệu nền, cây vị trí kho cha–con, quy tắc Min–Max, gợi ý vị trí nhập (ưu tiên Theo vật tư > Theo danh mục) và lịch sử nhập/xuất theo Dự án (SN) |
| **Yêu cầu Nhập / Xuất** | `StockInRequest`, `StockOutRequest`, `StockRequestController` | Lập yêu cầu nhập/xuất (auto-fill bảng, nhập từ Excel theo file mẫu), tự động tạo Vật tư mới (`category_id = null`) & ĐVT mới khi hoàn thành YCN, kiểm tra trùng lô, chuyển đủ Lô/Sê-ri/Vị trí/Dự án sang Phiếu nhập/xuất |
| **Nhập / Xuất kho** | `StockReceipt`, `StockIssue`, `StockMovementController` | Lập phiếu nhập/xuất (gợi ý vị trí nhập, sắp xếp Lô theo FIFO/FEFO kèm ngày nhập/hạn dùng), giữ chỗ (`reserved_qty`) khi tạo phiếu xuất nháp, in phiếu A4 ngang, duyệt/hoàn thành cập nhật tồn kho thật |
| **Tồn kho & Sổ cái** | `Stock`, `Lot`, `Serial`, `StockLedger`, `StockService`, `StockLedgerService` | Quản lý tồn kho theo `(kho, vật tư, lô, sê-ri, vị trí)`, chuyển vị trí nhanh (`CN-`), sổ cái biến động chỉ thêm (`append-only`), xuất Excel gộp dòng sê-ri |
| **Kiểm kê & Điều chỉnh** | `InventoryCheck`, `InventoryCheckDetail`, `InventoryFreeze`, `StockAdjustment` | Kiểm kê toàn kho hoặc theo khu vực, đóng băng giao dịch phạm vi kiểm kê, giao người kiểm (bộ phận Kho), lập & duyệt phiếu điều chỉnh chênh lệch |
| **Báo cáo & Dashboard** | `DashboardService`, `ReportService`, `ReorderAlertService` | Dashboard việc cần làm & cảnh báo; Báo cáo **Nhập - Xuất - Tồn** và 3 báo cáo cảnh báo (**Dưới định mức**, **Sắp hết hạn**, **Tồn đọng**) đều hỗ trợ xuất **Excel & PDF** |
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
  - Trên màn hình **Nhật ký giao dịch**, **Dashboard** và file **Excel Nhật ký giao dịch** (`StockLedgerExport::exportQuery`), các bút toán có sê-ri cùng chứng từ/nhóm chuyển được gộp thành 1 dòng (màn hình kèm nút mở Modal `GET /inventory/ledger/{id}/serials`, Excel gộp danh sách sê-ri ngăn cách dấu phẩy bằng `STRING_AGG`/`GROUP_CONCAT`).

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

### 4.3. Kiểm soát tranh chấp & Khóa chứng từ (Concurrency & Locking)
Áp dụng thống nhất cho toàn bộ **6 loại phiếu** (Nhập, Xuất, Yêu cầu nhập, Yêu cầu xuất, Kiểm kê, Điều chỉnh) qua trait `HandlesDocumentConcurrency`, `HandlesDocumentConflicts` và `DocumentConflictException`:
- **Khóa bi quan (`lockForUpdate`) & kiểm tra lại trong transaction:** Mọi thao tác sửa, duyệt, hoàn thành, hủy, xóa, bắt đầu đếm, nhập số đếm, phân công đều chạy trong `DB::transaction(..., 3)` (tự thử lại tối đa 3 lần khi gặp deadlock). Việc đầu tiên là `lockForUpdate()` dòng phiếu từ DB, sau đó kiểm tra `lock_version`, **Policy** và **trạng thái** trực tiếp trên bản ghi vừa khóa.
- **Khóa lạc quan (`lock_version`):** Tất cả 6 bảng phiếu và bảng `inventory_check_detail` có cột `lock_version` (mặc định `1`). Mọi form/nút thao tác gửi kèm phiên bản đang xem; thiếu hoặc lệch phiên bản đều bị từ chối (HTTP `409` cho AJAX, hoặc redirect giữ nguyên dữ liệu vừa nhập kèm nút **Tải bản mới** cho form). Sửa bảng chi tiết cũng tăng `lock_version` của phiếu cha.
- **Đếm kiểm kê theo từng dòng:** `InventoryCheckService::updateDetails()` kiểm tra `lock_version` riêng trên từng dòng `inventory_check_detail` có chỉnh sửa, giúp hai người đếm hai dòng khác nhau không chặn nhau, trong khi cùng một dòng không bị ghi đè im lặng.
- **Thứ tự khóa 5 tầng thống nhất chống deadlock (`App\Services\Concurrency\LockManager`):**
  1. **Tier 1 (Master / Scope):** `warehouses` → `locations` → `employees` → `accounts` → `products` / `categories` / `departments` / `roles` (luôn khóa theo `id ASC`).
  2. **Tier 2 (Chứng từ):** phiếu cha (`inventory_check`) → phiếu con (`stock_adjustment`, `inventory_freeze`, `inventory_check_detail`) hoặc phiếu độc lập (`stock_receipt`, `stock_issue`, `stock_in_request`, `stock_out_request`).
  3. **Tier 3 (Tồn kho):** `lots` (`id ASC`) → `serials` (`id ASC`) → `stocks` (`id ASC`) → `stock_ledger` (append-only).
  4. **Tier 4 (Phân quyền):** thực thể cha ở Tier 1 rồi đến bảng quyền theo `permission_id ASC`.
  5. **Tier 5 (Phụ trợ & hậu commit):** `code_sequences` (`SequenceGenerator` dùng `MERGE ... WITH (HOLDLOCK)`), dọn lô/sê-ri mồ côi (`LotSerialCleanupService`), xóa file ảnh và gửi thông báo/broadcast đều chạy **sau khi transaction commit**.
- **Chống gửi trùng khi tạo phiếu:** Khóa nút submit bằng JS (`crud-modal-helpers.js`), token dùng một lần (`SubmissionToken` / `<x-ui.submission-token />`, lưu bảng `submission_tokens` dùng chung mọi worker) cho form tạo mới, và ràng buộc `UNIQUE(code)` ở CSDL.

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
- **Quyền xem tồn kho mặc định:** Quyền `inventory.view` được cấp mặc định cho toàn bộ tổ hợp chức vụ × bộ phận (`qlk`, `nvk`, `ql`, `nv`) để mọi bộ phận đều tra cứu được Tồn kho hiện tại.
- **Ràng buộc nghiệp vụ trên Policy:** Ví dụ in phiếu nhập/xuất yêu cầu vừa có quyền xem vừa thuộc bộ phận `Kho` (hoặc `Admin`); sửa/hủy phiếu đã hoàn thành yêu cầu thêm quyền duyệt (`receipt.approve` / `issue.complete`).
- **Bảo mật HTTP & DOM:** Middleware `SecurityHeaders` gắn `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `X-Permitted-Cross-Domain-Policies: none` và `Strict-Transport-Security` (khi chạy HTTPS); `TrustProxies::at(...)` đọc cấu hình `TRUSTED_PROXIES` trong `AppServiceProvider`; rate limit (`throttle`) cho đổi mật khẩu, import Excel và export nặng; phía frontend render dữ liệu động qua DOM API + `textContent` tránh XSS; toàn bộ file Excel export dùng `WithCustomValueBinder` (`TYPE_STRING`) chống Excel Formula Injection.
- **Idempotency phân quyền & tương thích SQL Server:** Bảng `role_department_permission_states` theo dõi các cặp `(role, department)` đã khởi tạo để `PermissionCatalogSeeder` không khôi phục nhầm quyền đã bị thu hồi; toàn bộ luồng seed/migration tránh `insertOrIgnore()` vốn không được `SqlServerGrammar` hỗ trợ.
- **Giám sát sức khỏe (`GET /health`):** Endpoint `HealthController` chạy ngoài nhóm `web` (không chạm bảng `sessions`), kiểm tra `SELECT 1` trên DB và trả `200`/`503` JSON với `Cache-Control: no-store`.
- **Điều hướng & ẩn menu theo quyền:** Tài khoản không có quyền `dashboard.view` sau khi đăng nhập được điều hướng thống nhất về **Trang chủ (`/home`)**; toàn bộ mục menu, nhóm dropdown và tiêu đề phân khu không đủ quyền được ẩn hoàn toàn trên sidebar (`sidebar.blade.php`).
- **Tài khoản hệ thống được bảo vệ (`is_protected`):** Không thể xóa hoặc khóa tài khoản Admin gốc; Admin không thể tự xóa/ngưng hoạt động hồ sơ nhân viên của chính mình.
- **Audit Log (`ActivityLog`):** Ghi nhận mọi thao tác tạo/sửa/xóa/duyệt/hủy/phân quyền/đăng nhập (tự động lọc bỏ các trường nhạy cảm như `password`, `token`, `secret`).

---

## 6. Thông báo thời gian thực (Realtime Notifications)

- Trait `NotifiesStockChanges` phát thông báo khi có thao tác trên Yêu cầu Nhập/Xuất, Phiếu Nhập/Xuất, Phiếu Kiểm kê và Phiếu Điều chỉnh (bỏ qua duyệt/hoàn thành/bắt đầu và bỏ qua nếu chính Quản lý Kho thao tác; xem chi tiết tại [`docs/permissions-and-notifications.md`](permissions-and-notifications.md)).
- Kênh lưu trữ: **Database** (`notifications` table) kết hợp **Broadcast** qua **Laravel Reverb** (`private-App.Models.Master.Account.{id}`).
- Phía trình duyệt (`resources/js/notifications.js`): lắng nghe Laravel Echo, cập nhật badge số chưa đọc trên chuông thông báo và hiển thị **CoreUI 5 Toast** ở góc dưới phải (tự ẩn sau 6 giây, bấm mở thẳng chứng từ). Nếu Reverb ngừng chạy, thao tác nghiệp vụ vẫn hoàn thành bình thường không bị gián đoạn.

---

## 7. Kiến trúc Giao diện & Design System

Tài liệu đặc tả trực tiếp tại [`docs/design-system.html`](design-system.html) và trang xem trước live tại `/dev/design-system` (môi trường `local`).

- **Nền tảng:** CoreUI Free `5.5.0` Light Mode, biến màu thương hiệu Primary `#285658` (`resources/css/tokens.css`, sidebar dùng nền Primary với hover/active pha đen `rgba(0, 0, 0, 0.18)`), cỡ chữ cơ sở `0.875rem` (14px), font `system-ui` offline, số liệu căn thẳng bằng `tabular-nums`.
- **Thư viện 34 Blade Components (`resources/views/components/ui/`):** gồm nhóm layout/hiển thị (`page-header`, `section-card`, `stat-card`, `meta-item`, `entity-cell`, `status-badge`, `code`, `lot`, `qty`, `icon`, `alert`, `empty-state`, `pagination`), bảng & bộ lọc (`data-table`, `sort-th`, `inline-filter`, `filter-bar`, `filter-button`, `search-input`, `date-input`, `row-actions`, `row-action`), form & tương tác (`button`, `form-field`, `form-errors`, `autocomplete`, `multi-select`, `status-radio`, `submission-token`), và hộp thoại (`form-modal`, `confirm-modal` hỗ trợ `:lock-version`, `delete-modal`, `serial-detail-modal`, `offcanvas`).
- **4 Component tự xây chuẩn CoreUI 5 (thay thế bản Pro tính phí):**
  - **WMS Autocomplete + Combobox** (`resources/js/autocomplete.js`, `resources/css/autocomplete.css`): tìm kiếm không dấu tiếng Việt, tự nâng cấp cả `<select data-wms-autocomplete>` lẫn `<input list="...">`, tự đóng menu sau khi chọn, menu portal trên `document.body` tránh bị cắt bởi `.table-responsive`.
  - **WMS Multi Select** (`resources/js/multi-select.js`, `resources/css/multi-select.css`): hỗ trợ cả chế độ chọn danh sách checkbox và tạo thẻ tự do (nhập hàng loạt sê-ri).
  - **WMS Data Grid** (`resources/js/datagrid.js`, `resources/css/datagrid.css`): tự động nâng cấp mọi bảng dữ liệu với header dính, kéo giãn độ rộng cột, ẩn/hiện cột, ghim cột trái/phải và menu tùy chọn cột `⋮`, lưu trạng thái theo từng trang trong `localStorage`.
  - **WMS Table Auto-Fill** (`resources/js/table-autofill.js`, `resources/css/table-autofill.css`): kéo ô hoặc double-click fill handle kiểu Excel trên `#detailTable` của các form chứng từ.
- **Ràng buộc chất lượng UI (Guardrails):** Cấm `<style>`, cấm `style=""` inline trong Blade view (trừ mẫu in/PDF), cấm `window.confirm()`, cấm `Carbon::parse()` trực tiếp trong view, 100% Enum badge phải dùng kiểu `subtle`.

---

## 8. Chiến lược Kiểm thử (Testing Strategy)

Bộ kiểm thử chạy trên SQLite `:memory:` với `RefreshDatabase`, tổ chức theo 2 tầng chính:

- **`tests/Unit/`:** Kiểm thử độc lập các Service (Master Data, StockReceipt, InventoryCheck, ReorderRule...).
- **`tests/Feature/`:**
  - `Flow/` — Luồng nghiệp vụ đầu-cuối (`WarehouseFlowTest`, `DemoWorkflowTest` kiểm chứng toàn bộ các kịch bản demo sau `DatabaseSeeder`).
  - `Inventory/`, `Inbound/`, `Outbound/`, `Stocktake/`, `StocktakeOps/` — Đóng băng kho, giữ chỗ, sổ cái, chuyển vị trí nhanh `CN-`, gộp dòng sê-ri, chống điều chỉnh trùng.
  - `Permission/` — Ma trận đầy đủ 87 quyền × 6 nhóm người dùng (HTTP + hiển thị menu/nút trên HTML), bảng quyết định `PermissionResolver`, kiểm thử bảo mật & ràng buộc.
  - `Notification/` — Luồng gửi thông báo, ca phủ định và mốc biên.
  - `ActivityLog/`, `Reports/`, `Dashboard/`, `Validation/` — Kiểm thử audit trail, báo cáo Excel/PDF, giới hạn số lượng query (chống N+1), và toàn bộ quy tắc `FormRequest`.
  - `Concurrency/` - Kiểm thử xung đột phiên bản (`lock_version`), tranh chấp Sửa/Duyệt/Hủy/Xóa/Đếm kiểm kê/Điều chỉnh/Tồn kho (`DocumentConcurrencyTest`, `ConcurrencyHardeningFeatureTest`), và kiểm chứng khóa dòng thực sự bằng **2 kết nối & 2 tiến trình độc lập trên SQL Server** (`SqlServerRowLockTest`, `SqlServerConcurrencyFixTest`).
  - `Ui/SharedComponentsTest.php` - Kiểm thử tự động các component `x-ui.*` và bộ quy tắc UI Guardrails trên toàn bộ Blade views.
- **Tự động hóa CI (`.github/workflows/ci.yml`):** Chạy 2 job song song trên mọi PR/push vào `main`: `verify` (`composer audit --locked`, `pint --test`, `npm ci`, `npm audit --omit=dev --audit-level=high`, `npm run build`, `php artisan test --parallel`) và `sqlsrv-concurrency` (container `mcr.microsoft.com/mssql/server:2022-latest`, `migrate`, `db:seed`, `REQUIRE_SQLSRV_TESTS=1` cho `SqlServerRowLockTest` & `SqlServerConcurrencyFixTest`). Hỗ trợ chạy nhanh `php artisan test --parallel --exclude-group=slow` khi phát triển cục bộ.
