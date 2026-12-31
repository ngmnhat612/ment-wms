<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'username.required' => 'Chưa nhập tên đăng nhập.',
            'password.required' => 'Chưa nhập mật khẩu.',
        ];
    }

    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        // Increment rate limiter BEFORE slow bcrypt verification to prevent parallel brute-force bypass (RC-23)
        RateLimiter::hit($this->throttleKey());

        $active = fn ($account) => $account->isActive()
            && ($account->employee === null || $account->employee->isActive());

        if (! Auth::attemptWhen($this->only('username', 'password'), $active, $this->boolean('remember'))) {
            $account = Auth::getLastAttempted();
            $locked = $account
                && (! $account->isActive() || ($account->employee !== null && ! $account->employee->isActive()))
                && Hash::check($this->input('password'), $account->password);

            throw ValidationException::withMessages([
                'username' => $locked
                    ? 'Tài khoản của bạn đã bị vô hiệu hóa.'
                    : 'Tên đăng nhập hoặc mật khẩu không đúng.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'username' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('username')).'|'.$this->ip());
    }
}
