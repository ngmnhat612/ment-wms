<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ── Thông báo ──
// Chỉ xóa thông báo ĐÃ ĐỌC quá 90 ngày (tính từ lúc đọc); chưa đọc thì giữ.
Artisan::command('notifications:prune', function () {
    $deleted = DatabaseNotification::query()->where('read_at', '<', now()->subDays(90))->delete();

    $this->info("Đã xóa {$deleted} thông báo đã đọc quá 90 ngày.");
})->purpose('Xóa thông báo đã đọc quá 90 ngày');

Schedule::command('notifications:prune')->dailyAt('02:00');
// ── /Thông báo ──
