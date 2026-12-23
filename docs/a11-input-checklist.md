# A11 · Checklist kiểm tra input theo view

Người lập: Thành viên A · Ngày: 22/12/2026 · Phiên bản: 2 · Trạng thái: **ĐÃ CODE** theo đề xuất của A (B chưa xác nhận, xem mục 9)
Nhánh: `feature/a11-input-validation` (duy nhất cho task A11)

## 1. Cách dùng
- Mỗi view có một bảng, mỗi dòng là một ô nhập. Ba cột cuối là ô tick: **FE** (đã kiểm và đạt), **BE** (đã kiểm và đạt), **Test** (đã có test).
- Cột "FE (quét tự động)" và "Lỗi tại ô" do script đọc code, **chỉ là gợi ý**: script không hiểu JS validate tự viết. Dòng ghi "chưa thấy" hoặc "required chỉ ở BE?" phải thử tay trước khi kết luận là lỗi.
- Quy tắc BE lấy từ `FormRequest` (bảng ghi theo Store; Update khác chủ yếu ở `unique` bỏ qua id).
- Ô trong dòng hàng của phiếu (`lines.*`, `details.*`) ghi "n/a": lỗi của từng dòng phải thử tay.
- Cách B phản hồi: ghi vào mục 5 (đồng ý / không đồng ý / sửa lại) và đánh dấu `[x]` ở bảng mục 6 nếu đã tự kiểm phần của mình.

## 2. Tiêu chí chung (áp cho mọi form)
1. Nhập sai rồi bấm Lưu: lỗi hiện **ngay dưới ô sai**, form **không đóng, không xóa dữ liệu đã nhập**.
2. Lỗi từ server (unique, regex, nghiệp vụ): form mở lại ở **đúng chế độ** (Thêm hoặc Sửa), đúng `action`, đúng id; dữ liệu cũ còn nguyên.
3. Lỗi nghiệp vụ (`RuntimeException` / `DomainException`) không làm mất dữ liệu đã nhập: hiện cảnh báo trong form kèm dữ liệu cũ.
4. Mỗi điều kiện kiểm ở **cả hai nơi**: FE (`required`, `maxlength`, `pattern` hoặc JS) và BE (`FormRequest` hoặc Service). Ngoại lệ phải ghi rõ (ví dụ `unique` chỉ BE, FE chỉ gợi ý bằng AJAX `checkCode`).
5. `maxlength` ở FE bằng đúng `max:` ở BE.
6. Mỗi quy tắc BE có ít nhất một test (hợp lệ, và sai từng điều kiện).
7. Bộ lọc (GET): giá trị sai phải có thông báo, không được quay lại trang cũ mà không nói gì.

## 3. Phát hiện (đã đối chiếu code; cần xác nhận khi thử tay)
| # | View | Vấn đề | Mức |
|---|---|---|---|
| 1 | `master/brand`, `master/warehouse` | Lỗi BE lúc **Sửa** thì modal mở lại bằng `openModal(null, …)`: thành "Thêm mới", `action` = route store, không có hidden `id` (Category, Department, Location, SN, Supplier, UoM, Min/Max đã có `old('id')`). Bấm Lưu sẽ **tạo bản ghi mới** thay vì cập nhật | Cao |
| 2 | Cả 10 `Master/*Controller` (trừ Product) | `catch (RuntimeException)` chuyển hướng về danh sách kèm flash `error`, **không `withInput()`**: modal đóng và mất dữ liệu đã nhập. Chỉ Product và các form phiếu có `withInput()` | Cao |
| 3 | `master/putaway-rule` | Cơ chế mở lại dùng `rule_id` riêng, hidden `rule_id` render `value=""`; cần thử tay xem lỗi lúc Sửa có giữ chế độ Sửa không | Cần thử |
| 4 | `master/employee`, `master/product` | Cơ chế mở lại riêng (`keepErrors`, `product_form_action`); cần thử tay cả Thêm lẫn Sửa | Cần thử |
| 5 | `master/brand` | `maxlength=20"` thừa dấu `"` ở ô Mã nên `maxlength` có thể không có tác dụng | Thấp |
| 6 | `master/employee` | Họ tên: `maxlength` 100, BE `max:200` | Thấp |
| 7 | `master/warehouse` | Mã: `maxlength` 20, BE `max:50` | Thấp |
| 8 | Nhiều view master | `note`, `status`, `address`... chưa có khối hiện lỗi tại ô (xem cột "Lỗi tại ô") | Thấp |
| 9 | `reports/index`, `reports/alerts/*` (bộ lọc) | `FormRequest` GET trả lỗi nhưng view không hiện `$errors` (layout chỉ hiện flash `success`/`error`/`warning`), người dùng thấy trang không đổi | Trung bình |
| 10 | `stock-request/in/form` | `details.*.lot_number`: FE ô text `maxlength=50`, BE `integer\|min:1` (cả `out/form` cũng `integer`) | Trung bình |
| 11 | `stock-request/in/form` | `uom_name`: FE `maxlength=50`, BE `max:200`; `product_name`: FE `required`, BE `nullable` (FE chặt hơn BE) | Thấp |
| 12 | `master/employee`, `profile/edit` | `phone_number` BE `regex:/^[A-Za-z0-9]+$/` cho phép chữ cái; NCC và Kho chỉ `max:20`, không kiểm định dạng | Cần quyết |
| 13 | `profile/edit` (đổi mật khẩu) | `Password::defaults()` chưa cấu hình nên chính sách mặc định là tối thiểu 8 ký tự; form tạo tài khoản dùng `Password::min(8)` | Thấp |

## 4. Đề xuất cách làm (cần B đồng ý trước khi code)
**4.1 Thống nhất cách báo lỗi server cho modal** (xử lý #1, #2, #3, #4)
- Mọi modal CRUD có hidden `id`; script mở lại đọc `old('id')` để vào đúng chế độ Thêm/Sửa (mẫu có sẵn ở Category).
- Trong `catch (RuntimeException)` của Master: đổi thành `back()->withInput()->withErrors(['form' => $e->getMessage()])`, và modal có một khối `alert-danger` ở đầu body hiển thị `$errors->first('form')`. Modal mở lại với dữ liệu cũ thay vì đóng.
- Không đổi Service/Repository, không đổi thông điệp lỗi.

**4.2 Kiểm tra FE dùng chung**
- Thêm một hàm trong `resources/js/crud-modal-helpers.js` (ví dụ `validateCrudForm(formId)`): khi submit, đọc `required`, `maxlength`, `pattern` của từng ô, hiện `.invalid-feedback` ngay tại ô và `preventDefault()`; gỡ lỗi khi người dùng gõ lại. Thông điệp lấy từ `data-msg-required`, `data-msg-maxlength` (tiếng Việt).
- Các view áp dụng dần, mỗi view một commit, giữ nguyên script riêng của view nếu đã có (Product, Employee).
- `unique` vẫn chỉ BE; FE chỉ gợi ý bằng AJAX `checkCode` như hiện tại (ghi rõ ngoại lệ).

**4.3 Bộ lọc**
- Thêm khối hiện `$errors` ngay dưới `x-ui.filter-bar` (một component nhỏ), áp cho báo cáo và nhật ký.

**4.4 Test**
- Mỗi module Master: test Feature `store` và `update` với từng điều kiện sai → `assertSessionHasErrors`, `assertSessionHasInput`; test lỗi nghiệp vụ → có `withInput` và lỗi `form`; test HTML có hidden `id` khi mở lại (Brand, Warehouse).
- Phiếu và yêu cầu: test thêm cho `lines.*` / `details.*` (số âm, thiếu trường bắt buộc, vượt `max`).
- FE chỉ có checklist thử tay (cột "FE" ở mục 6); chưa dựng test trình duyệt.

**4.5 Thứ tự và commit** (cùng một nhánh, mỗi bước một commit, giao qua `.patch`)
1. Sửa #1 và #2 cho Brand, Warehouse + test.
2. Áp 4.1 cho các Master còn lại + test.
3. Thêm `validateCrudForm` và áp cho Master (từng view một).
4. Bộ lọc (4.3) và các sai lệch `maxlength` (#5–#7, #10–#11).
5. Test BE còn thiếu theo cột "Test" ở mục 6.

## 5. Câu hỏi cho B (trả lời ngay trong file)
1. A có được sửa luôn view/request của B (nhóm 6.2, nếu có sai lệch) với commit `cross(A→B):` và ghi chú `AB-xxx`, hay B tự sửa? → ______
2. Đồng ý cách báo lỗi nghiệp vụ ở 4.1 (`withErrors(['form' => …])` + `withInput`)? → ______
3. `lot_number` ở Yêu cầu nhập/xuất: là số nguyên (đổi FE sang `number`) hay chuỗi (đổi BE)? → ______
4. `phone_number`: chỉ cho số (và `+`, `-`, khoảng trắng) hay giữ như hiện tại? → ______
5. Mật khẩu: giữ tối thiểu 8 ký tự hay thêm quy tắc (chữ hoa, số)? → ______

## 6. Bảng theo view
> Bảng sinh từ code ngày 22/12/2026 (sau PR #74). Nếu `main` đổi, sinh lại trước khi tick.

### 6.1 View thuộc A (làm trực tiếp)

#### Thương hiệu
`resources/views/master/brand/index.blade.php` · `StoreBrandRequest` / `UpdateBrandRequest`
- modal/offcanvas; mở lại khi có lỗi: có; giữ id khi Sửa lỗi: **KHÔNG** → mở lại thành Thêm mới

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `name` | required\|string\|max:200 | required, maxlength 200 | có | - | [ ] | [ ] | [ ] |
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:brands,code | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |

#### Danh mục vật tư
`resources/views/master/category/index.blade.php` · `StoreCategoryRequest` / `UpdateCategoryRequest`
- modal/offcanvas; mở lại khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:categories,code | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:200 | required, maxlength 200 | có | - | [ ] | [ ] | [ ] |
| `parent_id` | nullable\|exists:categories,id | không có ô | chưa thấy | không thấy ô tương ứng | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `location_id` | nullable\|exists:locations,id | - | có | - | [ ] | [ ] | [ ] |

#### Bộ phận
`resources/views/master/department/index.blade.php` · `StoreDepartmentRequest` / `UpdateDepartmentRequest`
- modal/offcanvas; mở lại khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `name` | required\|string\|max:200, new ReservedWarehouseDepartmentName() | required, maxlength 200 | có | - | [ ] | [ ] | [ ] |
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:departments,code | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |

#### Nhân viên + tài khoản
`resources/views/master/employee/index.blade.php` · `StoreEmployeeRequest` / `UpdateEmployeeRequest`
- modal/offcanvas; mở lại khi có lỗi: cơ chế riêng (`keepErrors` / `product_form_action`), **cần thử tay**

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:employees,code | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:200 | required, maxlength 100 | có | maxlength 100 ≠ max:200 | [ ] | [ ] | [ ] |
| `phone_number` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/ | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `department_id` | required\|integer\|exists:departments,id | required | có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `employee_id` | required\|exists:employees,id\|unique:accounts,employee_id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `username` | required\|string\|max:100\|unique:accounts,username\|regex:/^[a-z0-9@_.]+$/ | maxlength 100 | có | - | [ ] | [ ] | [ ] |
| `password` | required\|confirmed\|max:500, Password::min(8) | maxlength 500 | có | - | [ ] | [ ] | [ ] |
| `role` | required\|string\|exists:roles,name | required | có | - | [ ] | [ ] | [ ] |
| `account_status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `password_confirmation` | — | maxlength 500 | có | ô không có rule BE | [ ] | [ ] | [ ] |

#### Vị trí kho
`resources/views/master/location/index.blade.php` · `StoreLocationRequest` / `UpdateLocationRequest`
- modal/offcanvas; mở lại khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `parent_id` | nullable\|exists:locations,id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `warehouse_id` | nullable\|exists:warehouses,id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:locations,code | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:100 | required, maxlength 100 | có | - | [ ] | [ ] | [ ] |
| `type` | nullable\|in:1,2 | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | chưa thấy | - | [ ] | [ ] | [ ] |

#### Vật tư (offcanvas)
`resources/views/master/product/index.blade.php` · `StoreProductRequest` / `UpdateProductRequest`
- modal/offcanvas; mở lại khi có lỗi: cơ chế riêng (`keepErrors` / `product_form_action`), **cần thử tay**

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/, Rule::unique(products\|code), | maxlength 20 | chưa thấy | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:200 | maxlength 200 | chưa thấy | - | [ ] | [ ] | [ ] |
| `category_id` | required\|exists:categories,id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `uom_name` | required\|string\|max:50 | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `specification` | nullable\|string\|max:500 | maxlength 500 | chưa thấy | - | [ ] | [ ] | [ ] |
| `tracking_type` | required\|in:1,2 | required | chưa thấy | - | [ ] | [ ] | [ ] |
| `stock_rotation` | required\|in:1,2,3 | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `image` | nullable\|image\|mimes:jpeg,png,jpg,webp\|max:2048 | - | có | - | [ ] | [ ] | [ ] |
| `min_qty` | nullable\|integer\|min:0\|max:99999999 | pattern | chưa thấy | thiếu maxlength | [ ] | [ ] | [ ] |
| `max_qty` | nullable\|integer\|min:0\|max:99999999\|gte:min_qty | pattern | chưa thấy | thiếu maxlength | [ ] | [ ] | [ ] |
| `location_id` | nullable\|exists:locations,id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `search_spec` | — | maxlength 500 | chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `parent_code` | — | maxlength 20 | chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `alert_before_expiry` | — | - | chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

#### Gợi ý vị trí
`resources/views/master/putaway-rule/index.blade.php` · `StorePutawayRuleRequest` / `UpdatePutawayRuleRequest`
- modal/offcanvas; mở lại khi có lỗi: cơ chế `rule_id` riêng, **cần thử tay** xem còn ở chế độ Sửa không

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `apply_on` | required\|in:product,category | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `product_id` | nullable\|required_if:apply_on,product\|exists:products,id, Rule::unique(putaway_rules) ->where(wareho | - | có | - | [ ] | [ ] | [ ] |
| `category_id` | nullable\|required_if:apply_on,category\|exists:categories,id, Rule::unique(putaway_rules) ->where(war | - | có | - | [ ] | [ ] | [ ] |
| `warehouse_id` | required\|exists:warehouses,id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `location_id` | required\|exists:locations,id | - | có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | có | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |

#### Quy tắc Min/Max
`resources/views/master/reorder-rule/index.blade.php` · `StoreReorderRuleRequest` / `UpdateReorderRuleRequest`
- modal/offcanvas; mở lại khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `product_id` | required\|exists:products,id, Rule::unique(reorder_rules) ->where(warehouse_id, $this->input(warehous | - | có | - | [ ] | [ ] | [ ] |
| `warehouse_id` | required\|exists:warehouses,id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `employee_id` | required\|exists:employees,id | - | có | - | [ ] | [ ] | [ ] |
| `min_qty` | required\|numeric\|min:0\|max:99999999 | pattern | có | thiếu maxlength | [ ] | [ ] | [ ] |
| `max_qty` | required\|numeric\|gte:min_qty\|max:99999999 | pattern | có | thiếu maxlength | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | có | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |

#### Dự án (SN)
`resources/views/master/sn/index.blade.php` · `StoreSnRequest` / `UpdateSnRequest`
- modal/offcanvas; mở lại khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `name` | required\|string\|max:200 | required, maxlength 200 | có | - | [ ] | [ ] | [ ] |
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9_]+$/\|unique:sns,code | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |

#### Nhà cung cấp
`resources/views/master/supplier/index.blade.php` · `StoreSupplierRequest` / `UpdateSupplierRequest`
- modal/offcanvas; mở lại khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/, Rule::unique(suppliers\|code), | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:200 | required, maxlength 200 | có | - | [ ] | [ ] | [ ] |
| `tax_code` | nullable\|string\|max:20, | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `phone` | nullable\|string\|max:20 | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `email` | nullable\|email\|max:100 | maxlength 100 | có | - | [ ] | [ ] | [ ] |
| `address` | nullable\|string\|max:200 | maxlength 200 | chưa thấy | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | chưa thấy | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |

#### Đơn vị tính
`resources/views/master/uom/index.blade.php` · `StoreUomRequest` / `UpdateUomRequest`
- modal/offcanvas; mở lại khi có lỗi: có; giữ id khi Sửa lỗi: có

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/\|unique:uoms,code | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:50 | required, maxlength 50 | có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | có | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |

#### Kho hàng
`resources/views/master/warehouse/index.blade.php` · `StoreWarehouseRequest` / `UpdateWarehouseRequest`
- modal/offcanvas; mở lại khi có lỗi: có; giữ id khi Sửa lỗi: **KHÔNG** → mở lại thành Thêm mới

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `code` | nullable\|string\|max:50\|unique:warehouses,code | maxlength 20 | có | maxlength 20 ≠ max:50 | [ ] | [ ] | [ ] |
| `name` | required\|string\|max:200 | required, maxlength 200 | có | - | [ ] | [ ] | [ ] |
| `manager_id` | required\|exists:employees,id | - | có | - | [ ] | [ ] | [ ] |
| `phone` | nullable\|string\|max:20 | maxlength 20 | có | - | [ ] | [ ] | [ ] |
| `address` | nullable\|string\|max:500 | maxlength 500 | có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | có | - | [ ] | [ ] | [ ] |
| `status` | required\|in:0,1 | - | chưa thấy | - | [ ] | [ ] | [ ] |

#### Đăng nhập
`resources/views/auth/login.blade.php` · `LoginRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `username` | required\|string | - | có | - | [ ] | [ ] | [ ] |
| `password` | required\|string | - | có | - | [ ] | [ ] | [ ] |

#### Cài đặt tài khoản
`resources/views/profile/edit.blade.php` · `UpdateProfileRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `name` | required\|string\|max:200 | required, maxlength 200 | có (x-ui.form-field) | - | [ ] | [ ] | [ ] |
| `phone_number` | nullable\|string\|max:20\|regex:/^[A-Za-z0-9]+$/ | maxlength 20 | có (x-ui.form-field) | - | [ ] | [ ] | [ ] |
| `current_password` | — | - | chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `password` | — | - | chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |
| `password_confirmation` | — | - | chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

#### Phiếu nhập (form)
`resources/views/stock-movement/receipt/form.blade.php` · `StockReceiptRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | required\|exists:warehouses,id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `stock_in_request_id` | nullable\|exists:stock_in_request,id | - | có | - | [ ] | [ ] | [ ] |
| `receipt_date` | required\|date | required | có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | chưa thấy | - | [ ] | [ ] | [ ] |
| `lines.*.product_id` | required\|exists:products,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.uom_id` | required\|exists:uoms,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.expected_qty` | required\|numeric\|min:0.001 | required | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.actual_qty` | required\|numeric\|min:0 | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.location_id` | required\|exists:locations,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.receiver_id` | required\|exists:employees,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.sn_id` | nullable\|exists:sns,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.supplier_id` | nullable\|exists:suppliers,id | không có ô | n/a (ô trong dòng hàng) | không thấy ô tương ứng | [ ] | [ ] | [ ] |
| `lines.*.brand_id` | nullable\|exists:brands,id | không có ô | n/a (ô trong dòng hàng) | không thấy ô tương ứng | [ ] | [ ] | [ ] |
| `lines.*.sub_warehouse` | nullable\|string\|max:50 | maxlength 50 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.reference_no` | nullable\|string\|max:100 | không có ô | n/a (ô trong dòng hàng) | không thấy ô tương ứng | [ ] | [ ] | [ ] |
| `lines.*.note` | nullable\|string\|max:500 | maxlength 500 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.lot_number` | nullable\|string\|max:50 | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.old_lot_id` | nullable\|integer | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.serial_numbers` | nullable\|string\|max:5000 | không có ô | n/a (ô trong dòng hàng) | không thấy ô tương ứng | [ ] | [ ] | [ ] |
| `lines.*.expiry_date` | nullable\|date | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `code` | — | maxlength 50 | có | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.*.tskt` | — | - | n/a (ô trong dòng hàng) | ô không có rule BE | [ ] | [ ] | [ ] |

#### Phiếu xuất (form)
`resources/views/stock-movement/issue/form.blade.php` · `StockIssueRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | required\|exists:warehouses,id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `stock_out_request_id` | nullable\|exists:stock_out_request,id | - | có | - | [ ] | [ ] | [ ] |
| `issue_date` | required\|date | required | có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | chưa thấy | - | [ ] | [ ] | [ ] |
| `lines.*.product_id` | required\|exists:products,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.uom_id` | required\|exists:uoms,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.expected_qty` | required\|numeric\|min:0.001 | required | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.actual_qty` | required\|numeric\|min:0 | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.location_id` | required\|exists:locations,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.receiver_id` | required\|exists:employees,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.sn_id` | nullable\|exists:sns,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.sub_warehouse` | nullable\|string\|max:50 | maxlength 50 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.note` | nullable\|string\|max:500 | maxlength 500 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `lines.*.lot_number` | required\|string\|max:50 | required | n/a (ô trong dòng hàng) | thiếu maxlength | [ ] | [ ] | [ ] |
| `lines.*.serial_numbers` | nullable\|string\|max:5000 | không có ô | n/a (ô trong dòng hàng) | không thấy ô tương ứng | [ ] | [ ] | [ ] |
| `code` | — | maxlength 50 | có | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.*.tskt` | — | - | n/a (ô trong dòng hàng) | ô không có rule BE | [ ] | [ ] | [ ] |
| `lines.*.lot_id` | — | - | n/a (ô trong dòng hàng) | ô không có rule BE | [ ] | [ ] | [ ] |

### 6.2 View thuộc B (chờ B quyết: A sửa luôn hay B tự sửa)

#### Yêu cầu nhập (form)
`resources/views/stock-request/in/form.blade.php` · `StockInRequestRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | required\|exists:warehouses,id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | có (x-ui.form-field) | - | [ ] | [ ] | [ ] |
| `details.*.reference_no` | nullable\|string\|max:100 | maxlength 100 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.received_date` | required\|date | required | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.product_code` | nullable\|string\|max:50 | maxlength 50 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.product_name` | nullable\|string\|max:200 | required, maxlength 200 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.product_specification` | nullable\|string\|max:500 | maxlength 500 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.brand_name` | nullable\|string\|max:200 | maxlength 200 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.quantity` | required\|numeric\|min:0.001 | required | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.uom_name` | nullable\|string\|max:200 | required, maxlength 50 | n/a (ô trong dòng hàng) | maxlength 50 ≠ max:200 | [ ] | [ ] | [ ] |
| `details.*.lot_number` | nullable\|integer\|min:1 | maxlength 50 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.note` | nullable\|string\|max:500 | maxlength 500 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.new_product_code` | nullable\|string\|max:50 | maxlength 50 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.qc_date` | nullable\|date | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.qc_employee_id` | nullable\|exists:employees,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.qc_result` | nullable\|string\|max:100 | maxlength 100 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.rejected_qty` | nullable\|numeric\|min:0 | không có ô | n/a (ô trong dòng hàng) | không thấy ô tương ứng | [ ] | [ ] | [ ] |
| `details.*.solution` | nullable\|string\|max:500 | maxlength 500 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.requester_id` | nullable\|exists:employees,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `code` | — | maxlength 50 | có (x-ui.form-field) | ô không có rule BE | [ ] | [ ] | [ ] |
| `request_date` | — | required | chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

#### Yêu cầu xuất (form)
`resources/views/stock-request/out/form.blade.php` · `StockOutRequestRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | required\|exists:warehouses,id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | có (x-ui.form-field) | - | [ ] | [ ] | [ ] |
| `details.*.issue_date` | nullable\|date | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.product_code` | nullable\|string\|max:50 | maxlength 50 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.product_name` | nullable\|string\|max:200 | required, maxlength 200 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.quantity` | required\|numeric\|min:0.001 | required | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.uom_name` | nullable\|string\|max:200 | required, maxlength 50 | n/a (ô trong dòng hàng) | maxlength 50 ≠ max:200 | [ ] | [ ] | [ ] |
| `details.*.actual_qty` | required\|numeric\|min:0 | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.receiver_id` | nullable\|exists:employees,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.sn_code` | nullable\|string\|max:50 | maxlength 50 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.lot_number` | nullable\|integer\|min:1 | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.note` | nullable\|string\|max:500 | maxlength 500 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `details.*.serial_number` | nullable\|string\|max:500 | maxlength 500 | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `code` | — | maxlength 50 | có (x-ui.form-field) | ô không có rule BE | [ ] | [ ] | [ ] |
| `request_date` | — | required | chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

#### Kiểm kê (form tạo)
`resources/views/stocktake/form.blade.php` · `InventoryCheckRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | required\|integer\|exists:warehouses,id | - | chưa thấy | - | [ ] | [ ] | [ ] |
| `check_scope` | required, Rule::enum(InventoryCheckScope::class) | required | có | - | [ ] | [ ] | [ ] |
| `check_type` | required, Rule::enum(InventoryCheckType::class) | required | có | - | [ ] | [ ] | [ ] |
| `check_date` | required\|date | - | có | - | [ ] | [ ] | [ ] |
| `purpose` | nullable\|string\|max:200 | maxlength 200 | có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | có | - | [ ] | [ ] | [ ] |
| `location_ids.*` | integer\|exists:locations,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |

#### Phiếu điều chỉnh (form)
`resources/views/stocktake/adjustment/form.blade.php` · `StockAdjustmentRequest`

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `adjustment_date` | required\|date | - | có | - | [ ] | [ ] | [ ] |
| `note` | nullable\|string\|max:500 | maxlength 500 | có | - | [ ] | [ ] | [ ] |
| `detail_ids.*` | integer\|exists:inventory_check_detail,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `actual_qty.*` | nullable\|numeric\|min:0 | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `actual_location_id.*` | nullable\|integer\|exists:locations,id | - | n/a (ô trong dòng hàng) | - | [ ] | [ ] | [ ] |
| `...` | — | - | chưa thấy | ô không có rule BE | [ ] | [ ] | [ ] |

#### Báo cáo Nhập–Xuất–Tồn (bộ lọc)
`resources/views/reports/index.blade.php` · `StockSummaryRequest`
- bộ lọc GET: lỗi BE chưa hiện ở đâu cả (xem phát hiện #9)

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `date_from` | nullable\|date_format:Y-m-d | - | n/a (bộ lọc) | - | [ ] | [ ] | [ ] |
| `date_to` | nullable\|date_format:Y-m-d\|after_or_equal:date_from | - | n/a (bộ lọc) | - | [ ] | [ ] | [ ] |
| `warehouse_id` | nullable\|integer\|exists:warehouses,id | - | n/a (bộ lọc) | - | [ ] | [ ] | [ ] |
| `category_id` | nullable\|integer\|exists:categories,id | - | n/a (bộ lọc) | - | [ ] | [ ] | [ ] |
| `product_id` | nullable\|integer\|exists:products,id | - | n/a (bộ lọc) | - | [ ] | [ ] | [ ] |

#### Báo cáo cảnh báo (bộ lọc)
`resources/views/reports/alerts/_layout.blade.php` · `AlertFilterRequest`
- bộ lọc GET: lỗi BE chưa hiện ở đâu cả (xem phát hiện #9)

| Ô | Quy tắc BE | FE (quét tự động) | Lỗi tại ô | Cần xem | FE | BE | Test |
|---|---|---|---|---|---|---|---|
| `warehouse_id` | nullable\|integer\|exists:warehouses,id | - | n/a (bộ lọc) | - | [ ] | [ ] | [ ] |
| `category_id` | nullable\|integer\|exists:categories,id | - | n/a (bộ lọc) | - | [ ] | [ ] | [ ] |
| `days` | nullable\|integer\|min:0\|max:3650 | không có ô | n/a (bộ lọc) | không thấy ô tương ứng | [ ] | [ ] | [ ] |

## 7. Ngoài bảng (đã xác định, sẽ kiểm ở bước tương ứng)
| Vị trí | Validate | Ghi chú |
|---|---|---|
| `PermissionController` (3 chỗ) | `role_id`, `department_id` required\|exists; `permissions.*` string; `reason` required\|max:500 | Form phân quyền: kiểm cùng đợt A12 |
| `InventoryFreezeController@store` | `freeze_scope` required\|enum | Không có ô nhập, chỉ nút; lỗi nghiệp vụ hiện flash `error` |
| `AccountController@checkUsername` | `username` required\|max:100 | AJAX, FE gợi ý trùng tên đăng nhập |
| `LocationController@checkCode`, `ProductController@checkCode` | `code` required\|max:20 / max:50 | AJAX; Product `max:50` lệch `max:20` của form |
| `Auth/PasswordController@update` | `current_password`, `password` confirmed, error bag `updatePassword` | Xem phát hiện #13 |
| `Auth/ConfirmablePasswordController` | kiểm mật khẩu hiện tại | Chỉ 1 ô |
| `stocktake/partials/lines-table`, `AssignCounterRequest` | `detail_ids`, `employee_id` | Form giao người đếm và nhập số đếm: thử tay |
| `stock-request/*/show`, `stock-movement/*/show`, `stocktake/adjustment/show` | hủy/hoàn thành kèm ghi chú | Modal xác nhận: thử tay |
| Ô `search` ở các trang danh sách | controller cắt `mb_substr(…, 0, 200)` | Đã có chặn BE; FE `maxlength=200` |

## 8. Tiêu chí duyệt checklist
- [ ] B trả lời đủ 5 câu ở mục 5
- [ ] B xác nhận danh sách view ở mục 6 đầy đủ (view còn thiếu: ghi vào đây)
- [ ] A12 (phân quyền) dùng chung phát hiện ở mục 7 cho form phân quyền

## 9. A tự chốt và kết quả (22/12/2026)

| Câu | Chốt |
|---|---|
| 1. Sửa view/request của B | A sửa, commit `cross(A→B):`, ghi chú AB-014 |
| 2. Cách báo lỗi nghiệp vụ | `withInput` + `withErrors(['form' => …])`, giữ flash `error` |
| 3. `lot_number` ở Yêu cầu | Số nguyên (cột DB là integer): đổi FE sang `number` |
| 4. Số điện thoại | Chỉ chữ số, dấu cách, `+`, `-` |
| 5. Mật khẩu | Giữ tối thiểu 8 ký tự |

Khác với đề xuất mục 4:
- FE không thêm `validateCrudForm` cho từng view. Một listener `invalid` dùng chung hiện thông báo dưới ô sai.
- Ô chưa có chỗ hiện lỗi (#8): thông báo BE gom ở đầu modal (`x-ui.form-errors`).

Đã xử lý: phát hiện #1, #2, #3, #5, #6, #7, #9, #10, #12; #11 chỉ phần `uom_name` (`product_name` giữ FE chặt hơn BE).

Tiêu chí 2.6: `tests/Feature/Validation/FormRequestRulesTest.php` (quy tắc trong FormRequest; không gồm validate viết trong controller hay `withValidator`).

Chưa làm: tick bảng mục 6; thử tay FE; maxlength AJAX `checkCode` vật tư (50 so với form 20); #4 (Nhân viên, Vật tư) cần thử tay.

### Thử tay
- [ ] Thương hiệu (nếu route bật), Kho: sửa rồi gây lỗi server → vẫn ở chế độ Sửa, dữ liệu còn nguyên.
- [ ] Master: bỏ trống ô bắt buộc rồi Lưu → thông báo tiếng Việt ngay dưới ô.
- [ ] Đóng modal sau khi lỗi, bấm Thêm mới → không còn thông báo cũ.
- [ ] Nhân viên, Tài khoản, Vật tư, Gợi ý vị trí: gây lỗi ở cả Thêm và Sửa.
- [ ] Số điện thoại có chữ (Nhân viên, NCC, Kho, Hồ sơ) → bị chặn.
- [ ] Yêu cầu nhập/xuất: số lô chỉ nhập được số.
- [ ] Báo cáo, Nhật ký: đặt tham số ngày sai trên URL → hiện thông báo.
- [ ] Chạy lại `php artisan test tests/Feature/Flow` và L1–L6 trong `docs/a13-flow-test.md`.

