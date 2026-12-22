# A13 · Test luồng và sửa lỗi

Vòng 1: 22/12/2026, nền `main` 08dbf2f. L1–L6 đã thử tay trên SQL Server, đạt (L6: chặn chuyển vị trí khi đang giữ chỗ). A13 đóng ở vòng 1; chạy lại luồng đưa vào checklist của A11, A12.

## Test tự động (SQLite, `php artisan test tests/Feature/Flow`)

| Luồng | Kết quả | SQL Server |
|---|---|---|
| L1. Yêu cầu nhập/xuất → phiếu → tồn → ledger → báo cáo | Đạt (sau khi sửa A13-L1) | Đạt (22/12) |
| L2. Hủy phiếu xuất nháp trả lại giữ chỗ | Đạt | Đạt (22/12) |
| L3. Kiểm kê → điều chỉnh → tồn, ledger | Đạt | Đạt (22/12) |
| L4. Điều chỉnh giảm khi có phiếu xuất nháp đang giữ chỗ | Đạt (sau khi sửa A13-L2) | Đạt (22/12) |
| L5. Đăng nhập Admin, Quản lý Kho, Nhân viên Điện, không bộ phận | Đạt | Đạt (22/12) |

## Lỗi

- **A13-L1** (đã sửa): `POST /receipts` thiếu key `code` bị 500 (`Undefined array key "code"`). Form hiện tại luôn gửi `code` nên người dùng chưa gặp. Cùng kiểu với BA-016.
- **A13-L2** (đã sửa: chặn xác nhận): tồn 10, phiếu xuất nháp giữ 8, kiểm đếm 5, xác nhận điều chỉnh → tồn 5 nhưng giữ chỗ 8. Nay bị chặn, báo phải sửa/hủy phiếu xuất nháp trước.

- **A13-L3** (đã sửa): bấm Xuất từ Yêu cầu xuất thì phiếu xuất trống, không liên kết yêu cầu. Test cũ truyền thẳng ID nên không phát hiện.

- **A13-L4** (đã sửa): chuyển vị trí lô đang giữ chỗ làm phiếu xuất nháp không hoàn thành/hủy được. Nay bị chặn. Phiếu đã kẹt từ trước: chuyển lô về vị trí cũ rồi hủy.

## Thử tay trên SQL Server

Dùng một vật tư chưa có tồn. Tài khoản `manager@warehouse.local`.

- [x] L1: tạo yêu cầu nhập 10 → phiếu nhập → Duyệt → tạo yêu cầu xuất 3 → Hoàn thành yêu cầu → bấm Xuất (vật tư, số lượng được điền sẵn) → chọn vị trí, lô, người nhận → Lưu → Hoàn thành. Tồn = 7, giữ chỗ = 0, nhật ký có 2 dòng, báo cáo: nhập 10, xuất 3, cuối 7.
- [x] L2: tạo phiếu xuất nháp 2 → thấy giữ chỗ 2 → Hủy → giữ chỗ 0.
- [x] L3: kiểm kê toàn kho → Bắt đầu → đếm 5 → Hoàn thành → tạo và xác nhận điều chỉnh. Tồn = 5, nhật ký thêm 1 dòng xuất 2.
- [x] L4: tạo phiếu xuất nháp 4 → kiểm kê đếm 2 → xác nhận điều chỉnh: bị chặn, tồn không đổi → hủy phiếu xuất → xác nhận lại: thành công, tồn = 2.
- [x] L6: tạo phiếu xuất nháp 1 → màn Tồn kho chuyển vị trí lô đó: bị chặn → hủy phiếu → chuyển được.
- [x] L5: đăng nhập `admin`, `manager`, `electricemployee`, `nodepartment` (@warehouse.local); menu và trang bị chặn đúng quyền.
