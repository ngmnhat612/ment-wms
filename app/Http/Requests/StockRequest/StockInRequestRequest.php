<?php

namespace App\Http\Requests\StockRequest;

use App\Models\Inventory\Lot;
use App\Models\Master\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StockInRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isUpdate = $this->route('stock_in_request') !== null;

        return [
            'warehouse_id' => 'required|exists:warehouses,id',
            'code' => $isUpdate
                ? [
                    'nullable', 'string', 'max:50',
                    Rule::unique('stock_in_request', 'code')->ignore($this->route('stock_in_request')),
                ]
                : 'nullable|string|max:50|unique:stock_in_request,code',
            'request_date' => 'nullable|date',
            'note' => 'nullable|string|max:500',

            'details' => 'required|array|min:1',
            'details.*.reference_no' => 'nullable|string|max:100',
            'details.*.received_date' => 'required|date',
            'details.*.product_code' => 'nullable|string|max:50',
            'details.*.product_name' => 'nullable|string|max:200',
            'details.*.product_specification' => 'nullable|string|max:500',
            'details.*.brand_name' => 'nullable|string|max:200',
            'details.*.quantity' => 'required|numeric|min:0.001',
            'details.*.uom_name' => 'nullable|string|max:50',
            'details.*.lot_number' => 'nullable|integer|min:1',
            'details.*.note' => 'nullable|string|max:500',
            'details.*.new_product_code' => 'nullable|string|max:50',
            'details.*.qc_date' => 'nullable|date',
            'details.*.qc_employee_id' => 'nullable|exists:employees,id',
            'details.*.qc_result' => 'nullable|string|max:100',
            'details.*.rejected_qty' => 'nullable|numeric|min:0',
            'details.*.solution' => 'nullable|string|max:500',
            'details.*.requester_id' => 'nullable|exists:employees,id',
        ];
    }

    public function messages(): array
    {
        return [
            'warehouse_id.required' => 'Vui lòng chọn kho.',
            'details.required' => 'Phiếu yêu cầu phải có ít nhất 1 dòng vật tư.',
            'details.min' => 'Phiếu yêu cầu phải có ít nhất 1 dòng vật tư.',
            'details.*.quantity.required' => 'Vui lòng nhập số lượng yêu cầu.',
            'details.*.quantity.min' => 'Số lượng yêu cầu phải lớn hơn 0.',
            'details.*.received_date.required' => 'Vui lòng nhập ngày về.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! is_array($this->input('details'))) {
            return;
        }

        $details = collect($this->input('details'))->map(function ($detail) {
            if (! isset($detail['rejected_qty']) || $detail['rejected_qty'] === '') {
                $detail['rejected_qty'] = 0;
            }

            if (isset($detail['new_product_code']) && is_string($detail['new_product_code'])) {
                $detail['new_product_code'] = strtoupper(trim($detail['new_product_code']));
            }

            if (isset($detail['uom_name']) && is_string($detail['uom_name'])) {
                $detail['uom_name'] = trim($detail['uom_name']);
            }

            return $detail;
        })->all();

        $this->merge(['details' => $details]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $details = $this->input('details', []);
            if (! is_array($details)) {
                return;
            }

            $newCodes = collect($details)
                ->pluck('new_product_code')
                ->filter(fn ($c) => is_string($c) && $c !== '')
                ->unique()
                ->values();

            $existingCodes = $newCodes->isNotEmpty()
                ? Product::whereIn('code', $newCodes->all())->pluck('code')->map(fn ($c) => strtoupper($c))->all()
                : [];

            $productCodes = collect($details)
                ->pluck('product_code')
                ->filter(fn ($c) => is_string($c) && trim($c) !== '')
                ->map(fn ($c) => trim($c))
                ->unique()
                ->values();

            $productsByCode = $productCodes->isNotEmpty()
                ? Product::whereIn('code', $productCodes->all())
                    ->get(['id', 'code'])
                    ->keyBy(fn (Product $p) => strtoupper($p->code))
                : collect();

            $existingLots = $productsByCode->isNotEmpty()
                ? Lot::whereIn('product_id', $productsByCode->pluck('id')->all())
                    ->get(['product_id', 'lot_number'])
                    ->map(fn (Lot $l) => $l->product_id.':'.$l->lot_number)
                    ->flip()
                    ->all()
                : [];

            $seenNewCodes = [];
            $seenLots = [];

            foreach ($details as $i => $row) {
                $line = $i + 1;
                $productCode = trim((string) ($row['product_code'] ?? ''));
                $newCode = trim((string) ($row['new_product_code'] ?? ''));
                $productName = trim((string) ($row['product_name'] ?? ''));
                $uomName = trim((string) ($row['uom_name'] ?? ''));
                $lotInput = trim((string) ($row['lot_number'] ?? ''));

                if ($lotInput !== '' && ctype_digit($lotInput)) {
                    $lotInt = (int) $lotInput;
                    $itemKey = strtoupper($productCode !== '' ? $productCode : $newCode);

                    if ($productCode !== '') {
                        $product = $productsByCode->get(strtoupper($productCode));
                        if ($product && isset($existingLots[$product->id.':'.$lotInt])) {
                            $validator->errors()->add(
                                "details.{$i}.lot_number",
                                "Dòng {$line}: Số Lô \"{$lotInt}\" của vật tư \"{$product->code}\" đã tồn tại trong kho."
                            );
                        }
                    }

                    if ($itemKey !== '') {
                        $lotSeenKey = $itemKey.':'.$lotInt;
                        if (isset($seenLots[$lotSeenKey])) {
                            $validator->errors()->add(
                                "details.{$i}.lot_number",
                                "Dòng {$line}: Số Lô \"{$lotInt}\" bị trùng với dòng {$seenLots[$lotSeenKey]} (cùng vật tư)."
                            );
                        } else {
                            $seenLots[$lotSeenKey] = $line;
                        }
                    }
                }

                if ($newCode === '') {
                    continue;
                }

                if ($productCode !== '') {
                    $validator->errors()->add(
                        "details.{$i}.new_product_code",
                        "Dòng {$line}: Không thể nhập đồng thời Mã MenT và Mã mới."
                    );

                    continue;
                }

                if (in_array(strtoupper($newCode), $existingCodes, true)) {
                    $validator->errors()->add(
                        "details.{$i}.new_product_code",
                        "Dòng {$line}: Mã mới \"{$newCode}\" đã tồn tại trong danh mục vật tư."
                    );

                    continue;
                }

                if ($productName === '') {
                    $validator->errors()->add(
                        "details.{$i}.product_name",
                        "Dòng {$line}: Vui lòng nhập tên vật tư cho Mã mới \"{$newCode}\"."
                    );
                }

                if ($uomName === '') {
                    $validator->errors()->add(
                        "details.{$i}.uom_name",
                        "Dòng {$line}: Vui lòng nhập hoặc chọn ĐVT cho Mã mới \"{$newCode}\"."
                    );
                }

                $key = strtoupper($newCode);
                if (isset($seenNewCodes[$key])) {
                    $prev = $seenNewCodes[$key];
                    if (
                        mb_strtolower($prev['name']) !== mb_strtolower($productName)
                        || mb_strtolower($prev['uom']) !== mb_strtolower($uomName)
                    ) {
                        $validator->errors()->add(
                            "details.{$i}.new_product_code",
                            "Dòng {$line}: Mã mới \"{$newCode}\" trùng với dòng {$prev['line']} nhưng khác Tên vật tư hoặc ĐVT."
                        );
                    }
                } else {
                    $seenNewCodes[$key] = ['line' => $line, 'name' => $productName, 'uom' => $uomName];
                }
            }
        });
    }
}
