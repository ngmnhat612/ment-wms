<?php

namespace App\Http\Requests\Stocktake;

use Illuminate\Foundation\Http\FormRequest;

class AssignCounterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // phân quyền ở controller bằng Gate::authorize('manage', ...)
    }

    public function rules(): array
    {
        return [
            'detail_ids'   => ['required', 'array', 'min:1'],
            'detail_ids.*' => ['integer'],
            'employee_id'  => ['nullable', 'integer', 'exists:employees,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'detail_ids.required' => 'Vui lòng chọn ít nhất một dòng để giao người đếm.',
            'detail_ids.min'      => 'Vui lòng chọn ít nhất một dòng để giao người đếm.',
            'employee_id.exists'  => 'Nhân viên được chọn không tồn tại.',
        ];
    }
}
