<?php

namespace App\Http\Requests\Report;

use Illuminate\Foundation\Http\FormRequest;

class StockSummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Phân quyền bằng Gate trong controller.
    }

    public function rules(): array
    {
        return [
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from',
            'warehouse_id' => 'nullable|integer|exists:warehouses,id',
            'category_id' => 'nullable|integer|exists:categories,id',
            'product_id' => 'nullable|integer|exists:products,id',
        ];
    }

    public function messages(): array
    {
        return [
            'date_from.date_format' => 'Từ ngày không hợp lệ, hãy chọn lại.',
            'date_to.date_format' => 'Đến ngày không hợp lệ, hãy chọn lại.',
            'date_to.after_or_equal' => 'Đến ngày không được trước Từ ngày, hãy chọn lại kỳ báo cáo.',
            'warehouse_id.exists' => 'Kho không tồn tại, hãy chọn lại.',
            'category_id.exists' => 'Danh mục không tồn tại, hãy chọn lại.',
            'product_id.exists' => 'Vật tư không tồn tại, hãy chọn lại.',
        ];
    }
}
