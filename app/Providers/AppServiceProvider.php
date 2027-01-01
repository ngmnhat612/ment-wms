<?php

namespace App\Providers;

use App\Notifications\SafeBroadcastChannel;
use App\Services\Permission\PermissionResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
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

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        $this->configureTrustedProxies();
    }

    private function configureTrustedProxies(): void
    {
        $raw = config('trustedproxy.proxies');

        if ($raw === null || $raw === '') {
            TrustProxies::at([]);

            return;
        }

        if ($raw === '*') {
            TrustProxies::at('*');

            return;
        }

        $proxies = is_array($raw)
            ? array_values(array_filter(array_map('trim', $raw)))
            : array_values(array_filter(array_map('trim', explode(',', (string) $raw))));

        TrustProxies::at($proxies);
    }
}
