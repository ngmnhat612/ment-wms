<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Str;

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
        $locked = $event->user && ! $event->user->isActive();

        $this->failure(
            'login_failed',
            $locked ? 'Đăng nhập thất bại (tài khoản bị khóa)' : 'Đăng nhập thất bại',
            $event->credentials['username'] ?? null
        );
    }

    public function onLockout(Lockout $event): void
    {
        $this->failure('lockout', 'Tạm khóa đăng nhập do nhập sai nhiều lần', $event->request->input('username'));
    }

    private function failure(string $event, string $description, ?string $username): void
    {
        activity('auth')
            ->event($event)
            ->withProperties([
                'username'   => $username === null ? null : Str::limit($username, 50, ''),
                'ip'         => request()->ip(),
                'user_agent' => request()->userAgent(),
            ])
            ->log($description);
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
