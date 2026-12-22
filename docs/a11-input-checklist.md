# A11 · Checklist kiểm tra input theo view

Người lập: Thành viên A · Ngày: 22/12/2026 · Trạng thái: **CHỜ DUYỆT** (chưa sửa code).

## 1. Cách dùng
- Mỗi view có một bảng. Mỗi dòng là một ô nhập. Ba cột cuối là ô tick: **FE** (đã kiểm và đạt), **BE** (đã kiểm và đạt), **Test** (đã có test).
- Cột "FE (quét tự động)" và "Lỗi hiện tại ô" do script đọc code, **chỉ là gợi ý**. Script không hiểu validate bằng JS tự viết, nên dòng ghi "Chưa thấy" hoặc "required chỉ ở BE?" phải thử tay trước khi kết luận là lỗi.
- Quy tắc BE lấy từ `FormRequest` (Store; Update khác chủ yếu ở `unique` bỏ qua id).
- Chưa quét: ô nằm trong dòng hàng của phiếu (`lines.*`, `details.*`) chỉ có quy tắc BE, FE phải thử tay (mục 4).

## 2. Tiêu chí chung (áp cho mọi form)
1. Nhập sai rồi bấm Lưu: lỗi hiện **ngay dưới ô sai**, form **không đóng, không xóa dữ liệu đã nhập**.
2. Lỗi từ server (unique, regex, nghiệp vụ): form mở lại ở **đúng chế độ** (Thêm hoặc Sửa), đúng `action`, đúng id; dữ liệu cũ còn nguyên.
3. Lỗi nghiệp vụ (`RuntimeException`/`DomainException`) không được làm mất dữ liệu đã nhập: hiện cảnh báo trong form hoặc mở lại form kèm dữ liệu.
4. Mỗi điều kiện kiểm ở **cả hai nơi**: FE (`required`, `maxlength`, `pattern`/JS) và BE (`FormRequest` hoặc Service). Ngoại lệ phải ghi rõ (ví dụ `unique` chỉ BE, FE chỉ gợi ý bằng AJAX).
5. Gõ `maxlength` bằng đúng `max:` của BE.
6. Mỗi quy tắc BE có ít nhất một test (hợp lệ, sai từng điều kiện).

## 3. Phát hiện ban đầu (đã đối chiếu code, cần xác nhận khi thử tay)
| # | View | Vấn đề | Mức |
|---|---|---|---|
| 1 | `master/brand/index` | Lỗi BE lúc **Sửa** thì modal mở lại bằng `openModal(null, …)`: thành "Thêm thương hiệu", `action` = route store, không có hidden `id`. Bấm Lưu sẽ **tạo bản ghi mới** thay vì cập nhật | Cao |
| 2 | `master/warehouse/index` | Cùng lỗi như #1 | Cao |
| 3 | `master/putaway-rule/index` | Cơ chế mở lại dùng `rule_id` riêng, hidden `rule_id` render `value=""`; cần thử tay xem Sửa lỗi có giữ chế độ Sửa không | Cần thử |
| 4 | `master/brand/index` | `maxlength=20"` thừa dấu `"` ở ô Mã nên thuộc tính `maxlength` có thể không có tác dụng | Thấp |
| 5 | `master/employee/index` | Ô Họ tên `maxlength=100`, BE `max:200` | Thấp |
| 6 | `master/warehouse/index` | Ô Mã `maxlength=20`, BE `max:50` | Thấp |
| 7 | Nhiều view master | `note`, `status`, `address`... chưa có khối hiện lỗi tại ô | Thấp |
| 8 | Cả dự án | Lỗi nghiệp vụ (`catch RuntimeException`) chuyển hướng về danh sách kèm flash `error`, modal đóng và mất dữ liệu đã nhập (đã xác nhận ở `BrandController`; các controller Master khác cần kiểm lại) | Trung bình |

## 4. Bảng theo view
### Master · Thương hiệu
`resources/views/master/brand/index.blade.php` · Request: `StoreBrandRequest`, `UpdateBrandRequest`
- Dạng modal/offcanvas; mở lại form khi có lỗi: có; giữ id khi Sửa lỗi: **KHÔNG** (lỗi BE lúc Sửa mở lại thành Thêm mới, lưu sẽ tạo bản ghi mới)

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `name` | required\|string\|max:200 | required, maxlength 200 | Có | - | [ ] | [ ] | [ ] |
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:brands,code | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |

### Master · Danh mục vật tư
`resources/views/master/category/index.blade.php` · Request: `StoreCategoryRequest`, `UpdateCategoryRequest`
- Dạng modal/offcanvas; mở lại form khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:categories,code | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:200 | required, maxlength 200 | Có | - | [ ] | [ ] | [ ] |
| `parent_id` | nullable\|exists:categories,id | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `location_id` | nullable\|exists:locations,id | - | Có | - | [ ] | [ ] | [ ] |

### Master · Bộ phận
`resources/views/master/department/index.blade.php` · Request: `StoreDepartmentRequest`, `UpdateDepartmentRequest`
- Dạng modal/offcanvas; mở lại form khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `name` | required\|string\|max:200, new ReservedWarehouseDepartmentName() | required, maxlength 200 | Có | - | [ ] | [ ] | [ ] |
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:departments,code | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |

### Master · Nhân viên (+ tài khoản)
`resources/views/master/employee/index.blade.php` · Request: `StoreEmployeeRequest`, `UpdateEmployeeRequest`
- Dạng modal/offcanvas; cơ chế mở lại riêng, cần thử tay

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:employees,code | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:200 | required, maxlength 100 | Có | maxlength≠max:200 | [ ] | [ ] | [ ] |
| `phone_number` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/ | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `department_id` | required\|integer\|exists:departments,id | - | Có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `employee_id` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `username` | — | maxlength 100 | Có | ô không có rule BE | [ ] | [ ] | [ ] |
| `password` | — | maxlength 500 | Có | ô không có rule BE | [ ] | [ ] | [ ] |
| `password_confirmation` | — | maxlength 500 | Có | ô không có rule BE | [ ] | [ ] | [ ] |
| `role` | — | required | Có | ô không có rule BE | [ ] | [ ] | [ ] |
| `account_status` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

### Master · Vị trí kho
`resources/views/master/location/index.blade.php` · Request: `StoreLocationRequest`, `UpdateLocationRequest`
- Dạng modal/offcanvas; mở lại form khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `parent_id` | nullable\|exists:locations,id | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `warehouse_id` | nullable\|exists:warehouses,id | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:locations,code | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:100 | required, maxlength 100 | Có | - | [ ] | [ ] | [ ] |
| `type` | nullable\|in:1,2 | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Chưa thấy | - | [ ] | [ ] | [ ] |

### Master · Vật tư (offcanvas)
`resources/views/master/product/index.blade.php` · Request: `StoreProductRequest`, `UpdateProductRequest`
- Dạng modal/offcanvas; cơ chế mở lại riêng, cần thử tay

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/, Rule::unique(products\|code), | maxlength 20 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:200 | maxlength 200 | Chưa thấy | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `category_id` | required\|exists:categories,id | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `uom_name` | required\|string\|max:50 | - | Chưa thấy | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `specification` | nullable\|string\|max:500 | maxlength 500 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `tracking_type` | required\|in:1,2 | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `stock_rotation` | required\|in:1,2,3 | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `image` | nullable\|image\|mimes:jpeg,png,jpg,webp\|max:2048 | - | Có | - | [ ] | [ ] | [ ] |
| `min_qty` | nullable\|integer\|min:0\|max:99999999 | pattern | Chưa thấy | thiếu maxlength | [ ] | [ ] | [ ] |
| `max_qty` | nullable\|integer\|min:0\|max:99999999\|gte:min_qty | pattern | Chưa thấy | thiếu maxlength | [ ] | [ ] | [ ] |
| `location_id` | nullable\|exists:locations,id | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `search_spec` | — | maxlength 500 | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `is_variant` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `parent_code` | — | maxlength 20 | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `remove_image` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `alert_before_expiry` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

### Master · Gợi ý vị trí
`resources/views/master/putaway-rule/index.blade.php` · Request: `StorePutawayRuleRequest`, `UpdatePutawayRuleRequest`
- Dạng modal/offcanvas; mở lại form khi có lỗi: có; giữ id khi Sửa lỗi: cơ chế riêng (rule_id), cần thử tay

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `apply_on` | required\|in:product,category | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `product_id` | nullable\|required_if:apply_on,product\|exists:products,id, Rule::unique(putaway_rules) ->wh | - | Có | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `category_id` | nullable\|required_if:apply_on,category\|exists:categories,id, Rule::unique(putaway_rules) - | - | Có | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `warehouse_id` | required\|exists:warehouses,id | - | Chưa thấy | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `location_id` | required\|exists:locations,id | - | Có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Có | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `applyOnToggle` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

### Master · Quy tắc Min/Max
`resources/views/master/reorder-rule/index.blade.php` · Request: `StoreReorderRuleRequest`, `UpdateReorderRuleRequest`
- Dạng modal/offcanvas; mở lại form khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `product_id` | required\|exists:products,id, Rule::unique(reorder_rules) ->where(warehouse_id, $this->inpu | - | Có | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `warehouse_id` | required\|exists:warehouses,id | - | Chưa thấy | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `employee_id` | required\|exists:employees,id | - | Có | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `min_qty` | required\|numeric\|min:0\|max:99999999 | pattern | Có | required chỉ ở BE?; thiếu maxlength | [ ] | [ ] | [ ] |
| `max_qty` | required\|numeric\|gte:min_qty\|max:99999999 | pattern | Có | required chỉ ở BE?; thiếu maxlength | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Có | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |

### Master · Dự án (SN)
`resources/views/master/sn/index.blade.php` · Request: `StoreSnRequest`, `UpdateSnRequest`
- Dạng modal/offcanvas; mở lại form khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `name` | required\|string\|max:200 | required, maxlength 200 | Có | - | [ ] | [ ] | [ ] |
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9_]+$/\|unique:sns,code | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |

### Master · Nhà cung cấp
`resources/views/master/supplier/index.blade.php` · Request: `StoreSupplierRequest`, `UpdateSupplierRequest`
- Dạng modal/offcanvas; mở lại form khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/, Rule::unique(suppliers\|code), | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:200 | required, maxlength 200 | Có | - | [ ] | [ ] | [ ] |
| `tax_code` | nullable\|string\|max:20, | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `phone` | nullable\|string\|max:20 | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `email` | nullable\|email\|max:100 | maxlength 100 | Có | - | [ ] | [ ] | [ ] |
| `address` | nullable\|string\|max:200 | maxlength 200 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |

### Master · Đơn vị tính
`resources/views/master/uom/index.blade.php` · Request: `StoreUomRequest`, `UpdateUomRequest`
- Dạng modal/offcanvas; mở lại form khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:uoms,code | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:50 | required, maxlength 50 | Có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Có | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |

### Master · Kho hàng
`resources/views/master/warehouse/index.blade.php` · Request: `StoreWarehouseRequest`, `UpdateWarehouseRequest`
- Dạng modal/offcanvas; mở lại form khi có lỗi: có; giữ id khi Sửa lỗi: **KHÔNG** (lỗi BE lúc Sửa mở lại thành Thêm mới, lưu sẽ tạo bản ghi mới)

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:50\|unique:warehouses,code | maxlength 20 | Có | maxlength≠max:50 | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:200 | required, maxlength 200 | Có | - | [ ] | [ ] | [ ] |
| `manager_id` | required\|exists:employees,id | - | Có | - | [ ] | [ ] | [ ] |
| `phone` | nullable\|string\|max:20 | maxlength 20 | Có | - | [ ] | [ ] | [ ] |
| `address` | nullable\|string\|max:500 | maxlength 500 | Có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Có | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | Chưa thấy | - | [ ] | [ ] | [ ] |

### Đăng nhập
`resources/views/auth/login.blade.php` · Request: `LoginRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `username` | required\|string | - | Có | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `password` | required\|string | - | Có | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `remember` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

### Cài đặt tài khoản
`resources/views/profile/edit.blade.php` · Request: `UpdateProfileRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `name` | required\|string\|max:200 | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `phone_number` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/ | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `current_password` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `password` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `password_confirmation` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

### Phiếu nhập (form)
`resources/views/stock-movement/receipt/form.blade.php` · Request: `StockReceiptRequest`
- mở lại form khi có lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | required\|exists:warehouses,id | - | Chưa thấy | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `stock_in_request_id` | nullable\|exists:stock_in_request,id | - | Có | - | [ ] | [ ] | [ ] |
| `receipt_date` | required\|date | required | Có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `lines.*.product_id` | required\|exists:products,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.uom_id` | required\|exists:uoms,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.expected_qty` | required\|numeric\|min:0.001 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.actual_qty` | required\|numeric\|min:0 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.location_id` | required\|exists:locations,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.receiver_id` | required\|exists:employees,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.sn_id` | nullable\|exists:sns,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.supplier_id` | nullable\|exists:suppliers,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.brand_id` | nullable\|exists:brands,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.sub_warehouse` | nullable\|string\|max:50 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.reference_no` | nullable\|string\|max:100 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.note` | nullable\|string\|max:500 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.lot_number` | nullable\|string\|max:50 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.old_lot_id` | nullable\|integer | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.serial_numbers` | nullable\|string\|max:5000 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.expiry_date` | nullable\|date | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `code` | — | maxlength 50 | Có | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.product_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.tskt` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.uom_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.expected_qty` | — | required | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.actual_qty` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.location_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.receiver_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.sn_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.old_lot_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.lot_number` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.sub_warehouse` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.note` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].expiry_date` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].product_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].tskt` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].uom_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].expected_qty` | — | required | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].actual_qty` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].location_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].receiver_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].sn_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].old_lot_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].lot_number` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].sub_warehouse` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].note` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |

### Phiếu xuất (form)
`resources/views/stock-movement/issue/form.blade.php` · Request: `StockIssueRequest`
- mở lại form khi có lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | required\|exists:warehouses,id | - | Chưa thấy | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `stock_out_request_id` | nullable\|exists:stock_out_request,id | - | Có | - | [ ] | [ ] | [ ] |
| `issue_date` | required\|date | required | Có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `lines.*.product_id` | required\|exists:products,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.uom_id` | required\|exists:uoms,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.expected_qty` | required\|numeric\|min:0.001 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.actual_qty` | required\|numeric\|min:0 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.location_id` | required\|exists:locations,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.receiver_id` | required\|exists:employees,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.sn_id` | nullable\|exists:sns,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.sub_warehouse` | nullable\|string\|max:50 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.note` | nullable\|string\|max:500 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.lot_number` | required\|string\|max:50 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `lines.*.serial_numbers` | nullable\|string\|max:5000 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `code` | — | maxlength 50 | Có | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.product_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.tskt` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.uom_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.expected_qty` | — | required | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.actual_qty` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.location_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.receiver_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.sn_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.lot_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.lot_number` | — | required | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.sub_warehouse` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.X.note` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].product_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].tskt` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].uom_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].expected_qty` | — | required | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].actual_qty` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].location_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].receiver_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].sn_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].lot_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].lot_number` | — | required | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].sub_warehouse` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines[${i}].note` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |

### Yêu cầu nhập (form)
`resources/views/stock-request/in/form.blade.php` · Request: `StockInRequestRequest`
- mở lại form khi có lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | required\|exists:warehouses,id | - | Chưa thấy | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.reference_no` | nullable\|string\|max:100 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.received_date` | required\|date | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.product_code` | nullable\|string\|max:50 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.product_name` | nullable\|string\|max:200 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.product_specification` | nullable\|string\|max:500 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.brand_name` | nullable\|string\|max:200 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.quantity` | required\|numeric\|min:0.001 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.uom_name` | nullable\|string\|max:200 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.lot_number` | nullable\|integer\|min:1 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.note` | nullable\|string\|max:500 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.new_product_code` | nullable\|string\|max:50 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.qc_date` | nullable\|date | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.qc_employee_id` | nullable\|exists:employees,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.qc_result` | nullable\|string\|max:100 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.rejected_qty` | nullable\|numeric\|min:0 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.solution` | nullable\|string\|max:500 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.requester_id` | nullable\|exists:employees,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.X.reference_no` | — | maxlength 100 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.received_date` | — | required | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.product_code` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.new_product_code` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.product_name` | — | required, maxlength 200 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.product_specification` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.uom_name` | — | required, maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.brand_name` | — | maxlength 200 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.lot_number` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.qc_date` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.qc_employee_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.qc_result` | — | maxlength 100 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.solution` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.note` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.requester_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].reference_no` | — | maxlength 100 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].received_date` | — | required | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].product_code` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].new_product_code` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].product_name` | — | required, maxlength 200 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].product_specification` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].uom_name` | — | required, maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].brand_name` | — | maxlength 200 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].quantity` | — | required | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].lot_number` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].qc_date` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].qc_employee_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].qc_result` | — | maxlength 100 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].solution` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].note` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].requester_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |

### Yêu cầu xuất (form)
`resources/views/stock-request/out/form.blade.php` · Request: `StockOutRequestRequest`
- mở lại form khi có lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | required\|exists:warehouses,id | - | Chưa thấy | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.issue_date` | nullable\|date | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.product_code` | nullable\|string\|max:50 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.product_name` | nullable\|string\|max:200 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.quantity` | required\|numeric\|min:0.001 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.uom_name` | nullable\|string\|max:200 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.actual_qty` | required\|numeric\|min:0 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.receiver_id` | nullable\|exists:employees,id | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.sn_code` | nullable\|string\|max:50 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.lot_number` | nullable\|integer\|min:1 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.note` | nullable\|string\|max:500 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.*.serial_number` | nullable\|string\|max:500 | không có ô | ? | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `details.X.issue_date` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.product_code` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.product_name` | — | required, maxlength 200 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.uom_name` | — | required, maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.quantity` | — | required | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.actual_qty` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.receiver_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.sn_code` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.lot_number` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.serial_number` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details.X.note` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].issue_date` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].product_code` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].product_name` | — | required, maxlength 200 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].uom_name` | — | required, maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].quantity` | — | required | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].actual_qty` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].receiver_id` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].sn_code` | — | maxlength 50 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].lot_number` | — | - | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].serial_number` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |
| `details[${i}].note` | — | maxlength 500 | ? | ô không có rule BE | [ ] | [ ] | [ ] |

### Kiểm kê (form tạo)
`resources/views/stocktake/form.blade.php` · Request: `InventoryCheckRequest`
- mở lại form khi có lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | required\|integer\|exists:warehouses,id | - | Chưa thấy | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `check_scope` | required, Rule::enum(InventoryCheckScope::class) | required | Có | - | [ ] | [ ] | [ ] |
| `check_type` | required, Rule::enum(InventoryCheckType::class) | required | Có | - | [ ] | [ ] | [ ] |
| `check_date` | required\|date | - | Có | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `purpose` | nullable\|string\|max:200 | maxlength 200 | Có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Có | - | [ ] | [ ] | [ ] |
| `location_ids` | required_if:check_scope, . InventoryCheckScope::ByArea->value, array | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `location_ids.*` | integer\|exists:locations,id | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `location_ids[]` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

### Phiếu điều chỉnh (form)
`resources/views/stocktake/adjustment/form.blade.php` · Request: `StockAdjustmentRequest`
- mở lại form khi có lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `adjustment_date` | required\|date | - | Có | required chỉ ở BE? | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | Có | - | [ ] | [ ] | [ ] |
| `detail_ids` | required\|array\|min:1 | không có ô | Có | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `detail_ids.*` | integer\|exists:inventory_check_detail,id | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `actual_qty` | nullable\|array | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `actual_qty.*` | nullable\|numeric\|min:0 | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `actual_location_id` | nullable\|array | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `actual_location_id.*` | nullable\|integer\|exists:locations,id | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `actual_location_id.X` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `actual_qty.X` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `detail_ids[]` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `...[]` | — | - | Chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

### Báo cáo Nhập–Xuất–Tồn (bộ lọc)
`resources/views/reports/index.blade.php` · Request: `StockSummaryRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `date_from` | nullable\|date_format:Y-m-d | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `date_to` | nullable\|date_format:Y-m-d\|after_or_equal:date_from | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |
| `warehouse_id` | nullable\|integer\|exists:warehouses,id | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `category_id` | nullable\|integer\|exists:categories,id | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `product_id` | nullable\|integer\|exists:products,id | - | Chưa thấy | - | [ ] | [ ] | [ ] |

### Báo cáo cảnh báo (bộ lọc)
`resources/views/reports/alerts/_layout.blade.php` · Request: `AlertFilterRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | nullable\|integer\|exists:warehouses,id | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `category_id` | nullable\|integer\|exists:categories,id | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `days` | nullable\|integer\|min:0\|max:3650 | không có ô | Chưa thấy | rule BE không có ô (có thể sinh tự động) | [ ] | [ ] | [ ] |

### Nhật ký hệ thống (bộ lọc)
`resources/views/activity-log/index.blade.php` · Request: `ActivityLogFilterRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi hiện tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `date_from` | nullable\|date | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `date_to` | nullable\|date\|after_or_equal:date_from | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `causer_id` | nullable\|integer | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `log_name` | nullable\|string\|max:30 | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `subject_code` | nullable\|string\|max:50 | maxlength 50 | Chưa thấy | - | [ ] | [ ] | [ ] |
| `result` | nullable\|in:success,failed | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `event` | nullable\|string\|max:30 | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `subject_type` | nullable\|string\|max:150 | - | Chưa thấy | - | [ ] | [ ] | [ ] |
| `search` | nullable\|string\|max:50 | maxlength 50 | Chưa thấy | - | [ ] | [ ] | [ ] |

## 5. Chưa có trong bảng (cần bổ sung khi bắt đầu code)
- Validate viết thẳng trong controller, không qua FormRequest: `PermissionController` (3 chỗ), `InventoryFreezeController`, `Account/*` (`checkCode`, đổi mật khẩu), `LocationController`/`ProductController` (`checkCode`, `findByCode`).
- `PasswordController` (đổi mật khẩu), `ConfirmablePasswordController`.
- Form trong trang chi tiết: giao người đếm (`AssignCounterRequest`), nhập số đếm ở `stocktake/partials/lines-table`, hủy/hoàn thành có ghi chú (`stock-request/*/show`, `stock-movement/*/show`, `stocktake/adjustment/show`).
- Ô lọc/tìm kiếm ở các trang danh sách (`search` giới hạn 200 ký tự ở controller).
