# MENT WMS

Hệ thống quản lý kho cho công ty MENT Automation.
Laravel 12 · Blade + CoreUI 5 · SQL Server · Vite · Laravel Reverb.

## 1. Yêu cầu

| Phần mềm | Ghi chú |
| --- | --- |
| PHP 8.2 trở lên | Extension: `curl`, `dom`, `fileinfo`, `gd`, `mbstring`, `openssl`, `xml`, `zip` |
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

File mẫu mặc định dùng SQLite. Sửa lại phần database:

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

### 2.4. Tạo bảng và dữ liệu mẫu

```bash
php artisan migrate --seed
php artisan storage:link
```

`storage:link` để hiển thị ảnh vật tư.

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

| Tên đăng nhập | Mật khẩu | Vai trò |
| --- | --- | --- |
| `admin@warehouse.local` | `Admin@1234` | Admin |
| `manager@warehouse.local` | `Test@1234` | Quản lý |
| `employee@warehouse.local` | `Test@1234` | Nhân viên |
| `otheremployee@warehouse.local` | `Test@1234` | Nhân viên |
| `electricmanager@warehouse.local` | `Test@1234` | Quản lý, bộ phận Điện |
| `electricemployee@warehouse.local` | `Test@1234` | Nhân viên, bộ phận Điện |
| `nodepartment@warehouse.local` | `Test@1234` | Nhân viên, chưa có bộ phận |

> Đây là tài khoản chỉ để phát triển. Không dùng các mật khẩu này trên máy chủ thật.

## 4. Thông báo realtime (tùy chọn)

Bỏ qua phần này thì ứng dụng vẫn chạy, thông báo hiện khi tải lại trang.

Quản lý Kho (chức vụ Quản lý, bộ phận "Kho", tài khoản đang hoạt động) nhận thông
báo khi người khác tạo/sửa/hủy Yêu cầu Nhập/Xuất và phiếu Nhập/Xuất, hoặc
xóa/hoàn thành Yêu cầu. Admin không nhận. Duyệt phiếu nhập và hoàn thành phiếu
xuất không sinh thông báo.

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
php artisan test
```

Một số test mở trang cần bản build, thiếu sẽ lỗi `Vite manifest not found`.

## 6. Sau khi `git pull`

```bash
composer install
npm install
php artisan migrate
php artisan db:seed --class=PermissionCatalogSeeder   # khi có quyền mới
npm run build
php artisan queue:restart
```

## 7. Triển khai máy chủ

Đặt `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` đúng tên miền.

Các tiến trình phải chạy thường trực:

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
