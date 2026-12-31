<?php

namespace App\Http\Requests\Master\Warehouse;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $warehouseId = $this->route('warehouse')?->id;

        return [
            'code' => "required|string|max:20|unique:warehouses,code,{$warehouseId}",
            'name' => 'required|string|max:200',
            'manager_id' => 'required|exists:employees,id',
            'phone' => 'nullable|string|max:20|regex:/^[0-9+\- ]+$/',
            'address' => 'nullable|string|max:500',
            'note' => 'nullable|string|max:500',
            'status' => 'required|in:0,1',
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Số điện thoại chỉ gồm chữ số, dấu cách, + và -.',
            'code.required' => 'Vui lòng nhập mã kho.',
            'code.max' => 'Mã kho không được vượt quá 20 ký tự.',
            'code.unique' => 'Mã kho đã tồn tại.',
            'name.required' => 'Vui lòng nhập tên kho.',
            'manager_id.required' => 'Vui lòng chọn quản lý kho.',
            'manager_id.exists' => 'Quản lý kho không hợp lệ.',
        ];
    }
}
