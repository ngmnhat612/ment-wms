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
        <a href="{{ $isEdit ? route('stock-out-requests.show', $stockOutRequest->id) : route('stock-requests.index') }}" class="btn btn-outline-secondary">
            Quay lại
        </a>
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
                            $rows = collect();
                        }
@endphp

                        @foreach($rows as $i => $row)
                        @php
                        if (is_array($row)) {
                            $issueDate = $row['issue_date'] ?? '';
                            $productCode = $row['product_code'] ?? '';
                            $productName = $row['product_name'] ?? '';
                            $quantity = isset($row['quantity']) ? $row['quantity'] + 0 : '';
                            $uomName = $row['uom_name'] ?? '';
                            $actualQty = isset($row['actual_qty']) ? $row['actual_qty'] + 0 : '';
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
<script>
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
@endphp
const EMPLOYEES = @json($employeesForJs);
const PRODUCTS = @json($productsForJs);
const STOCK_LOTS_URL_BASE = "{{ route('stock-out-requests.stock-lots', ['product' => '__PRODUCT_ID__']) }}";

const TRACKING_LOT = 1;
const TRACKING_LOT_AND_SERIAL = 2;

let rowIndex = <?php echo $rows->count(); ?>;
let submitting = false;

const rawStockCache = {};

async function fetchStockRows(productId) {
    if (!productId) return [];
    if (rawStockCache[productId]) return rawStockCache[productId];

    try {
        const url = STOCK_LOTS_URL_BASE.replace('__PRODUCT_ID__', productId);
        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
        rawStockCache[productId] = res.ok ? await res.json() : [];
    } catch (e) {
        rawStockCache[productId] = [];
    }
    return rawStockCache[productId];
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
    });
}

function findEmployeeByLabel(label) {
    return EMPLOYEES.find(e => `${e.code} - ${e.name}` === label);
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

function findProductByCode(code) {
    return PRODUCTS.find(p => p.code === code);
}

function findProductByLabel(label) {
    return PRODUCTS.find(p => `${p.code} - ${p.name}` === label || p.code === label);
}

async function loadLotsForRow(tr, productId) {
    const dl = tr.querySelector('.lot-datalist');
    const lotInput = tr.querySelector('.lot-input');
    const lotHidden = tr.querySelector('.lot-id-hidden');
    if (!dl || !lotInput) return null;

    const previousLabel = lotInput.value.trim();
    dl.innerHTML = '';

    if (!productId) {
        lotInput.placeholder = 'Nhập';
        if (lotHidden) lotHidden.value = '';
        return null;
    }

    lotInput.placeholder = 'Nhập hoặc chọn';

    const rows = await fetchStockRows(productId);

    const availableByLot = {};
    const seenLocLot = new Set();
    rows.forEach(row => {
        if (!row.lot_id) return;
        const key = `${row.location_id ?? 'null'}:${row.lot_id}`;
        if (seenLocLot.has(key)) return;
        seenLocLot.add(key);

        availableByLot[row.lot_id] = (availableByLot[row.lot_id] || 0) + (Number(row.available_qty) || 0);
    });

    const seenLots = new Set();
    const uniqueLots = rows.filter(row => {
        if (!row.lot_id || seenLots.has(row.lot_id)) return false;
        seenLots.add(row.lot_id);
        return true;
    });

    const formatShortDate = (ymd) => {
        if (!ymd || typeof ymd !== 'string') return '';
        const [y, m, d] = ymd.split('-');
        return (y && m && d) ? `${d}/${m}/${y.slice(-2)}` : '';
    };

    uniqueLots.forEach(row => {
        const avail = availableByLot[row.lot_id] || 0;
        const opt = document.createElement('option');
        const rotation = Number(row.stock_rotation) || 1;
        let display = String(row.lot_number);

        if (rotation === 1 && row.received_date) {
            display = `${row.lot_number} (Nhập ${formatShortDate(row.received_date)})`;
        } else if (rotation === 2 && row.expiry_date) {
            display = `${row.lot_number} (Hạn ${formatShortDate(row.expiry_date)})`;
        }

        opt.value = display;
        opt.textContent = `Còn ${avail.toLocaleString('vi-VN', { maximumFractionDigits: 3 })}`;
        opt.dataset.id = row.lot_id;
        opt.dataset.label = row.lot_number;
        dl.appendChild(opt);
    });

    if (previousLabel) {
        const matched = uniqueLots.find(row => String(row.lot_number) === previousLabel);
        if (lotHidden) lotHidden.value = matched ? matched.lot_id : '';
        return matched ? matched.lot_id : null;
    }

    if (lotHidden) lotHidden.value = '';
    return null;
}

async function loadSerialsForRow(tr, productId, lotId) {
    const ms = getSerialMs(tr);
    if (!ms) return;

    const tracking = parseInt(tr.querySelector('.product-input')?.dataset?.tracking) || TRACKING_LOT;
    if (tracking !== TRACKING_LOT_AND_SERIAL) return;

    if (!productId || !lotId) {
        ms.setOptions([]);
        return;
    }

    const rows = await fetchStockRows(productId);
    const validSerials = rows
        .filter(row => String(row.lot_id) === String(lotId) && row.serial_number)
        .map(row => row.serial_number);

    const merged = [...new Set([...ms.getValues(), ...validSerials])];
    ms.setOptions(merged);
}

async function onLotInput(input) {
    const tr = input.closest('tr');
    const lotHidden = tr.querySelector('.lot-id-hidden');
    const dl = tr.querySelector('.lot-datalist');
    const label = input.value.trim();
    const opt = dl
        ? [...dl.options].find(o => o.value === label || o.dataset.label === label)
        : null;

    const productCode = tr.querySelector('.product-code-hidden')?.value.trim() || '';
    const product = findProductByCode(productCode);

    if (opt) {
        if (lotHidden) lotHidden.value = opt.dataset.id;
        input.classList.remove('is-invalid');
        input.value = opt.dataset.label;
    } else {
        if (lotHidden) lotHidden.value = '';
    }

    const tracking = parseInt(tr.querySelector('.product-input')?.dataset?.tracking) || TRACKING_LOT;
    if (tracking === TRACKING_LOT_AND_SERIAL) {
        const hasLot = !!(lotHidden?.value);
        setupSerialMs(tr, {
            disabled: !hasLot,
            placeholder: hasLot ? 'Chọn sê-ri' : '-'
        })?.clear();
        bindSerialMsEvents(tr);
        await loadSerialsForRow(tr, product?.id || null, lotHidden?.value || null);
    }
}

function applyTracking(tr, product, preserveSerials = false) {
    const productInput = tr.querySelector('.product-input');
    const actualInput = tr.querySelector('.actual-qty-input');
    const tracking = product ? (parseInt(product.tracking_type) || TRACKING_LOT) : TRACKING_LOT;

    if (productInput) productInput.dataset.tracking = tracking;

    const hasLot = !!tr.querySelector('.lot-id-hidden')?.value;

    if (tracking === TRACKING_LOT_AND_SERIAL) {
        setupSerialMs(tr, {
            disabled: !hasLot,
            placeholder: hasLot ? 'Chọn sê-ri' : '-'
        });
        if (!preserveSerials && !hasLot) {
            getSerialMs(tr)?.clear();
        }
        bindSerialMsEvents(tr);
        if (actualInput) {
            actualInput.readOnly = true;
            actualInput.classList.add('bg-body-secondary');
            actualInput.value = getSerialValues(tr).length;
        }
    } else {
        setupSerialMs(tr, { disabled: true, placeholder: '-' })?.clear();
        if (actualInput) {
            actualInput.readOnly = false;
            actualInput.classList.remove('bg-body-secondary');
        }
    }
}

async function setProductFieldsFromProduct(tr, product, preserveSelection = false) {
    const codeHidden = tr.querySelector('.product-code-hidden');
    const nameHidden = tr.querySelector('.product-name-hidden');
    const uomHidden  = tr.querySelector('.uom-name-hidden');
    const productInput = tr.querySelector('.product-input');
    const tsmtLabel  = tr.querySelector('.tskt-label');
    const uomLabel   = tr.querySelector('.uom-label');

    if (codeHidden) codeHidden.value = product ? product.code : '';
    if (nameHidden) nameHidden.value = product ? product.name : '';
    if (uomHidden)  uomHidden.value  = product ? (product.uom_name || '') : '';
    if (productInput && product) {
        productInput.value = `${product.code} - ${product.name}`;
        productInput.classList.remove('is-invalid');
    }
    if (tsmtLabel) tsmtLabel.textContent = product?.specification || '-';
    if (uomLabel)  uomLabel.textContent  = product?.uom_name || '-';

    const hiddenSerial = tr.querySelector('input[type="hidden"][name$="[serial_number]"]');
    const ms = getSerialMs(tr);
    if (hiddenSerial && hiddenSerial.value.trim() !== '' && ms && ms.getValues().length === 0) {
        const parsed = hiddenSerial.value.trim().split(/\s+/).filter(Boolean);
        ms.setOptions(parsed);
        ms.setValues(parsed);
        preserveSelection = true;
    }

    if (!preserveSelection) {
        const lotInput = tr.querySelector('.lot-input');
        const lotHidden = tr.querySelector('.lot-id-hidden');
        if (lotInput) lotInput.value = '';
        if (lotHidden) lotHidden.value = '';
        getSerialMs(tr)?.clear();
    }

    const matchedLotId = await loadLotsForRow(tr, product?.id || null);
    applyTracking(tr, product, preserveSelection);

    if (matchedLotId && product && parseInt(product.tracking_type) === TRACKING_LOT_AND_SERIAL) {
        await loadSerialsForRow(tr, product.id, matchedLotId);
        setupSerialMs(tr, { disabled: false, placeholder: 'Chọn sê-ri' });
        bindSerialMsEvents(tr);
        syncActualQtyFromSerial(tr);
    }
}

function clearProductFields(tr, input) {
    tr.querySelector('.product-code-hidden').value = '';
    tr.querySelector('.product-name-hidden').value = '';
    tr.querySelector('.uom-name-hidden').value = '';
    tr.querySelector('.tskt-label').textContent = '-';
    tr.querySelector('.uom-label').textContent = '-';

    if (input) {
        delete input.dataset.tracking;
        input.classList.toggle('is-invalid', input.value.trim() !== '');
    }

    loadLotsForRow(tr, null);
    applyTracking(tr, null, false);
}

function onProductInput(input) {
    const tr = input.closest('tr');
    const product = findProductByLabel(input.value.trim());

    if (product) {
        setProductFieldsFromProduct(tr, product, false);
    } else {
        clearProductFields(tr, input);
    }
}

async function initProductRow(input) {
    const tr = input.closest('tr');
    const product = findProductByLabel(input.value.trim())
        || findProductByCode(tr.querySelector('.product-code-hidden')?.value.trim() || '');

    if (product) {
        await setProductFieldsFromProduct(tr, product, true);
    } else {
        applyTracking(tr, null, false);
    }
}

function rowTemplate(i) {
    return `
<tr>
  <th scope="row" class="text-center">${i + 1}</th>
  <td>
    <input type="date" class="form-control form-control-sm" name="details[${i}][issue_date]">
  </td>
  <td>
    <input type="hidden" name="details[${i}][product_code]" class="product-code-hidden" value="">
    <input type="hidden" name="details[${i}][product_name]" class="product-name-hidden" value="">
    <input type="text" class="form-control form-control-sm product-input" list="productDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onProductInput(this)" required>
  </td>
  <td>
    <span class="tskt-label text-body-secondary small">-</span>
  </td>
  <td>
    <input type="hidden" name="details[${i}][uom_name]" class="uom-name-hidden" value="">
    <span class="uom-label text-body-secondary small">-</span>
  </td>
  <td>
    <input type="number" class="form-control form-control-sm text-end" name="details[${i}][quantity]" min="0" step="1" required placeholder="0">
  </td>
  <td>
    <input type="number" class="form-control form-control-sm text-end actual-qty-input" name="details[${i}][actual_qty]" min="0" step="1" placeholder="0">
  </td>
  <td>
    <input type="hidden" name="details[${i}][receiver_id]" class="receiver-id-hidden" value="">
    <input type="text" class="form-control form-control-sm receiver-input" list="employeeDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onReceiverInput(this)">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm sn-code-input" list="snDatalist" name="details[${i}][sn_code]" maxlength="50" placeholder="Nhập hoặc chọn" autocomplete="off">
  </td>
  <td>
    <input type="hidden" class="lot-id-hidden" value="">
    <input type="text" class="form-control form-control-sm lot-input" name="details[${i}][lot_number]"
           list="lotDatalist-${i}" placeholder="Nhập" autocomplete="off" oninput="onLotInput(this)" required>
    <datalist id="lotDatalist-${i}" class="lot-datalist"></datalist>
  </td>
  <td>
    <div class="serial-multi-select" id="serialMs-${i}"
         data-wms-multi-select
         data-wms-sm="true"
         data-wms-allow-create="false"
         data-wms-name="details[${i}][serial_number]"
         data-wms-separator=" "
         data-wms-placeholder="-"
         data-wms-disabled="true"></div>
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][note]" placeholder="Nhập" maxlength="500">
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
    const newRow = document.getElementById('detailBody').lastElementChild;
    if (newRow) {
        setupSerialMs(newRow, { disabled: true, placeholder: '-' });
        bindSerialMsEvents(newRow);
    }
    syncRowNumbers();
    toggleEmptyState();
}

function removeRow(btn) {
    const tr = btn.closest('tr');
    getSerialMs(tr)?.dispose();
    tr.remove();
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

document.getElementById('stockOutRequestForm').addEventListener('submit', function(e) {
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

    document.querySelectorAll('.product-input').forEach(input => {
        initProductRow(input);
    });

    <?php if ($rows->count() === 0): ?>
    addRow();
    <?php endif; ?>
});
</script>
@if(!$isEdit)
@include('stock-request.partials.excel-import-script', ['importUrl' => route('stock-out-requests.import')])
@endif
@endpush
