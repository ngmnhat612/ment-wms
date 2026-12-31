@extends('layouts.app')

@section('title', (isset($stockOutRequest) ? 'Chỉnh sửa phiếu yêu cầu xuất' : 'Thêm phiếu yêu cầu xuất'))

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-requests.index') }}">Yêu cầu Nhập/Xuất</a></li>
@if(isset($stockOutRequest))
<li class="breadcrumb-item"><a href="{{ route('stock-out-requests.show', $stockOutRequest->id) }}">{{ $stockOutRequest->code }}</a></li>
<li class="breadcrumb-item active">Chỉnh sửa</li>
@else
<li class="breadcrumb-item active">Thêm phiếu yêu cầu xuất</li>
@endif
@endsection

@section('content')

@php
$isEdit = isset($stockOutRequest);
$action = $isEdit ? route('stock-out-requests.update', $stockOutRequest->id) : route('stock-out-requests.store');
@endphp

<x-ui.page-header :title="$isEdit ? 'Chỉnh sửa' : 'Thêm phiếu yêu cầu xuất'">
    <x-slot:actions>
        <x-ui.button variant="back" :href="$isEdit ? route('stock-out-requests.show', $stockOutRequest->id) : route('stock-requests.index')" />
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ $action }}" id="stockOutRequestForm">
    <x-ui.form-errors class="mb-3" />
    @csrf
    @if($isEdit)
        @method('PUT')
        <input type="hidden" name="lock_version" value="{{ old('lock_version', $stockOutRequest->lock_version) }}">
    @else
        <x-ui.submission-token />
    @endif

    <x-ui.section-card title="Thông tin phiếu" class="mb-3">
        <div class="row g-3">

            <input type="hidden" name="warehouse_id" value="{{ old('warehouse_id', $stockOutRequest->warehouse_id ?? optional($warehouses->first())->id) }}">
            <div class="col-md-3">
                <x-ui.form-field name="code" label="Mã phiếu" class="input-code" :value="$stockOutRequest->code ?? ''"
                    placeholder="Tự động" maxlength="50" :readonly="$isEdit" />
            </div>

            <div class="col-md-3">
                <x-ui.form-field name="request_date" label="Ngày yêu cầu" type="date" required
                    :value="isset($stockOutRequest) && $stockOutRequest->request_date ? format_date($stockOutRequest->request_date, 'Y-m-d') : now()->format('Y-m-d')" />
            </div>

            <div class="col-md-6">
                <x-ui.form-field name="note" label="Ghi chú" :value="$stockOutRequest->note ?? ''"
                    maxlength="500" placeholder="Ghi chú" />
            </div>
        </div>
    </x-ui.section-card>

    <datalist id="employeeDatalist">
        @foreach($employees as $e)
        <option value="{{ $e->code }} - {{ $e->name }}"></option>
        @endforeach
    </datalist>

    <datalist id="productDatalist">
        @foreach($products as $p)
        <option value="{{ $p->code }} - {{ $p->name }}"></option>
        @endforeach
    </datalist>

    <datalist id="snDatalist">
        @foreach($sns ?? [] as $s)
        <option value="{{ $s->code }}">{{ $s->name }}</option>
        @endforeach
    </datalist>

    <x-ui.section-card title="Chi tiết phiếu" flush>
        <x-slot:actions>
            <div class="d-flex gap-2">
                @if(!$isEdit)
                @include('stock-request.partials.excel-import-buttons', ['templateUrl' => route('stock-out-requests.template')])
                @endif
                <x-ui.button variant="add" size="sm" icon-only label="Thêm dòng" onclick="addRow()" />
            </div>
        </x-slot:actions>

        <div id="excelImportReport" class="d-none" role="alert"></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="detailTable">
                <thead class="table-light text-nowrap">
                    <tr>
                        <th class="text-center col-idx">#</th>
                        <th class="col-md">Ngày xuất</th>
                        <th class="col-min-180">Vật tư <span class="text-danger">*</span></th>
                        <th class="col-sm">TSKT</th>
                        <th class="col-xs">ĐVT</th>
                        <th class="col-sm">SL <span class="text-danger">*</span></th>
                        <th class="col-sm">Thực xuất</th>
                        <th class="col-min-120">Người nhận</th>
                        <th class="col-md">Mã dự án</th>
                        <th class="col-sm">Lô <span class="text-danger">*</span></th>
                        <th class="col-min-200">Sê-ri <span class="lot-serial-hint text-body-secondary fw-normal small"></span></th>
                        <th class="col-min-120">Ghi chú</th>
                        <th class="col-idx"></th>
                    </tr>
                </thead>
                    <tbody id="detailBody">

                        @php
                        $rowsOld = old('details');
                        if ($rowsOld) {
                            $rows = collect($rowsOld);
                        } elseif ($isEdit) {
                            $rows = $stockOutRequest->details;
                        } else {
                            $rows = collect([[]]);
                        }
                        @endphp

                        @foreach($rows as $i => $row)
                        @php
                        if (is_array($row)) {
                            $issueDate = $row['issue_date'] ?? '';
                            $productCode = $row['product_code'] ?? '';
                            $productName = $row['product_name'] ?? '';
                            $quantity = is_numeric($row['quantity'] ?? null) ? ($row['quantity'] + 0) : ($row['quantity'] ?? '');
                            $uomName = $row['uom_name'] ?? '';
                            $actualQty = is_numeric($row['actual_qty'] ?? null) ? ($row['actual_qty'] + 0) : ($row['actual_qty'] ?? '');
                            $receiverId = $row['receiver_id'] ?? '';
                            $snCode = $row['sn_code'] ?? '';
                            $lotNumber = $row['lot_number'] ?? '';
                            $serialNumber = $row['serial_number'] ?? '';
                            $note = $row['note'] ?? '';
                        } else {
                            $issueDate = format_date($row->issue_date, 'Y-m-d', '');
                            $productCode = $row->product_code;
                            $productName = $row->product_name;
                            $quantity = $row->quantity + 0;
                            $uomName = $row->uom_name;
                            $actualQty = $row->actual_qty !== null ? $row->actual_qty + 0 : '';
                            $receiverId = $row->receiver_id;
                            $snCode = $row->sn_code;
                            $lotNumber = $row->lot_number;
                            $serialNumber = $row->serial_number;
                            $note = $row->note;
                        }
                        $selReceiver = $employees->firstWhere('id', (int) $receiverId);
                        $productForRow = $products->firstWhere('code', $productCode);
                        $productLabel = $productForRow
                            ? $productForRow->code . ' - ' . $productForRow->name
                            : ($productCode && $productName ? $productCode . ' - ' . $productName : ($productCode ?: $productName));
                        $specLabel = $productForRow?->specification ?: '-';
                        $uomLabel = $uomName ?: ($productForRow?->uom?->name ?? '-');
                        $trackingForRow = (int) ($productForRow->tracking_type?->value ?? 1);
                        $initSerials = array_values(array_filter(explode(' ', trim((string) $serialNumber))));
                        $hasSerialInit = $trackingForRow === 2 && ($lotNumber !== '' && $lotNumber !== null);
                        @endphp
                        <tr>
                            <th scope="row" class="text-center">{{ $i + 1 }}</th>
                            <td>
                                <input type="date" class="form-control form-control-sm"
                                    name="details[{{ $i }}][issue_date]" value="{{ $issueDate }}">
                            </td>
                            <td>
                                <input type="hidden" name="details[{{ $i }}][product_code]"
                                    class="product-code-hidden" value="{{ $productCode }}">
                                <input type="hidden" name="details[{{ $i }}][product_name]"
                                    class="product-name-hidden" value="{{ $productName }}">
                                <input type="text" class="form-control form-control-sm product-input" list="productDatalist"
                                    value="{{ $productLabel }}"
                                    placeholder="Nhập hoặc chọn" autocomplete="off"
                                    oninput="onProductInput(this)" required>
                            </td>
                            <td>
                                <span class="tskt-label text-body-secondary small">{{ $specLabel }}</span>
                            </td>
                            <td>
                                <input type="hidden" name="details[{{ $i }}][uom_name]"
                                    class="uom-name-hidden" value="{{ $uomName }}">
                                <span class="uom-label text-body-secondary small">{{ $uomLabel }}</span>
                            </td>
                            <td>
                                <input type="number" class="form-control form-control-sm text-end"
                                    name="details[{{ $i }}][quantity]" value="{{ $quantity }}" min="0"
                                    step="1" required>
                            </td>
                            <td>
                                <input type="number" class="form-control form-control-sm text-end actual-qty-input {{ $trackingForRow === 2 ? 'bg-body-secondary' : '' }}"
                                    name="details[{{ $i }}][actual_qty]" value="{{ $actualQty }}" min="0"
                                    step="1" placeholder="0"
                                    {{ $trackingForRow === 2 ? 'readonly' : '' }}>
                            </td>
                            <td>
                                <input type="hidden" name="details[{{ $i }}][receiver_id]"
                                    class="receiver-id-hidden" value="{{ $receiverId }}">
                                <input type="text" class="form-control form-control-sm receiver-input" list="employeeDatalist"
                                    value="{{ $selReceiver ? $selReceiver->code.' - '.$selReceiver->name : '' }}"
                                    placeholder="Nhập hoặc chọn" autocomplete="off"
                                    oninput="onReceiverInput(this)">
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm sn-code-input" list="snDatalist"
                                    name="details[{{ $i }}][sn_code]" value="{{ $snCode }}"
                                    maxlength="50" placeholder="Nhập hoặc chọn" autocomplete="off">
                            </td>
                            <td>
                                <input type="hidden" class="lot-id-hidden" value="">
                                <input type="text" class="form-control form-control-sm lot-input"
                                    name="details[{{ $i }}][lot_number]" value="{{ $lotNumber }}"
                                    list="lotDatalist-{{ $i }}"
                                    placeholder="{{ $productForRow ? 'Nhập hoặc chọn' : 'Nhập' }}"
                                    autocomplete="off" oninput="onLotInput(this)" required>
                                <datalist id="lotDatalist-{{ $i }}" class="lot-datalist"></datalist>
                            </td>
                            <td>
                                <div class="serial-multi-select"
                                    id="serialMs-{{ $i }}"
                                    data-wms-multi-select
                                    data-wms-sm="true"
                                    data-wms-allow-create="false"
                                    data-wms-name="details[{{ $i }}][serial_number]"
                                    data-wms-separator=" "
                                    data-wms-placeholder="{{ $hasSerialInit ? 'Chọn sê-ri' : '-' }}"
                                    data-wms-disabled="{{ $hasSerialInit ? 'false' : 'true' }}"
                                    data-wms-values='@json($initSerials)'>
                                </div>
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm"
                                    name="details[{{ $i }}][note]" value="{{ $note }}"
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
        <button type="submit" id="stockOutRequestSubmitBtnNew" class="btn btn-outline-primary" name="action" value="save_and_new">
            <span class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
            <span class="submit-label">Lưu &amp; Thêm mới</span>
        </button>
        @endif
        <button type="submit" id="stockOutRequestSubmitBtnSave" class="btn btn-primary" name="action" value="save">
            <span class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
            <span class="submit-label">Lưu</span>
        </button>
    </div>

</form>

@endsection

@push('scripts')
@php
$employeesForJs = $employeesJson ?? $employees->map(fn ($e) => [
    'id'   => $e->id,
    'code' => $e->code,
    'name' => $e->name,
])->values();

$productsForJs = $productsJson ?? $products->map(fn ($p) => [
    'id'            => $p->id,
    'code'          => $p->code,
    'name'          => $p->name,
    'specification' => $p->specification,
    'uom_name'      => $p->uom->name ?? '',
    'tracking_type' => $p->tracking_type?->value ?? 1,
])->values();

$stockOutRequestFormConfig = [
    'employees' => $employeesForJs,
    'products' => $productsForJs,
    'stockLotsUrlBase' => route('stock-out-requests.stock-lots', ['product' => '__PRODUCT_ID__']),
    'initialRowCount' => $rows->count(),
    'trashIconHref' => asset('vendor/coreui/icons/sprites/free.svg#cil-trash'),
];
@endphp
<script type="application/json" id="stockOutRequestFormConfig">@json($stockOutRequestFormConfig)</script>
@vite(['resources/js/pages/stock-out-request-form.js'])
@if(!$isEdit)
@include('stock-request.partials.excel-import-script', ['importUrl' => route('stock-out-requests.import')])
@endif
@endpush
