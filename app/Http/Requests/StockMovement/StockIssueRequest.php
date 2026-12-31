<?php

namespace App\Http\Requests\StockMovement;

use App\Models\Inventory\Serial;
use App\Models\Master\Location;
use App\Repositories\Contracts\Inventory\LotRepositoryInterface;
use App\Repositories\Contracts\Inventory\StockRepositoryInterface;
use App\Repositories\Contracts\Master\ProductRepositoryInterface;
use App\Repositories\Contracts\Stocktake\InventoryFreezeRepositoryInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StockIssueRequest extends FormRequest
{
    public function __construct(
        private LotRepositoryInterface $lotRepository,
        private ProductRepositoryInterface $productRepository,
        private StockRepositoryInterface $stockRepository,
        private InventoryFreezeRepositoryInterface $freezeRepository,
    ) {
        parent::__construct();
    }

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! is_array($this->input('lines'))) {
            return;
        }

        $lines = collect($this->input('lines'))->map(function ($line) {
            if (! isset($line['actual_qty']) || $line['actual_qty'] === '' || $line['actual_qty'] === null) {
                $line['actual_qty'] = 0;
            }

            return $line;
        })->all();

        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        $isUpdate = $this->route('issue') !== null;

        return [
            'warehouse_id' => 'required|exists:warehouses,id',
            'stock_out_request_id' => 'nullable|exists:stock_out_request,id',
            'code' => $isUpdate
                ? [
                    'nullable', 'string', 'max:50',
                    Rule::unique('stock_issue', 'code')->ignore($this->route('issue')),
                ]
                : 'nullable|string|max:50|unique:stock_issue,code',
            'issue_date' => 'required|date',
            'note' => 'nullable|string|max:500',

            'lines' => 'required|array|min:1',
            'lines.*.product_id' => 'required|exists:products,id',
            'lines.*.uom_id' => 'required|exists:uoms,id',
            'lines.*.expected_qty' => 'required|numeric|min:0.001',
            'lines.*.actual_qty' => 'required|numeric|min:0',
            'lines.*.location_id' => 'required|exists:locations,id',
            'lines.*.receiver_id' => 'required|exists:employees,id',
            'lines.*.sn_id' => 'nullable|exists:sns,id',
            'lines.*.sub_warehouse' => 'nullable|string|max:50',
            'lines.*.note' => 'nullable|string|max:500',
            'lines.*.lot_number' => 'required|string|max:50',
            'lines.*.serial_numbers' => 'nullable|string|max:5000',
        ];
    }

    public function messages(): array
    {
        return [
            'warehouse_id.required' => 'Vui lòng chọn kho xuất.',
            'code.unique' => 'Mã phiếu đã tồn tại.',
            'issue_date.required' => 'Vui lòng chọn ngày xuất.',
            'lines.required' => 'Phiếu xuất phải có ít nhất một vật tư.',
            'lines.*.product_id.required' => 'Vui lòng chọn vật tư.',
            'lines.*.uom_id.required' => 'Vui lòng chọn đơn vị tính.',
            'lines.*.expected_qty.required' => 'Vui lòng nhập số lượng dự kiến.',
            'lines.*.expected_qty.min' => 'Số lượng phải lớn hơn 0.',
            'lines.*.location_id.required' => 'Vui lòng chọn vị trí lấy hàng.',
            'lines.*.receiver_id.required' => 'Vui lòng chọn người nhận.',
            'lines.*.lot_number.required' => 'Vui lòng chọn Lô sau khi chọn Vị trí.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $lines = $this->input('lines', []);
            $products = $this->productRepository->findManyByIds(
                collect($lines)->pluck('product_id')->filter()->all()
            );

            $stockCache = [];
            $stocksFor = function (int $productId) use (&$stockCache) {
                return $stockCache[$productId] ??= $this->stockRepository->availableForIssue($productId);
            };

            $serialSeen = [];

            $warehouseId = $this->input('warehouse_id') ? (int) $this->input('warehouse_id') : null;
            $frozenLocationIds = $warehouseId
                ? $this->freezeRepository->frozenLocationIds($warehouseId)
                : [];
            $locationWarehouses = $warehouseId
                ? Location::query()
                    ->whereIn('id', collect($lines)->pluck('location_id')->filter()->unique()->all())
                    ->pluck('warehouse_id', 'id')
                    ->all()
                : [];

            $issue = $this->route('issue');

            $ownReservedByKey = [];
            if ($issue) {
                $issue->loadMissing('lines.details');

                foreach ($issue->lines as $existingLine) {
                    foreach ($existingLine->details as $existingDetail) {
                        if (empty($existingDetail->location_id) || empty($existingDetail->lot_id)) {
                            continue;
                        }

                        $actualQty = (float) $existingDetail->actual_qty;
                        $qty = $actualQty ?: (float) $existingLine->expected_qty;
                        $key = $existingLine->product_id.'|'.$existingDetail->location_id.'|'
                            .$existingDetail->lot_id.'|'.($existingDetail->serial_id ?? '0');
                        $ownReservedByKey[$key] = ($ownReservedByKey[$key] ?? 0) + $qty;
                    }
                }
            }

            foreach ($lines as $i => $row) {
                if (empty($row['product_id'])) {
                    continue;
                }

                $product = $products->get($row['product_id']);
                $tracking = (int) ($product?->tracking_type?->value ?? 1);
                $line = $i + 1;
                $locationId = $row['location_id'] ?? null;
                $expectedQty = (float) ($row['expected_qty'] ?? 0);

                if ($locationId && $warehouseId && isset($locationWarehouses[(int) $locationId]) && (int) $locationWarehouses[(int) $locationId] !== $warehouseId) {
                    $validator->errors()->add(
                        "lines.{$i}.location_id",
                        "Dòng {$line}: Vị trí đã chọn không thuộc kho xuất."
                    );
                }

                if ($locationId && in_array((int) $locationId, $frozenLocationIds, true)) {
                    $validator->errors()->add(
                        "lines.{$i}.location_id",
                        "Dòng {$line}: Vị trí đã chọn đang bị đóng băng để kiểm kê, không thể xuất kho."
                    );
                }

                $serialNumbers = collect(preg_split('/\s+/', trim((string) ($row['serial_numbers'] ?? ''))))
                    ->filter(fn ($s) => $s !== '')
                    ->values();

                $lotNumberInput = trim((string) ($row['lot_number'] ?? ''));
                $lotId = null;

                if ($lotNumberInput !== '') {
                    if (! ctype_digit($lotNumberInput)) {
                        $validator->errors()->add(
                            "lines.{$i}.lot_number",
                            "Dòng {$line}: Số Lô phải là số nguyên dương."
                        );
                    } else {
                        $existingLot = $this->lotRepository->findByLotNumber(
                            (int) $lotNumberInput,
                            (int) $row['product_id']
                        );

                        if (! $existingLot) {
                            $validator->errors()->add(
                                "lines.{$i}.lot_number",
                                "Dòng {$line}: Số Lô \"{$lotNumberInput}\" không tồn tại trong hệ thống."
                            );
                        } elseif (! $locationId) {

                            $validator->errors()->add(
                                "lines.{$i}.lot_number",
                                "Dòng {$line}: Cần chọn Vị trí trước khi chọn Lô."
                            );
                        } else {
                            $lotId = $existingLot->id;
                            $stocksForProduct = $stocksFor((int) $row['product_id']);

                            $lotAtLocation = $stocksForProduct
                                ->contains(fn ($s) => (int) $s->lot_id === (int) $lotId
                                    && (int) $s->current_location_id === (int) $locationId);

                            if (! $lotAtLocation) {
                                $validator->errors()->add(
                                    "lines.{$i}.lot_number",
                                    "Dòng {$line}: Số Lô \"{$lotNumberInput}\" không có tồn kho tại Vị trí đã chọn."
                                );
                                $lotId = null;
                            }
                        }
                    }
                }

                if ($tracking === 2) {
                    if ($serialNumbers->isEmpty()) {
                        $validator->errors()->add(
                            "lines.{$i}.serial_numbers",
                            "Dòng {$line}: Hàng quản lý theo Lô + Sê-ri - vui lòng nhập Mã Serial (cách nhau bằng dấu cách)."
                        );
                    } else {
                        $actualQty = $row['actual_qty'] ?? null;
                        $serialCount = $serialNumbers->count();

                        if ($actualQty === null || (int) $actualQty !== $serialCount) {
                            $validator->errors()->add(
                                "lines.{$i}.actual_qty",
                                "Dòng {$line}: Thực xuất ({$actualQty}) phải bằng số Sê-ri đã nhập ({$serialCount})."
                            );
                        }

                        $dupInRow = $serialNumbers->duplicates();
                        if ($dupInRow->isNotEmpty()) {
                            $validator->errors()->add(
                                "lines.{$i}.serial_numbers",
                                "Dòng {$line}: Mã Serial \"{$dupInRow->first()}\" bị lặp lại trong cùng dòng."
                            );
                        }

                        $existingSerials = Serial::where('product_id', (int) $row['product_id'])
                            ->whereIn('serial_number', $serialNumbers->all())
                            ->get(['id', 'serial_number', 'lot_id', 'product_id']);

                        $missing = $serialNumbers->diff($existingSerials->pluck('serial_number'));
                        foreach ($missing as $missingSerial) {
                            $validator->errors()->add(
                                "lines.{$i}.serial_numbers",
                                "Dòng {$line}: Số Serial \"{$missingSerial}\" không tồn tại trong hệ thống."
                            );
                        }

                        if (! $locationId) {
                            $validator->errors()->add(
                                "lines.{$i}.serial_numbers",
                                "Dòng {$line}: Cần chọn Vị trí trước khi chọn Sê-ri."
                            );
                        } elseif (! $lotId) {
                            $validator->errors()->add(
                                "lines.{$i}.serial_numbers",
                                "Dòng {$line}: Cần chọn Lô hợp lệ trước khi chọn Sê-ri."
                            );
                        } else {
                            $stocks = $stocksFor((int) $row['product_id']);

                            foreach ($existingSerials as $serialModel) {
                                $matchedStock = $stocks->first(fn ($s) => (int) $s->serial_id === (int) $serialModel->id
                                    && (int) $s->lot_id === (int) $lotId
                                    && (int) $s->current_location_id === (int) $locationId);

                                if (! $matchedStock) {

                                    $existsInOtherLot = $stocks->contains(fn ($s) => (int) $s->serial_id === (int) $serialModel->id
                                        && (int) $s->current_location_id === (int) $locationId);

                                    if ($existsInOtherLot) {
                                        $validator->errors()->add(
                                            "lines.{$i}.serial_numbers",
                                            "Dòng {$line}: Số Serial \"{$serialModel->serial_number}\" không thuộc Lô \"{$lotNumberInput}\" đã chọn."
                                        );
                                    } else {
                                        $validator->errors()->add(
                                            "lines.{$i}.serial_numbers",
                                            "Dòng {$line}: Số Serial \"{$serialModel->serial_number}\" không có tồn kho tại Vị trí đã chọn."
                                        );
                                    }
                                }
                            }
                        }
                    }
                }

                foreach ($serialNumbers as $serialValue) {
                    $key = $row['product_id'].'|'.$serialValue;
                    if (isset($serialSeen[$key])) {
                        $validator->errors()->add(
                            "lines.{$i}.serial_numbers",
                            "Dòng {$line}: Số Serial \"{$serialValue}\" đã xuất ở {$serialSeen[$key]} (cùng sản phẩm)."
                        );
                    } else {
                        $serialSeen[$key] = "Dòng {$line}";
                    }
                }

                if ($tracking !== 2 && $locationId && $lotId && $expectedQty > 0) {
                    $stocks = $stocksFor((int) $row['product_id']);

                    $stocksAtLotLocation = $stocks->filter(
                        fn ($s) => (int) $s->current_location_id === (int) $locationId
                            && (int) $s->lot_id === (int) $lotId
                    );

                    $availableAtLotLocation = (float) $stocksAtLotLocation->sum(
                        fn ($s) => (float) $s->quantity - (float) $s->reserved_qty
                    );

                    if ($issue) {
                        foreach ($stocksAtLotLocation as $s) {
                            $key = $row['product_id'].'|'.$s->current_location_id.'|'
                                .$s->lot_id.'|'.($s->serial_id ?? '0');
                            $availableAtLotLocation += $ownReservedByKey[$key] ?? 0;
                        }
                    }

                    if ($availableAtLotLocation < $expectedQty) {
                        $validator->errors()->add(
                            "lines.{$i}.expected_qty",
                            "Dòng {$line}: Lô \"{$lotNumberInput}\" tại Vị trí đã chọn chỉ còn "
                            ."{$availableAtLotLocation} khả dụng, không đủ để giữ chỗ {$expectedQty}."
                        );
                    }
                }
            }
        });
    }
}
