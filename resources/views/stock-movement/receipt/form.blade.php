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
        <a href="{{ $isEdit ? route('receipts.show', $receipt->id) : route('stock-movements.index') }}" class="btn btn-outline-secondary">
            Quay lại
        </a>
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

                @error('stock_in_request_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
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
            <button type="button" class="btn btn-sm btn-primary" onclick="addRow()" title="Thêm dòng" aria-label="Thêm dòng">
                <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
            </button>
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
                            $rows = collect();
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
                            $expectedQty = isset($lineRow['expected_qty']) ? $lineRow['expected_qty'] + 0 : '';
                            $actualQty = isset($lineRow['actual_qty']) ? $lineRow['actual_qty'] + 0 : '';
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
<script>
const PRODUCTS = @json($productsJson);
const LOCATIONS = @json($locationsJson ?? []);
const EMPLOYEES = @json($employeesJson ?? []);
const SNS = @json($snsJson ?? []);

const TRACKING_LOT = 1;
const TRACKING_LOT_AND_SERIAL = 2;

let rowIndex = <?php echo $rows->count(); ?>;
let submitting = false;

function countSerials(str) {
    return (str || '').trim().split(/\s+/).filter(Boolean).length;
}

function applyTracking(tr, tracking) {
    const lotInput = tr.querySelector('.lot-input');
    const msEl = tr.querySelector('.serial-multi-select');
    const actualInput = tr.querySelector('.actual-qty-input');
    if (!lotInput || !msEl) return;

    lotInput.classList.remove('is-invalid');
    msEl.classList.remove('is-invalid');

    lotInput.placeholder = 'Tự động';

    switch (tracking) {
        case TRACKING_LOT:

            setupSerialMs(tr, { disabled: true, placeholder: '-' })?.clear();
            if (actualInput) {
                actualInput.readOnly = false;
                actualInput.classList.remove('bg-body-secondary');
            }
            break;

        case TRACKING_LOT_AND_SERIAL:

            setupSerialMs(tr, { disabled: false, placeholder: 'Nhập mã, nhấn Enter/Space' });
            bindSerialMsEvents(tr);
            if (actualInput) {
                actualInput.readOnly = true;
                actualInput.classList.add('bg-body-secondary');
                actualInput.value = getSerialValues(tr).length;
            }
            break;
    }
}

function findProductByLabel(label) {
    return PRODUCTS.find(p => `${p.code} - ${p.name}` === label);
}
function findLocationByLabel(label) {
    return LOCATIONS.find(l => l.code === label || `${l.code}${l.name ? ' - ' + l.name : ''}` === label);
}
function findEmployeeByLabel(label) {
    return EMPLOYEES.find(e => `${e.code} - ${e.name}` === label);
}

function formatLocationLabel(l) {
    return `${l.code}${l.name ? ' - ' + l.name : ''}`;
}

function renderLocationsForRow(tr, suggestedLocationId = null) {
    const dl = tr.querySelector('.location-datalist');
    if (!dl) return;
    dl.innerHTML = '';

    const suggestedId = suggestedLocationId ? String(suggestedLocationId) : null;
    const ordered = suggestedId
        ? [
            ...LOCATIONS.filter(l => String(l.id) === suggestedId),
            ...LOCATIONS.filter(l => String(l.id) !== suggestedId),
        ]
        : LOCATIONS;

    ordered.forEach(l => {
        const label = formatLocationLabel(l);
        const isSuggested = suggestedId && String(l.id) === suggestedId;
        const opt = document.createElement('option');
        opt.value = isSuggested ? `${label} (Gợi ý)` : label;
        opt.dataset.id = l.id;
        opt.dataset.label = label;
        dl.appendChild(opt);
    });
}

function onProductInput(input) {
    const tr = input.closest('tr');
    const hidden = tr.querySelector('.product-id-hidden');
    const p = findProductByLabel(input.value.trim());

    if (p) {
        hidden.value = p.id;
        input.classList.remove('is-invalid');
        input.dataset.tracking = p.tracking;

        tr.querySelector('.uom-label').textContent = p.uom || '-';
        tr.querySelector('.uom-hidden').value = p.uom_id || '';
        tr.querySelector('.tskt-hidden').value = p.specification ?? '';
        tr.querySelector('.tskt-label').textContent = p.specification || '-';

        applyTracking(tr, parseInt(p.tracking) || TRACKING_LOT);
        renderLocationsForRow(tr, p.suggested_location_id || null);
    } else {
        hidden.value = '';
        delete input.dataset.tracking;
        input.classList.toggle('is-invalid', input.value.trim() !== '');
        tr.querySelector('.uom-label').textContent = '-';
        tr.querySelector('.uom-hidden').value = '';
        tr.querySelector('.tskt-hidden').value = '';
        tr.querySelector('.tskt-label').textContent = '-';
        renderLocationsForRow(tr, null);
    }
}

function onLocationInput(input) {
    const tr = input.closest('tr');
    const hidden = tr.querySelector('.location-id-hidden');
    const label = input.value.trim();
    const dl = tr.querySelector('.location-datalist');
    const opt = dl
        ? [...dl.options].find(o => o.value === label || o.dataset.label === label)
        : null;
    const l = opt
        ? LOCATIONS.find(item => String(item.id) === String(opt.dataset.id))
        : findLocationByLabel(label);

    if (l) {
        hidden.value = l.id;
        input.classList.remove('is-invalid');
        if (opt && opt.dataset.label && input.value !== opt.dataset.label) {
            input.value = opt.dataset.label;
        }
    } else {
        hidden.value = '';
        input.classList.toggle('is-invalid', label !== '');
    }
}

function onReceiverInput(input) {
    const tr = input.closest('tr');
    const hidden = tr.querySelector('.receiver-id-hidden');
    const e = findEmployeeByLabel(input.value.trim());

    if (e) {
        hidden.value = e.id;
        input.classList.remove('is-invalid');
    } else {
        hidden.value = '';
        input.classList.toggle('is-invalid', input.value.trim() !== '');
    }
}

function getSerialMs(tr) {
    const el = tr.querySelector('.serial-multi-select');
    return el ? window.WmsMultiSelect?.getOrCreateInstance(el) : null;
}

function getSerialValues(tr) {
    const ms = getSerialMs(tr);
    return ms ? ms.getValues() : [];
}

function setupSerialMs(tr, { disabled, placeholder }) {
    const ms = getSerialMs(tr);
    if (!ms) return null;
    return ms.setDisabled(disabled, placeholder);
}

function syncActualQtyFromSerial(tr) {
    const actualInput = tr.querySelector('.actual-qty-input');
    const productInput = tr.querySelector('.product-input');
    const tracking = parseInt(productInput?.dataset?.tracking) || TRACKING_LOT;
    if (tracking === TRACKING_LOT_AND_SERIAL && actualInput) {
        actualInput.value = getSerialValues(tr).length;
    }
}

function bindSerialMsEvents(tr) {
    const el = tr.querySelector('.serial-multi-select');
    if (!el || el.dataset.msBound === '1') return;
    el.dataset.msBound = '1';

    el.addEventListener('change.wms.multi-select', () => {
        syncActualQtyFromSerial(tr);
        clearFieldError(el);
    });
}

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function rowTemplate(i) {
    const snOptions = SNS.map(s => {
        const label = s.name ? `${s.code} - ${s.name}` : s.code;
        return `<option value="${s.id}">${escapeHtml(label)}</option>`;
    }).join('');

    return `
<tr>
  <input type="hidden" name="lines[${i}][expiry_date]" class="expiry-date-hidden" value="">
  <th scope="row" class="row-number text-center">${i + 1}</th>
  <td>
    <input type="hidden" name="lines[${i}][product_id]" class="product-id-hidden" value="">
    <input type="text" class="form-control form-control-sm product-input" list="productDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onProductInput(this)" required>
  </td>
<td>
  <input type="hidden" name="lines[${i}][tskt]" class="tskt-hidden" value="">
  <span class="tskt-label text-body-secondary small">-</span>
</td>
  <td>
    <input type="hidden" name="lines[${i}][uom_id]" class="uom-hidden" value="">
    <span class="uom-label text-body-secondary small">-</span>
  </td>
  <td>
    <input type="number" class="form-control form-control-sm text-end" name="lines[${i}][expected_qty]"
           min="0" step="1" required placeholder="0" oninput="updateTotals()">
  </td>
  <td>
    <input type="number" class="form-control form-control-sm text-end actual-qty-input" name="lines[${i}][actual_qty]"
           min="0" step="1" placeholder="0">
  </td>
  <td>
    <input type="hidden" name="lines[${i}][location_id]" class="location-id-hidden" value="">
    <input type="text" class="form-control form-control-sm location-input" list="locationDatalist-${i}"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onLocationInput(this)" required>
    <datalist id="locationDatalist-${i}" class="location-datalist"></datalist>
  </td>
  <td>
    <input type="hidden" name="lines[${i}][receiver_id]" class="receiver-id-hidden" value="">
    <input type="text" class="form-control form-control-sm receiver-input" list="employeeDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onReceiverInput(this)" required>
  </td>
  <td>
    <select class="form-select form-select-sm" name="lines[${i}][sn_id]"
            data-wms-autocomplete
            data-wms-cleaner="true"
            data-wms-placeholder="Nhập hoặc chọn">
      <option value="">- Chọn -</option>
      ${snOptions}
    </select>
  </td>
  <td>
    <input type="hidden" name="lines[${i}][old_lot_id]" class="old-lot-id-hidden" value="">
    <input type="number" class="form-control form-control-sm lot-input"
        name="lines[${i}][lot_number]" placeholder="Tự động" min="1" step="1"
        oninput="clearFieldError(this)">
  </td>
<td>
    <div class="serial-multi-select" id="serialMs-${i}"
        data-wms-multi-select
        data-wms-sm="true"
        data-wms-allow-create="true"
        data-wms-name="lines[${i}][serial_numbers]"
        data-wms-separator=" "
        data-wms-placeholder="-"
        data-wms-disabled="true">
    </div>
</td>
  <td>
    <input type="text" class="form-control form-control-sm" name="lines[${i}][sub_warehouse]" maxlength="50" placeholder="Nhập">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="lines[${i}][note]" placeholder="Nhập" maxlength="500">
  </td>
  <td class="text-end pe-3">
    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)" title="Xóa dòng">
      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
    </button>
  </td>
</tr>`;
}

function addRow() {
    document.getElementById('detailBody').insertAdjacentHTML('beforeend', rowTemplate(rowIndex++));
    const newRow = document.getElementById('detailBody').lastElementChild;
    if (newRow) {
        renderLocationsForRow(newRow, null);
        setupSerialMs(newRow, { disabled: true, placeholder: '-' });
        bindSerialMsEvents(newRow);
    }
    syncRowNumbers();
    toggleEmptyState();
    updateTotals();
}

function removeRow(btn) {
    const tr = btn.closest('tr');
    getSerialMs(tr)?.dispose();
    tr.remove();
    syncRowNumbers();
    toggleEmptyState();
    updateTotals();
}

function syncRowNumbers() {
    document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
        tr.querySelector('.row-number').textContent = i + 1;
    });
}

function toggleEmptyState() {
    const rows = document.querySelectorAll('#detailBody tr').length;
    document.getElementById('emptyDetail').classList.toggle('d-none', rows > 0);
    document.getElementById('rowCount').textContent = rows;
}

function updateTotals() {
    const el = document.getElementById('totalExpected');
    if (!el) return;
    let total = 0;
    document.querySelectorAll('input[name$="[expected_qty]"]').forEach(inp => total += parseFloat(inp.value) || 0);
    el.textContent = total.toLocaleString('vi-VN', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 3
    });
}

function clearFieldError(input) {
    input.classList.remove('is-invalid');
    if (!document.querySelector('.lot-input.is-invalid, .serial-multi-select.is-invalid')) {
        document.getElementById('lotSerialAlertContainer').innerHTML = '';
    }
}

function validateLotSerial() {
    const errors = [];

    document.querySelectorAll('#detailBody tr').forEach(tr => {
        const lotInput = tr.querySelector('.lot-input');
        const msEl = tr.querySelector('.serial-multi-select');
        [lotInput, msEl].forEach(el => el?.classList.remove('is-invalid'));
    });

    document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
        const productInput = tr.querySelector('.product-input');
        const tracking = parseInt(productInput?.dataset?.tracking) || TRACKING_LOT;
        if (tracking !== TRACKING_LOT_AND_SERIAL) return;

        const msEl = tr.querySelector('.serial-multi-select');
        const serials = getSerialValues(tr);

        if (serials.length === 0) {
            msEl?.classList.add('is-invalid');
            errors.push(`Dòng ${i+1}: Hàng theo <strong>Lô+Sê-ri</strong> - chưa nhập Mã Serial.`);
            return;
        }

        const seenInRow = new Set();
        for (const s of serials) {
            if (seenInRow.has(s)) {
                msEl?.classList.add('is-invalid');
                errors.push(`Dòng ${i+1}: Mã Serial <strong>"${s}"</strong> bị lặp lại trong cùng dòng.`);
                break;
            }
            seenInRow.add(s);
        }
    });

    const serialMap = {}; 
    document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
        const productId = tr.querySelector('.product-id-hidden')?.value;
        const msEl = tr.querySelector('.serial-multi-select');
        const serials = getSerialValues(tr);
        if (!productId) return;

        serials.forEach(serialVal => {
            if (!serialMap[productId]) serialMap[productId] = {};
            if (serialMap[productId][serialVal] !== undefined) {
                msEl?.classList.add('is-invalid');
                const firstRow = serialMap[productId][serialVal] + 1;
                errors.push(
                    `Dòng ${i+1}: Số Serial <strong>"${serialVal}"</strong> đã nhập ở dòng ${firstRow} (cùng sản phẩm).`
                );
            } else {
                serialMap[productId][serialVal] = i;
            }
        });
    });

    const lotNumberMap = {}; 
    document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
        const lotInput = tr.querySelector('.lot-input');
        const lotVal = lotInput?.value.trim();
        const productId = tr.querySelector('.product-id-hidden')?.value;
        if (!lotVal || !productId) return; 

        if (!lotNumberMap[productId]) lotNumberMap[productId] = {};

        if (lotNumberMap[productId][lotVal] !== undefined) {
            lotInput.classList.add('is-invalid');
            const firstRow = lotNumberMap[productId][lotVal] + 1;
            errors.push(`Dòng ${i+1}: Số Lô <strong>"${lotVal}"</strong> đã dùng ở dòng ${firstRow} (cùng vật tư).`);
        } else {
            lotNumberMap[productId][lotVal] = i;
        }
    });

    return errors;
}

document.getElementById('receiptForm').addEventListener('submit', function(e) {
    const errors = validateLotSerial();
    if (errors.length) {
        e.preventDefault();
        const container = document.getElementById('lotSerialAlertContainer');
        renderAlertList(container, 'Vui lòng kiểm tra lại thông tin:', errors);
        container.scrollIntoView({
            behavior: 'smooth',
            block: 'nearest'
        });
        document.querySelector('.lot-input.is-invalid, .serial-multi-select.is-invalid .wms-ms-search')?.focus();
        return; 
    }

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
    document.querySelectorAll('#detailBody tr').forEach(tr => {
        const productInput = tr.querySelector('.product-input');
        if (productInput?.value) {
            onProductInput(productInput);
        } else {
            renderLocationsForRow(tr, null);
        }

        const msEl = tr.querySelector('.serial-multi-select');
        if (msEl) {
            const tracking = parseInt(productInput?.dataset?.tracking) || TRACKING_LOT;
            setupSerialMs(tr, {
                disabled: tracking === TRACKING_LOT,
                placeholder: tracking === TRACKING_LOT ? '-' : 'Nhập mã, nhấn Enter/Space'
            });
            bindSerialMsEvents(tr);
        }
    });

    toggleEmptyState();
    updateTotals();

    <?php if ($rows->count() === 0): ?>
    addRow();
    <?php endif; ?>
});

(function () {
    const input  = document.getElementById('stock_in_request_code');
    const hidden = document.getElementById('stock_in_request_id');
    const list   = document.getElementById('stockInRequestList');

    function syncHiddenId() {
        const val = input.value.trim();
        const match = [...list.options].find(o => o.value === val);
        hidden.value = match ? match.dataset.id : '';
    }

    input.addEventListener('input', syncHiddenId);

    syncHiddenId();
})();
</script>
@endpush