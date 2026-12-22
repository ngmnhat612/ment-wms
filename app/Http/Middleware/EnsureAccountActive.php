<?php

namespace App\Http\Middleware;

use App\Enums\ActiveStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Tài khoản bị khóa giữa phiên (hoặc qua cookie "ghi nhớ") bị đăng xuất ở request kế tiếp. */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->status !== ActiveStatus::Inactive) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $message = 'Tài khoản của bạn đã bị khóa.';

        return $request->expectsJson()
            ? response()->json(['message' => $message], 401)
            : redirect()->route('login')->withErrors(['username' => $message]);
    }
}
