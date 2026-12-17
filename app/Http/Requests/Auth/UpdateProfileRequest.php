<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Chỉ cập nhật hồ sơ của chính tài khoản đang đăng nhập (route nằm trong nhóm `auth`).
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name'         => ['required', 'string', 'max:200'],
            'phone_number' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9]+$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'      => 'Vui lòng nhập họ và tên.',
            'name.max'           => 'Họ và tên không quá 200 ký tự.',
            'phone_number.max'   => 'Số điện thoại không quá 20 ký tự.',
            'phone_number.regex' => 'Số điện thoại không hợp lệ.',
        ];
    }
}
