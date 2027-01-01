@extends('layouts.app')

@php $isEdit = isset($adjustment); @endphp

@section('title', $isEdit ? 'Chỉnh sửa phiếu điều chỉnh' : 'Thêm phiếu điều chỉnh')

@section('breadcrumb')
  <li class="breadcrumb-item">Nghiệp vụ kho</li>
  <li class="breadcrumb-item"><a href="{{ route('stocktakes.index') }}">Kiểm kê</a></li>
  <li class="breadcrumb-item"><a href="{{ route('stocktakes.show', $inventoryCheck) }}">{{ $inventoryCheck->code }}</a></li>
  @if($isEdit)
    <li class="breadcrumb-item"><a href="{{ route('stocktakes.adjustment.show', [$inventoryCheck, $adjustment]) }}">{{ $adjustment->code }}</a></li>
    <li class="breadcrumb-item active">Chỉnh sửa</li>
  @else
    <li class="breadcrumb-item active">Thêm phiếu điều chỉnh</li>
  @endif
@endsection

@section('content')

@php
  $adjustment ??= null;

  $allDiffDetails = $inventoryCheck->details->filter(function ($d) {
    $hasQtyDiff = (float) $d->diff_qty !== 0.0;
    $hasLocationDiff = $d->actual_location_id !== null
      && $d->system_location_id !== null
      && (int) $d->actual_location_id !== (int) $d->system_location_id;
    return $hasQtyDiff || $hasLocationDiff;
  });

  $diffDetails = $allDiffDetails->filter(function ($d) use ($isEdit, $adjustment) {
    if ($d->locked_by_adjustment_id === null) return true;
    if ($isEdit && $d->locked_by_adjustment_id === $adjustment->id) return true;
    return false;
  });

  $lockActualLocation = $inventoryCheck->check_type === \App\Enums\InventoryCheckType::Quantity;
  $lockActualQty      = $inventoryCheck->check_type === \App\Enums\InventoryCheckType::Location;

  $selectedDetailIds = $isEdit
    ? $adjustment->details->pluck('check_detail_id')->filter()->all()
    : [];

  $previouslySelectedExisting = [];
  $previouslyEnteredNew       = [];
  if ($isEdit) {
    foreach ($adjustment->details->whereNotNull('check_detail_id')->groupBy('check_detail_id') as $checkDetailId => $rows) {
      $checkDetail = $rows->first()->checkDetail;
      if (! $checkDetail) continue;

      if ((float) $checkDetail->diff_qty < 0) {
        $previouslySelectedExisting[$checkDetailId] = $rows->pluck('serial_id')->filter()->all();
      } else {
        $previouslyEnteredNew[$checkDetailId] = $rows->pluck('serial.serial_number')->filter()->all();
      }
    }
  }
@endphp

<x-ui.page-header :title="$isEdit ? 'Chỉnh sửa' : 'Thêm phiếu điều chỉnh'">
  <x-slot:actions>
    <x-ui.button variant="back" :href="$isEdit ? route('stocktakes.adjustment.show', [$inventoryCheck, $adjustment]) : route('stocktakes.show', $inventoryCheck)" />
  </x-slot:actions>
</x-ui.page-header>

<x-ui.form-errors class="mb-4" />

@if($diffDetails->isEmpty())
  <x-ui.alert type="info">
    Tất cả các dòng chênh lệch của phiếu kiểm kê này đã được xử lý hoặc đang nằm trong phiếu điều chỉnh khác.
  </x-ui.alert>
@else

<form method="POST"
      action="{{ $isEdit ? route('stocktakes.adjustment.update', [$inventoryCheck, $adjustment]) : route('stocktakes.adjustment.store', $inventoryCheck) }}"
      id="adjustmentForm" data-submit-loading="Đang lưu...">
  @csrf
  @if($isEdit)
    @method('PUT')
    <input type="hidden" name="lock_version" value="{{ old('lock_version', $adjustment->lock_version) }}">
  @else
    <x-ui.submission-token />
  @endif

  <x-ui.section-card title="Thông tin phiếu" class="mb-3">
    <div class="row g-3">
      <div class="col-sm-3">
        <label class="form-label fw-medium">Mã phiếu</label>
        <input type="text" class="form-control" value="{{ $isEdit ? $adjustment->code : 'TỰ ĐỘNG' }}" disabled>
      </div>
      <div class="col-sm-3">
        <label class="form-label fw-medium">Từ phiếu kiểm kê</label>
        <input type="text" class="form-control" value="{{ $inventoryCheck->code }}" disabled>
      </div>
      <div class="col-sm-3">
        <x-ui.form-field name="adjustment_date" label="Ngày điều chỉnh" type="date" required
          :value="$isEdit ? format_date($adjustment->adjustment_date, 'Y-m-d') : now()->toDateString()" />
      </div>
      <div class="col-sm-3">
        <x-ui.form-field name="note" label="Ghi chú">
          <textarea class="form-control @error('note') is-invalid @enderror" id="note" name="note"
                    rows="1" maxlength="500" placeholder="Ghi chú">{{ old('note', $isEdit ? $adjustment->note : '') }}</textarea>
        </x-ui.form-field>
      </div>
    </div>
  </x-ui.section-card>

  <x-ui.section-card title="Chi tiết phiếu" flush class="mb-3">
    <x-slot:actions>
      <button type="button" class="btn btn-sm btn-primary" id="toggleDetailsBtn" onclick="toggleAllDetails()" title="Chọn tất cả" aria-label="Chọn tất cả">
        <x-ui.icon id="toggleDetailsIcon" name="cil-check-circle" />
      </button>
    </x-slot:actions>

    @error('detail_ids')
      <x-ui.alert type="danger" class="mx-3 mt-3 mb-0">{{ $message }}</x-ui.alert>
    @enderror

    <div id="adjustmentAlertContainer"></div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light text-nowrap">
            <tr>
              <th class="text-center col-idx">#</th>
              <th class="col-min-160">Vật tư</th>
              <th class="col-sm">ĐVT</th>
              <th class="text-center col-sm">Lô</th>
              <th class="col-min-200">Sê-ri <span class="lot-serial-hint text-body-secondary fw-normal small"></span></th>
              <th class="col-md">Vị trí hệ thống</th>
              <th class="col-md">Vị trí thực tế</th>
              <th class="text-end col-sm">Tồn hệ thống</th>
              <th class="text-end col-sm">Tồn thực tế</th>
              <th class="text-end col-sm">Chênh lệch</th>
              <th class="text-center col-xs">Chọn</th>
            </tr>
          </thead>
          <tbody>
            @foreach($diffDetails as $index => $d)
            @php
              $diff    = (float) $d->diff_qty;
              $isPlus  = $diff > 0;
              $hasQtyDiff = abs($diff) > 0.0001;
              $hasLocationDiff = $d->actual_location_id !== null
                && $d->system_location_id !== null
                && (int) $d->actual_location_id !== (int) $d->system_location_id;
              $checked = $isEdit
                ? in_array($d->id, old('detail_ids', $selectedDetailIds))
                : in_array($d->id, old('detail_ids', []));

              $isLotSerialGroup = ! $lockActualQty
                && is_null($d->serial_id)
                && $d->product?->tracking_type?->value === \App\Enums\TrackingType::LotAndSerial->value;
              $requiredSerialCount = $isLotSerialGroup ? (int) abs($diff) : 0;

              $lotSerialOptions    = $isLotSerialGroup ? ($availableSerials[$d->lot_id] ?? []) : [];

              $preselectedExisting = old('existing_serial_ids.' . $d->id, $previouslySelectedExisting[$d->id] ?? []);
              $preenteredNew       = old('new_serial_numbers.' . $d->id, $previouslyEnteredNew[$d->id] ?? []);

              $actualQtyDefault   = $d->actual_qty !== null
                ? rtrim(rtrim((string) $d->actual_qty, '0'), '.')
                : '';
              $actualQtyOld       = old('actual_qty.' . $d->id, $actualQtyDefault);
              $actualLocationOld  = old('actual_location_id.' . $d->id, $d->actual_location_id);

              $rowClass = $hasQtyDiff
                ? ($isPlus ? 'table-success' : 'table-danger')
                : 'table-warning';
@endphp
            <tr class="{{ $rowClass }}">
              <th scope="row" class="text-center">{{ $loop->iteration }}</th>
              <td>
                <label class="mb-0" for="detail_{{ $d->id }}">
                  <div class="fw-medium">{{ $d->product->name ?? '-' }}</div>
                  <div><x-ui.code :value="$d->product->code ?? null" empty="" /></div>
                </label>
              </td>
              <td class="small text-body-secondary">{{ $d->uom->name ?? '-' }}</td>
              <td class="text-center"><x-ui.lot :value="$d->lot?->lot_number" /></td>
              <td>
                @if($isLotSerialGroup)
                  @php
                    $existingOptions = collect($lotSerialOptions)->map(fn ($s) => [
                      'value' => (string) $s['id'],
                      'label' => $s['serial_number'],
                    ])->values()->all();
                    $existingValues = array_values(array_map('strval', $preselectedExisting));
                    $newValues = array_values(array_filter(array_map('strval', $preenteredNew)));
@endphp
                  <div class="serial-mode-existing {{ $diff < 0 ? '' : 'd-none' }}" data-detail-id="{{ $d->id }}">
                    <div class="serial-multi-select"
                         id="serialMsExisting_{{ $d->id }}"
                         data-wms-multi-select
                         data-wms-sm="true"
                         data-wms-allow-create="false"
                         data-wms-array-input="true"
                         data-wms-name="existing_serial_ids[{{ $d->id }}][]"
                         data-wms-placeholder="{{ $checked ? 'Chọn sê-ri' : '-' }}"
                         data-wms-disabled="{{ $checked && $diff < 0 ? 'false' : 'true' }}"
                         data-wms-options='@json($existingOptions)'
                         data-wms-values='@json($existingValues)'
                         data-detail-id="{{ $d->id }}"
                         data-mode="existing"
                         data-required-count="{{ $requiredSerialCount }}">
                    </div>
                    @if(empty($lotSerialOptions))
                      <div class="text-danger small mt-1">Không tìm thấy sê-ri nào đang tồn trong lô này.</div>
                    @endif
                  </div>

                  <div class="serial-mode-new {{ $diff >= 0 ? '' : 'd-none' }}" data-detail-id="{{ $d->id }}">
                    <div class="serial-multi-select"
                         id="serialMsNew_{{ $d->id }}"
                         data-wms-multi-select
                         data-wms-sm="true"
                         data-wms-allow-create="true"
                         data-wms-array-input="true"
                         data-wms-name="new_serial_numbers[{{ $d->id }}][]"
                         data-wms-placeholder="{{ $checked ? 'Nhập mã, nhấn Enter/Space' : '-' }}"
                         data-wms-disabled="{{ $checked && $diff >= 0 ? 'false' : 'true' }}"
                         data-wms-values='@json($newValues)'
                         data-detail-id="{{ $d->id }}"
                         data-mode="new"
                         data-required-count="{{ $requiredSerialCount }}">
                    </div>
                  </div>

                  <div class="small mt-1 serial-count-hint" data-detail-id="{{ $d->id }}"></div>
                @else
                  <span class="text-body-secondary small">-</span>
                @endif
              </td>
              <td><x-ui.entity-cell :name="$d->systemLocation?->name" :code="$d->systemLocation?->code" /></td>
              <td>
                <select class="form-select form-select-sm actual-location-input"
                        name="actual_location_id[{{ $d->id }}]"
                        data-wms-autocomplete
                        data-wms-cleaner="false"
                        data-wms-placeholder="Chọn hoặc tìm vị trí"
                        data-detail-id="{{ $d->id }}"
                        data-system-location="{{ $d->system_location_id }}"
                        data-original="{{ $d->actual_location_id }}"
                        data-locked="{{ $lockActualLocation ? '1' : '0' }}"
                        {{ ($checked && ! $lockActualLocation) ? '' : 'disabled' }}>
                  @foreach($locations as $loc)
                    <option value="{{ $loc->id }}" {{ (int) $actualLocationOld === (int) $loc->id ? 'selected' : '' }}>
                      {{ $loc->code }} - {{ $loc->name }}
                    </option>
                  @endforeach
                </select>
                @if($lockActualLocation)
                  <div class="small text-body-secondary mt-1">Phiếu kiểm kê theo số lượng - không kiểm vị trí.</div>
                @endif
              </td>
              <td class="text-end fw-semibold">{{ format_qty($d->system_qty, 3, '0') }}</td>
              <td class="text-end">
                <input type="number" step="1" min="0"
                       class="form-control form-control-sm text-end actual-qty-input input-qty-sm"
                       name="actual_qty[{{ $d->id }}]"
                       id="actualQty_{{ $d->id }}"
                       data-detail-id="{{ $d->id }}"
                       data-system-qty="{{ (float) $d->system_qty }}"
                       data-original="{{ (float) $d->actual_qty }}"
                       data-locked="{{ $lockActualQty ? '1' : '0' }}"
                       value="{{ $actualQtyOld }}"
                       {{ ($checked && ! $lockActualQty) ? '' : 'disabled' }}>
                @if($lockActualQty)
                  <div class="small text-body-secondary mt-1">Phiếu kiểm kê theo vị trí - không kiểm số lượng.</div>
                @endif
              </td>
              <td class="text-end diff-qty-cell" data-detail-id="{{ $d->id }}">
                <div class="diff-qty-value fw-bold {{ $hasQtyDiff ? ($isPlus ? 'text-success' : 'text-danger') : 'd-none' }}">
                  @if($hasQtyDiff)
                    {{ $isPlus ? '+' : '' }}{{ format_qty($diff, 3, '0') }}
                  @endif
                </div>
                <div class="diff-location-flag fw-semibold text-warning small {{ $hasLocationDiff ? '' : 'd-none' }}">
                  Lệch vị trí
                </div>
                <span class="diff-zero-flag text-body-secondary {{ (! $hasQtyDiff && ! $hasLocationDiff) ? '' : 'd-none' }}">0</span>
              </td>
              <td class="text-center">
                <input type="checkbox" class="form-check-input detail-cb" name="detail_ids[]"
                       value="{{ $d->id }}" id="detail_{{ $d->id }}"
                       data-needs-serial="{{ $isLotSerialGroup ? '1' : '0' }}"
                       {{ $checked ? 'checked' : '' }}>
              </td>
            </tr>
            @endforeach
          </tbody>
          @if($diffDetails->count() > 0)
          <tfoot class="table-light fw-semibold">
            <tr>
              <td colspan="7" class="text-end">Tổng:</td>
              <td class="text-end">{{ format_qty($diffDetails->sum('system_qty'), 3, '0') }}</td>
              <td class="text-end">{{ format_qty($diffDetails->sum('actual_qty'), 3, '0') }}</td>
              <td class="text-end">
                @php $totalDiff = $diffDetails->sum('diff_qty'); @endphp
                @if($totalDiff > 0)
                  <span class="text-success">+{{ format_qty($totalDiff, 3, '0') }}</span>
                @elseif($totalDiff < 0)
                  <span class="text-danger">{{ format_qty($totalDiff, 3, '0') }}</span>
                @else
                  <span class="text-body-secondary">0</span>
                @endif
              </td>
              <td></td>
            </tr>
          </tfoot>
          @endif
        </table>
      </div>
  </x-ui.section-card>

  <div class="d-flex justify-content-end gap-2">
    <a href="{{ $isEdit ? route('stocktakes.adjustment.show', [$inventoryCheck, $adjustment]) : route('stocktakes.show', $inventoryCheck) }}" class="btn btn-outline-secondary">Hủy</a>
    <button type="submit" class="btn btn-primary">
      Lưu
    </button>
  </div>

</form>

@endif

@endsection

@push('scripts')
  @php
    $adjustmentFormConfig = [
      'checkIconHref' => asset('vendor/coreui/icons/sprites/free.svg#cil-check-circle'),
      'uncheckIconHref' => asset('vendor/coreui/icons/sprites/free.svg#cil-x-circle'),
    ];
  @endphp

  <script type="application/json" id="stock-adjustment-form-config">@json($adjustmentFormConfig)</script>
  @vite('resources/js/pages/stock-adjustment-form.js')
@endpush