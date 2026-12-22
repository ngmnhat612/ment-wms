# A13 · Test luồng và sửa lỗi

Vòng 1: 22/12/2026, nền `main` 08dbf2f (trước khi A11 merge). Chạy lại vòng 2 sau khi A11 merge và A12 xong.

## Test tự động (SQLite, `php artisan test tests/Feature/Flow`)

| Luồng | Kết quả | SQL Server |
|---|---|---|
| L1. Yêu cầu nhập/xuất → phiếu → tồn → ledger → báo cáo | Đạt (sau khi sửa A13-L1) | Đạt (22/12) |
| L2. Hủy phiếu xuất nháp trả lại giữ chỗ | Đạt | Đạt (22/12) |
| L3. Kiểm kê → điều chỉnh → tồn, ledger | Đạt | Đạt (22/12) |
| L4. Điều chỉnh giảm khi có phiếu xuất nháp đang giữ chỗ | **Lỗi** (A13-L2), test đang skip | Chưa ghi kết quả |
| L5. Đăng nhập Admin, Quản lý Kho, Nhân viên Điện, không bộ phận | Đạt | Đạt (22/12) |

## Lỗi

- **A13-L1** (đã sửa): `POST /receipts` thiếu key `code` bị 500 (`Undefined array key "code"`). Form hiện tại luôn gửi `code` nên người dùng chưa gặp. Cùng kiểu với BA-016.
- **A13-L2** (chờ chốt): tồn 10, phiếu xuất nháp giữ 8, kiểm đếm 5, xác nhận điều chỉnh → tồn 5 nhưng giữ chỗ 8. Đề xuất: chặn xác nhận, báo phải sửa/hủy phiếu xuất nháp trước.

- **A13-L3** (đã sửa): bấm Xuất từ Yêu cầu xuất thì phiếu xuất trống, không liên kết yêu cầu. Test cũ truyền thẳng ID nên không phát hiện.

## Thử tay trên SQL Server

Dùng một vật tư chưa có tồn. Tài khoản `manager@warehouse.local`.

- [x] L1: tạo yêu cầu nhập 10 → phiếu nhập → Duyệt → tạo yêu cầu xuất 3 → Hoàn thành yêu cầu → bấm Xuất (vật tư, số lượng được điền sẵn) → chọn vị trí, lô, người nhận → Lưu → Hoàn thành. Tồn = 7, giữ chỗ = 0, nhật ký có 2 dòng, báo cáo: nhập 10, xuất 3, cuối 7.
- [x] L2: tạo phiếu xuất nháp 2 → thấy giữ chỗ 2 → Hủy → giữ chỗ 0.
- [x] L3: kiểm kê toàn kho → Bắt đầu → đếm 5 → Hoàn thành → tạo và xác nhận điều chỉnh. Tồn = 5, nhật ký thêm 1 dòng xuất 2.
- [ ] L4: tái hiện A13-L2 (ghi lại kết quả).
- [x] L5: đăng nhập `admin`, `manager`, `electricemployee`, `nodepartment` (@warehouse.local); menu và trang bị chặn đúng quyền.
