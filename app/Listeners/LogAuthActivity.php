<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/** A4: ghi nhật ký đăng nhập, đăng xuất, đăng nhập thất bại. */
class LogAuthActivity
{
    public function onLogin(Login $event): void
    {
        $this->record('login', 'Đăng nhập', $event->user);
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user) {
            $this->record('logout', 'Đăng xuất', $event->user);
        }
    }

    public function onFailed(Failed $event): void
    {
        // Chỉ lấy username; không bao giờ ghi mật khẩu.
        activity('auth')
            ->event('login_failed')
            ->withProperties(['username' => $event->credentials['username'] ?? null, 'ip' => request()->ip()])
            ->log('Đăng nhập thất bại');
    }

    private function record(string $event, string $description, $user): void
    {
        activity('auth')
            ->causedBy($user)
            ->event($event)
            ->withProperties(['ip' => request()->ip(), 'user_agent' => request()->userAgent()])
            ->log($description);
    }
}
