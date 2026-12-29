<?php

namespace App\Http\Requests\StockRequest;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockOutRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isUpdate = $this->route('stock_out_request') !== null;

        return [
            'warehouse_id' => 'required|exists:warehouses,id',
            'code' => $isUpdate
                ? [
                    'nullable', 'string', 'max:50',
                    Rule::unique('stock_out_request', 'code')->ignore($this->route('stock_out_request')),
                ]
                : 'nullable|string|max:50|unique:stock_out_request,code',
            'request_date' => 'nullable|date',
            'note' => 'nullable|string|max:500',

            'details' => 'required|array|min:1',
            'details.*.issue_date' => 'nullable|date',
            'details.*.product_code' => 'required|string|max:50',
            'details.*.product_name' => 'nullable|string|max:200',
            'details.*.quantity' => 'required|numeric|min:0.001',
            'details.*.uom_name' => 'nullable|string|max:50',
            'details.*.actual_qty' => 'required|numeric|min:0',
            'details.*.receiver_id' => 'nullable|exists:employees,id',
            'details.*.sn_code' => 'nullable|string|max:50',
            'details.*.lot_number' => 'required|integer|min:1',
            'details.*.note' => 'nullable|string|max:500',
            'details.*.serial_number' => 'nullable|string|max:500',
        ];
    }

    public function messages(): array
    {
        return [
            'warehouse_id.required' => 'Vui lòng chọn kho.',
            'details.required' => 'Phiếu yêu cầu phải có ít nhất 1 dòng vật tư.',
            'details.min' => 'Phiếu yêu cầu phải có ít nhất 1 dòng vật tư.',
            'details.*.product_code.required' => 'Vui lòng nhập hoặc chọn mã MenT.',
            'details.*.lot_number.required' => 'Vui lòng nhập hoặc chọn Lô.',
            'details.*.quantity.required' => 'Vui lòng nhập số lượng yêu cầu.',
            'details.*.quantity.min' => 'Số lượng yêu cầu phải lớn hơn 0.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! is_array($this->input('details'))) {
            return;
        }

        $details = collect($this->input('details'))->map(function ($detail) {
            if (! isset($detail['actual_qty']) || $detail['actual_qty'] === '' || $detail['actual_qty'] === null) {
                $detail['actual_qty'] = 0;
            }

            return $detail;
        })->all();

        $this->merge(['details' => $details]);
    }
}
