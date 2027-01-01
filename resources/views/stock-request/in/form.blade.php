@extends('layouts.app')

@section('title', (isset($stockInRequest) ? 'Chỉnh sửa phiếu yêu cầu nhập' : 'Thêm phiếu yêu cầu nhập'))

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-requests.index') }}">Yêu cầu Nhập/Xuất</a></li>
@if(isset($stockInRequest))
<li class="breadcrumb-item"><a href="{{ route('stock-in-requests.show', $stockInRequest->id) }}">{{ $stockInRequest->code }}</a></li>
<li class="breadcrumb-item active">Chỉnh sửa</li>
@else
<li class="breadcrumb-item active">Thêm phiếu yêu cầu nhập</li>
@endif
@endsection

@section('content')

@php
$isEdit = isset($stockInRequest);
$action = $isEdit ? route('stock-in-requests.update', $stockInRequest->id) : route('stock-in-requests.store');
@endphp

<x-ui.page-header :title="$isEdit ? 'Chỉnh sửa' : 'Thêm phiếu yêu cầu nhập'">
    <x-slot:actions>
        <x-ui.button variant="back" :href="$isEdit ? route('stock-in-requests.show', $stockInRequest->id) : route('stock-requests.index')" />
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ $action }}" id="stockInRequestForm">
    <x-ui.form-errors class="mb-3" />
    @csrf
    @if($isEdit)
        @method('PUT')
        <input type="hidden" name="lock_version" value="{{ old('lock_version', $stockInRequest->lock_version) }}">
    @else
        <x-ui.submission-token />
    @endif

    <x-ui.section-card title="Thông tin phiếu" class="mb-3">
        <div class="row g-3">

            <input type="hidden" name="warehouse_id" value="{{ old('warehouse_id', $stockInRequest->warehouse_id ?? optional($warehouses->first())->id) }}">
            <div class="col-md-3">
                <x-ui.form-field name="code" label="Mã phiếu" class="input-code" :value="$stockInRequest->code ?? ''"
                    placeholder="Tự động" maxlength="50" :readonly="$isEdit" />
            </div>

            <div class="col-md-3">
                <x-ui.form-field name="request_date" label="Ngày yêu cầu" type="date" required
                    :value="isset($stockInRequest) && $stockInRequest->request_date ? format_date($stockInRequest->request_date, 'Y-m-d') : now()->format('Y-m-d')" />
            </div>

            <div class="col-md-6">
                <x-ui.form-field name="note" label="Ghi chú" :value="$stockInRequest->note ?? ''"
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
        <option value="{{ $p->code }}">{{ $p->name }}</option>
        @endforeach
    </datalist>

    <datalist id="uomDatalist">
        @foreach($uoms ?? [] as $u)
        <option value="{{ $u->name }}"></option>
        @endforeach
    </datalist>

    <x-ui.section-card title="Chi tiết phiếu" flush>
        <x-slot:actions>
            <div class="d-flex gap-2">
                @if(!$isEdit)
                @include('stock-request.partials.excel-import-buttons', ['templateUrl' => route('stock-in-requests.template')])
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
                        <th class="col-min-120">Số PO/CU</th>
                        <th>Ngày nhận <span class="text-danger">*</span></th>
                        <th class="col-min-160">Mã MenT</th>
                        <th class="col-min-120">Mã mới</th>
                        <th class="col-min-160">Tên vật tư <span class="text-danger">*</span></th>
                        <th class="col-min-160">TSKT</th>
                        <th class="col-min-120">ĐVT <span class="text-danger">*</span></th>
                        <th class="col-min-100">Hãng</th>
                        <th class="col-min-100">SL <span class="text-danger">*</span></th>
                        <th class="col-min-100">Lô</th>
                        <th>Ngày QC</th>
                        <th class="col-min-160">Người QC</th>
                        <th class="col-min-140">Kết quả QC</th>
                        <th class="col-min-180">Hướng khắc phục</th>
                        <th class="col-min-120">Ghi chú</th>
                        <th class="col-min-160">Người yêu cầu</th>
                        <th class="col-idx"></th>
                    </tr>
                </thead>
                    <tbody id="detailBody">

                        @php
                        $rowsOld = old('details');
                        if ($rowsOld) {
                            $rows = collect($rowsOld);
                        } elseif ($isEdit) {
                            $rows = $stockInRequest->details;
                        } else {
                            $rows = collect([[]]);
                        }
                        @endphp

                        @foreach($rows as $i => $row)
                        @php
                        if (is_array($row)) {
                            $referenceNo = $row['reference_no'] ?? '';
                            $receivedDate = $row['received_date'] ?? '';
                            $productCode = $row['product_code'] ?? '';
                            $newProductCode = $row['new_product_code'] ?? '';
                            $productName = $row['product_name'] ?? '';
                            $productSpec = $row['product_specification'] ?? '';
                            $brandName = $row['brand_name'] ?? '';
                            $quantity = is_numeric($row['quantity'] ?? null) ? ($row['quantity'] + 0) : ($row['quantity'] ?? '');
                            $uomName = $row['uom_name'] ?? '';
                            $lotNumber = $row['lot_number'] ?? '';
                            $qcDate = $row['qc_date'] ?? '';
                            $qcEmployeeId = $row['qc_employee_id'] ?? '';
                            $qcResult = $row['qc_result'] ?? '';
                            $solution = $row['solution'] ?? '';
                            $requesterId = $row['requester_id'] ?? '';
                            $note = $row['note'] ?? '';
                        } else {
                            $referenceNo = $row->reference_no;
                            $receivedDate = format_date($row->received_date, 'Y-m-d', '');
                            $productCode = $row->product_code;
                            $newProductCode = $row->new_product_code;
                            $productName = $row->product_name;
                            $productSpec = $row->product_specification;
                            $brandName = $row->brand_name;
                            $quantity = $row->quantity + 0;
                            $uomName = $row->uom_name;
                            $lotNumber = $row->lot_number;
                            $qcDate = format_date($row->qc_date, 'Y-m-d', '');
                            $qcEmployeeId = $row->qc_employee_id;
                            $qcResult = $row->qc_result;
                            $solution = $row->solution;
                            $requesterId = $row->requester_id;
                            $note = $row->note;
                        }
                        $selRequester = $employees->firstWhere('id', (int) $requesterId);
                        $selQcEmployee = $employees->firstWhere('id', (int) $qcEmployeeId);
                        @endphp
                        <tr>
                            <th scope="row" class="text-center">{{ $i + 1 }}</th>
                            <td>
                                <input type="text" class="form-control form-control-sm"
                                    name="details[{{ $i }}][reference_no]" value="{{ $referenceNo }}"
                                    maxlength="100" placeholder="Nhập">
                            </td>
                            <td>
                                <input type="date" class="form-control form-control-sm @error('details.'.$i.'.received_date') is-invalid @enderror"
                                    name="details[{{ $i }}][received_date]" value="{{ $receivedDate }}" required>
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm product-code-input" list="productDatalist"
                                    name="details[{{ $i }}][product_code]" value="{{ $productCode }}"
                                    maxlength="50" placeholder="Nhập hoặc chọn" autocomplete="off"
                                    oninput="onProductCodeInput(this)">
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm input-code new-product-code-input"
                                    name="details[{{ $i }}][new_product_code]" value="{{ $newProductCode }}"
                                    maxlength="50" placeholder="Nhập" oninput="onNewProductCodeInput(this)"
                                    {{ $productCode !== '' ? 'readonly' : '' }}>
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm product-name-input"
                                    name="details[{{ $i }}][product_name]" value="{{ $productName }}"
                                    maxlength="200" placeholder="Nhập" required
                                    {{ $productCode !== '' ? 'readonly' : '' }}>
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm product-spec-input"
                                    name="details[{{ $i }}][product_specification]" value="{{ $productSpec }}"
                                    maxlength="500" placeholder="Nhập"
                                    {{ $productCode !== '' ? 'readonly' : '' }}>
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm uom-name-input" list="uomDatalist"
                                    name="details[{{ $i }}][uom_name]" value="{{ $uomName }}"
                                    maxlength="50" placeholder="Nhập hoặc chọn" autocomplete="off" required
                                    {{ $productCode !== '' ? 'readonly' : '' }}>
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm"
                                    name="details[{{ $i }}][brand_name]" value="{{ $brandName }}"
                                    maxlength="200" placeholder="Nhập">
                            </td>
                            <td>
                                <input type="number" class="form-control form-control-sm text-end @error('details.'.$i.'.quantity') is-invalid @enderror"
                                    name="details[{{ $i }}][quantity]" value="{{ $quantity }}"
                                    min="0" step="1" required placeholder="0">
                            </td>
                            <td>
                                <input type="number" class="form-control form-control-sm @error('details.'.$i.'.lot_number') is-invalid @enderror"
                                    name="details[{{ $i }}][lot_number]" value="{{ $lotNumber }}"
                                    min="1" step="1" placeholder="Nhập">
                            </td>
                            <td>
                                <input type="date" class="form-control form-control-sm"
                                    name="details[{{ $i }}][qc_date]" value="{{ $qcDate }}">
                            </td>
                            <td>
                                <input type="hidden" name="details[{{ $i }}][qc_employee_id]"
                                    class="qc-employee-id-hidden" value="{{ $qcEmployeeId }}">
                                <input type="text" class="form-control form-control-sm qc-employee-input" list="employeeDatalist"
                                    value="{{ $selQcEmployee ? $selQcEmployee->code.' - '.$selQcEmployee->name : '' }}"
                                    placeholder="Nhập hoặc chọn" autocomplete="off"
                                    oninput="onQcEmployeeInput(this)">
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm"
                                    name="details[{{ $i }}][qc_result]" value="{{ $qcResult }}"
                                    maxlength="100" placeholder="Nhập">
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm"
                                    name="details[{{ $i }}][solution]" value="{{ $solution }}"
                                    maxlength="500" placeholder="Nhập">
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm"
                                    name="details[{{ $i }}][note]" value="{{ $note }}"
                                    placeholder="Nhập" maxlength="500">
                            </td>
                            <td>
                                <input type="hidden" name="details[{{ $i }}][requester_id]"
                                    class="requester-id-hidden" value="{{ $requesterId }}">
                                <input type="text" class="form-control form-control-sm requester-input" list="employeeDatalist"
                                    value="{{ $selRequester ? $selRequester->code.' - '.$selRequester->name : '' }}"
                                    placeholder="Nhập hoặc chọn" autocomplete="off"
                                    oninput="onRequesterInput(this)">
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
        <button type="submit" id="stockInRequestSubmitBtnNew" class="btn btn-outline-primary" name="action" value="save_and_new">
            <span class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
            <span class="submit-label">Lưu &amp; Thêm mới</span>
        </button>
        @endif
        <button type="submit" id="stockInRequestSubmitBtnSave" class="btn btn-primary" name="action" value="save">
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
    'code'          => $p->code,
    'name'          => $p->name,
    'specification' => $p->specification,
    'uom_name'      => $p->uom->name ?? '',
])->values();

$stockInRequestFormConfig = [
    'employees' => $employeesForJs,
    'products' => $productsForJs,
    'initialRowCount' => $rows->count(),
    'trashIconHref' => asset('vendor/coreui/icons/sprites/free.svg#cil-trash'),
];
@endphp
<script type="application/json" id="stockInRequestFormConfig">@json($stockInRequestFormConfig)</script>
@vite(['resources/js/pages/stock-in-request-form.js'])
@if(!$isEdit)
@include('stock-request.partials.excel-import-script', ['importUrl' => route('stock-in-requests.import')])
@endif
@endpush
