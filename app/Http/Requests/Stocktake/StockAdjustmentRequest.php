<?php

namespace App\Http\Requests\Stocktake;

use Illuminate\Foundation\Http\FormRequest;

class StockAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Gate::authorize() đã xử lý ở Controller, không lặp lại ở đây.
    }

    public function rules(): array
    {
        return [
            'adjustment_date' => ['required', 'date'],
            'note'            => ['nullable', 'string', 'max:500'],
            'detail_ids'      => ['required', 'array', 'min:1'],
            'detail_ids.*'    => ['integer', 'exists:inventory_check_detail,id'],

            // Cho phép sửa trực tiếp Vị trí thực tế / Tồn thực tế ngay tại
            // form điều chỉnh (khác với giá trị đã ghi nhận lúc kiểm kê).
            // Khoá mảng là check_detail_id — optional, nếu không gửi thì
            // Service giữ nguyên giá trị gốc đã kiểm kê.
            'actual_qty'            => ['nullable', 'array'],
            'actual_qty.*'          => ['nullable', 'numeric', 'min:0'],
            'actual_location_id'          => ['nullable', 'array'],
            'actual_location_id.*'        => ['nullable', 'integer', 'exists:locations,id'],
        ];
    }

    public function attributes(): array
    {
        return [
            'adjustment_date' => 'ngày điều chỉnh',
            'detail_ids'      => 'dòng chênh lệch',
        ];
    }

    public function messages(): array
    {
        return [
            'detail_ids.required' => 'Vui lòng chọn ít nhất một dòng chênh lệch cần điều chỉnh.',
            'detail_ids.min'      => 'Vui lòng chọn ít nhất một dòng chênh lệch cần điều chỉnh.',
        ];
    }
}