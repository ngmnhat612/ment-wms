<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Thông báo realtime (vận hành)

Quản lý Kho (chức vụ Quản lý, bộ phận "Kho", tài khoản đang hoạt động) nhận thông báo khi người khác tạo/sửa/hủy Yêu cầu Nhập/Xuất và phiếu Nhập/Xuất, hoặc xóa/hoàn thành Yêu cầu. Admin không nhận. Duyệt phiếu nhập và hoàn thành phiếu xuất không sinh thông báo.

### Cài đặt

1. Trong `.env`, điền `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` (chuỗi ngẫu nhiên, tự đặt), rồi đặt `BROADCAST_CONNECTION=reverb`.
   **Đặt `reverb` mà thiếu khóa thì cả ứng dụng không khởi động được.**
2. `REVERB_HOST/PORT/SCHEME` là địa chỉ Laravel gọi tới Reverb. `VITE_REVERB_*` là địa chỉ trình duyệt kết nối tới; khi chạy sau reverse proxy, đặt riêng, ví dụ `VITE_REVERB_HOST=kho.example.com`, `VITE_REVERB_PORT=443`, `VITE_REVERB_SCHEME=https`.
3. `php artisan migrate`, `npm run build` (bắt buộc build lại mỗi khi đổi `VITE_REVERB_*`).

### Tiến trình phải chạy thường trực

| Lệnh | Nếu không chạy |
| --- | --- |
| `php artisan queue:work --tries=3` | Thông báo **chưa được lưu**, nằm chờ trong bảng `jobs`; chạy lại thì xử lý tiếp. |
| `php artisan reverb:start` | Không có realtime; thông báo vẫn lưu và hiện khi tải lại trang. |
| cron: `* * * * * php artisan schedule:run` | Không dọn thông báo cũ (`notifications:prune`, 02:00 hằng ngày). |

Ví dụ `supervisor` (sửa đường dẫn và user). Trên Windows dùng trình quản lý dịch vụ tương đương (ví dụ NSSM) và Task Scheduler thay cron.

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

### Reverse proxy (Nginx)

Chuyển WebSocket (`/app/`) vào Reverb; API nội bộ `/apps/` không cần mở ra ngoài khi `REVERB_HOST=127.0.0.1`.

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

### Khi có sự cố

- Chuông trống: kiểm tra `queue:work`, xem `php artisan queue:failed` và `storage/logs/laravel.log`.
- Không realtime nhưng tải lại thì thấy: kiểm tra `reverb:start`, proxy `wss`, và đã `npm run build` sau khi điền khóa chưa.
- Job `BroadcastNotificationCreated` trong `failed_jobs` là do Reverb tắt lúc gửi; bản lưu trong DB vẫn đủ, có thể xóa từng job bằng `php artisan queue:forget <id>`.
