# MENT WMS

Hệ thống quản lý kho cho công ty MENT Automation.
Laravel 12 · Blade + CoreUI 5 · SQL Server · Vite · Laravel Reverb.

## Tính năng chính

- **Danh mục & Cấu hình kho**: Vật tư (biến thể, quản lý Lô / Lô+Sê-ri, quy tắc xuất FIFO / FEFO / Chỉ định), Danh mục, ĐVT, Nhà cung cấp, Vị trí kho dạng cây, Dự án (SN) kèm lịch sử nhập/xuất & chi tiết Sê-ri, Quy tắc Min/Max, Gán gợi ý vị trí nhập (ưu tiên Theo vật tư > Theo danh mục).
- **Nghiệp vụ kho**:
  - Yêu cầu nhập kho / xuất kho: nhập liệu dạng bảng có auto-fill kéo ô, import/tải mẫu Excel, tự động tạo Vật tư mới & ĐVT mới khi hoàn thành Yêu cầu nhập, chuyển trực tiếp sang Phiếu nhập/xuất.
  - Phiếu nhập / Phiếu xuất: gợi ý vị trí nhập theo quy tắc, sắp xếp Lô tự động theo FIFO/FEFO, giữ chỗ tồn kho khi Nháp, kiểm soát xung đột đồng thời (`lock_version`), in phiếu A4 ngang.
  - Kiểm kê & Điều chỉnh tồn kho: đóng băng khu vực kiểm kê, đối chiếu số lượng/vị trí/sê-ri, xuất chênh lệch Excel, tạo & duyệt phiếu điều chỉnh.
- **Tồn kho & Nhật ký giao dịch**: Tồn kho hiện tại (gộp theo vật tư/vị trí/lô, modal xem Sê-ri, đổi vị trí nhanh) và Nhật ký giao dịch (lọc đa chiều, gộp dòng sê-ri, xuất Excel).
- **Báo cáo**: Nhập - Xuất - Tồn và 3 báo cáo cảnh báo (Dưới định mức, Tồn đọng, Sắp hết hạn), hỗ trợ xuất **Excel** và **PDF** đầy đủ.
- **Phân quyền & Kiểm toán**: Phân quyền theo Chức vụ × Bộ phận + ghi đè theo từng tài khoản (mặc định tất cả bộ phận đều xem được Tồn kho hiện tại), Nhật ký hệ thống, Thông báo realtime qua Reverb.

## Tài liệu

- **Hướng dẫn sử dụng (theo vai trò & luồng nghiệp vụ + tài khoản demo + mẹo Autofill):** [`docs/user-guide.md`](docs/user-guide.md) · bản HTML độc lập [`docs/user-guide.html`](docs/user-guide.html) (xem trực tiếp tại `/huong-dan`)
- **Ma trận phân quyền & quy tắc thông báo:** [`docs/permissions-and-notifications.md`](docs/permissions-and-notifications.md)
- **Kiến trúc hệ thống & sơ đồ Mermaid:** [`docs/architecture.md`](docs/architecture.md), [`docs/diagrams.md`](docs/diagrams.md)
- **Triển khai miễn phí trên Azure for Students:** [`docs/deploy-azure-student.md`](docs/deploy-azure-student.md)

## 1. Yêu cầu

| Phần mềm | Ghi chú |
| --- | --- |
| PHP 8.2.37 trở lên (khuyến nghị 8.3/8.4 cho production) | Extension: `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_sqlite` (cho test), `xml`, `zip` |
| Composer 2 | |
| Node.js 20.19+ hoặc 22.12+ | Kèm npm |
| SQL Server + SSMS | Bản Developer hoặc Express đều được |
| Microsoft ODBC Driver 17/18 for SQL Server | |
| Extension PHP `sqlsrv`, `pdo_sqlsrv` | Phải đúng phiên bản PHP và loại TS/NTS |
| Git | |

Kiểm tra extension: `php -m` phải liệt kê `pdo_sqlsrv` và `sqlsrv`.

## 2. Cài đặt lần đầu

### 2.1. Lấy mã nguồn và cài thư viện

```bash
git clone https://github.com/ngmnhat612/ment-wms.git
cd ment-wms
composer install
npm install
```

### 2.2. Tạo database

Chạy trong SSMS:

```sql
CREATE DATABASE ment_wms;
```

Cần một tài khoản SQL Server có quyền `db_owner` trên database này.
Nếu dùng tài khoản SQL (không phải Windows Authentication), bật chế độ
"SQL Server and Windows Authentication" và bật TCP/IP cổng 1433.

### 2.3. Cấu hình `.env`

```bash
cp .env.example .env        # Windows CMD: copy .env.example .env
php artisan key:generate
```

File mẫu `.env.example` đã đặt sẵn cấu hình SQL Server (`DB_CONNECTION=sqlsrv`) và xoay vòng log theo ngày (`LOG_STACK=daily`). Cập nhật thông tin kết nối phù hợp với máy chủ:

```ini
APP_NAME="MENT WMS"
APP_URL=http://localhost:8000

DB_CONNECTION=sqlsrv
DB_HOST=127.0.0.1
DB_PORT=1433
DB_DATABASE=ment_wms
DB_USERNAME=your_user
DB_PASSWORD=your_password
DB_ENCRYPT=no
DB_TRUST_SERVER_CERTIFICATE=true
```

Với SQL Server Express dùng instance có tên, thử `DB_HOST=localhost\SQLEXPRESS`
và để trống `DB_PORT=`.

### 2.4. Tạo bảng và dữ liệu mẫu (demo đầy đủ các luồng)

```bash
php artisan migrate --seed
php artisan storage:link
```

`storage:link` để hiển thị ảnh vật tư.

Lệnh `--seed` chạy toàn bộ seeder (an toàn khi chạy lại, không nhân bản dữ liệu), bao gồm dữ liệu demo cho tất cả các luồng:
- Cảnh báo **Dưới định mức** (`DEMO-DUOIMIN`, `DEMO-HETHANG`), **Tồn đọng** (`DEMO-DONG`), **Sắp hết hạn / FEFO** (`DEMO-CANDATE`).
- Vật tư đa lô **FIFO** (`DEMO-FIFO`) và **Sê-ri** (`DEMO-SERIAL`) gắn dự án `Kho_CK` (có sẵn lịch sử nhập/xuất & modal chi tiết Sê-ri).
- Quy tắc **Gợi ý vị trí nhập** (Theo danh mục `DD` → `Khu A`, ưu tiên Theo vật tư `DEMO-SERIAL` → `Khu B`).
- **Yêu cầu Nhập/Xuất** ở cả trạng thái **Hoàn thành** (sẵn sàng bấm `+ Nhập` / `+ Xuất`) và **Nháp** (có dòng `Mã mới` `DEMO-NEW-01` + ĐVT mới để demo tự tạo vật tư).
- **Phiếu Nhập/Xuất Nháp** (demo Sửa / In phiếu / Duyệt) và **Kiểm kê + Điều chỉnh tồn kho**.

*(Nếu DB đã có dữ liệu sẵn và chỉ muốn nạp thêm dữ liệu luồng demo: `php artisan db:seed --class=DemoWorkflowSeeder`.)*

### 2.5. Build giao diện

```bash
npm run build
```

## 3. Chạy ứng dụng

Mở mỗi lệnh ở một cửa sổ terminal:

```bash
php artisan serve                  # web: http://localhost:8000
php artisan queue:work --tries=3   # xử lý thông báo
npm run dev                        # chỉ cần khi đang sửa giao diện
```

Hoặc chạy gộp (web, queue, log, Vite):

```bash
composer run dev
```

Lệnh gộp dùng `php artisan pail`, cần extension `pcntl` nên **không chạy được
trên Windows**. Trên Windows hãy chạy từng lệnh như trên.

### Tài khoản mẫu

Đăng nhập bằng tên đăng nhập:

| Tên đăng nhập | Mật khẩu | Vai trò / Bộ phận |
| --- | --- | --- |
| `admin@warehouse.local` | `Admin@1234` | Admin |
| `manager@warehouse.local` | `Test@1234` | Quản lý, bộ phận Kho |
| `employee@warehouse.local` | `Test@1234` | Nhân viên, bộ phận Kho |
| `otheremployee@warehouse.local` | `Test@1234` | Nhân viên, bộ phận Kho |
| `electricmanager@warehouse.local` | `Test@1234` | Quản lý, bộ phận Điện |
| `electricemployee@warehouse.local` | `Test@1234` | Nhân viên, bộ phận Điện |
| `nodepartment@warehouse.local` | `Test@1234` | Nhân viên, chưa có bộ phận |

> Đây là tài khoản chỉ để phát triển/demo nội bộ. Không dùng các mật khẩu này trên máy chủ công khai.

## 4. Thông báo realtime (tùy chọn)

Bỏ qua phần này thì ứng dụng vẫn chạy, thông báo hiện khi tải lại trang.

Quản lý Kho (chức vụ Quản lý, bộ phận "Kho", tài khoản đang hoạt động) nhận thông
báo khi người khác tạo/sửa/hủy Yêu cầu Nhập/Xuất, Phiếu Nhập/Xuất, Kiểm kê và
Điều chỉnh (cùng hoàn thành/xóa Yêu cầu). Admin không nhận. Các thao tác Duyệt
phiếu nhập/xuất/điều chỉnh và Bắt đầu/Hoàn thành kiểm kê không sinh thông báo
(xem đầy đủ tại `docs/permissions-and-notifications.md`).

1. Trong `.env`, điền `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`
   (chuỗi ngẫu nhiên, tự đặt), rồi đặt `BROADCAST_CONNECTION=reverb`.
   **Đặt `reverb` mà thiếu khóa thì cả ứng dụng không khởi động được.**
2. `REVERB_HOST/PORT/SCHEME` là địa chỉ Laravel gọi tới Reverb. `VITE_REVERB_*` là
   địa chỉ trình duyệt kết nối tới.
3. Chạy lại `npm run build` (bắt buộc mỗi khi đổi `VITE_REVERB_*`).
4. Chạy thêm `php artisan reverb:start`.

## 5. Chạy test

```bash
npm run build
php artisan test --parallel                       # chạy toàn bộ song song (nhanh hơn nhiều)
php artisan test --parallel --exclude-group=slow  # chạy nhanh khi đang phát triển
```

Một số test mở trang cần bản build, thiếu sẽ lỗi `Vite manifest not found`.
Có thể chạy riêng test toàn bộ luồng demo: `php artisan test tests/Feature/Flow/DemoWorkflowTest.php`.
Khi muốn bắt buộc chạy test khóa dòng trên SQL Server (fail thay vì skip nếu không kết nối được), đặt `REQUIRE_SQLSRV_TESTS=1`.
Để chạy bộ smoke test trình duyệt Playwright (`tests/e2e/smoke.spec.mjs`) khi server đang chạy ở `http://127.0.0.1:8000`: `npm run test:e2e` (cần `npx playwright install chromium` ở lần đầu).

## 6. Sau khi `git pull`

```bash
composer install
npm install
php artisan migrate
php artisan db:seed --class=PermissionCatalogSeeder   # khi có quyền mới
php artisan permission:cache-reset
npm run build
php artisan queue:restart
```

## 7. Triển khai máy chủ & Bảo mật

> Dành cho sinh viên dùng **Azure for Students** ($100 credit/năm, không cần thẻ): xem hướng dẫn triển khai đầy đủ từng bước cùng bộ script tự động cài Ubuntu 24.04 + Azure SQL Free Offer + Azure DNS (`*.southeastasia.cloudapp.azure.com`) + Caddy HTTPS tại [`docs/deploy-azure-student.md`](docs/deploy-azure-student.md) và thư mục [`deploy/azure/`](deploy/azure/).

### Checklist cấu hình `.env` & Go-Live trên server

- Đặt `APP_ENV=production`, `APP_DEBUG=false`, `LOG_STACK=daily`, `LOG_DAILY_DAYS=14`, `LOG_LEVEL=warning`, `APP_URL` đúng tên miền.
- Khởi tạo tài khoản quản trị lần đầu trên production bằng `SEED_DEMO_DATA=false`, `SEED_ADMIN_USERNAME` và `SEED_ADMIN_PASSWORD` (tối thiểu 12 ký tự) trước khi chạy `php artisan db:seed`. `AccountSeeder` đọc qua `config('app.seed_admin_*')` nên tương thích hoàn toàn với `php artisan config:cache`.
- Khi chạy HTTPS: đặt `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`. Khi SQL Server có chứng chỉ TLS tin cậy: đặt `DB_ENCRYPT=yes`, `DB_TRUST_SERVER_CERTIFICATE=false`.
- Sau mỗi lần triển khai: chạy `php artisan optimize` (gồm `config:cache`, `route:cache`, `view:cache`) để tối ưu khởi động; chạy `php artisan optimize:clear` khi đổi `.env`.
- Giám sát hoạt động (uptime probe): dùng `GET /health` (kiểm tra kết nối ứng dụng + `SELECT 1` trên SQL Server, không đụng bảng session, trả về `200 {"status":"ok","database":"ok"}` hoặc `503 {"status":"error","database":"unavailable"}`) song song với `/up`.
- Trỏ DocumentRoot của web server vào thư mục `public/` (không để lộ `.env`, `storage/`, `vendor/`).
- Đổi mật khẩu tài khoản `admin@warehouse.local` (và tắt/xóa các tài khoản mẫu nếu mở public).
- Ứng dụng đã gắn sẵn `SecurityHeaders` (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`). Reverse proxy tin cậy được cấu hình qua `TRUSTED_PROXIES` trong `.env` (`config/trustedproxy.php`): để trống nếu chạy trực tiếp không qua proxy; đặt IP proxy (ví dụ `127.0.0.1`) hoặc `*` nếu chạy sau Nginx/Cloudflare đã chặn truy cập trực tiếp.

### Sao lưu & diễn tập khôi phục SQL Server

Dự án có sẵn 2 script PowerShell trong thư mục `scripts/` hỗ trợ cả SQL Server cài trực tiếp (`sqlcmd`) lẫn Docker (`-DockerContainer`):

```powershell
# Sao lưu nén có CHECKSUM, tự kiểm tra RESTORE VERIFYONLY và giữ 14 ngày gần nhất:
powershell -ExecutionPolicy Bypass -File .\scripts\backup-sqlserver.ps1 -BackupDir "D:\Backups\ment-wms" -RetentionDays 14

# Diễn tập khôi phục định kỳ hằng tháng vào DB tạm (không đụng DB vận hành):
powershell -ExecutionPolicy Bypass -File .\scripts\restore-sqlserver.ps1 -BackupFile "D:\Backups\ment-wms\ment_wms_YYYYMMDD_HHMMSS.bak" -TargetDatabase "ment_wms_restore_drill"
```

Khuyến nghị tạo 2 tác vụ Windows Task Scheduler (hoặc cron trên Linux):
1. Chạy `backup-sqlserver.ps1` lúc `02:30` hằng ngày, đồng bộ thư mục sao lưu ra ổ đĩa/NAS/cloud tách biệt (off-site) và diễn tập `restore-sqlserver.ps1` vào DB tạm tối thiểu 1 lần/tháng.
2. Chạy `php artisan schedule:run` mỗi phút (trên Windows Task Scheduler: lặp lại mỗi 1 phút vô thời hạn) để tự động chạy `notifications:prune` lúc `02:00` hằng ngày.

### Các tiến trình chạy thường trực

| Lệnh | Nếu không chạy |
| --- | --- |
| `php artisan queue:work --tries=3` | Thông báo chưa được lưu, nằm chờ trong bảng `jobs` |
| `php artisan reverb:start` | Không có realtime |
| cron: `* * * * * php artisan schedule:run` | Không dọn thông báo cũ (`notifications:prune`, 02:00 hằng ngày) |

Trên Windows dùng NSSM và Task Scheduler. Trên Linux dùng `supervisor`
(sửa đường dẫn và user):

```ini
[program:wms-queue]
command=php /var/www/ment-wms/artisan queue:work --tries=3 --max-time=3600
user=www-data
autostart=true
autorestart=true
stopwaitsecs=60

[program:wms-reverb]
command=php /var/www/ment-wms/artisan reverb:start --host=127.0.0.1 --port=8080
user=www-data
autostart=true
autorestart=true
```

Sau mỗi lần cập nhật mã: `php artisan queue:restart` và `php artisan reverb:restart`.

Reverse proxy (Nginx):

```nginx
location /app/ {
    proxy_http_version 1.1;
    proxy_set_header Host $http_host;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection "Upgrade";
    proxy_read_timeout 120s;
    proxy_pass http://127.0.0.1:8080;
}
```

Khi chạy sau proxy, đặt riêng ví dụ `VITE_REVERB_HOST=kho.example.com`,
`VITE_REVERB_PORT=443`, `VITE_REVERB_SCHEME=https`.

## 8. Lỗi thường gặp

| Lỗi | Cách xử lý |
| --- | --- |
| `could not find driver` | Chưa bật `pdo_sqlsrv` trong `php.ini` |
| `Login failed for user` | Sai tài khoản, hoặc chưa bật SQL Server Authentication |
| Không kết nối được SQL Server | Bật TCP/IP trong SQL Server Configuration Manager rồi khởi động lại dịch vụ |
| `Vite manifest not found` | Chạy `npm run build` |
| Sửa `.env` không có tác dụng | `php artisan config:clear` |
| Chuông thông báo trống | Kiểm tra `queue:work`, xem `php artisan queue:failed` và `storage/logs/laravel.log` |
| Không realtime nhưng tải lại thì thấy | Kiểm tra `reverb:start`, proxy `wss`, và đã build lại chưa |
| Job `BroadcastNotificationCreated` trong `failed_jobs` | Reverb tắt lúc gửi; thông báo trong database vẫn đủ, có thể `php artisan queue:forget <id>` |
