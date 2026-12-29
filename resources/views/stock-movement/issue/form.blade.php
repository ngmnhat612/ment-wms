@extends('layouts.app')

@section('title', (isset($issue) ? 'Chỉnh sửa phiếu xuất' : 'Thêm phiếu xuất'))

@section('breadcrumb')
<li class="breadcrumb-item">Nghiệp vụ kho</li>
<li class="breadcrumb-item"><a href="{{ route('stock-movements.index') }}">Nhập/Xuất</a></li>
@if(isset($issue))
<li class="breadcrumb-item"><a href="{{ route('issues.show', $issue->id) }}">{{ $issue->code }}</a></li>
<li class="breadcrumb-item active">Chỉnh sửa</li>
@else
<li class="breadcrumb-item active">Thêm phiếu xuất</li>
@endif
@endsection

@section('content')

@php
$isEdit = isset($issue);
$action = $isEdit ? route('issues.update', $issue->id) : route('issues.store');
@endphp

<x-ui.page-header :title="$isEdit ? 'Chỉnh sửa' : 'Thêm phiếu xuất'">
    <x-slot:actions>
        <a href="{{ $isEdit ? route('issues.show', $issue->id) : route('stock-movements.index') }}" class="btn btn-outline-secondary">
            Quay lại
        </a>
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ $action }}" id="issueForm">
    <x-ui.form-errors class="mb-3" />
    @csrf
    @if($isEdit)
        @method('PUT')
        <input type="hidden" name="lock_version" value="{{ old('lock_version', $issue->lock_version) }}">
    @else
        <x-ui.submission-token />
    @endif

    <x-ui.section-card title="Thông tin phiếu" class="mb-3">
        <div class="row g-3">

            <input type="hidden" name="warehouse_id" value="{{ old('warehouse_id', $issue->warehouse_id ?? $prefillRequest->warehouse_id ?? optional($warehouses->first())->id) }}">

            <div class="col-md-3">
                <x-ui.form-field name="code" label="Mã phiếu" class="input-code" :value="$issue->code ?? ''"
                    placeholder="Tự động" maxlength="50" :readonly="$isEdit" />
            </div>

            <div class="col-md-3">
                <label class="form-label fw-medium">Phiếu liên kết</label>
                <input type="text"
                    class="form-control @error('stock_out_request_id') is-invalid @enderror"
                    id="stock_out_request_code"
                    list="stockOutRequestList"
                    placeholder="Nhập hoặc chọn"
                    autocomplete="off"
                    value="{{ old('stock_out_request_code', ($issue->stockOutRequest->code ?? $prefillRequest->code ?? '')) }}"
                    {{ ($isEdit && isset($issue->stock_out_request_id)) || isset($prefillRequest) ? 'readonly' : '' }}>

                <datalist id="stockOutRequestList">
                    @foreach($stockOutRequests ?? [] as $request)
                        <option data-id="{{ $request->id }}" value="{{ $request->code }}"></option>
                    @endforeach
                </datalist>

                <input type="hidden" name="stock_out_request_id" id="stock_out_request_id"
                    value="{{ old('stock_out_request_id', $issue->stock_out_request_id ?? $prefillRequest->id ?? '') }}">

                @error('stock_out_request_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="col-md-3">
                <x-ui.form-field name="issue_date" label="Ngày xuất" type="date" required
                    :value="isset($issue->issue_date) ? format_date($issue->issue_date, 'Y-m-d') : date('Y-m-d')" />
            </div>

            <div class="col-md-3">
                <x-ui.form-field name="note" label="Ghi chú" :value="$issue->note ?? ''"
                    maxlength="500" placeholder="Ghi chú" />
            </div>
        </div>
    </x-ui.section-card>

    <datalist id="productDatalist">
        @foreach($products as $p)
        <option value="{{ $p->code }} - {{ $p->name }}"></option>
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
                            <th class="col-sm">Xuất <span class="text-danger">*</span></th>
                            <th class="col-sm">Thực xuất</th>
                            <th class="col-md">Vị trí <span class="text-danger">*</span></th>
                            <th class="col-md">Người nhận <span class="text-danger">*</span></th>
                            <th class="col-md">SN</th>
                            <th class="col-sm">Lô <span class="text-danger">*</span></th>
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
                            $rows = $issue->lines;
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
                            $expectedQty = is_numeric($lineRow['expected_qty'] ?? null) ? $lineRow['expected_qty'] + 0 : '';
                            $actualQty = is_numeric($lineRow['actual_qty'] ?? null) ? $lineRow['actual_qty'] + 0 : '';
                            $locationId = $lineRow['location_id'] ?? '';
                            $receiverId = $lineRow['receiver_id'] ?? '';
                            $snId = $lineRow['sn_id'] ?? '';
                            $lotId = $lineRow['lot_id'] ?? '';
                            $lotNumber = $lineRow['lot_number'] ?? '';
                            $serialNumbers = $lineRow['serial_numbers'] ?? '';
                            $subWarehouse = $lineRow['sub_warehouse'] ?? '';
                            $note = $lineRow['note'] ?? '';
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
                            $lotId = $firstDetail->lot_id ?? '';
                            $lotNumber = $firstDetail->lot?->lot_number ?? '';

                            $serialNumbers = $lineRow->details->pluck('serial.serial_number')->filter()->implode(' ');
                            $subWarehouse = $firstDetail->sub_warehouse ?? '';
                            $note = $lineRow->note ?? '';
                        }

                        $selLoc = ($locations ?? collect())->firstWhere('id', (int) $locationId);
                        $selLocLabel = $selLoc ? $selLoc->code.($selLoc->name ? ' - '.$selLoc->name : '') : '';
@endphp
                        <tr>
                            <th scope="row" class="text-center">{{ $i + 1 }}</th>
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
                                <div class="available-qty-warning text-danger small d-none mt-1"></div>
                            </td>
                            <td>
                                <input type="number" class="form-control form-control-sm text-end actual-qty-input"
                                    name="lines[{{ $i }}][actual_qty]" value="{{ $actualQty }}" min="0" step="1"
                                    {{ $tracking === 2 ? 'readonly' : '' }}>
                            </td>
                            <td>
                                <input type="hidden" name="lines[{{ $i }}][location_id]"
                                    class="location-id-hidden" value="{{ $locationId }}">
                                <input type="text" class="form-control form-control-sm location-input"
                                    list="locationDatalist-{{ $i }}"
                                    value="{{ $selLocLabel }}"
                                    data-current-label="{{ $selLocLabel }}"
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
                                <input type="hidden" name="lines[{{ $i }}][lot_id]"
                                    class="lot-id-hidden" value="{{ $lotId }}">
                                <input type="text"
                                    class="form-control form-control-sm lot-input"
                                    name="lines[{{ $i }}][lot_number]" value="{{ $lotNumber }}"
                                    list="lotDatalist-{{ $i }}"
                                    data-current-label="{{ $lotNumber }}"
                                    placeholder="Chọn vị trí trước" autocomplete="off"
                                    oninput="onLotInput(this)" required>
                                <datalist id="lotDatalist-{{ $i }}" class="lot-datalist"></datalist>
                            </td>
                            <td>
                                @php
                                    $hasLotSelected = $tracking !== 1 && $lotId;
                                    $serialPlaceholder = $hasLotSelected ? 'Chọn sê-ri' : '-';
                                    $initSerials = array_values(array_filter(explode(' ', trim((string) $serialNumbers))));
@endphp
                                <div class="serial-multi-select"
                                    id="serialMs-{{ $i }}"
                                    data-wms-multi-select
                                    data-wms-sm="true"
                                    data-wms-allow-create="false"
                                    data-wms-name="lines[{{ $i }}][serial_numbers]"
                                    data-wms-separator=" "
                                    data-wms-placeholder="{{ $serialPlaceholder }}"
                                    data-wms-disabled="{{ $hasLotSelected ? 'false' : 'true' }}"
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
                                    placeholder="Ghi chú" maxlength="500">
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
        <button type="submit" id="issueSubmitBtnNew" class="btn btn-outline-primary" name="action" value="save_and_new">
            <span class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
            <span class="submit-label">Lưu &amp; Thêm mới</span>
        </button>
        @endif
        <button type="submit" id="issueSubmitBtnSave" class="btn btn-primary" name="action" value="save">
            <span class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
            <span class="submit-label">Lưu</span>
        </button>
    </div>

</form>

@endsection

@push('scripts')
<script>
const PRODUCTS = @json($productsJson);
const EMPLOYEES = @json($employeesJson ?? []);
const SNS = @json($snsJson ?? []);

const STOCK_LOCATIONS_URL_BASE = "{{ route('issues.stock-locations', ['product' => '__PRODUCT_ID__']) }}{{ $isEdit ? '?issue_id=' . $issue->id : '' }}";

const TRACKING_LOT = 1;
const TRACKING_LOT_AND_SERIAL = 2;

let rowIndex = <?php echo $rows->count(); ?>;
let submitting = false;

function countSerials(str) {
    return (str || '').trim().split(/\s+/).filter(Boolean).length;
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

function applyTracking(tr, tracking) {
    const lotInput = tr.querySelector('.lot-input');
    const msEl = tr.querySelector('.serial-multi-select');
    const actualInput = tr.querySelector('.actual-qty-input');
    if (!lotInput || !msEl) return;

    lotInput.classList.remove('is-invalid');
    msEl.classList.remove('is-invalid');

    const hasLocation = !!tr.querySelector('.location-id-hidden')?.value;
    const hasLot = !!tr.querySelector('.lot-id-hidden')?.value;

    switch (tracking) {
        case TRACKING_LOT:
            setupSerialMs(tr, { disabled: true, placeholder: '-' })?.clear();
            lotInput.placeholder = hasLocation ? 'Nhập hoặc chọn' : 'Chọn vị trí trước';
            if (actualInput) {
                actualInput.readOnly = false;
                actualInput.classList.remove('bg-body-secondary');
            }
            break;

        case TRACKING_LOT_AND_SERIAL:
            lotInput.placeholder = hasLocation ? 'Nhập hoặc chọn' : 'Chọn vị trí trước';
            setupSerialMs(tr, {
                disabled: !hasLot,
                placeholder: hasLot ? 'Chọn sê-ri' : '-'
            });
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
function findEmployeeByLabel(label) {
    return EMPLOYEES.find(e => `${e.code} - ${e.name}` === label);
}

const rawStockCache = {};

async function fetchStockRows(productId) {
    if (!productId) return [];
    if (rawStockCache[productId]) return rawStockCache[productId];

    try {
        const url = STOCK_LOCATIONS_URL_BASE.replace('__PRODUCT_ID__', productId);
        const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
        rawStockCache[productId] = res.ok ? await res.json() : [];
    } catch (e) {
        rawStockCache[productId] = [];
    }
    return rawStockCache[productId];
}

async function loadLocationsForRow(tr, productId) {
    const dl = tr.querySelector('.location-datalist');
    const locInput = tr.querySelector('.location-input');
    if (!dl || !locInput) return;

    const previousLabel = locInput.value.trim();
    dl.innerHTML = '';

    if (!productId) {
        locInput.classList.toggle('is-invalid', previousLabel !== '');
        checkAvailableQtyForRow(tr);
        return;
    }

    const rows = await fetchStockRows(productId);

    const availableByLocation = {};
    const seenLotKeys = new Set();
    rows.forEach(row => {
        if (!row.location_id) return;
        const dedupeKey = `${row.location_id}:${row.lot_id ?? 'null'}`;
        if (seenLotKeys.has(dedupeKey)) return;
        seenLotKeys.add(dedupeKey);

        const qty = Number(row.available_qty) || 0;
        availableByLocation[row.location_id] = (availableByLocation[row.location_id] || 0) + qty;
    });

    const seen = new Set();
    const uniqueLocations = rows.filter(row => {
        if (!row.location_id || seen.has(row.location_id)) return false;
        seen.add(row.location_id);
        return true;
    });

    uniqueLocations.forEach(row => {
        const avail = availableByLocation[row.location_id] || 0;
        const label = `${row.location_code}${row.location_name ? ' - ' + row.location_name : ''}`;
        const opt = document.createElement('option');

        opt.value = `${label} (còn ${avail.toLocaleString('vi-VN', { maximumFractionDigits: 3 })})`;
        opt.dataset.id = row.location_id;
        opt.dataset.label = label;
        opt.dataset.available = avail;
        dl.appendChild(opt);
    });

    tr.dataset.availableByLocation = JSON.stringify(availableByLocation);

    if (previousLabel) {
        const stillValid = uniqueLocations.some(row =>
            `${row.location_code}${row.location_name ? ' - ' + row.location_name : ''}` === previousLabel
        );
        locInput.classList.toggle('is-invalid', !stillValid);
        if (!stillValid) {
            tr.querySelector('.location-id-hidden').value = '';
        }
    }

    checkAvailableQtyForRow(tr);
}

function checkAvailableQtyForRow(tr) {
    const expectedInput = tr.querySelector('input[name$="[expected_qty]"]');
    const locationHidden = tr.querySelector('.location-id-hidden');
    const lotHidden = tr.querySelector('.lot-id-hidden');
    const warningEl = tr.querySelector('.available-qty-warning');

    if (!expectedInput || !locationHidden) return true;

    const expectedQty = parseFloat(expectedInput.value) || 0;
    const locationId = locationHidden.value;
    const lotId = lotHidden?.value;

    if (!locationId || !lotId || expectedQty <= 0) {
        warningEl?.classList.add('d-none');
        expectedInput.classList.remove('is-invalid');
        return true;
    }

    let availableByLot = {};
    try {
        availableByLot = JSON.parse(tr.dataset.availableByLot || '{}');
    } catch (e) {  }

    const rawAvailable = availableByLot[lotId];

    if (rawAvailable === undefined) {
        warningEl?.classList.add('d-none');
        expectedInput.classList.remove('is-invalid');
        return true;
    }

    let usedByOtherRows = 0;
    document.querySelectorAll('#detailBody tr').forEach(otherTr => {
        if (otherTr === tr) return;
        const otherLotId = otherTr.querySelector('.lot-id-hidden')?.value;
        if (otherLotId !== lotId) return;
        const otherQty = parseFloat(otherTr.querySelector('input[name$="[expected_qty]"]')?.value) || 0;
        usedByOtherRows += otherQty;
    });

    const available = rawAvailable - usedByOtherRows;

    const insufficient = expectedQty > available;
    expectedInput.classList.toggle('is-invalid', insufficient);

    if (warningEl) {
        warningEl.classList.toggle('d-none', !insufficient);
        if (insufficient) {
            warningEl.textContent = `Lô đã chọn chỉ còn ${available.toLocaleString('vi-VN', { maximumFractionDigits: 3 })} khả dụng (đã trừ các dòng khác cùng Lô).`;
        }
    }

    return !insufficient;
}

function checkAvailableQtyForAllRows() {
    document.querySelectorAll('#detailBody tr').forEach(tr => checkAvailableQtyForRow(tr));
}

function bindAvailableQtyWatchers(tr) {
    const expectedInput = tr.querySelector('input[name$="[expected_qty]"]');
    const locInput = tr.querySelector('.location-input');
    const lotInput = tr.querySelector('.lot-input');

    expectedInput?.addEventListener('input', checkAvailableQtyForAllRows);
    locInput?.addEventListener('input', checkAvailableQtyForAllRows);
    locInput?.addEventListener('change', checkAvailableQtyForAllRows);
    lotInput?.addEventListener('input', checkAvailableQtyForAllRows);
    lotInput?.addEventListener('change', checkAvailableQtyForAllRows);
}

async function loadLotsForRow(tr, productId, locationId) {
    const dl = tr.querySelector('.lot-datalist');
    const lotInput = tr.querySelector('.lot-input');
    if (!dl || !lotInput) return;

    const previousLabel = lotInput.value.trim();
    dl.innerHTML = '';

    if (!productId || !locationId) {
        lotInput.disabled = true;
        lotInput.placeholder = 'Chọn vị trí trước';
        return;
    }

    lotInput.disabled = false;
    lotInput.placeholder = 'Nhập hoặc chọn';

    const rows = await fetchStockRows(productId);

    const availableByLot = {};
    const seenSerialRows = new Set();
    rows.forEach(row => {
        if (String(row.location_id) !== String(locationId) || !row.lot_id) return;
        if (seenSerialRows.has(row.lot_id)) return;
        seenSerialRows.add(row.lot_id);

        const qty = Number(row.available_qty) || 0;
        availableByLot[row.lot_id] = (availableByLot[row.lot_id] || 0) + qty;
    });

    const seen = new Set();
    const lotsInLocation = rows.filter(row => {
        if (String(row.location_id) !== String(locationId) || !row.lot_id || seen.has(row.lot_id)) return false;
        seen.add(row.lot_id);
        return true;
    });

    const formatShortDate = (ymd) => {
        if (!ymd || typeof ymd !== 'string') return '';
        const [y, m, d] = ymd.split('-');
        return (y && m && d) ? `${d}/${m}/${y.slice(-2)}` : '';
    };

    lotsInLocation.forEach(row => {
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
        opt.dataset.available = avail;
        dl.appendChild(opt);
    });

    tr.dataset.availableByLot = JSON.stringify(availableByLot);

    if (previousLabel) {
        const stillValid = lotsInLocation.some(row => String(row.lot_number) === previousLabel);
        lotInput.classList.toggle('is-invalid', !stillValid);
        if (!stillValid) {
            tr.querySelector('.lot-id-hidden').value = '';
        }
    }
}

async function loadSerialsForRow(tr, productId, locationId, lotId) {
    const ms = getSerialMs(tr);
    if (!ms) return;

    const tracking = parseInt(tr.querySelector('.product-input')?.dataset?.tracking) || TRACKING_LOT;
    if (tracking !== TRACKING_LOT_AND_SERIAL) return;

    if (!productId || !locationId || !lotId) {
        ms.setOptions([]);
        return;
    }

    const rows = await fetchStockRows(productId);
    const validSerials = rows
        .filter(row => String(row.location_id) === String(locationId)
            && String(row.lot_id) === String(lotId)
            && row.serial_number)
        .map(row => row.serial_number);

    const merged = [...new Set([...ms.getValues(), ...validSerials])];
    ms.setOptions(merged);
}

async function onProductInput(input, preserveSelection = false) {
    const tr = input.closest('tr');
    const hidden = tr.querySelector('.product-id-hidden');
    const p = findProductByLabel(input.value.trim());

    if (p) {
        hidden.value = p.id;
        input.classList.remove('is-invalid');
        input.dataset.tracking = p.tracking_type;

        tr.querySelector('.uom-label').textContent = p.uom || '-';
        tr.querySelector('.uom-hidden').value = p.uom_id || '';
        tr.querySelector('.tskt-hidden').value = p.specification ?? '';
        tr.querySelector('.tskt-label').textContent = p.specification || '-';

        applyTracking(tr, parseInt(p.tracking_type) || TRACKING_LOT);
        await loadLocationsForRow(tr, p.id);
    } else {
        hidden.value = '';
        delete input.dataset.tracking;
        input.classList.toggle('is-invalid', input.value.trim() !== '');
        tr.querySelector('.uom-label').textContent = '-';
        tr.querySelector('.uom-hidden').value = '';
        tr.querySelector('.tskt-hidden').value = '';
        tr.querySelector('.tskt-label').textContent = '-';
        await loadLocationsForRow(tr, null);
    }

    if (!preserveSelection) {
        clearLocationSelection(tr);
    }
}

function onLocationInput(input) {
    const tr = input.closest('tr');
    const hidden = tr.querySelector('.location-id-hidden');
    const dl = tr.querySelector('.location-datalist');
    const label = input.value.trim();
    const opt = dl
        ? [...dl.options].find(o => o.value === label || o.dataset.label === label)
        : null;
    const productId = tr.querySelector('.product-id-hidden')?.value;

    if (opt) {
        hidden.value = opt.dataset.id;
        input.classList.remove('is-invalid');
        input.value = opt.dataset.label;
    } else {
        hidden.value = '';
        input.classList.toggle('is-invalid', label !== '');
    }

    clearLotSelection(tr);
    loadLotsForRow(tr, productId, hidden.value || null);
}

function onLotInput(input) {
    clearFieldError(input);
    const tr = input.closest('tr');
    const hidden = tr.querySelector('.lot-id-hidden');
    const dl = tr.querySelector('.lot-datalist');
    const label = input.value.trim();
    const opt = dl
        ? [...dl.options].find(o => o.value === label || o.dataset.label === label)
        : null;
    const productId = tr.querySelector('.product-id-hidden')?.value;
    const locationId = tr.querySelector('.location-id-hidden')?.value;

    if (opt) {
        hidden.value = opt.dataset.id;
        input.classList.remove('is-invalid');

        input.value = opt.dataset.label;
    } else {
        hidden.value = '';
        input.classList.toggle('is-invalid', label !== '');
    }

    const tracking = parseInt(tr.querySelector('.product-input')?.dataset?.tracking) || TRACKING_LOT;
    if (tracking === TRACKING_LOT_AND_SERIAL) {
        setupSerialMs(tr, {
            disabled: !hidden.value,
            placeholder: hidden.value ? 'Chọn sê-ri' : '-'
        })?.clear();
        bindSerialMsEvents(tr);
    }

    loadSerialsForRow(tr, productId, locationId, hidden.value || null);
    checkAvailableQtyForRow(tr);
}

function clearLocationSelection(tr) {
    const locInput = tr.querySelector('.location-input');
    const locHidden = tr.querySelector('.location-id-hidden');
    if (locInput) {
        locInput.value = '';
        locInput.classList.remove('is-invalid');
    }
    if (locHidden) locHidden.value = '';
    clearLotSelection(tr);
}

function clearLotSelection(tr) {
    const lotInput = tr.querySelector('.lot-input');
    const lotHidden = tr.querySelector('.lot-id-hidden');
    if (lotInput) {
        lotInput.value = '';
        lotInput.classList.remove('is-invalid');
        lotInput.disabled = true;
        lotInput.placeholder = 'Chọn vị trí trước';
    }
    if (lotHidden) lotHidden.value = '';

    const tracking = parseInt(tr.querySelector('.product-input')?.dataset?.tracking) || TRACKING_LOT;
    if (tracking === TRACKING_LOT_AND_SERIAL) {
        setupSerialMs(tr, { disabled: true, placeholder: '-' })?.clear();
        bindSerialMsEvents(tr);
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
  <th scope="row" class="text-center">${i + 1}</th>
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
    <div class="available-qty-warning text-danger small d-none mt-1"></div>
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
    <input type="hidden" name="lines[${i}][lot_id]" class="lot-id-hidden" value="">
    <input type="text" class="form-control form-control-sm lot-input" name="lines[${i}][lot_number]"
        list="lotDatalist-${i}" placeholder="Chọn vị trí trước" autocomplete="off"
        oninput="onLotInput(this)" required>
    <datalist id="lotDatalist-${i}" class="lot-datalist"></datalist>
  </td>
<td>
  <div class="serial-multi-select" id="serialMs-${i}"
       data-wms-multi-select
       data-wms-sm="true"
       data-wms-allow-create="false"
       data-wms-name="lines[${i}][serial_numbers]"
       data-wms-separator=" "
       data-wms-placeholder="-"
       data-wms-disabled="true"></div>
</td>
  <td>
    <input type="text" class="form-control form-control-sm" name="lines[${i}][sub_warehouse]" maxlength="50" placeholder="Nhập">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="lines[${i}][note]" placeholder="Ghi chú" maxlength="500">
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
        bindAvailableQtyWatchers(newRow);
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
        tr.cells[0].textContent = i + 1;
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

function clearFieldError(el) {
    el.classList.remove('is-invalid');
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
            errors.push(`Dòng ${i+1}: Hàng theo <strong>Lô+Sê-ri</strong> - chưa chọn Mã Serial.`);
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

    document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
        const lotHidden = tr.querySelector('.lot-id-hidden');
        const lotInput = tr.querySelector('.lot-input');
        const productInput = tr.querySelector('.product-input');
        if (!productInput?.value.trim()) return; 
        if (!lotHidden?.value) {
            lotInput?.classList.add('is-invalid');
            errors.push(`Dòng ${i + 1}: Vui lòng chọn <strong>Lô</strong> để giữ chỗ.`);
        }
    });

    document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
        if (!checkAvailableQtyForRow(tr)) {
            errors.push(`Dòng ${i + 1}: Số lượng <strong>Xuất</strong> vượt quá tồn khả dụng của Lô đã chọn.`);
        }
    });

    return errors;
}

document.getElementById('issueForm').addEventListener('submit', function(e) {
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
    document.querySelectorAll('#detailBody tr').forEach(async (tr) => {
        bindAvailableQtyWatchers(tr);
        bindSerialMsEvents(tr);

        const productInput = tr.querySelector('.product-input');
        const productId = tr.querySelector('.product-id-hidden')?.value;
        const locationId = tr.querySelector('.location-id-hidden')?.value;
        const lotId = tr.querySelector('.lot-id-hidden')?.value;

        if (productInput?.value) {
            await onProductInput(productInput, true);
        }

        if (productId && locationId) {
            await loadLotsForRow(tr, productId, locationId);
            const lotInput = tr.querySelector('.lot-input');
            if (lotInput) lotInput.disabled = false;

            checkAvailableQtyForRow(tr);

            if (lotId) {
                await loadSerialsForRow(tr, productId, locationId, lotId);

                const tracking = parseInt(productInput?.dataset?.tracking) || TRACKING_LOT;
                if (tracking === TRACKING_LOT_AND_SERIAL) {
                    setupSerialMs(tr, { disabled: false, placeholder: 'Chọn sê-ri' });
                    bindSerialMsEvents(tr);
                }
            }
        }
    });

    toggleEmptyState();
    updateTotals();

    <?php if ($rows->count() === 0): ?>
    addRow();
    <?php endif; ?>
});

(function () {
    const input  = document.getElementById('stock_out_request_code');
    const hidden = document.getElementById('stock_out_request_id');
    const list   = document.getElementById('stockOutRequestList');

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