# Hướng dẫn sử dụng hệ thống MenT WMS

Tài liệu hướng dẫn thao tác nhanh trên **MenT WMS** theo từng vai trò và luồng nghiệp vụ thực tế, kèm danh sách tài khoản demo và các mẹo nhập liệu nhanh.

---

## 1. Truy cập & Làm quen giao diện

- **Đường dẫn bản demo:** https://ment-wms.eastasia.cloudapp.azure.com
- **Trang hướng dẫn trực tuyến:** https://ment-wms.eastasia.cloudapp.azure.com/huong-dan (xem trực tiếp không cần đăng nhập, có sẵn nút truy cập trên trang Đăng nhập và menu tài khoản)
  - *Lưu ý nhỏ trên bản demo miễn phí (Azure SQL Free):* Nếu quá 60 phút không có người dùng, cơ sở dữ liệu sẽ tự ngủ để tiết kiệm chi phí. Lần truy cập đầu tiên sau khi ngủ có thể mất **15 - 45 giây** để hệ thống đánh thức DB (nếu gặp thông báo lỗi tạm ở giây đầu, chỉ cần đợi ~15 giây rồi bấm **F5** tải lại trang).
- **Bố cục màn hình:**
  - **Thanh menu bên trái:** Tự động ẩn/hiện đúng các chức năng mà tài khoản của bạn được phân quyền.
  - **Biểu tượng Chuông (góc trên phải):** Hiển thị thông báo realtime cho **Quản lý Kho** mỗi khi nhân viên hoặc bộ phận khác tạo/sửa/hủy phiếu.
  - **Ảnh đại diện (góc trên phải):** Xem thông tin tài khoản, **Đổi mật khẩu** và **Đăng xuất**.

---

## 2. Danh sách tài khoản Demo

Hệ thống có sẵn **7 tài khoản mẫu** đại diện cho đầy đủ 4 nhóm vai trò nghiệp vụ, tài khoản quản trị hệ thống và 1 tài khoản kiểm chứng trường hợp chưa gán bộ phận:

| Nhóm vai trò | Tài khoản (Username) | Họ tên & Bộ phận | Trang vào mặc định | Phạm vi chính |
| :--- | :--- | :--- | :--- | :--- |
| **Quản lý Kho** | `manager@warehouse.local` | Nguyễn Thủ Kho (Kho) | Dashboard | Điều hành toàn bộ kho, duyệt phiếu, kiểm kê, chuyển vị trí, báo cáo, nhận thông báo realtime |
| **Nhân viên Kho** | `employee@warehouse.local` | Trần Nhân Viên Kho (Kho) | Trang chủ | Lập/sửa/in phiếu Nhập, Xuất, Kiểm kê, Điều chỉnh; nhập số đếm kiểm kê được giao |
| **Quản lý bộ phận khác** | `electricmanager@warehouse.local` | Phạm Quản Lý Điện (Điện) | Trang chủ | Lập, **Hoàn thành / Hủy** Yêu cầu Nhập/Xuất; thiết lập **Gán Min - Max**; xem tồn kho |
| **Nhân viên bộ phận khác** | `electricemployee@warehouse.local` | Hoàng Nhân Viên Điện (Điện) | Trang chủ | Lập/sửa Yêu cầu Nhập/Xuất (có import Excel); xem tồn kho, dự án, phiếu nhập/xuất |
| **Nhân viên bộ phận khác** | `otheremployee@warehouse.local` | Lê Cung Ứng (Cung ứng) | Trang chủ | Tương tự Nhân viên Điện (đại diện bộ phận Cung ứng) |
| **Quản trị hệ thống** | `admin@warehouse.local` | Administrator | Dashboard | Toàn quyền hệ thống + Nhân viên, Tài khoản, Phân quyền 3 tầng, Nhật ký hệ thống |
| **Chưa có bộ phận** | `nodepartment@warehouse.local` | Vũ Chưa Có Bộ Phận | Trang chủ | Dùng để kiểm chứng: tài khoản chưa gán bộ phận sẽ không có quyền mặc định |

> **Mật khẩu đăng nhập:**
> - Trên **bản demo online:** Liên hệ quản trị viên hoặc nhóm phát triển để nhận mật khẩu đăng nhập (không công khai mật khẩu trên kho mã nguồn).
> - Khi **chạy thử trên máy cá nhân (local):** Tự sinh theo [`database/seeders/AccountSeeder.php`](../database/seeders/AccountSeeder.php) khi chạy `php artisan db:seed`.

---

## 3. Tóm tắt nhanh: Ai làm được gì?

| Chức năng | Nhân viên khác | Quản lý khác | Nhân viên Kho | Quản lý Kho |
| :--- | :---: | :---: | :---: | :---: |
| **Dashboard & 4 Báo cáo & Nhật ký giao dịch** | - | - | - | Toàn quyền (xem + xuất Excel/PDF) |
| **Yêu cầu Nhập/Xuất** | Xem, Tạo, Sửa, Import Excel | + **Hoàn thành / Hủy** | Xem, Tạo, Sửa, Import Excel | Toàn quyền (+ Hoàn thành / Hủy) |
| **Phiếu Nhập / Phiếu Xuất** | Chỉ xem | Chỉ xem | Xem, Tạo Nháp, Sửa, **In phiếu** | Toàn quyền (+ **Duyệt / Hủy**) |
| **Kiểm kê & Điều chỉnh tồn** | - | - | Xem, Tạo, Sửa, In phiếu, Nhập số đếm (dòng được gán) | Toàn quyền (+ **Bắt đầu / Hoàn thành / Duyệt / Hủy / Xuất Excel**) |
| **Tồn kho hiện tại** | Xem | Xem | Xem | Xem + **Chuyển vị trí** |
| **Gán Min - Max** | Xem | **Toàn quyền** | Xem | **Toàn quyền** |
| **Danh mục (Vật tư, Dự án, NCC, Vị trí...)** | Xem | Xem | Xem | **Toàn quyền** |
| **Nhận thông báo chuông realtime** | - | - | - | **Có** |

*(Xem chi tiết đầy đủ 87 mã quyền tại [`permissions-and-notifications.md`](permissions-and-notifications.md).)*

---

## 4. Hướng dẫn theo từng luồng nghiệp vụ

### Luồng 1: Nhập kho (Yêu cầu nhập -> Phiếu nhập -> Cộng tồn kho)

```text
[Nhân viên bất kỳ] Tạo Yêu cầu nhập (Nháp)
        |
[Quản lý Kho / Quản lý khác] Bấm "Hoàn thành"
        |
[Nhân viên Kho] Bấm "+ Nhập" -> Chọn vị trí (có Gợi ý) -> Lưu (Nháp) / In phiếu
        |  (Thông báo realtime nhảy tới Quản lý Kho)
[Quản lý Kho] Kiểm tra -> Bấm "Duyệt" -> Cộng tồn kho & ghi Nhật ký giao dịch
```

1. **Bước 1 - Lập phiếu yêu cầu nhập** *(Nhân viên khác / Nhân viên Kho / Quản lý)*:
   - Vào **Nghiệp vụ kho -> Yêu cầu Nhập/Xuất** -> bấm thêm **Phiếu yêu cầu nhập**.
   - Nhập từng dòng trực tiếp hoặc bấm **Mẫu** để tải file Excel mẫu rồi bấm **Excel** để nạp hàng loạt.
   - **Nhập vật tư đã có:** chọn trong ô **Mã MenT** (tên vật tư, TSKT, ĐVT sẽ tự điền).
   - **Nhập vật tư hoàn toàn mới:** bỏ trống **Mã MenT** và điền vào ô **Mã mới** (hệ thống tự động viết hoa), điền **Tên vật tư**, **TSKT** (nếu có) và chọn hoặc gõ trực tiếp **ĐVT mới**. Khi hoàn thành phiếu, hệ thống sẽ tự tạo vật tư và ĐVT mới.
   - **Kiểm tra trùng Lô:** nếu nhập số Lô đã tồn tại trong kho, hệ thống sẽ chặn và báo lỗi ngay.
   - Bấm **Lưu** -> phiếu có trạng thái `Nháp`.
2. **Bước 2 - Hoàn thành yêu cầu nhập** *(Quản lý Kho hoặc Quản lý bộ phận khác)*:
   - Mở phiếu yêu cầu nhập đang ở trạng thái `Nháp` -> kiểm tra thông tin -> bấm **Hoàn thành**.
   - *Lưu ý:* Nếu phiếu có dòng khai báo **Mã mới** (tạo vật tư mới), người bấm **Hoàn thành** phải có quyền tạo vật tư (mặc định là **Quản lý Kho** hoặc **Admin**).
3. **Bước 3 - Lập phiếu nhập kho thực tế** *(Nhân viên Kho)*:
   - Mở phiếu yêu cầu nhập đã `Hoàn thành` -> bấm nút **`+ Nhập`** ở góc trên phải.
   - Toàn bộ danh sách vật tư, số lượng, số lô sẽ tự động chuyển sang biểu mẫu **Phiếu nhập kho**.
   - Chọn **Vị trí nhập**: hệ thống tự đưa các vị trí đã cấu hình trong **Gán gợi ý vị trí nhập** lên đầu danh sách kèm nhãn **`(Gợi ý)`** (ưu tiên *Gợi ý theo vật tư > Gợi ý theo danh mục*).
   - Nhập thêm **Hạn dùng** hoặc **Sê-ri** (nếu vật tư yêu cầu quản lý theo lô/sê-ri), bấm **Lưu** (`Nháp`).
   - Có thể bấm **In phiếu** để in chứng từ ký nhận. Ngay khi lưu, chuông thông báo realtime sẽ báo cho **Quản lý Kho**.
4. **Bước 4 - Duyệt phiếu nhập** *(Quản lý Kho)*:
   - Bấm vào thông báo chuông hoặc vào **Nghiệp vụ kho -> Nhập/Xuất**, mở phiếu nhập `Nháp`.
   - Kiểm tra số lượng, vị trí, lô/sê-ri -> bấm **Duyệt** (hoặc **Hủy** nếu sai sót).
   - Sau khi duyệt, tồn kho tự động cộng tăng, cột **Thực nhập** cập nhật bằng số màu **xanh in đậm**.

---

### Luồng 2: Xuất kho theo dự án (Yêu cầu xuất -> Phiếu xuất -> Trừ tồn kho)

```text
[Nhân viên khác / NV Kho] Tạo Yêu cầu xuất (chọn Mã dự án, Lô, Sê-ri)
        |
[Quản lý khác / Quản lý Kho] Bấm "Hoàn thành"
        |
[Nhân viên Kho] Bấm "+ Xuất" -> Tự gợi ý Lô theo FIFO/FEFO -> Lưu (Giữ chỗ tồn) / In phiếu
        |  (Thông báo realtime nhảy tới Quản lý Kho)
[Quản lý Kho] Kiểm tra -> Bấm "Duyệt" -> Trừ tồn kho & ghi Nhật ký giao dịch
```

1. **Bước 1 - Lập phiếu yêu cầu xuất** *(Nhân viên khác / Nhân viên Kho / Quản lý)*:
   - Vào **Nghiệp vụ kho -> Yêu cầu Nhập/Xuất** -> tạo **Phiếu yêu cầu xuất**.
   - Chọn **Vật tư** (bắt buộc), **SL** (bắt buộc), **Lô** (bắt buộc), **Sê-ri** (nếu có), **Người nhận** và **Mã dự án** (ô tìm nhanh Autocomplete).
   - Nếu import Excel: tải file **Mẫu**, giữ cột **Mã vật tư**; cột **Sê-ri** nhập nhiều mã trên cùng 1 dòng ngăn cách nhau bằng dấu phẩy `,` (ví dụ: `SERI-001, SERI-002`).
   - Bấm **Lưu** (`Nháp`).
2. **Bước 2 - Hoàn thành yêu cầu xuất** *(Quản lý bộ phận khác hoặc Quản lý Kho)*:
   - Mở phiếu yêu cầu xuất `Nháp` -> bấm **Hoàn thành**.
3. **Bước 3 - Lập phiếu xuất kho & Giữ chỗ tồn kho** *(Nhân viên Kho)*:
   - Mở phiếu yêu cầu xuất đã `Hoàn thành` -> bấm nút **`+ Xuất`** -> toàn bộ dữ liệu gồm cả **Vật tư, Dự án, Lô, Sê-ri** được chuyển đầy đủ sang **Phiếu xuất kho**.
   - **Hỗ trợ quy tắc xuất kho tự động tại cột Lô:**
     - Vật tư dùng **FIFO:** tự đưa lô nhập trước lên đầu, hiển thị dạng `1 (Nhập dd/mm/yy)`.
     - Vật tư dùng **FEFO:** tự đưa lô gần hết hạn lên đầu, hiển thị dạng `1 (Hạn dd/mm/yy)`.
     - Vật tư **Chỉ định:** hiển thị số lô bình thường.
   - Bấm **Lưu** (`Nháp`): hệ thống tự **giữ chỗ (reserve)** lượng tồn kho tương ứng để tránh xuất trùng khi có nhiều phiếu cùng lúc. Nhân viên Kho có thể bấm **In phiếu**.
4. **Bước 4 - Duyệt phiếu xuất** *(Quản lý Kho)*:
   - Nhận thông báo realtime -> mở phiếu xuất `Nháp` -> kiểm tra -> bấm **Duyệt** (cột **Thực xuất** hiển thị số màu **vàng in đậm**, tồn kho thực tế bị trừ).
   - Nếu bấm **Hủy**, toàn bộ lượng hàng đang giữ chỗ sẽ tự động được giải phóng trả về tồn khả dụng.

---

### Luồng 3: Kiểm kê đóng băng kho & Điều chỉnh chênh lệch

```text
[NV Kho / QL Kho] Tạo Phiếu kiểm kê (Nháp) & Gán người kiểm -> In phiếu đếm
        |
[Quản lý Kho] Bấm "Bắt đầu" -> Hệ thống ĐÓNG BĂNG phạm vi kiểm kê
        |
[NV Kho được gán / QL Kho] Nhập số lượng đếm thực tế
        |  (Thông báo realtime khi NV Kho cập nhật số đếm)
[Quản lý Kho] Bấm "Hoàn thành" -> Mở đóng băng & Tổng hợp chênh lệch (Xuất Excel)
        |
[NV Kho / QL Kho] Nếu có lệch -> Bấm "Điều chỉnh" tạo phiếu -> [QL Kho] "Duyệt"
```

1. **Bước 1 - Tạo phiếu kiểm kê & giao việc** *(Nhân viên Kho hoặc Quản lý Kho)*:
   - Vào **Nghiệp vụ kho -> Kiểm kê** -> bấm tạo mới -> chọn phạm vi kiểm kê (toàn kho / theo vị trí / theo vật tư) và **gán người kiểm** cho tất cả các dòng -> bấm **Lưu**.
   - Cả Nhân viên Kho và Quản lý Kho đều có thể bấm **In phiếu** để cầm ra kho đối chiếu thực tế.
2. **Bước 2 - Bắt đầu kiểm kê & đóng băng kho** *(chỉ Quản lý Kho)*:
   - Khi mọi dòng đã có người kiểm, bấm **Bắt đầu** -> phiếu chuyển sang `Đang kiểm kê`.
   - Hệ thống tự động **đóng băng (freeze)** tồn kho thuộc phạm vi phiếu: tạm chặn nhập/xuất/chuyển vị trí các mặt hàng đang kiểm để số liệu sổ sách không bị trôi.
3. **Bước 3 - Nhập số liệu đếm thực tế** *(Nhân viên Kho được gán hoặc Quản lý Kho)*:
   - **Nhân viên Kho** chỉ nhìn thấy và được phép nhập số đếm cho đúng các dòng được gán cho mình.
   - **Quản lý Kho** xem và nhập được toàn bộ các dòng.
4. **Bước 4 - Hoàn thành kiểm kê** *(chỉ Quản lý Kho)*:
   - Sau khi đếm xong 100% dòng -> bấm **Hoàn thành** -> hệ thống **mở đóng băng** kho.
   - Có thể bấm nút **Excel** để tải báo cáo chi tiết chênh lệch.
5. **Bước 5 - Lập & Duyệt phiếu điều chỉnh** *(nếu có chênh lệch thừa/thiếu hoặc lệch vị trí)*:
   - **Nhân viên Kho** hoặc **Quản lý Kho** bấm nút **Điều chỉnh** ngay trên trang chi tiết phiếu kiểm kê để tạo **Phiếu điều chỉnh** (`Nháp`).
   - **Quản lý Kho** kiểm tra lại số lượng/vị trí chênh lệch rồi bấm **Duyệt** -> tồn kho được điều chỉnh khớp thực tế.

---

### Luồng 4: Tra cứu Tồn kho, Chuyển vị trí, Dự án & Báo cáo

- **Tồn kho hiện tại** *(Tất cả các bộ phận đều xem được)*:
  - Vào **Tồn kho -> Tồn kho hiện tại** để xem số lượng tồn, tồn khả dụng, số **Lô** (in đậm) và vị trí lưu kho.
  - Bấm vào số lượng sê-ri / chi tiết để mở popup tra cứu từng mã **Sê-ri** còn trong kho.
  - **Riêng Quản lý Kho:** có thêm nút **Chuyển vị trí** để di chuyển hàng giữa các vị trí/kệ trong kho (ghi nhận đầy đủ vào Nhật ký giao dịch).
- **Theo dõi vật tư theo Dự án** *(Tất cả đều xem được; Quản lý Kho thêm/sửa/xóa)*:
  - Vào **Danh mục -> Dự án**, bấm vào từng mã dự án để xem toàn bộ lịch sử vật tư và sê-ri đã xuất cho dự án đó.
- **Thiết lập định mức & gợi ý vị trí**:
  - **Danh mục -> Vật tư -> Gán Min - Max** *(Quản lý Kho và Quản lý bộ phận khác)*: cài ngưỡng tồn tối thiểu/tối đa để kích hoạt cảnh báo thiếu hàng.
  - **Danh mục -> Vật tư -> Gán gợi ý vị trí nhập** *(Quản lý Kho)*: gán vị trí nhập mặc định theo từng Vật tư hoặc theo Danh mục (khi lập phiếu nhập, hệ thống ưu tiên vị trí theo Vật tư trước, sau đó đến Danh mục).
- **Nhật ký giao dịch & 4 Báo cáo** *(Quản lý Kho)*:
  - **Tồn kho -> Nhật ký giao dịch:** tra cứu mọi biến động nhập/xuất/chuyển vị trí/điều chỉnh và **xuất Excel**.
  - **Báo cáo:** gồm **Nhập - Xuất - Tồn**, **Dưới định mức**, **Sắp hết hạn**, **Tồn đọng** - tất cả đều hỗ trợ lọc kỳ và xuất **Excel / PDF**.

---

## 5. Mẹo sử dụng giúp nhập liệu cực nhanh

### Mẹo 1: Dùng chức năng Autofill (tự động điền giống Excel) khi nhập phiếu

Trên 4 biểu mẫu nhập liệu nhiều dòng gồm **Yêu cầu nhập**, **Yêu cầu xuất**, **Phiếu nhập** và **Phiếu xuất**, bảng chi tiết đều tích hợp sẵn tính năng **Autofill** giúp bạn không phải gõ tay hoặc chọn lại hàng chục dòng giống nhau (đặc biệt hữu ích cho cột **Ngày** vốn không copy/paste nhanh như chữ):

1. **Bước 1:** Nhập hoặc chọn giá trị mong muốn ở ô đầu tiên (ví dụ cột `Ngày xuất`, `Ngày nhận`, `Người nhận`, `Mã dự án`, `Vị trí`, `Lô`, `SL` hoặc `Ghi chú`).
2. **Bước 2:** Di chuột vào (hoặc bấm chọn) ô vừa nhập - ở **góc dưới bên phải của ô** sẽ hiện ra một **chấm vuông nhỏ**.
3. **Bước 3:** Chọn 1 trong 2 thao tác:
   - **Kéo để điền đúng số dòng muốn chọn:** Giữ chuột trái vào chấm vuông nhỏ, **kéo xuống (hoặc kéo lên)** qua các dòng cần sao chép rồi thả chuột. Các ô được điền sẽ nháy sáng màu xanh để xác nhận.
   - **Nháy đúp để điền hết toàn bộ cột cực nhanh:** Đưa chuột vào chấm vuông nhỏ rồi **nháy đúp chuột trái (double-click)** - giá trị sẽ tự động được điền từ dòng hiện tại **xuống hết toàn bộ các dòng bên dưới trong bảng**!

> **Lưu ý về Autofill:**
> - Hỗ trợ cả ô **Ngày**, ô **Chữ/Số**, và các ô chọn **Autocomplete** (như Vật tư, Dự án, Người nhận, Vị trí...).
> - Không áp dụng cho cột **chọn nhiều Sê-ri** và các ô chỉ đọc (như cột Thực nhập, Thực xuất).

### Mẹo 2: Nạp hàng chục dòng trong 10 giây bằng Import Excel

- Tại trang thêm/sửa **Phiếu yêu cầu nhập** hoặc **Phiếu yêu cầu xuất**, bấm nút **Mẫu** để tải đúng file Excel chuẩn mới nhất.
- Điền danh sách trên Excel rồi bấm nút **Excel** để tải lên - hệ thống tự điền toàn bộ dòng vào bảng chi tiết để bạn kiểm tra lại trước khi bấm **Lưu**.
- Ở **Yêu cầu xuất**, nếu 1 dòng xuất nhiều sê-ri, chỉ cần gõ chung vào 1 ô ngăn cách bằng dấu phẩy `,` (ví dụ: `SN-001, SN-002, SN-003`).

### Mẹo 3: Đọc nhanh màu sắc & ký hiệu chuẩn trên toàn hệ thống

- **Số màu xanh in đậm:** Số lượng **Thực nhập / Nhập**.
- **Số màu vàng in đậm:** Số lượng **Thực xuất / Xuất**.
- **Số in đậm (màu mặc định):** Cột **Lô** và các cột số liệu tổng hợp ở Báo cáo.
- **Ô báo lỗi đỏ kèm dòng chữ ngay dưới ô:** Khi quên trường bắt buộc (có dấu `*` đỏ), hệ thống đánh dấu viền đỏ và hiển thị lý do cụ thể ngay bên dưới ô nhập để sửa nhanh.

### Mẹo 4: Mở 2 trình duyệt song song để trải nghiệm thông báo Realtime

Nếu muốn trình bày hoặc kiểm thử tính năng thông báo realtime (Laravel Reverb):
1. Mở **Cửa sổ 1 (trình duyệt thường)** đăng nhập **Quản lý Kho** (`manager@warehouse.local`).
2. Mở **Cửa sổ 2 (trình duyệt ẩn danh)** đăng nhập **Nhân viên Kho** (`employee@warehouse.local`) hoặc **Nhân viên Điện** (`electricemployee@warehouse.local`).
3. Tạo mới 1 **Phiếu yêu cầu** hoặc **Phiếu nhập/xuất Nháp** ở Cửa sổ 2 -> quan sát góc dưới phải và biểu tượng **Chuông** ở Cửa sổ 1 bật thông báo ngay lập tức mà không cần tải lại trang.
