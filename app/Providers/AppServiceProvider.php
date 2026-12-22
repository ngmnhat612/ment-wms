<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // ── A: phân quyền ──
        $this->app->scoped(\App\Services\Permission\PermissionResolver::class);
        // ── /A ──

        // Thông báo realtime: lỗi broadcast chỉ ghi log, không làm hỏng nghiệp vụ.
        $this->app->bind(
            \Illuminate\Notifications\Channels\BroadcastChannel::class,
            \App\Notifications\SafeBroadcastChannel::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
