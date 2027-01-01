<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Chỉ định IP reverse proxy tin cậy (ví dụ: "127.0.0.1" hoặc "10.0.0.1,10.0.0.2",
    | hoặc "*" khi triển khai sau Cloudflare/PaaS đã chặn truy cập trực tiếp).
    | Để trống khi ứng dụng chạy trực tiếp không qua proxy để chống giả mạo IP.
    |
    */
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];
