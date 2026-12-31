<?php

namespace App\Http\Middleware;

use App\Enums\ActiveStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $employeeInactive = $user?->employee !== null && ! $user->employee->isActive();

        if ($user?->status !== ActiveStatus::Inactive && ! $employeeInactive) {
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
