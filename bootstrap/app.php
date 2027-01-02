<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\UserGuideController;
use App\Http\Middleware\AuthorizeBeforeValidation;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            Route::middleware(SecurityHeaders::class)
                ->get('/health', HealthController::class)
                ->name('health');

            Route::middleware(SecurityHeaders::class)
                ->get('/huong-dan', UserGuideController::class)
                ->name('user-guide');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SecurityHeaders::class,
            EnsureAccountActive::class,
            AuthorizeBeforeValidation::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {})->create();
