<?php

namespace App\Providers;

use App\Notifications\SafeBroadcastChannel;
use App\Services\Permission\PermissionResolver;
use Illuminate\Notifications\Channels\BroadcastChannel;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {

        $this->app->scoped(PermissionResolver::class);

        $this->app->bind(
            BroadcastChannel::class,
            SafeBroadcastChannel::class,
        );
    }

    public function boot(): void {}
}
