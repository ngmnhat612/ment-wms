# A12 · Checklist kiểm tra phân quyền

Chuẩn bị: `php artisan migrate`, `php artisan db:seed`. Tài khoản mẫu `...@warehouse.local`, mật khẩu `Test@1234` (Admin: `Admin@1234`). Chỉ dùng trên máy phát triển.

| Ký hiệu | Tài khoản | Vai trò |
|---|---|---|
| AD | admin | Admin |
| QLK | manager | Quản lý, Kho |
| NVK | employee | Nhân viên, Kho |
| CU | otheremployee | Nhân viên, Cung ứng |
| QLĐ | electricmanager | Quản lý, Điện |
| NVĐ | electricemployee | Nhân viên, Điện |
| KBP | nodepartment | Nhân viên, chưa có bộ phận |

## A. Test tự động (đã đạt trên SQLite)
`php artisan test tests/Feature/Permission`

## B. Thử tay trên SQL Server
Ghi Đạt / Lỗi vào cột cuối.

| # | Tài khoản | Thao tác | Mong đợi | Kết quả |
|---|---|---|---|---|
| 1 | AD | Mở mọi mục sidebar, kể cả Phân quyền, Nhật ký hệ thống | Mở được hết | |
| 2 | QLK | Xem sidebar | Không có Kho hàng, Nhân viên, Phân quyền, Nhật ký hệ thống | |
| 3 | QLK | Tạo rồi duyệt phiếu nhập; tạo rồi hoàn thành phiếu xuất | Được | |
| 4 | NVK | Tạo, sửa phiếu nhập và xuất Nháp | Được | |
| 5 | NVK | Mở phiếu Nháp | Không có nút Duyệt / Hoàn thành | |
| 6 | NVK | Danh mục vật tư | Không có nút Thêm / Sửa / Xóa | |
| 7 | NVK | Gõ URL `/master/uom`, `/stocktakes/create` | 403 | |
| 8 | NVK | Tồn kho, Nhật ký giao dịch, Báo cáo | Xem được, không có nút đổi vị trí / xuất file | |
| 9 | CU | Đăng nhập | Vào trang Yêu cầu nhập/xuất; không có nút tạo yêu cầu | |
| 10 | QLĐ | Tạo, hoàn thành yêu cầu nhập | Được | |
| 11 | QLĐ | Gõ URL `/receipts/create`, `/inventory`, `/reports` | 403 | |
| 12 | NVĐ | Gõ URL `/stock-in-requests/create` | 403 | |
| 13 | KBP | Đăng nhập | Vào Hồ sơ kèm cảnh báo | |
| 14 | AD | Cấp riêng `inventory.view` cho NVĐ; NVĐ tải lại trang | Thấy Tồn kho; lịch sử có lý do | |
| 15 | AD | Chặn riêng rồi "Khôi phục mặc định" | Mất quyền, rồi trở về mặc định | |
| 16 | AD | Sửa quyền mặc định một cặp chức vụ + bộ phận, chạy lại seeder | Thay đổi được giữ | |
| 17 | AD | Khóa tài khoản đang đăng nhập ở trình duyệt khác; bên đó tải lại | Bị đăng xuất | |
| 18 | AD | Mở quyền riêng của một tài khoản | Không có dòng "Xem nhật ký hệ thống" | |
| 19 | NVK | Gõ URL `/reports?date_from=abc` rồi `/activity-log?date_from=abc` | Báo cáo hiện lỗi nhập liệu; Nhật ký hệ thống trả 403 | |
