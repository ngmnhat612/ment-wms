# Bộ Sơ đồ Kiến trúc & Cơ sở dữ liệu - MenT WMS

Tài liệu tổng hợp toàn bộ sơ đồ kỹ thuật chuẩn **Mermaid** dành cho **Báo cáo Nghiên cứu Khoa học (Word/LaTeX)** và **Slide thuyết trình (PowerPoint/Canva)**, bám sát 100% lược đồ CSDL SQL Server (44 bảng nghiệp vụ chia làm 4 phân hệ, kèm hạ tầng đồng thời `code_sequences` và `submission_tokens`) và mã nguồn thực tế của hệ thống **MenT WMS**.

> **Hướng dẫn xuất ảnh sắc nét (SVG/PNG) cho Word & Slide:**
> - **Cách nhanh nhất:** Copy từng khối `mermaid` dán vào [mermaid.live](https://mermaid.live/) -> chọn **Actions -> Export SVG** (chèn trực tiếp vào Word 2019+/PowerPoint không bị vỡ nét) hoặc **PNG (3x)**.
> - **VS Code:** Cài extension *Markdown Preview Mermaid Support*, mở preview và xuất trực tiếp.

---

## 1. Sơ đồ Cơ sở dữ liệu (ERD)

Để dễ đọc và không bị nhỏ chữ khi đưa vào khổ giấy A4 hoặc slide 16:9, sơ đồ CSDL được trình bày gồm **1 sơ đồ liên kết tổng quan 4 phân hệ** và **4 sơ đồ ERD chi tiết đầy đủ khóa chính/khóa ngoại**.

### 1.1. Tổng quan liên kết 4 phân hệ dữ liệu

```mermaid
flowchart LR
    subgraph M["1. Danh mục & Tổ chức (14 bảng)"]
        M1["warehouses · locations · departments"]
        M2["employees · accounts · warehouse_employees"]
        M3["categories · uoms · brands · suppliers · products · sns"]
        M4["reorder_rules · putaway_rules"]
    end

    subgraph D["2. Yêu cầu & Chứng từ Nhập/Xuất (10 bảng)"]
        D1["stock_in_request / detail"]
        D2["stock_receipt / line / detail"]
        D3["stock_out_request / detail"]
        D4["stock_issue / line / detail"]
    end

    subgraph I["3. Tồn kho, Sổ cái & Kiểm kê (11 bảng)"]
        I1["lots · serials · stocks · stock_ledger"]
        I2["inventory_check / location / detail"]
        I3["inventory_freeze / detail"]
        I4["stock_adjustment / details"]
    end

    subgraph S["4. Phân quyền, Audit, Thông báo & Đồng thời (9 bảng)"]
        S1["roles · permissions · model_has_roles"]
        S2["role_department_permissions"]
        S3["account_permission_overrides"]
        S4["activity_log · notifications"]
        S5["code_sequences · submission_tokens"]
    end

    M --> D
    M --> I
    D -->|"Duyệt / Giữ chỗ"| I
    S -->|"Kiểm soát truy cập & ghi nhật ký"| M
    S -->|"Kiểm soát truy cập & thông báo"| D
    S -->|"Kiểm soát truy cập & thông báo"| I
```

---

### 1.2. ERD Phân hệ Danh mục, Kho & Tổ chức

```mermaid
erDiagram
    departments {
        bigint id PK
        varchar code UK
        varchar name
        tinyint status
        int lock_version
    }

    employees {
        bigint id PK
        varchar code UK
        varchar name
        varchar unique_name UK
        varchar phone_number
        bigint department_id FK
        tinyint status
        int lock_version
    }

    accounts {
        bigint id PK
        bigint employee_id FK, UK
        varchar username UK
        varchar password
        tinyint status
        boolean is_protected
        int lock_version
    }

    warehouses {
        bigint id PK
        bigint parent_id FK
        bigint manager_id FK
        bigint root_location_id FK
        varchar code UK
        varchar name
        tinyint status
        int lock_version
    }

    warehouse_employees {
        bigint id PK
        bigint warehouse_id FK
        bigint employee_id FK
        boolean is_primary
        int lock_version
    }

    locations {
        bigint id PK
        bigint parent_id FK
        bigint warehouse_id FK
        varchar code UK
        varchar name
        tinyint type "1=Internal, 2=Virtual"
        tinyint status
        int lock_version
    }

    categories {
        bigint id PK
        varchar code UK
        varchar name
        bigint parent_id FK
        tinyint status
        int lock_version
    }

    uoms {
        bigint id PK
        varchar code UK
        varchar name UK
        tinyint status
        int lock_version
    }

    brands {
        bigint id PK
        varchar code UK
        varchar name
        tinyint status
        int lock_version
    }

    suppliers {
        bigint id PK
        varchar code UK
        varchar name
        varchar tax_code
        tinyint status
        int lock_version
    }

    sns {
        bigint id PK
        varchar code UK
        varchar name
        tinyint status
        int lock_version
    }

    products {
        bigint id PK
        varchar code UK
        varchar name
        bigint category_id FK
        bigint uom_id FK
        bigint parent_id FK
        varchar specification
        int alert_before_expiry
        tinyint stock_rotation "1=FIFO, 2=FEFO, 3=Designated"
        tinyint tracking_type "1=Lot, 2=Lot+Serial"
        tinyint status
        int lock_version
    }

    reorder_rules {
        bigint id PK
        bigint product_id FK
        bigint warehouse_id FK
        bigint employee_id FK
        decimal min_qty
        decimal max_qty
        tinyint status
        int lock_version
    }

    putaway_rules {
        bigint id PK
        bigint warehouse_id FK
        bigint product_id FK
        bigint category_id FK
        bigint location_id FK
        tinyint status
        int lock_version
    }

    departments ||--o{ employees : "thuoc bo phan"
    employees ||--o| accounts : "1-1 tai khoan"
    employees ||--o{ warehouse_employees : "phan cong"
    warehouses ||--o{ warehouse_employees : "nhan su kho"
    warehouses ||--o{ locations : "chua vi tri"
    locations ||--o{ locations : "cay cha-con"
    categories ||--o{ categories : "cay cha-con"
    categories ||--o{ products : "phan nhom"
    uoms ||--o{ products : "don vi tinh"
    products ||--o{ products : "bien the"
    products ||--o{ reorder_rules : "dinh muc"
    warehouses ||--o{ reorder_rules : "theo kho"
    employees ||--o{ reorder_rules : "phu trach"
    warehouses ||--o{ putaway_rules : "goi y nhap"
    products ||--o{ putaway_rules : "uu tien 1 theo vat tu"
    categories ||--o{ putaway_rules : "uu tien 2 theo danh muc"
    locations ||--o{ putaway_rules : "vi tri dich"
```

---

### 1.3. ERD Phân hệ Yêu cầu & Chứng từ Nhập / Xuất kho

```mermaid
erDiagram
    stock_in_request {
        bigint id PK
        bigint warehouse_id FK
        bigint created_by FK
        varchar code UK
        date request_date
        tinyint status "1=Draft, 2=Completed, 3=Cancelled"
        int lock_version
        varchar note
    }

    stock_in_request_detail {
        bigint id PK
        bigint stock_in_request_id FK
        varchar reference_no "PO/CU"
        date received_date
        varchar product_code
        varchar new_product_code "Tu tao vat tu khi Hoan thanh"
        varchar product_name
        varchar product_specification
        varchar uom_name
        decimal quantity
        int lot_number
        bigint qc_employee_id FK
        bigint requester_id FK
    }

    stock_receipt {
        bigint id PK
        bigint warehouse_id FK
        bigint stock_in_request_id FK
        varchar code UK
        bigint created_by FK
        bigint approved_by FK
        tinyint status "1=Draft, 2=Completed, 3=Cancelled"
        date receipt_date
        int lock_version
        varchar note
    }

    stock_receipt_line {
        bigint id PK
        bigint stock_receipt_id FK
        bigint product_id FK
        bigint uom_id FK
        bigint sn_id FK
        decimal expected_qty
        varchar note
    }

    stock_receipt_detail {
        bigint id PK
        bigint stock_receipt_line_id FK
        bigint lot_id FK
        bigint serial_id FK
        int lot_number_snapshot
        varchar serial_number_snapshot
        bigint location_id FK
        bigint receiver_id FK
        decimal actual_qty
        date expiry_date
    }

    stock_out_request {
        bigint id PK
        bigint warehouse_id FK
        bigint created_by FK
        varchar code UK
        date request_date
        tinyint status "1=Draft, 2=Completed, 3=Cancelled"
        int lock_version
        varchar note
    }

    stock_out_request_detail {
        bigint id PK
        bigint stock_out_request_id FK
        date issue_date
        varchar product_code
        varchar product_name
        varchar uom_name
        decimal quantity
        decimal actual_qty
        bigint receiver_id FK
        varchar sn_code
        int lot_number
        varchar serial_number
    }

    stock_issue {
        bigint id PK
        bigint warehouse_id FK
        bigint stock_out_request_id FK
        varchar code UK
        bigint created_by FK
        bigint approved_by FK
        tinyint status "1=Draft, 2=Completed, 3=Cancelled"
        date issue_date
        int lock_version
        varchar note
    }

    stock_issue_line {
        bigint id PK
        bigint stock_issue_id FK
        bigint product_id FK
        bigint uom_id FK
        bigint sn_id FK
        decimal expected_qty
        varchar note
    }

    stock_issue_detail {
        bigint id PK
        bigint stock_issue_line_id FK
        bigint lot_id FK
        bigint serial_id FK
        int lot_number_snapshot
        varchar serial_number_snapshot
        bigint location_id FK
        bigint receiver_id FK
        decimal actual_qty
    }

    stock_in_request ||--o{ stock_in_request_detail : "chi tiet YCN"
    stock_in_request ||--o{ stock_receipt : "ke thua tao phieu nhap"
    stock_receipt ||--o{ stock_receipt_line : "dong vat tu"
    stock_receipt_line ||--o{ stock_receipt_detail : "chi tiet lo/se-ri"

    stock_out_request ||--o{ stock_out_request_detail : "chi tiet YCX"
    stock_out_request ||--o{ stock_issue : "ke thua tao phieu xuat"
    stock_issue ||--o{ stock_issue_line : "dong vat tu"
    stock_issue_line ||--o{ stock_issue_detail : "chi tiet lo/se-ri"
```

---

### 1.4. ERD Phân hệ Tồn kho, Sổ cái & Kiểm kê / Điều chỉnh

```mermaid
erDiagram
    lots {
        bigint id PK
        bigint product_id FK
        bigint brand_id FK
        varchar lot_code
        int lot_number
        date received_date
        date expiry_date
        tinyint status
    }

    serials {
        bigint id PK
        bigint product_id FK
        bigint lot_id FK
        varchar serial_number
        tinyint status
    }

    stocks {
        bigint id PK
        bigint warehouse_id FK
        bigint product_id FK
        bigint previous_location_id FK
        bigint current_location_id FK
        bigint lot_id FK
        bigint serial_id FK
        decimal quantity
        decimal reserved_qty
        tinyint status "1=InStock, 2=Expired, 3=OutOfStock"
    }

    stock_ledger {
        bigint id PK
        bigint warehouse_id FK
        bigint product_id FK
        bigint stock_id FK
        bigint lot_id FK
        bigint serial_id FK
        bigint location_id FK
        tinyint transaction_type "1=Receipt, 2=Issue, 3=Adjust, 4=Transfer"
        bigint reference_id
        varchar reference_type
        varchar reference_code
        varchar transfer_group
        tinyint direction "1=In, 2=Out"
        decimal quantity
        decimal balance_after
        datetime transaction_date
        bigint created_by FK
    }

    inventory_check {
        bigint id PK
        bigint warehouse_id FK
        varchar code UK
        tinyint check_scope "1=Entire, 2=ByArea"
        tinyint check_type "1=Qty, 2=Location, 3=Both"
        bigint created_by FK
        tinyint status "1=Draft, 2=InProgress, 3=Completed, 4=Cancelled, 5=Adjusting"
        date check_date
        int lock_version
    }

    inventory_check_location {
        bigint id PK
        bigint inventory_check_id FK
        bigint location_id FK
    }

    inventory_check_detail {
        bigint id PK
        bigint inventory_check_id FK
        bigint product_id FK
        bigint lot_id FK
        bigint serial_id FK
        bigint system_location_id FK
        bigint actual_location_id FK
        decimal system_qty
        decimal actual_qty
        decimal diff_qty "Computed: actual - system"
        bigint assignment_id FK
        bigint locked_by_adjustment_id FK
        int lock_version
    }

    inventory_freeze {
        bigint id PK
        bigint check_id FK
        bigint warehouse_id FK
        tinyint check_type
        bigint frozen_by FK
        datetime frozen_at
        datetime unfrozen_at "NULL = dang dong bang"
    }

    inventory_freeze_detail {
        bigint id PK
        bigint freeze_id FK
        tinyint freeze_scope
        bigint location_id FK
    }

    stock_adjustment {
        bigint id PK
        bigint warehouse_id FK
        bigint check_id FK
        varchar code UK
        bigint created_by FK
        bigint approved_by FK
        tinyint status "1=Draft, 2=Completed, 3=Cancelled"
        date adjustment_date
        int lock_version
    }

    stock_adjustment_details {
        bigint id PK
        bigint stock_adjustment_id FK
        bigint check_detail_id FK
        bigint product_id FK
        bigint system_location_id FK
        bigint actual_location_id FK
        bigint lot_id FK
        bigint serial_id FK
        decimal system_qty
        decimal actual_qty
    }

    lots ||--o{ serials : "gom se-ri"
    lots ||--o{ stocks : "ton theo lo"
    serials ||--o{ stocks : "ton theo se-ri"
    stocks ||--o{ stock_ledger : "ghi so cai append-only"

    inventory_check ||--o{ inventory_check_location : "khu vuc chon"
    inventory_check ||--o{ inventory_check_detail : "dong kiem ke"
    inventory_check ||--o{ inventory_freeze : "dong bang"
    inventory_freeze ||--o{ inventory_freeze_detail : "pham vi vi tri"
    inventory_check ||--o{ stock_adjustment : "sinh phieu dieu chinh"
    stock_adjustment ||--o{ stock_adjustment_details : "dong dieu chinh"
    inventory_check_detail ||--o{ stock_adjustment_details : "lich su dieu chinh"
    stock_adjustment |o--o{ inventory_check_detail : "locked_by_adjustment_id (khoa chong trung)"
```

---

### 1.5. ERD Phân hệ Phân quyền, Nhật ký & Thông báo

```mermaid
erDiagram
    roles {
        bigint id PK
        varchar name
        varchar guard_name
    }

    permissions {
        bigint id PK
        varchar name UK "87 quyen trong permission_catalog"
        varchar guard_name
    }

    departments {
        bigint id PK
        varchar code UK
        varchar name
    }

    accounts {
        bigint id PK
        bigint employee_id FK
        varchar username UK
        tinyint status
        boolean is_protected
    }

    model_has_roles {
        bigint role_id FK
        varchar model_type
        bigint model_id FK
    }

    role_department_permissions {
        bigint id PK
        bigint role_id FK
        bigint department_id FK
        bigint permission_id FK
    }

    account_permission_overrides {
        bigint id PK
        bigint account_id FK
        bigint permission_id FK
        varchar effect "allow | deny"
        varchar reason
        bigint created_by
    }

    activity_log {
        bigint id PK
        varchar log_name
        varchar event
        varchar description
        varchar subject_type
        bigint subject_id
        varchar causer_type
        bigint causer_id
        json properties
        datetime created_at
    }

    notifications {
        uuid id PK
        varchar type
        varchar notifiable_type
        bigint notifiable_id
        text data
        datetime read_at
    }

    code_sequences {
        varchar scope_key PK
        bigint last_value
        datetime updated_at
    }

    submission_tokens {
        varchar token PK
        bigint account_id FK
        datetime consumed_at
        datetime expires_at
    }

    roles ||--o{ model_has_roles : "gan vai tro"
    accounts ||--o{ model_has_roles : "co vai tro"
    roles ||--o{ role_department_permissions : "mac dinh"
    departments ||--o{ role_department_permissions : "theo bo phan"
    permissions ||--o{ role_department_permissions : "quyen mac dinh"
    accounts ||--o{ account_permission_overrides : "ghi de rieng"
    permissions ||--o{ account_permission_overrides : "allow/deny"
    accounts ||--o{ notifications : "nhan thong bao"
    accounts ||--o{ activity_log : "nguoi thao tac"
```

---

## 2. Sequence Diagram: Luồng Nhập / Xuất kho, Giữ chỗ & Khóa tranh chấp

### 2.1. Luồng Yêu cầu Nhập -> Tạo Vật tư mới -> Phiếu Nhập kho (Gợi ý vị trí & Duyệt)

```mermaid
sequenceDiagram
    autonumber
    actor NV as Nhan vien / QL
    actor QLK as Quan ly Kho
    participant ReqSvc as StockInRequestService
    participant RecSvc as StockReceiptService
    participant StockSvc as StockService
    participant DB as SQL Server
    participant Noti as Reverb / Notifications

    NV->>ReqSvc: Tao Yeu cau nhap (co dong Ma moi + DVT moi)
    ReqSvc->>DB: Transaction: luu stock_in_request (Draft, lock_version=1)
    ReqSvc-->>Noti: AfterCommit -> thong bao QL Kho

    QLK->>ReqSvc: Hoan thanh YCN (gui lock_version)
    ReqSvc->>DB: lockForUpdate(stock_in_request) + kiem tra lock_version
    alt Phieu co Ma moi (new_product_code)
        ReqSvc->>ReqSvc: Kiem tra quyen product.create & trung ma vat tu
        ReqSvc->>DB: Tao Uom moi (neu chua co) + Product moi (category_id=null)
    end
    ReqSvc->>DB: Cap nhat status=Completed, lock_version++
    ReqSvc-->>Noti: AfterCommit -> thong bao QL Kho (bo qua neu QLK tu lam)

    NV->>RecSvc: Bam "+ Nhap" (prefill du lieu + goi y vi tri: Vat tu > Danh muc)
    NV->>RecSvc: Luu Phieu nhap Nhap (Draft)
    RecSvc->>DB: Transaction: tao stock_receipt (Draft) + line + detail (auto-lot qua code_sequences)
    RecSvc-->>Noti: AfterCommit -> thong bao QL Kho

    QLK->>RecSvc: Duyet Phieu nhap (gui lock_version)
    RecSvc->>DB: Transaction (retry 3 lan khi deadlock)
    RecSvc->>DB: Tier 1.1 lockWarehouse() -> Tier 2 lockForUpdate(stock_receipt) + lock_version & Policy
    RecSvc->>DB: Kiem tra StockFreezeGuard (chan neu dang dong bang)
    RecSvc->>StockSvc: increase(warehouse, product, lot, serial, location, qty)
    StockSvc->>DB: Tier 3 lockForUpdate(stocks theo id tang dan) -> quantity += qty
    StockSvc->>DB: INSERT stock_ledger (append-only, direction=In)
    RecSvc->>DB: status=Completed, approved_by=QLK, lock_version++
    DB-->>QLK: Commit thanh cong (khong gui thong bao khi Duyet)
```

---

### 2.2. Luồng Phiếu Xuất kho: Giữ chỗ (`reserved_qty`), FIFO/FEFO & Trừ tồn thật

```mermaid
sequenceDiagram
    autonumber
    actor NVK as Nhan vien Kho
    actor QLK as Quan ly Kho
    participant Ctrl as StockIssueController
    participant IssueSvc as StockIssueService
    participant StockSvc as StockService
    participant DB as SQL Server
    participant Noti as Reverb / Notifications

    NVK->>Ctrl: Chon Vat tu tren form Phieu xuat / YCX
    Ctrl->>IssueSvc: getAvailableStockForIssue(product_id)
    IssueSvc->>DB: Truy van stocks co (quantity - reserved_qty) > 0
    IssueSvc-->>Ctrl: Sap xep Lo theo FIFO (ngay nhap) / FEFO (han dung)

    NVK->>IssueSvc: Luu Phieu xuat Nhap (Draft)
    IssueSvc->>DB: Transaction: Tier 1.1 lockWarehouse() + StockFreezeGuard
    IssueSvc->>DB: Tier 3 lockForUpdate(stocks theo id tang dan)
    IssueSvc->>StockSvc: reserve() -> Kiem tra available >= qty
    StockSvc->>DB: UPDATE stocks SET reserved_qty = reserved_qty + qty
    IssueSvc->>DB: Tao stock_issue (Draft, lock_version=1) + line + detail
    IssueSvc-->>Noti: AfterCommit -> thong bao QL Kho

    alt Truong hop 1: QL Kho Duyet phieu xuat
        QLK->>IssueSvc: complete(issue, lock_version)
        IssueSvc->>DB: Transaction: Tier 1.1 lockWarehouse() -> Tier 2 lockForUpdate(stock_issue) + lock_version
        IssueSvc->>DB: StockFreezeGuard -> Tier 3 lockForUpdate(stocks theo id tang dan)
        IssueSvc->>StockSvc: release(reserved_qty -= qty) + decrease(quantity -= qty)
        StockSvc->>DB: Dam bao bat bien 0 <= reserved_qty <= quantity
        StockSvc->>DB: INSERT stock_ledger (append-only, direction=Out)
        IssueSvc->>DB: status=Completed, approved_by=QLK, lock_version++
        DB-->>QLK: Commit thanh cong
    else Truong hop 2: QL Kho Huy phieu xuat Nhap
        QLK->>IssueSvc: cancel(issue, lock_version)
        IssueSvc->>DB: Tier 1.1 lockWarehouse() -> Tier 2 lockForUpdate(stock_issue) -> Tier 3 lockForUpdate(stocks)
        IssueSvc->>StockSvc: release() -> reserved_qty -= qty (tra lai ton kha dung)
        IssueSvc->>DB: status=Cancelled, lock_version++
        IssueSvc-->>Noti: AfterCommit -> thong bao QL Kho
    end
```

---

### 2.3. Cơ chế chống tranh chấp đồng thời (`lockForUpdate` + `lock_version`)

```mermaid
sequenceDiagram
    autonumber
    actor UserA as Nguoi dung A (QL Kho)
    actor UserB as Nguoi dung B (NV Kho)
    participant App as Service (HandlesDocumentConcurrency)
    participant DB as SQL Server (Row Lock)

    Note over UserA,UserB: Ca 2 cung mo Phieu PN-001 khi lock_version = 1

    par User A bam "Duyet" va User B bam "Luu sua" gan nhu cung luc
        UserA->>App: POST /receipts/1/approve (lock_version=1)
        App->>DB: BEGIN TRAN -> SELECT ... WITH (UPDLOCK, ROWLOCK)
        Note right of DB: Transaction A giu khoa dong PN-001
    and
        UserB->>App: PUT /receipts/1 (lock_version=1)
        App->>DB: BEGIN TRAN -> SELECT ... WITH (UPDLOCK, ROWLOCK)
        Note right of DB: Transaction B phai CHO (blocked) den khi A xong
    end

    App->>DB: [A] Kiem tra lock_version (1 == 1) & Policy & Status=Draft -> Hop le
    App->>DB: [A] Khoa stocks theo id tang dan -> Cong ton + Ghi stock_ledger
    App->>DB: [A] UPDATE stock_receipt SET status=Completed, lock_version=2 -> COMMIT
    DB-->>UserA: Thanh cong (Phieu da duyet)

    Note right of DB: Khoa dong duoc giai phong -> Transaction B doc duoc lock_version = 2
    App->>App: [B] assertLockVersion(expected=1, actual=2) -> KHONG KHOP!
    App->>DB: [B] ROLLBACK (khong ghi de du lieu)
    App-->>UserB: HTTP 409 / Redirect + canh bao xung dot + nut "Tai ban moi"
```

---

## 3. Luồng Kiểm kê đóng băng kho & Điều chỉnh tồn kho

### 3.1. Sequence Diagram: Kiểm kê -> Đóng băng -> NV Kho đếm -> Điều chỉnh

```mermaid
sequenceDiagram
    autonumber
    actor NVK as Nhan vien Kho
    actor QLK as Quan ly Kho
    participant CheckSvc as InventoryCheckService
    participant FreezeSvc as InventoryFreezeService
    participant AdjSvc as StockAdjustmentService
    participant StockSvc as StockService
    participant DB as SQL Server

    NVK->>CheckSvc: Tao Phieu kiem ke (Draft) theo Toan kho / Khu vuc
    CheckSvc->>DB: Tier 1.1 lockWarehouse() + assertNoActiveOverlap() + sinh snapshot tu stocks
    CheckSvc-->>QLK: Thong bao (AfterCommit)

    QLK->>CheckSvc: assignCounter(detail_ids, NVK)
    CheckSvc->>DB: Gan assignment_id = NVK (phai thuoc bo phan Kho & kho cua phieu)

    QLK->>CheckSvc: start(check, lock_version)
    CheckSvc->>DB: Transaction: Tier 1.1 lockWarehouse() -> Tier 2 lockForUpdate(inventory_check) + kiem tra assignment_id
    CheckSvc->>DB: UPDATE inventory_check SET status=InProgress, lock_version++
    CheckSvc->>DB: refreshSnapshot() -> cap nhat system_qty moi nhat (ke thua assignment_id)
    CheckSvc->>FreezeSvc: freeze(check, scope, location_ids)
    FreezeSvc->>DB: INSERT inventory_freeze (unfrozen_at=NULL) + inventory_freeze_detail

    Note over DB,StockSvc: Trong luc InProgress, moi phieu Nhap/Xuat/Chuyen vi tri vao khu vuc dong bang deu bi StockFreezeGuard CHAN!

    NVK->>CheckSvc: updateDetails(rows voi lock_version tung dong)
    CheckSvc->>CheckSvc: Kiem tra Policy recordCount (stocktake.edit + assignment_id = NVK)
    CheckSvc->>DB: lockForUpdate(tung inventory_check_detail) -> kiem tra lock_version dong
    CheckSvc->>DB: Cap nhat actual_qty / actual_location_id, diff_qty tu tinh
    CheckSvc-->>QLK: Thong bao (AfterCommit)

    QLK->>CheckSvc: complete(check, lock_version)
    CheckSvc->>DB: Kiem tra 100% dong da dem (assertAllCounted)
    CheckSvc->>DB: Mo bang (UPDATE inventory_freeze SET unfrozen_at = NOW)
    alt Co chenh lech (diff_qty != 0 hoac lech vi tri)
        CheckSvc->>DB: status = Adjusting (cho lap Phieu dieu chinh)
    else Khop 100%
        CheckSvc->>DB: status = Completed
    end

    NVK->>AdjSvc: Tao Phieu dieu chinh (Draft) cho cac dong chenh lech
    AdjSvc->>DB: lockInventoryCheck() -> Khoa dong bang locked_by_adjustment_id (chong dieu chinh trung)
    AdjSvc-->>QLK: Thong bao (AfterCommit)

    QLK->>AdjSvc: complete(adjustment, lock_version) (Duyet dieu chinh)
    AdjSvc->>DB: Transaction: Tier 1.1 lockWarehouse() -> Tier 2 lockInventoryCheck -> lockAdjustment
    AdjSvc->>DB: StockFreezeGuard (assertNotFrozen) -> Tier 3 lockStocks(id tang dan)
    AdjSvc->>StockSvc: relocate() (neu lech vi tri) + increase()/decrease() (neu thua/thieu)
    StockSvc->>DB: Cap nhat stocks + ghi stock_ledger (type=Adjust / Transfer)
    AdjSvc->>DB: status=Completed, approved_by=QLK
    opt Khong con dong chenh lech nao chua duoc duyet
        AdjSvc->>DB: Tu dong chuyen inventory_check.status -> Completed
    end
```

---

### 3.2. State Diagram: Vòng đời Kiểm kê, Đóng băng & Điều chỉnh

```mermaid
stateDiagram-v2
    [*] --> Draft: Tao phieu kiem ke (sinh snapshot ton)
    Draft --> Draft: Gan nguoi kiem (NV Kho)
    Draft --> Cancelled: Huy phieu
    Draft --> InProgress: QL Kho "Bat dau" - Tao InventoryFreeze (DONG BANG KHO)

    InProgress --> InProgress: NV Kho duoc gan / QL Kho nhap so dem (lock_version tung dong)
    InProgress --> Cancelled: QL Kho "Huy" - MO BANG KHO
    InProgress --> Completed: QL Kho "Hoan thanh" (khop 100%) - MO BANG KHO
    InProgress --> Adjusting: QL Kho "Hoan thanh" (co chenh lech) - MO BANG KHO

    Adjusting --> Adjusting: Lap Phieu dieu chinh (Draft) - Khoa dong locked_by_adjustment_id
    Adjusting --> Completed: Duyet du tat ca dong chenh lech - Cap nhat stocks + stock_ledger

    Completed --> [*]
    Cancelled --> [*]
```

---

## 4. Luồng Phân quyền 3 tầng & Thông báo thời gian thực

### 4.1. Sequence Diagram: Kiểm soát truy cập Request & Chuỗi quyết định 3 tầng (`PermissionResolver`)

```mermaid
sequenceDiagram
    autonumber
    actor User as Nguoi dung
    participant MW1 as EnsureAccountActive
    participant MW2 as AuthorizeBeforeValidation
    participant Ctrl as Controller / Policy
    participant Gate as Gate::before -> PermissionResolver
    participant Svc as Service (DB Transaction)
    participant DB as SQL Server

    User->>MW1: HTTP Request (Web / AJAX / Export)
    MW1->>MW1: Kiem tra accounts.status == Active
    alt Tai khoan bi khoa
        MW1-->>User: Dang xuat ngay + chuyen ve /login
    end

    MW1->>MW2: Kiem tra quyen Route truoc khi chay FormRequest Validation
    MW2->>Gate: user->can(permission)
    Gate->>Gate: Tang 0: Quyen co trong permission_catalog & tai khoan Active?
    alt Role == Admin
        Gate-->>MW2: ALLOW (Admin toan quyen, khong bi chan boi override)
    else Quyen la admin_only
        Gate-->>MW2: DENY (403 Forbidden)
    else Kiem tra Tang 1 - Account Override (account_permission_overrides)
        Gate->>DB: Tra cuu override rieng cua account_id (cache theo request)
        alt Co ban ghi allow / deny
            Gate-->>MW2: Tra ket qua theo override (uu tien cao nhat)
        else Khong co override -> Kiem tra Tang 2 - Role x Department
            Gate->>DB: Tra cuu role_department_permissions theo (role_id, department_id)
            Gate-->>MW2: ALLOW neu co trong bang mac dinh, nguoc lai DENY (403)
        end
    end

    MW2->>Ctrl: FormRequest validate hop le -> vao Controller
    Ctrl->>Ctrl: Gate::authorize(ability, model) (kiem tra them luat Policy: VD in phieu phai thuoc bo phan Kho, recordCount phai la nguoi duoc gan)
    Ctrl->>Svc: Thuc thi nghiep vu trong DB::transaction
    Svc->>DB: lockForUpdate(ban ghi) -> Tai kiem tra Policy (authorizeLocked)
    Svc-->>User: Phan hoi thanh cong + SecurityHeaders
```

---

### 4.2. Sequence Diagram: Thông báo thời gian thực (AfterCommit + Queue + Reverb)

```mermaid
sequenceDiagram
    autonumber
    actor Actor as Nguoi thao tac (NV / QL khac)
    participant Svc as Document Service
    participant DB as SQL Server
    participant Queue as Queue Worker (jobs)
    participant Recip as StockNotificationRecipients
    participant Reverb as Laravel Reverb (WebSocket)
    actor QLK as Quan ly Kho (Trinh duyet)

    Actor->>Svc: Tao / Sua / Huy / Hoan thanh chung tu
    Svc->>DB: BEGIN TRAN -> Luu thay doi chung tu -> COMMIT
    Note over Svc,DB: StockDocumentChanged cai ShouldDispatchAfterCommit (Rollback se KHONG phat thong bao)

    Svc->>Queue: Dispatch SendStockDocumentNotification (sau commit)
    Queue->>Recip: Tim danh sach nguoi nhan hop le
    Recip->>DB: SELECT accounts WHERE role='Quan ly' AND dept='Kho' AND status=Active AND role!='Admin' AND id != actor_id

    loop Voi moi Quan ly Kho nhan thong bao
        Queue->>DB: INSERT notifications (luon luu ban ghi DB truoc)
        Queue->>Reverb: Broadcast len kenh private-App.Models.Master.Account.{id}
        alt Reverb dang hoat dong
            Reverb-->>QLK: Laravel Echo nhan su kien realtime
            QLK->>QLK: Cap nhat so chua doc tren chuong + hien CoreUI 5 Toast (6s)
        else Reverb ngung hoat dong
            Note over Queue,QLK: Nghiep vu khong bi gian doan; QLK van thay thong bao khi tai lai trang
        end
    end
```
