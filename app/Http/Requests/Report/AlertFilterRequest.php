<?php

namespace App\Http\Requests\Report;

use Illuminate\Foundation\Http\FormRequest;

class AlertFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Phân quyền bằng Gate trong controller.
    }

    public function rules(): array
    {
        return [
            'warehouse_id' => 'nullable|integer|exists:warehouses,id',
            'category_id' => 'nullable|integer|exists:categories,id',
            'days' => 'nullable|integer|min:0|max:3650',
        ];
    }

    public function messages(): array
    {
        return [
            'warehouse_id.exists' => 'Kho không tồn tại, hãy chọn lại.',
            'category_id.exists' => 'Danh mục không tồn tại, hãy chọn lại.',
            'days.integer' => 'Số ngày phải là số nguyên.',
            'days.min' => 'Số ngày không được âm.',
            'days.max' => 'Số ngày tối đa là 3650.',
        ];
    }
}
