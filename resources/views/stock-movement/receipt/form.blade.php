@extends('layouts.app')

@section('title', (isset($receipt) ? 'Chỉnh sửa phiếu nhập' : 'Thêm phiếu nhập'))

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-movements.index') }}">Nhập/Xuất</a></li>
@if(isset($receipt))
<li class="breadcrumb-item"><a href="{{ route('receipts.show', $receipt->id) }}">{{ $receipt->code }}</a></li>
<li class="breadcrumb-item active">Chỉnh sửa</li>
@else
<li class="breadcrumb-item active">Thêm phiếu nhập</li>
@endif
@endsection

@section('content')

@php
$isEdit = isset($receipt);
$action = $isEdit ? route('receipts.update', $receipt->id) : route('receipts.store');
@endphp

<x-ui.page-header :title="$isEdit ? 'Chỉnh sửa' : 'Thêm phiếu nhập'">
    <x-slot:actions>
        <x-ui.button variant="back" :href="$isEdit ? route('receipts.show', $receipt->id) : route('stock-movements.index')" />
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ $action }}" id="receiptForm">
    <x-ui.form-errors class="mb-3" />
    @csrf
    @if($isEdit)
        @method('PUT')
        <input type="hidden" name="lock_version" value="{{ old('lock_version', $receipt->lock_version) }}">
    @else
        <x-ui.submission-token />
    @endif

    <x-ui.section-card title="Thông tin phiếu" class="mb-3">
        <div class="row g-3">

            <input type="hidden" name="warehouse_id" value="{{ old('warehouse_id', $receipt->warehouse_id ?? optional($warehouses->first())->id) }}">

            <div class="col-md-3">
                <x-ui.form-field name="code" label="Mã phiếu" class="input-code" :value="$receipt->code ?? ''"
                    placeholder="Tự động" maxlength="50" :readonly="$isEdit" />
            </div>

            <div class="col-md-3">
                <label class="form-label fw-medium">Phiếu liên kết</label>
                <input type="text"
                    class="form-control @error('stock_in_request_id') is-invalid @enderror"
                    id="stock_in_request_code"
                    name="stock_in_request_code"
                    list="stockInRequestList"
                    placeholder="Nhập hoặc chọn"
                    autocomplete="off"
                    value="{{ old('stock_in_request_code', $receipt->stockInRequest->code ?? ($prefillStockInRequestCode ?? '')) }}"
                    {{ ($isEdit && isset($receipt->stock_in_request_id)) || isset($prefillStockInRequestId) ? 'readonly' : '' }}>

                <datalist id="stockInRequestList">
                    @foreach($stockInRequests ?? [] as $request)
                        <option data-id="{{ $request->id }}" value="{{ $request->code }}"></option>
                    @endforeach
                </datalist>

                <input type="hidden" name="stock_in_request_id" id="stock_in_request_id"
                    value="{{ old('stock_in_request_id', $receipt->stock_in_request_id ?? ($prefillStockInRequestId ?? '')) }}">

                @error('stock_in_request_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>

            <div class="col-md-3">
                <x-ui.form-field name="receipt_date" label="Ngày nhập" type="date" required
                    :value="isset($receipt->receipt_date) ? format_date($receipt->receipt_date, 'Y-m-d') : date('Y-m-d')" />
            </div>

            <div class="col-md-3">
                <x-ui.form-field name="note" label="Ghi chú" :value="$receipt->note ?? ''"
                    maxlength="500" placeholder="Nhập ghi chú" />
            </div>
        </div>
    </x-ui.section-card>

    <datalist id="productDatalist">
        @foreach($products as $p)
        <option value="{{ $p->code }} - {{ $p->name }}"></option>
        @endforeach
    </datalist>
    <datalist id="locationDatalist">
        @foreach($locations as $loc)
        <option value="{{ $loc->code }}{{ $loc->name ? ' - '.$loc->name : '' }}"></option>
        @endforeach
    </datalist>
    <datalist id="employeeDatalist">
        @foreach($employees as $e)
        <option value="{{ $e->code }} - {{ $e->name }}"></option>
        @endforeach
    </datalist>

    <x-ui.section-card title="Chi tiết phiếu" flush>
        <x-slot:actions>
            <x-ui.button variant="add" size="sm" icon-only label="Thêm dòng" onclick="addRow()" />
        </x-slot:actions>

        <div id="lotSerialAlertContainer"></div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="detailTable">
                <thead class="table-light text-nowrap">
                        <tr>
                            <th class="text-center col-idx">#</th>
                            <th class="col-min-180">Vật tư <span class="text-danger">*</span></th>
                            <th class="col-sm">TSKT</th>
                            <th class="col-xs">ĐVT</th>
                            <th class="col-sm">Nhập <span class="text-danger">*</span></th>
                            <th class="col-sm">Thực nhập</th>
                            <th class="col-md">Vị trí <span class="text-danger">*</span></th>
                            <th class="col-md">Người nhận <span class="text-danger">*</span></th>
                            <th class="col-md">SN</th>
                            <th class="col-sm">Lô</th>
                            <th class="col-min-200">Sê-ri <span class="lot-serial-hint text-body-secondary fw-normal small"></span></th>
                            <th class="col-sm">Kho phụ</th>
                            <th class="col-min-120">Ghi chú</th>
                            <th class="col-idx"></th>
                        </tr>
                    </thead>
                    <tbody id="detailBody">

                        @php
                        $linesOld = old('lines');
                        if ($linesOld) {
                            $rows = collect($linesOld);
                        } elseif ($isEdit) {
                            $rows = $receipt->lines;
                        } elseif (! empty($prefillLines)) {
                            $rows = collect($prefillLines);
                        } else {
                            $rows = collect([[]]);
                        }
                        @endphp

                        @foreach($rows as $i => $lineRow)
                        @php
                        if (is_array($lineRow)) {

                            $productId = $lineRow['product_id'] ?? '';
                            $product = $products->firstWhere('id', (int) $productId);
                            $tracking = (int) ($product?->tracking_type?->value ?? 1);
                            $uomId = $lineRow['uom_id'] ?? ($product->uom_id ?? '');
                            $uomName = $product->uom?->name ?? '-';
                            $expectedQty = is_numeric($lineRow['expected_qty'] ?? null) ? ($lineRow['expected_qty'] + 0) : ($lineRow['expected_qty'] ?? '');
                            $actualQty = is_numeric($lineRow['actual_qty'] ?? null) ? ($lineRow['actual_qty'] + 0) : ($lineRow['actual_qty'] ?? '');
                            $locationId = $lineRow['location_id'] ?? '';
                            $receiverId = $lineRow['receiver_id'] ?? '';
                            $snId = $lineRow['sn_id'] ?? '';
                            $lotNumber = $lineRow['lot_number'] ?? '';
                            $serialNumbers = $lineRow['serial_numbers'] ?? '';
                            $subWarehouse = $lineRow['sub_warehouse'] ?? '';
                            $note = $lineRow['note'] ?? '';
                            $expiryDate = $lineRow['expiry_date'] ?? '';
                        } else {

                            $productId = $lineRow->product_id;
                            $product = $lineRow->product;
                            $tracking = (int) ($product?->tracking_type?->value ?? 1);
                            $uomId = $lineRow->uom_id;
                            $uomName = $lineRow->uom?->name ?? '-';
                            $expectedQty = $lineRow->expected_qty + 0;
                            $firstDetail = $lineRow->details->first();
                            $actualQty = $tracking === 2
                                ? $lineRow->details->count()
                                : ($firstDetail->actual_qty ?? 0) + 0;
                            $locationId = $firstDetail->location_id ?? '';
                            $receiverId = $firstDetail->receiver_id ?? '';
                            $snId = $lineRow->sn_id;
                            $lotNumber = $firstDetail->lot?->lot_number ?? '';

                            $serialNumbers = $lineRow->details->pluck('serial.serial_number')->filter()->implode(' ');
                            $subWarehouse = $firstDetail->sub_warehouse ?? '';
                            $note = $lineRow->note ?? '';
                            $expiryDate = $firstDetail->lot?->expiry_date?->format('Y-m-d') ?? '';
                        }
                        @endphp
                        <tr>

                            <th scope="row" class="row-number text-center">{{ $i + 1 }}</th>
                            <td>
                                <input type="hidden" name="lines[{{ $i }}][product_id]"
                                    class="product-id-hidden" value="{{ $productId }}">
                                <input type="text" class="form-control form-control-sm product-input" list="productDatalist"
                                    value="{{ $product ? $product->code.' - '.$product->name : '' }}"
                                    placeholder="Nhập hoặc chọn" autocomplete="off"
                                    oninput="onProductInput(this)" required>
                            </td>
                            <td>
                                <input type="hidden" name="lines[{{ $i }}][tskt]" class="tskt-hidden"
                                    value="{{ $product->specification ?? '' }}">
                                <span class="tskt-label text-body-secondary small">{{ $product->specification ?? '-' }}</span>
                            </td>
                            <td>
                                <input type="hidden" name="lines[{{ $i }}][uom_id]" class="uom-hidden"
                                    value="{{ $uomId }}">
                                <span class="uom-label text-body-secondary small">{{ $uomName }}</span>
                            </td>
                            <td>
                                <input type="number" class="form-control form-control-sm text-end"
                                    name="lines[{{ $i }}][expected_qty]" value="{{ $expectedQty }}" min="0"
                                    step="1" required oninput="updateTotals()">
                            </td>
                            <td>
                                <input type="number" class="form-control form-control-sm text-end actual-qty-input"
                                    name="lines[{{ $i }}][actual_qty]" value="{{ $actualQty }}" min="0" step="1"
                                    {{ $tracking === 2 ? 'readonly' : '' }}>
                            </td>
                            <td>
                                @php $selLoc = $locations->firstWhere('id', (int) $locationId); @endphp
                                <input type="hidden" name="lines[{{ $i }}][location_id]"
                                    class="location-id-hidden" value="{{ $locationId }}">
                                <input type="text" class="form-control form-control-sm location-input" list="locationDatalist-{{ $i }}"
                                    value="{{ $selLoc ? $selLoc->code.($selLoc->name ? ' - '.$selLoc->name : '') : '' }}"
                                    placeholder="Nhập hoặc chọn" autocomplete="off"
                                    oninput="onLocationInput(this)" required>
                                <datalist id="locationDatalist-{{ $i }}" class="location-datalist"></datalist>
                            </td>
                            <td>
                                @php $selEmp = $employees->firstWhere('id', (int) $receiverId); @endphp
                                <input type="hidden" name="lines[{{ $i }}][receiver_id]"
                                    class="receiver-id-hidden" value="{{ $receiverId }}">
                                <input type="text" class="form-control form-control-sm receiver-input" list="employeeDatalist"
                                    value="{{ $selEmp ? $selEmp->code.' - '.$selEmp->name : '' }}"
                                    placeholder="Nhập hoặc chọn" autocomplete="off"
                                    oninput="onReceiverInput(this)" required>
                            </td>
                            <td>
                                <select class="form-select form-select-sm" name="lines[{{ $i }}][sn_id]"
                                    data-wms-autocomplete
                                    data-wms-cleaner="true"
                                    data-wms-placeholder="Nhập hoặc chọn">
                                    <option value="">- Chọn -</option>
                                    @foreach($sns as $s)
                                    <option value="{{ $s->id }}"
                                        {{ (string) $snId === (string) $s->id ? 'selected' : '' }}>
                                        {{ $s->code }}{{ $s->name ? ' - ' . $s->name : '' }}
                                    </option>
                                    @endforeach
                                </select>
                            </td>

                            <td>
                                <input type="hidden"
                                    name="lines[{{ $i }}][old_lot_id]"
                                    class="old-lot-id-hidden"
                                    value="{{ is_array($lineRow) ? ($lineRow['old_lot_id'] ?? '') : ($firstDetail->lot_id ?? '') }}">
                                <input type="number"
                                    class="form-control form-control-sm lot-input"
                                    name="lines[{{ $i }}][lot_number]" value="{{ $lotNumber }}"
                                    placeholder="Tự động" min="1" step="1"
                                    oninput="clearFieldError(this)">
                            </td>

                            <td>
                                @php
                                    $initSerials = array_values(array_filter(explode(' ', trim((string) $serialNumbers))));
                                @endphp
                                <div class="serial-multi-select"
                                    id="serialMs-{{ $i }}"
                                    data-wms-multi-select
                                    data-wms-sm="true"
                                    data-wms-allow-create="true"
                                    data-wms-name="lines[{{ $i }}][serial_numbers]"
                                    data-wms-separator=" "
                                    data-wms-placeholder="{{ $tracking === 1 ? '-' : 'Nhập mã, nhấn Enter/Space' }}"
                                    data-wms-disabled="{{ $tracking === 1 ? 'true' : 'false' }}"
                                    data-wms-values='@json($initSerials)'>
                                </div>
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm"
                                    name="lines[{{ $i }}][sub_warehouse]" value="{{ $subWarehouse }}"
                                    maxlength="50" placeholder="Nhập">
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm"
                                    name="lines[{{ $i }}][note]" value="{{ $note }}"
                                    placeholder="Nhập" maxlength="500">
                            </td>
                            <td class="text-center">
                                <x-ui.row-action type="delete" title="Xóa dòng" onclick="removeRow(this)" />
                            </td>
                        </tr>
                        @endforeach

                    </tbody>
                </table>
            </div>

            <div id="emptyDetail" class="text-center text-body-secondary py-5 d-none">
                <x-ui.icon name="cil-list-rich" size="3xl" class="d-block mx-auto mb-2 opacity-25" />
                Chưa có vật tư nào.
            </div>

        <x-slot:footer>
            <small class="text-body-secondary">
                Tổng dòng: <strong id="rowCount">{{ $rows->count() }}</strong>
            </small>
        </x-slot:footer>
    </x-ui.section-card>

    <div class="d-flex gap-2 justify-content-end mt-3">
        @if(!$isEdit)
        <button type="submit" id="receiptSubmitBtnNew" class="btn btn-outline-primary" name="action" value="save_and_new">
            <span class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
            <span class="submit-label">Lưu &amp; Thêm mới</span>
        </button>
        @endif
        <button type="submit" id="receiptSubmitBtnSave" class="btn btn-primary" name="action" value="save">
            <span class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
            <span class="submit-label">Lưu</span>
        </button>
    </div>

</form>

@endsection

@push('scripts')
@php
$stockReceiptFormConfig = [
    'products' => $productsJson,
    'locations' => $locationsJson ?? [],
    'employees' => $employeesJson ?? [],
    'sns' => $snsJson ?? [],
    'initialRowCount' => $rows->count(),
    'trashIconHref' => asset('vendor/coreui/icons/sprites/free.svg#cil-trash'),
];
@endphp
<script type="application/json" id="stockReceiptFormConfig">@json($stockReceiptFormConfig)</script>
@vite(['resources/js/pages/stock-receipt-form.js'])
@endpush
