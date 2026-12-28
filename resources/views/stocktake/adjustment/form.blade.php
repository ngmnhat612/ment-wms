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
  // $adjustment chỉ tồn tại khi Sửa (isset($adjustment) đã kiểm tra ở
  // $isEdit phía trên); ở màn Tạo mới biến này chưa từng được khai báo.
  // Khai báo mặc định null tại đây để các closure use($adjustment) bên
  // dưới không bị lỗi "Undefined variable $adjustment" ngay khi định
  // nghĩa closure (PHP validate use() ngay tại thời điểm khai báo, kể cả
  // khi nhánh code dùng tới biến đó không bao giờ chạy).
  $adjustment ??= null;

  // Chênh lệch cần điều chỉnh: SỐ LƯỢNG (diff_qty != 0) HOẶC VỊ TRÍ
  // (actual_location_id đã kiểm khác system_location_id). 1 dòng có thể
  // vừa lệch cả 2 (kiểm kê check_type=Cả 2) - được xử lý đồng thời khi
  // Lưu (xem StockAdjustmentService::complete()).
  $allDiffDetails = $inventoryCheck->details->filter(function ($d) {
    $hasQtyDiff = (float) $d->diff_qty !== 0.0;
    $hasLocationDiff = $d->actual_location_id !== null
      && $d->system_location_id !== null
      && (int) $d->actual_location_id !== (int) $d->system_location_id;
    return $hasQtyDiff || $hasLocationDiff;
  });

  // NHẤT QUÁN ĐIỀU CHỈNH: loại khỏi danh sách chọn các dòng đã bị khóa
  // bởi phiếu điều chỉnh KHÁC (locked_by_adjustment_id != null và khác
  // $adjustment đang sửa) - tránh chọn trùng 1 dòng chênh lệch ở nhiều
  // phiếu. Khi đang Sửa ($isEdit), các dòng đang thuộc CHÍNH phiếu này
  // vẫn hiển thị bình thường để có thể bỏ chọn/giữ nguyên.
  $diffDetails = $allDiffDetails->filter(function ($d) use ($isEdit, $adjustment) {
    if ($d->locked_by_adjustment_id === null) return true;
    if ($isEdit && $d->locked_by_adjustment_id === $adjustment->id) return true;
    return false;
  });

  // Khóa cột "Vị trí thực tế" / "Tồn thực tế" theo LOẠI phiếu kiểm kê gốc
  // (InventoryCheckType) - chỉ cho sửa tay cột tương ứng với những gì đã
  // thực sự được kiểm kê:
  //  - Quantity (chỉ kiểm số lượng)  -> khoá Vị trí thực tế (không kiểm vị trí)
  //  - Location (chỉ kiểm vị trí)    -> khoá Tồn thực tế (không kiểm số lượng)
  //  - Both (kiểm cả 2)              -> mở cả 2 cột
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

{{-- HEADER --}}
<x-ui.page-header :title="$isEdit ? 'Chỉnh sửa' : 'Thêm phiếu điều chỉnh'">
  <x-slot:actions>
    <a href="{{ $isEdit ? route('stocktakes.adjustment.show', [$inventoryCheck, $adjustment]) : route('stocktakes.show', $inventoryCheck) }}" class="btn btn-outline-secondary">
      Quay lại
    </a>
  </x-slot:actions>
</x-ui.page-header>

<x-ui.form-errors class="mb-4" />

@if($diffDetails->isEmpty())
  {{-- Trường hợp này KHÔNG còn xảy ra trong luồng thông thường -
       StockAdjustmentController::create() đã kiểm tra và redirect về
       trang show kèm thông báo flash TRƯỚC KHI render view này (xem
       $hasQtyDiff/$hasLocationDiff ở đó). Giữ lại nhánh rẽ này chỉ như
       một lớp an toàn tối thiểu, phòng code Controller bị sửa sai sau
       này khiến view vẫn được render dù không có dòng nào để chọn. --}}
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

  {{-- THÔNG TIN CHUNG --}}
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

  {{-- CHỌN DÒNG CHÊNH LỆCH --}}
  <x-ui.section-card title="Chi tiết phiếu" flush class="mb-3">
    <x-slot:actions>
      <button type="button" class="btn btn-sm btn-primary" id="toggleDetailsBtn" onclick="toggleAllDetails()" title="Chọn tất cả" aria-label="Chọn tất cả">
        <svg class="icon" id="toggleDetailsIcon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-check-circle') }}"></use></svg>
      </button>
    </x-slot:actions>

    @error('detail_ids')
      <div class="alert alert-danger py-2 mx-3 mt-3 mb-0 d-flex align-items-center gap-2" role="alert">
        <svg class="icon flex-shrink-0"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-warning') }}"></use></svg>
        <span>{{ $message }}</span>
      </div>
    @enderror

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light text-nowrap">
            <tr>
              <th class="text-center col-idx">#</th>
              <th class="col-min-160">Vật tư</th>
              <th class="col-sm">ĐVT</th>
              <th class="col-sm">Lô</th>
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

              // Nhóm gộp Lô+Sê-ri (serial_id null + tracking Lô+Sê-ri) - KHÔNG
              // còn loại trừ theo hasQtyDiff như trước: Tồn thực tế giờ có
              // thể được sửa tay ngay trên form, khiến 1 dòng ban đầu chỉ
              // lệch vị trí thuần túy (hasQtyDiff=false) trở thành có chênh
              // lệch số lượng sau khi người dùng gõ. Khung chip sê-ri luôn
              // được render sẵn (ẩn/hiện + required-count tính lại bằng JS
              // - xem recalcRowState() trong script bên dưới).
              //
              // NGOẠI LỆ: phiếu kiểm kê theo VỊ TRÍ ($lockActualQty=true)
              // không hề kiểm số lượng, nên Tồn thực tế bị khoá cứng
              // (không sửa được - xem input actual-qty-input bên dưới) và
              // KHÔNG BAO GIỜ phát sinh chênh lệch số lượng thật. Do đó
              // không cần (và không được) bắt chọn/nhập sê-ri ở đây - ẩn
              // hẳn khối chip, coi như dòng không thuộc nhóm Lô+Sê-ri.
              $isLotSerialGroup = ! $lockActualQty
                && is_null($d->serial_id)
                && $d->product?->tracking_type?->value === \App\Enums\TrackingType::LotAndSerial->value;
              $requiredSerialCount = $isLotSerialGroup ? (int) abs($diff) : 0;
              // Nạp options cho CẢ 2 chiều (thiếu/thừa) vì dấu diff có thể
              // đổi theo actual_qty mới do người dùng nhập.
              $lotSerialOptions    = $isLotSerialGroup ? ($availableSerials[$d->lot_id] ?? []) : [];

              $preselectedExisting = old('existing_serial_ids.' . $d->id, $previouslySelectedExisting[$d->id] ?? []);
              $preenteredNew       = old('new_serial_numbers.' . $d->id, $previouslyEnteredNew[$d->id] ?? []);

              $actualQtyDefault   = $d->actual_qty !== null
                ? rtrim(rtrim((string) $d->actual_qty, '0'), '.')
                : '';
              $actualQtyOld       = old('actual_qty.' . $d->id, $actualQtyDefault);
              $actualLocationOld  = old('actual_location_id.' . $d->id, $d->actual_location_id);

              // Màu dòng: ưu tiên hiển thị theo chênh lệch số lượng (xanh
              // thừa / đỏ thiếu) nếu có; nếu chỉ lệch vị trí thuần túy thì
              // dùng màu cam (warning) để phân biệt rõ đây là loại điều
              // chỉnh khác (chuyển vị trí, không đổi số lượng).
              $rowClass = $hasQtyDiff
                ? ($isPlus ? 'table-success' : 'table-danger')
                : 'table-warning';
            @endphp
            <tr class="{{ $rowClass }}">
              <th scope="row" class="text-center">{{ $index + 1 }}</th>
              <td>
                <label class="mb-0" for="detail_{{ $d->id }}">
                  <div class="fw-medium">{{ $d->product->name ?? '-' }}</div>
                  <div><x-ui.code :value="$d->product->code ?? null" empty="" /></div>
                </label>
              </td>
              <td class="small text-body-secondary">{{ $d->uom->name ?? '-' }}</td>
              <td class="text-center">
                @if($d->lot?->lot_number)
                  <span class="fw-medium">{{ $d->lot->lot_number }}</span>
                @else
                  <span class="text-body-secondary">-</span>
                @endif
              </td>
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
              <td>
                @if($d->systemLocation)
                  <div class="fw-medium">{{ $d->systemLocation->name }}</div>
                  <div><x-ui.code :value="$d->systemLocation->code" empty="" /></div>
                @else
                  <span class="text-body-secondary">-</span>
                @endif
              </td>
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

  {{-- ACTIONS --}}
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
<script>
  function toggleAllDetails() {
    const checkboxes = document.querySelectorAll('.detail-cb');
    const btn = document.getElementById('toggleDetailsBtn');
    const useEl = document.querySelector('#toggleDetailsIcon use');
    const isSelectAll = btn.dataset.state !== 'selected';

    checkboxes.forEach(cb => {
      cb.checked = isSelectAll;
      cb.dispatchEvent(new Event('change'));
    });

    if (isSelectAll) {
      useEl.setAttribute('xlink:href', '{{ asset('vendor/coreui/icons/sprites/free.svg#cil-x-circle') }}');
      btn.title = 'Bỏ chọn';
      btn.dataset.state = 'selected';
    } else {
      useEl.setAttribute('xlink:href', '{{ asset('vendor/coreui/icons/sprites/free.svg#cil-check-circle') }}');
      btn.title = 'Chọn tất cả';
      btn.dataset.state = '';
    }
  }

  // ══════════════════════════════════════════════════════════════════
  // MULTI SELECT (Sê-ri) - chuẩn CoreUI 5 Multi Select
  //  - mode="existing" (chênh lệch âm)  -> chọn từ danh sách sê-ri tồn
  //  - mode="new" (chênh lệch dương)    -> nhập mã sê-ri mới tự do
  // ══════════════════════════════════════════════════════════════════

  function getSerialMs(el) {
    return el ? window.WmsMultiSelect?.getOrCreateInstance(el) : null;
  }

  function getMsValues(el) {
    const ms = getSerialMs(el);
    return ms ? ms.getValues() : [];
  }

  function getActiveMs(detailId) {
    const existing = document.getElementById('serialMsExisting_' + detailId);
    const newEl    = document.getElementById('serialMsNew_' + detailId);
    if (existing && !existing.closest('.serial-mode-existing')?.classList.contains('d-none')) return existing;
    if (newEl && !newEl.closest('.serial-mode-new')?.classList.contains('d-none')) return newEl;
    return null;
  }

  function setupSerialMs(el, disabled) {
    const ms = getSerialMs(el);
    if (!ms) return null;
    const placeholder = disabled
      ? '-'
      : (el.dataset.mode === 'existing' ? 'Chọn sê-ri' : 'Nhập mã, nhấn Enter/Space');
    ms.setDisabled(disabled, placeholder);
    updateSerialCountHint(el.dataset.detailId);
    return ms;
  }

  function updateSerialCountHint(detailId) {
    const msEl = getActiveMs(detailId);
    const checkbox = document.querySelector('.detail-cb[value="' + detailId + '"]');
    const hint = document.querySelector('.serial-count-hint[data-detail-id="' + detailId + '"]');
    if (!msEl || !checkbox) {
      if (hint) hint.textContent = '';
      return;
    }

    const required = parseInt(msEl.dataset.requiredCount || '0', 10);
    const selected = getMsValues(msEl).length;

    if (hint) {
      const label = msEl.dataset.mode === 'existing' ? 'sê-ri cần loại bỏ' : 'sê-ri mới cần thêm';
      hint.textContent = checkbox.checked ? `Đã chọn ${selected}/${required} ${label}.` : '';
      hint.classList.toggle('text-danger', checkbox.checked && selected !== required);
      hint.classList.toggle('text-success', checkbox.checked && selected === required);
    }
  }

  // ══════════════════════════════════════════════════════════════════
  // TỒN THỰC TẾ / VỊ TRÍ THỰC TẾ SỬA TAY - tính lại động
  //
  // Khi người dùng gõ lại "Tồn thực tế" (actual-qty-input), chênh lệch
  // (diff) của dòng đó phải tính lại NGAY trên client để:
  //  1. Cập nhật cột "Chênh lệch" hiển thị (số + màu).
  //  2. Đổi màu dòng (xanh thừa / đỏ thiếu / cam chỉ lệch vị trí).
  //  3. Với dòng gộp Lô+Sê-ri: BẬT đúng khối chip cần dùng (existing nếu
  //     thiếu, new nếu thừa) và cập nhật lại data-required-count =
  //     abs(diff mới) - số sê-ri cần chọn/nhập đổi theo NGAY LẬP TỨC,
  //     không đợi submit mới biết sai.
  // Toàn bộ tính toán này CHỈ có tác dụng UX (validate lại đầy đủ ở
  // server trong StockAdjustmentService::applyActualOverrides() +
  // expandLotSerialDetails() - không tin dữ liệu client).
  // ══════════════════════════════════════════════════════════════════

  function recalcRowState(detailId) {
    const qtyInput = document.getElementById('actualQty_' + detailId);
    if (!qtyInput) return;

    const systemQty = parseFloat(qtyInput.dataset.systemQty || '0');
    const actualQty = parseFloat(qtyInput.value);
    const validQty = isNaN(actualQty) ? systemQty : actualQty;
    const diff = validQty - systemQty;
    const hasQtyDiff = Math.abs(diff) > 0.0001;

    // ── Cột "Chênh lệch" (2 dòng: số lượng + Lệch vị trí) ──────────
    const locSelect = document.querySelector('.actual-location-input[data-detail-id="' + detailId + '"]');
    const systemLocId = locSelect?.dataset.systemLocation || '';
    const hasLocationDiff = Boolean(locSelect && systemLocId !== '' && locSelect.value !== '' && String(locSelect.value) !== String(systemLocId));

    const diffCell = document.querySelector('.diff-qty-cell[data-detail-id="' + detailId + '"]');
    const row = qtyInput.closest('tr');
    if (diffCell) {
      const qtyEl = diffCell.querySelector('.diff-qty-value');
      const locEl = diffCell.querySelector('.diff-location-flag');
      const zeroEl = diffCell.querySelector('.diff-zero-flag');

      if (qtyEl) {
        qtyEl.classList.remove('text-success', 'text-danger', 'd-none');
        if (hasQtyDiff) {
          qtyEl.classList.add(diff > 0 ? 'text-success' : 'text-danger');
          const formatted = Number(diff.toFixed(3)).toLocaleString('vi-VN');
          qtyEl.textContent = (diff > 0 ? '+' : '') + formatted;
        } else {
          qtyEl.classList.add('d-none');
          qtyEl.textContent = '';
        }
      }
      if (locEl) {
        locEl.classList.toggle('d-none', !hasLocationDiff);
      }
      if (zeroEl) {
        zeroEl.classList.toggle('d-none', hasQtyDiff || hasLocationDiff);
      }
    }

    // ── Màu dòng (chuẩn Design System) ──────────────────────────────
    if (row) {
      row.classList.remove('table-success', 'table-danger', 'table-warning');
      if (hasQtyDiff) {
        row.classList.add(diff > 0 ? 'table-success' : 'table-danger');
      } else if (hasLocationDiff) {
        row.classList.add('table-warning');
      }
    }

    // ── Khối Multi Select Lô+Sê-ri (nếu dòng thuộc nhóm này) ────────
    const existingBlock = document.querySelector('.serial-mode-existing[data-detail-id="' + detailId + '"]');
    const newBlock = document.querySelector('.serial-mode-new[data-detail-id="' + detailId + '"]');
    if (existingBlock && newBlock) {
      const showExisting = diff < 0;
      existingBlock.classList.toggle('d-none', !showExisting);
      newBlock.classList.toggle('d-none', showExisting);

      const requiredCount = String(Math.round(Math.abs(diff)));
      const existingMs = document.getElementById('serialMsExisting_' + detailId);
      const newMs = document.getElementById('serialMsNew_' + detailId);
      if (existingMs) existingMs.dataset.requiredCount = requiredCount;
      if (newMs) newMs.dataset.requiredCount = requiredCount;

      const checkbox = document.querySelector('.detail-cb[value="' + detailId + '"]');
      const activeMs = showExisting ? existingMs : newMs;
      const inactiveMs = showExisting ? newMs : existingMs;

      if (inactiveMs) setupSerialMs(inactiveMs, true);
      if (activeMs) setupSerialMs(activeMs, !checkbox?.checked);

      updateSerialCountHint(detailId);
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.serial-multi-select').forEach(msEl => {
      const detailId = msEl.dataset.detailId;
      const checkbox = document.querySelector('.detail-cb[value="' + detailId + '"]');
      const isActive = getActiveMs(detailId) === msEl;
      setupSerialMs(msEl, !checkbox?.checked || !isActive);

      msEl.addEventListener('change.wms.multi-select', () => {
        updateSerialCountHint(detailId);
        msEl.classList.remove('is-invalid');
      });
    });

    document.querySelectorAll('.detail-cb').forEach(cb => {
      cb.addEventListener('change', function () {
        const detailId = this.value;

        if (this.dataset.needsSerial === '1') {
          recalcRowState(detailId);
        }

        // Chỉ cho sửa Vị trí thực tế / Tồn thực tế khi dòng đang được chọn
        // VÀ loại phiếu kiểm kê gốc cho phép sửa cột đó (data-locked="1"
        // nghĩa là cột này bị khoá vĩnh viễn theo InventoryCheckType - xem
        // $lockActualLocation/$lockActualQty ở đầu file Blade - không bao
        // giờ được mở lại dù dòng có được tick chọn hay không).
        const qtyInput = document.getElementById('actualQty_' + detailId);
        const locSelect = document.querySelector('.actual-location-input[data-detail-id="' + detailId + '"]');
        if (qtyInput) qtyInput.disabled = !this.checked || qtyInput.dataset.locked === '1';
        if (locSelect) locSelect.disabled = !this.checked || locSelect.dataset.locked === '1';
      });
    });

    document.querySelectorAll('.actual-qty-input').forEach(input => {
      input.addEventListener('input', function () {
        recalcRowState(this.dataset.detailId);
      });
    });

    document.querySelectorAll('.actual-location-input').forEach(select => {
      select.addEventListener('change', function () {
        recalcRowState(this.dataset.detailId);
      });
    });

    document.getElementById('adjustmentForm')?.addEventListener('submit', function (e) {
      let hasError = false;

      document.querySelectorAll('.detail-cb[data-needs-serial="1"]:checked').forEach(cb => {
        const msEl = getActiveMs(cb.value);
        if (!msEl) return;
        const required = parseInt(msEl.dataset.requiredCount || '0', 10);
        const selected = getMsValues(msEl).length;

        if (selected !== required) {
          hasError = true;
          msEl.classList.add('is-invalid');
        }
      });

      if (hasError) {
        e.preventDefault();
        alert('Vui lòng nhập/chọn đúng số lượng sê-ri cho các dòng theo dõi Lô + Sê-ri trước khi lưu.');
        return;
      }
    });
  });
</script>
@endpush