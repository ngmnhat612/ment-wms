<?php

namespace App\Http\Requests\Master\UomConversion;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUomConversionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Chỉ kiểm tra định dạng dữ liệu. Quy tắc trùng cặp / trùng chiều ngược
     * nằm ở UomConversionService (ném DomainException).
     */
    public function rules(): array
    {
        $activeUom = Rule::exists('uoms', 'id')->where('status', 1);

        return [
            'from_uom_id' => ['required', 'integer', $activeUom],
            'to_uom_id'   => ['required', 'integer', 'different:from_uom_id', $activeUom],
            // Khớp cột decimal(18,3): tối đa 15 chữ số nguyên, 3 chữ số thập phân.
            'factor'      => ['required', 'numeric', 'gt:0', 'min:0.001', 'max:999999999999999', 'decimal:0,3'],
            'status'      => ['required', 'in:0,1'],
        ];
    }

    public function messages(): array
    {
        return [
            'from_uom_id.required' => 'Vui lòng chọn đơn vị nguồn.',
            'from_uom_id.exists'   => 'Đơn vị nguồn không hợp lệ hoặc đã ngưng hoạt động.',
            'to_uom_id.required'   => 'Vui lòng chọn đơn vị đích.',
            'to_uom_id.exists'     => 'Đơn vị đích không hợp lệ hoặc đã ngưng hoạt động.',
            'to_uom_id.different'  => 'Đơn vị nguồn và đích không được giống nhau.',
            'factor.required'      => 'Vui lòng nhập hệ số quy đổi.',
            'factor.numeric'       => 'Hệ số quy đổi phải là số.',
            'factor.gt'            => 'Hệ số phải lớn hơn 0.',
            'factor.min'           => 'Hệ số tối thiểu là 0,001. Quy đổi nhỏ hơn thì nhập theo chiều ngược lại.',
            'factor.max'           => 'Hệ số quá lớn.',
            'factor.decimal'       => 'Hệ số chỉ được có tối đa 3 chữ số thập phân.',
        ];
    }
}
