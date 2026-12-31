<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('notifications:prune', function () {
    $cutoff = now()->subDays(90);
    $deleted = 0;

    // Delete in 1,000-row chunks to avoid SQL Server lock escalation (>5,000 row locks -> table lock) (RC-22)
    do {
        $ids = DatabaseNotification::query()
            ->whereNotNull('read_at')
            ->where('read_at', '<', $cutoff)
            ->orderBy('read_at')
            ->limit(1000)
            ->pluck('id')
            ->all();

        if ($ids === []) {
            break;
        }

        $batch = DatabaseNotification::query()->whereIn('id', $ids)->delete();
        $deleted += $batch;
    } while ($batch > 0);

    $this->info("Đã xóa {$deleted} thông báo đã đọc quá 90 ngày.");
})->purpose('Xóa thông báo đã đọc quá 90 ngày');

Schedule::command('notifications:prune')->dailyAt('02:00');
