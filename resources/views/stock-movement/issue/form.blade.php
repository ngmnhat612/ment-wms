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
        <x-ui.button variant="back" :href="$isEdit ? route('issues.show', $issue->id) : route('stock-movements.index')" />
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
                    name="stock_out_request_code"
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

                @error('stock_out_request_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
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
@php
$stockIssueFormConfig = [
    'products' => $productsJson,
    'employees' => $employeesJson ?? [],
    'sns' => $snsJson ?? [],
    'stockLocationsUrlBase' => route('issues.stock-locations', ['product' => '__PRODUCT_ID__']).($isEdit ? '?issue_id='.$issue->id : ''),
    'initialRowCount' => $rows->count(),
    'trashIconHref' => asset('vendor/coreui/icons/sprites/free.svg#cil-trash'),
];
@endphp
<script type="application/json" id="stockIssueFormConfig">@json($stockIssueFormConfig)</script>
@vite(['resources/js/pages/stock-issue-form.js'])
@endpush
