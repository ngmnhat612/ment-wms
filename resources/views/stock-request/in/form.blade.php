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
        <a href="{{ $isEdit ? route('stock-in-requests.show', $stockInRequest->id) : route('stock-requests.index') }}" class="btn btn-outline-secondary">
            Quay lại
        </a>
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
                <button type="button" class="btn btn-sm btn-primary" onclick="addRow()" title="Thêm dòng" aria-label="Thêm dòng">
                    <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
                </button>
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
                            $rows = collect();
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
                            $quantity = isset($row['quantity']) ? $row['quantity'] + 0 : '';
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
                                <button type="button" class="btn btn-sm btn-outline-danger"
                                    onclick="removeRow(this)" title="Xóa dòng" aria-label="Xóa dòng">
                                    <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
                                </button>
                            </td>
                        </tr>
                        @endforeach

                    </tbody>
                </table>
            </div>

            <div id="emptyDetail" class="text-center text-body-secondary py-5 d-none">
                <svg class="icon icon-3xl d-block mx-auto mb-2 opacity-25">
                    <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list-rich') }}"></use>
                </svg>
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
<script>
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
@endphp
const EMPLOYEES = @json($employeesForJs);
const PRODUCTS = @json($productsForJs);

let rowIndex = <?php echo $rows->count(); ?>;
let submitting = false;

function findEmployeeByLabel(label) {
    return EMPLOYEES.find(e => `${e.code} - ${e.name}` === label);
}

function onRequesterInput(input) {
    const tr = input.closest('tr');
    const hidden = tr.querySelector('.requester-id-hidden');
    const e = findEmployeeByLabel(input.value.trim());

    if (e) {
        hidden.value = e.id;
        input.classList.remove('is-invalid');
    } else {
        hidden.value = '';
        input.classList.toggle('is-invalid', input.value.trim() !== '');
    }
}
function onQcEmployeeInput(input) {
    const tr = input.closest('tr');
    const hidden = tr.querySelector('.qc-employee-id-hidden');
    const e = findEmployeeByLabel(input.value.trim());

    if (e) {
        hidden.value = e.id;
        input.classList.remove('is-invalid');
    } else {
        hidden.value = '';
        input.classList.toggle('is-invalid', input.value.trim() !== '');
    }
}

function findProductByCode(code) {
    return PRODUCTS.find(p => p.code === code);
}

function setProductFieldsFromProduct(tr, product) {
    const nameInput = tr.querySelector('.product-name-input');
    const specInput = tr.querySelector('.product-spec-input');
    const uomInput  = tr.querySelector('.uom-name-input');

    nameInput.value = product ? product.name : '';
    specInput.value = product ? product.specification : '';
    uomInput.value  = product ? product.uom_name : '';

    [nameInput, specInput, uomInput].forEach(el => el.setAttribute('readonly', 'readonly'));
}

function unlockProductFields(tr) {
    const nameInput = tr.querySelector('.product-name-input');
    const specInput = tr.querySelector('.product-spec-input');
    const uomInput  = tr.querySelector('.uom-name-input');

    [nameInput, specInput, uomInput].forEach(el => el.removeAttribute('readonly'));
}

function clearProductFields(tr) {
    const nameInput = tr.querySelector('.product-name-input');
    const specInput = tr.querySelector('.product-spec-input');
    const uomInput  = tr.querySelector('.uom-name-input');

    nameInput.value = '';
    specInput.value = '';
    uomInput.value  = '';

    unlockProductFields(tr);
}

function onProductCodeInput(input) {
    const tr = input.closest('tr');
    const newCodeInput = tr.querySelector('.new-product-code-input');
    const code = input.value.trim();
    const hasValue = code !== '';

    if (hasValue) {
        newCodeInput.value = '';
        newCodeInput.setAttribute('readonly', 'readonly');

        setProductFieldsFromProduct(tr, findProductByCode(code));
    } else {
        newCodeInput.removeAttribute('readonly');
        clearProductFields(tr);
    }
}

function initProductRow(input) {
    const tr = input.closest('tr');
    const code = input.value.trim();

    if (code !== '') {
        setProductFieldsFromProduct(tr, findProductByCode(code));
    } else {
        unlockProductFields(tr);
    }
}

function onNewProductCodeInput(input) {
    if (typeof sanitizeCodeInput === 'function') {
        sanitizeCodeInput(input);
    } else {
        input.value = input.value.toUpperCase();
    }

    const tr = input.closest('tr');
    const productCodeInput = tr.querySelector('.product-code-input');

    if (productCodeInput.value.trim() !== '') {
        return;
    }

    const wasEmpty = input.dataset.wasEmpty !== 'false';
    const isEmptyNow = input.value.trim() === '';

    if (wasEmpty && !isEmptyNow) {
        clearProductFields(tr);
    }

    input.dataset.wasEmpty = isEmptyNow ? 'true' : 'false';
}

function rowTemplate(i) {
    return `
<tr>
  <th scope="row" class="text-center">${i + 1}</th>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][reference_no]" maxlength="100" placeholder="Nhập">
  </td>
  <td>
    <input type="date" class="form-control form-control-sm" name="details[${i}][received_date]" required>
  </td>
  <td>
    <input type="text" class="form-control form-control-sm product-code-input" list="productDatalist" name="details[${i}][product_code]" maxlength="50" placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onProductCodeInput(this)">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm input-code new-product-code-input" name="details[${i}][new_product_code]" maxlength="50" placeholder="Nhập" oninput="onNewProductCodeInput(this)">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm product-name-input" name="details[${i}][product_name]" maxlength="200" placeholder="Nhập" required>
  </td>
  <td>
    <input type="text" class="form-control form-control-sm product-spec-input" name="details[${i}][product_specification]" maxlength="500" placeholder="Nhập">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm uom-name-input" list="uomDatalist" name="details[${i}][uom_name]" maxlength="50" placeholder="Nhập hoặc chọn" autocomplete="off" required>
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][brand_name]" maxlength="200" placeholder="Nhập">
  </td>
  <td>
    <input type="number" class="form-control form-control-sm text-end" name="details[${i}][quantity]" min="0" step="1" required placeholder="0">
  </td>
  <td>
    <input type="number" class="form-control form-control-sm" name="details[${i}][lot_number]" min="1" step="1" placeholder="Nhập">
  </td>
  <td>
    <input type="date" class="form-control form-control-sm" name="details[${i}][qc_date]">
  </td>
  <td>
    <input type="hidden" name="details[${i}][qc_employee_id]" class="qc-employee-id-hidden" value="">
    <input type="text" class="form-control form-control-sm qc-employee-input" list="employeeDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onQcEmployeeInput(this)">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][qc_result]" maxlength="100" placeholder="Nhập">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][solution]" maxlength="500" placeholder="Nhập">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][note]" placeholder="Nhập" maxlength="500">
  </td>
  <td>
    <input type="hidden" name="details[${i}][requester_id]" class="requester-id-hidden" value="">
    <input type="text" class="form-control form-control-sm requester-input" list="employeeDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onRequesterInput(this)">
  </td>
  <td class="text-center">
    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)" title="Xóa dòng" aria-label="Xóa dòng">
      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
    </button>
  </td>
</tr>`;
}

function addRow() {
    document.getElementById('detailBody').insertAdjacentHTML('beforeend', rowTemplate(rowIndex++));
    syncRowNumbers();
    toggleEmptyState();
}

function removeRow(btn) {
    btn.closest('tr').remove();
    syncRowNumbers();
    toggleEmptyState();
}

function syncRowNumbers() {
    document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
        tr.cells[0].textContent = i + 1;
    });
}

function toggleEmptyState() {
    const rows = document.querySelectorAll('#detailBody tr').length;
    document.getElementById('emptyDetail').classList.toggle('d-none', rows > 0);
    document.getElementById('rowCount').textContent = rows;
}

document.getElementById('stockInRequestForm').addEventListener('submit', function(e) {
    if (submitting) {
        e.preventDefault();
        return;
    }
    submitting = true;

    this.querySelectorAll('button[type="submit"]').forEach(function (btn) {
        btn.disabled = true;
        const spinner = btn.querySelector('.spinner-border');
        const icon    = btn.querySelector('.submit-icon');
        const label   = btn.querySelector('.submit-label');
        if (spinner) spinner.classList.remove('d-none');
        if (icon) icon.classList.add('d-none');
        if (label) label.textContent = 'Đang lưu...';
    });
});

document.addEventListener('DOMContentLoaded', () => {
    toggleEmptyState();

    document.querySelectorAll('.product-code-input').forEach(initProductRow);

    <?php if ($rows->count() === 0): ?>
    addRow();
    <?php endif; ?>
});
</script>
@if(!$isEdit)
@include('stock-request.partials.excel-import-script', ['importUrl' => route('stock-in-requests.import')])
@endif
@endpush