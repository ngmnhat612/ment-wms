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
  // vừa lệch cả 2 (kiểm kê check_type=Cả 2) — được xử lý đồng thời khi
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
  // $adjustment đang sửa) — tránh chọn trùng 1 dòng chênh lệch ở nhiều
  // phiếu. Khi đang Sửa ($isEdit), các dòng đang thuộc CHÍNH phiếu này
  // vẫn hiển thị bình thường để có thể bỏ chọn/giữ nguyên.
  $diffDetails = $allDiffDetails->filter(function ($d) use ($isEdit, $adjustment) {
    if ($d->locked_by_adjustment_id === null) return true;
    if ($isEdit && $d->locked_by_adjustment_id === $adjustment->id) return true;
    return false;
  });

  // Khóa cột "Vị trí thực tế" / "Tồn thực tế" theo LOẠI phiếu kiểm kê gốc
  // (InventoryCheckType) — chỉ cho sửa tay cột tương ứng với những gì đã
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
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
  <div>
    <h4 class="mb-0 fw-semibold">
      {{ $isEdit ? 'Chỉnh sửa phiếu điều chỉnh' : 'Thêm phiếu điều chỉnh' }}
    </h4>
  </div>

  <div class="d-flex gap-2 flex-wrap">
    <a href="{{ $isEdit ? route('stocktakes.adjustment.show', [$inventoryCheck, $adjustment]) : route('stocktakes.show', $inventoryCheck) }}" class="btn btn-outline-secondary">
      Quay lại
    </a>
  </div>
</div>

@if($errors->any())
  <div class="alert alert-danger alert-dismissible mb-4">
    <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-warning') }}"></use></svg>
    <strong>Vui lòng kiểm tra lại:</strong>
    <ul class="mb-0 mt-1 ps-3">
      @foreach($errors->all() as $e)
        <li>{{ $e }}</li>
      @endforeach
    </ul>
    <button type="button" class="btn-close" data-coreui-dismiss="alert"></button>
  </div>
@endif

@if($diffDetails->isEmpty())
  {{-- Trường hợp này KHÔNG còn xảy ra trong luồng thông thường —
       StockAdjustmentController::create() đã kiểm tra và redirect về
       trang show kèm thông báo flash TRƯỚC KHI render view này (xem
       $hasQtyDiff/$hasLocationDiff ở đó). Giữ lại nhánh rẽ này chỉ như
       một lớp an toàn tối thiểu, phòng code Controller bị sửa sai sau
       này khiến view vẫn được render dù không có dòng nào để chọn. --}}
@else

<form method="POST"
      action="{{ $isEdit ? route('stocktakes.adjustment.update', [$inventoryCheck, $adjustment]) : route('stocktakes.adjustment.store', $inventoryCheck) }}"
      id="adjustmentForm">
  @csrf
  @if($isEdit) @method('PUT') @endif

  {{-- THÔNG TIN CHUNG --}}
  <div class="card mb-3">
    <div class="card-header fw-semibold d-flex align-items-center" style="min-height:44px">
      Thông tin phiếu
    </div>
    <div class="card-body">
      <div class="row g-3">
        <div class="col-sm-3">
          <label class="form-label mb-1 d-block fw-semibold">Mã phiếu</label>
          <input type="text" class="form-control" value="{{ $isEdit ? $adjustment->code : 'TỰ ĐỘNG' }}" disabled>
        </div>
        <div class="col-sm-3">
          <label class="form-label mb-1 d-block fw-semibold">Từ phiếu kiểm kê</label>
          <input type="text" class="form-control" value="{{ $inventoryCheck->code }}" disabled>
        </div>
        <div class="col-sm-3">
          <label class="form-label fw-semibold" for="adjustment_date">
            Ngày điều chỉnh <span class="text-danger">*</span>
          </label>
          <input type="date" class="form-control @error('adjustment_date') is-invalid @enderror"
                 id="adjustment_date" name="adjustment_date"
                 value="{{ old('adjustment_date', $isEdit ? \Carbon\Carbon::parse($adjustment->adjustment_date)->toDateString() : now()->toDateString()) }}">
          @error('adjustment_date')
            <div class="invalid-feedback">{{ $message }}</div>
          @enderror
        </div>
        <div class="col-sm-3">
          <label class="form-label fw-semibold" for="note">Ghi chú</label>
          <textarea class="form-control @error('note') is-invalid @enderror" id="note" name="note"
                    rows="1" maxlength="500" placeholder="Ghi chú">{{ old('note', $isEdit ? $adjustment->note : '') }}</textarea>
          @error('note')
            <div class="invalid-feedback">{{ $message }}</div>
          @enderror
        </div>
      </div>
    </div>
  </div>

  {{-- CHỌN DÒNG CHÊNH LỆCH --}}
  <div class="card mb-3">
    <div class="card-header fw-semibold d-flex justify-content-between align-items-center" style="min-height:44px">
      <span>Chọn dòng cần điều chỉnh</span>
      <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-primary" id="toggleDetailsBtn" onclick="toggleAllDetails()" title="Chọn tất cả">
          <svg class="icon" id="toggleDetailsIcon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-check-circle') }}"></use></svg>
        </button>
      </div>
    </div>

    @error('detail_ids')
      <div class="alert alert-danger py-2 mx-3 mt-3 mb-0">{{ $message }}</div>
    @enderror

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center" style="width:4%">#</th>
              <th style="min-width:160px">Vật tư</th>
              <th style="width:8%">ĐVT</th>
              <th style="width:8%">Lô</th>
              <th style="min-width:200px">Sê-ri <span class="lot-serial-hint text-body-secondary fw-normal small"></span></th>
              <th style="width:9%">Vị trí hệ thống</th>
              <th style="width:9%">Vị trí thực tế</th>
              <th class="text-end" style="width:8%">Tồn hệ thống</th>
              <th class="text-end" style="width:8%">Tồn thực tế</th>
              <th class="text-end" style="width:7%">Chênh lệch</th>
              <th class="text-center" style="width:5%">Chọn</th>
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

              // Nhóm gộp Lô+Sê-ri (serial_id null + tracking Lô+Sê-ri) — KHÔNG
              // còn loại trừ theo hasQtyDiff như trước: Tồn thực tế giờ có
              // thể được sửa tay ngay trên form, khiến 1 dòng ban đầu chỉ
              // lệch vị trí thuần túy (hasQtyDiff=false) trở thành có chênh
              // lệch số lượng sau khi người dùng gõ. Khung chip sê-ri luôn
              // được render sẵn (ẩn/hiện + required-count tính lại bằng JS
              // — xem recalcRowState() trong script bên dưới).
              //
              // NGOẠI LỆ: phiếu kiểm kê theo VỊ TRÍ ($lockActualQty=true)
              // không hề kiểm số lượng, nên Tồn thực tế bị khoá cứng
              // (không sửa được — xem input actual-qty-input bên dưới) và
              // KHÔNG BAO GIỜ phát sinh chênh lệch số lượng thật. Do đó
              // không cần (và không được) bắt chọn/nhập sê-ri ở đây — ẩn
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

              $actualQtyOld       = old('actual_qty.' . $d->id, $d->actual_qty);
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
              <td class="text-center text-body-secondary">{{ $index + 1 }}</td>
              <td>
                <label class="mb-0" for="detail_{{ $d->id }}">
                  <div class="fw-semibold small">{{ $d->product->name ?? '—' }}</div>
                  <div class="text-body-secondary" style="font-size:11px">{{ $d->product->code ?? '' }}</div>
                </label>
              </td>
              <td class="small text-center text-body-secondary">{{ $d->uom->name ?? '—' }}</td>
              <td class="small text-body-secondary">{{ $d->lot->lot_code ?? '—' }}</td>
              <td>
                @if($isLotSerialGroup)
                  {{-- Render sẵn CẢ 2 khối (existing: chọn sê-ri có sẵn để loại bỏ /
                       new: nhập mã sê-ri mới để thêm vào) — JS ẩn/hiện đúng 1 khối
                       theo DẤU của actual_qty hiện tại (kể cả sau khi người dùng sửa
                       tay), xem recalcRowState() trong script bên dưới. Ban đầu ẩn
                       theo $diff gốc để không "nháy" UI khi trang vừa load. --}}
                  <div class="serial-mode-existing" data-detail-id="{{ $d->id }}" style="{{ $diff < 0 ? '' : 'display:none' }}">
                    {{-- CHÊNH LỆCH ÂM — chọn sê-ri có sẵn (giống issue/form.blade.php):
                         ChipInput bị giới hạn theo whitelist $lotSerialOptions (chỉ được
                         chọn các sê-ri đang InStock thật sự trong lô này), có datalist
                         gợi ý gắn vào <input> con qua JS (xem initSerialChip()). --}}
                    <div class="chip-input chip-input-sm serial-chip {{ $checked && $diff < 0 ? '' : 'disabled' }}"
                         id="serialChipExisting_{{ $d->id }}"
                         data-coreui-chip-input
                         data-coreui-name="existing_serial_ids[{{ $d->id }}][]"
                         data-coreui-separator=" "
                         data-coreui-placeholder="{{ $checked ? 'Chọn sê-ri, nhấn <space> để thêm' : '-' }}"
                         data-coreui-disabled="{{ $checked && $diff < 0 ? 'false' : 'true' }}"
                         data-detail-id="{{ $d->id }}"
                         data-mode="existing"
                         data-required-count="{{ $requiredSerialCount }}"
                         data-available-serials='{{ json_encode(collect($lotSerialOptions)->pluck('serial_number')->values()) }}'
                         data-serial-value-map='{{ json_encode(collect($lotSerialOptions)->pluck('id', 'serial_number')) }}'>
                      @foreach($lotSerialOptions as $serial)
                        @continue(!in_array($serial['id'], $preselectedExisting))
                        <span class="chip" data-real-value="{{ $serial['id'] }}">{{ $serial['serial_number'] }}</span>
                      @endforeach
                    </div>
                    {{-- Datalist gợi ý sê-ri hợp lệ — cùng cơ chế issue/form.blade.php:
                         ChipInput không có dropdown gợi ý sẵn có, nên gắn thủ công thuộc
                         tính "list" của <input> con trỏ tới datalist này (xem JS
                         initSerialChip()). --}}
                    <datalist id="serialSuggest_{{ $d->id }}" class="serial-suggest-datalist">
                      @foreach($lotSerialOptions as $serial)
                        <option value="{{ $serial['serial_number'] }}"></option>
                      @endforeach
                    </datalist>
                    @if(empty($lotSerialOptions))
                      <div class="text-danger small mt-1">Không tìm thấy sê-ri nào đang tồn trong lô này.</div>
                    @endif
                  </div>

                  <div class="serial-mode-new" data-detail-id="{{ $d->id }}" style="{{ $diff >= 0 ? '' : 'display:none' }}">
                    {{-- CHÊNH LỆCH DƯƠNG — tạo mã sê-ri mới (giống receipt/form.blade.php):
                         ChipInput nhập tự do, KHÔNG whitelist, KHÔNG datalist gợi ý —
                         người dùng tự đặt mã sê-ri mới hoàn toàn. --}}
                    <div class="chip-input chip-input-sm serial-chip {{ $checked && $diff >= 0 ? '' : 'disabled' }}"
                         id="serialChipNew_{{ $d->id }}"
                         data-coreui-chip-input
                         data-coreui-name="new_serial_numbers[{{ $d->id }}][]"
                         data-coreui-separator=" "
                         data-coreui-placeholder="{{ $checked ? 'Nhập mã, nhấn <space> để tạo Sê-ri' : '-' }}"
                         data-coreui-disabled="{{ $checked && $diff >= 0 ? 'false' : 'true' }}"
                         data-detail-id="{{ $d->id }}"
                         data-mode="new"
                         data-required-count="{{ $requiredSerialCount }}">
                      @foreach($preenteredNew as $sn)
                        @continue(!$sn)
                        <span class="chip">{{ $sn }}</span>
                      @endforeach
                    </div>
                  </div>

                  <div class="small mt-1 serial-count-hint" data-detail-id="{{ $d->id }}"></div>
                @else
                  <span class="text-body-secondary small">—</span>
                @endif
              </td>
              <td class="small text-body-secondary">{{ $d->systemLocation->code ?? '—' }}</td>
              <td>
                <select class="form-select form-select-sm actual-location-input"
                        name="actual_location_id[{{ $d->id }}]"
                        data-detail-id="{{ $d->id }}"
                        data-original="{{ $d->actual_location_id }}"
                        data-locked="{{ $lockActualLocation ? '1' : '0' }}"
                        {{ ($checked && ! $lockActualLocation) ? '' : 'disabled' }}>
                  @foreach($locations as $loc)
                    <option value="{{ $loc->id }}" {{ (int) $actualLocationOld === (int) $loc->id ? 'selected' : '' }}>
                      {{ $loc->code }}
                    </option>
                  @endforeach
                </select>
                @if($lockActualLocation)
                  <div class="small text-body-secondary mt-1">Phiếu kiểm kê theo số lượng — không kiểm vị trí.</div>
                @endif
              </td>
              <td class="text-end">{{ number_format($d->system_qty, 0) }}</td>
              <td class="text-end">
                <input type="number" step="0.001" min="0"
                       class="form-control form-control-sm text-end actual-qty-input"
                       name="actual_qty[{{ $d->id }}]"
                       id="actualQty_{{ $d->id }}"
                       data-detail-id="{{ $d->id }}"
                       data-system-qty="{{ (float) $d->system_qty }}"
                       data-original="{{ (float) $d->actual_qty }}"
                       data-locked="{{ $lockActualQty ? '1' : '0' }}"
                       value="{{ $actualQtyOld }}"
                       {{ ($checked && ! $lockActualQty) ? '' : 'disabled' }}>
                @if($lockActualQty)
                  <div class="small text-body-secondary mt-1">Phiếu kiểm kê theo vị trí — không kiểm số lượng.</div>
                @endif
              </td>
              <td class="text-end fw-bold diff-qty-cell" data-detail-id="{{ $d->id }}">
                <span class="diff-qty-value {{ $hasQtyDiff ? ($isPlus ? 'text-success' : 'text-danger') : 'text-warning' }}">
                  @if($hasQtyDiff)
                    {{ $isPlus ? '+' : '' }}{{ number_format($diff, 0) }}
                  @else
                    <span class="small">Lệch vị trí</span>
                  @endif
                </span>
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
              <td class="text-end">{{ number_format($diffDetails->sum('system_qty'), 0) }}</td>
              <td class="text-end">{{ number_format($diffDetails->sum('actual_qty'), 0) }}</td>
              <td class="text-end">
                @php $totalDiff = $diffDetails->sum('diff_qty'); @endphp
                @if($totalDiff > 0)
                  <span class="text-success">+{{ number_format($totalDiff, 0) }}</span>
                @elseif($totalDiff < 0)
                  <span class="text-danger">{{ number_format($totalDiff, 0) }}</span>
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
    </div>
  </div>

  {{-- ACTIONS --}}
  <div class="d-flex justify-content-end gap-2">
    <a href="{{ $isEdit ? route('stocktakes.adjustment.show', [$inventoryCheck, $adjustment]) : route('stocktakes.show', $inventoryCheck) }}" class="btn btn-outline-secondary">Hủy</a>
    <button type="submit" class="btn btn-primary">
      <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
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
  // CHIP INPUT (Sê-ri) — quản lý bằng 1 instance DUY NHẤT / mỗi dòng.
  //
  // LÝ DO: coreui-chip-only 5.8.0 có dispose() không dọn sạch <input>
  // con khỏi DOM. Nếu dispose() rồi new ChipInput() lại nhiều lần trên
  // cùng element (như khi tick/untick checkbox liên tục), instance mới
  // sẽ "nhặt lại" input con cũ nhưng closure sự kiện bị lẫn giữa 2
  // instance, gây lỗi "Illegal invocation" / "Cannot read properties
  // of null (reading 'readonly')" ngay khi người dùng gõ vào ô.
  //
  // GIẢI PHÁP: chỉ new coreui.ChipInput() một lần duy nhất cho mỗi
  // chipEl (lúc khởi tạo trang). Việc khóa/mở khi tick checkbox được
  // tự quản lý bằng cờ riêng (chipLocked) + thao tác DOM/CSS trực
  // tiếp lên input con, không đụng vào lifecycle nội bộ của thư viện.
  //
  // 2 CHẾ ĐỘ (khớp đúng 2 luồng tham chiếu):
  //  - mode="existing" (chênh lệch âm)  -> giống issue/form.blade.php:
  //    có whitelist (data-available-serials) + datalist gợi ý gắn vào
  //    <input> con qua thuộc tính "list".
  //  - mode="new" (chênh lệch dương)    -> giống receipt/form.blade.php:
  //    nhập tự do, không whitelist, không datalist.
  //
  // SUBMIT: Backend (StockAdjustmentService::expandLotSerialDetails())
  // cần $existing_serial_ids[$id] VÀ $new_serial_numbers[$id] là MẢNG
  // thật (mỗi phần tử 1 sê-ri) — KHÁC với receipt/issue vốn nhận 1
  // STRING space-separated. Hidden input do ChipInput tự sinh chỉ tạo
  // DUY NHẤT 1 input với giá trị nối chuỗi (kể cả sau khi vá đúng
  // separator thành " "), nên PHP nhận đúng 1 phần tử duy nhất, không
  // phải mảng nhiều phần tử — gây lỗi ghép sai (vd "12"+"13" -> "1213")
  // khi Service xử lý bằng array_filter/array_unique. Nên trước khi
  // submit, ta tự build nhiều <input type="hidden" name="...[]"> riêng
  // biệt cho từng giá trị (xem mapExistingChipsToRealIds() và
  // mapNewSerialsToArrayInputs()), đồng thời vô hiệu hẳn hidden input
  // tự sinh của ChipInput để nó không bị gửi kèm gây nhiễu dữ liệu.
  // ══════════════════════════════════════════════════════════════════

  const chipInstances = {};   // chipEl.id -> ChipInput instance (KHÔNG dùng detailId làm
                               // key nữa: mỗi dòng giờ có 2 chip riêng biệt luôn tồn tại
                               // trong DOM cùng lúc — serialChipExisting_ID và
                               // serialChipNew_ID — chỉ ẩn/hiện bằng CSS, nên cần key
                               // unique theo phần tử, không phải theo detailId).
  const chipLocked = {};      // chipEl.id -> boolean (cờ khóa riêng của mình)

  function getChipInput(chipEl) {
    return chipInstances[chipEl.id] || null;
  }

  function getChipValues(chipEl) {
    const ci = getChipInput(chipEl);
    return ci ? ci.getValues() : [];
  }

  // Tạo ChipInput đúng 1 lần cho mỗi chipEl. Gọi lại nhiều lần sẽ không
  // tạo instance mới, chỉ trả về instance đã có.
  function initSerialChip(chipEl) {
    if (chipInstances[chipEl.id]) return chipInstances[chipEl.id];

    // Dùng getOrCreateInstance thay vì "new" trực tiếp — nếu Data API tự
    // động của thư viện (chạy lúc DOMContentLoaded, quét mọi phần tử có
    // [data-coreui-chip-input]) đã lỡ tạo instance trước với disabled=true
    // (đọc từ data-coreui-disabled="true" có sẵn trong HTML gốc), ta lấy
    // lại ĐÚNG instance đó thay vì tạo instance thứ 2 bị Data.set() từ
    // chối lưu (Bootstrap chỉ cho 1 instance/element).
    const ci = coreui.ChipInput.getOrCreateInstance(chipEl, {
      name: chipEl.dataset.coreuiName,
      separator: ' ',
      placeholder: chipEl.dataset.mode === 'existing'
        ? 'Chọn sê-ri, nhấn <space> để thêm'
        : 'Nhập mã, nhấn <space> để tạo Sê-ri'
    });

    // Nếu instance đã bị tạo trước với _disabled=true (do Data API tự
    // động đọc data-coreui-disabled="true"), ép lại field nội bộ này về
    // false ngay bây giờ — đây là field private nhưng không có setter
    // public nào khác trong thư viện để sửa sau khi đã khởi tạo.
    ci._disabled = false;
    if (ci._input) ci._input.disabled = false;

    // Vô hiệu hẳn hidden input tự sinh của ChipInput (_createHiddenInput())
    // — KHÔNG dùng nó để submit, vì Backend cần mảng thật, không phải 1
    // input duy nhất chứa chuỗi gộp. Đổi tên (bỏ name) để chắc chắn nó
    // không được submit kèm, tránh trùng name với các input[] ta tự tạo
    // thủ công lúc submit (mapExistingChipsToRealIds/mapNewSerialsToArrayInputs).
    if (ci._hiddenInput) {
      ci._hiddenInput.disabled = true;
      ci._hiddenInput.removeAttribute('name');
    }

    chipInstances[chipEl.id] = ci;

    if (chipEl.dataset.mode === 'existing') {
      const detailId = chipEl.dataset.detailId;
      const datalist = document.getElementById('serialSuggest_' + detailId);
      const inputEl = chipEl.querySelector('.chip-input-field');
      if (inputEl && datalist) {
        inputEl.setAttribute('list', datalist.id);
      }
    }

    bindSerialChipEvents(chipEl);

    return ci;
  }

  // Khóa/mở ô nhập chỉ bằng DOM/CSS, KHÔNG dispose/re-create instance.
  function applyChipLockUI(chipEl, locked) {
    const detailId = chipEl.dataset.detailId;
    chipLocked[chipEl.id] = locked;

    chipEl.classList.toggle('disabled', locked);

    const inputEl = chipEl.querySelector('.chip-input-field');
    if (inputEl) {
      // Chủ động set disabled=false ở đây — KHÔNG tin tưởng thư viện đã
      // set đúng giá trị lúc khởi tạo. Input HTML native với
      // disabled=true sẽ không nhận được bất kỳ sự kiện chuột/bàn phím
      // nào (kể cả .focus()), đây chính là nguyên nhân "không gõ được".
      inputEl.disabled = false;
      inputEl.style.pointerEvents = locked ? 'none' : '';
      inputEl.style.background = locked ? 'transparent' : '';
      inputEl.setAttribute(
        'placeholder',
        locked ? '-' : (chipEl.dataset.mode === 'existing'
          ? 'Chọn sê-ri, nhấn <space> để thêm'
          : 'Nhập mã, nhấn <space> để tạo Sê-ri')
      );
    }

    chipEl.querySelectorAll('.chip-remove').forEach(btn => {
      btn.style.pointerEvents = locked ? 'none' : '';
      btn.style.opacity = locked ? '0.4' : '';
    });

    updateSerialCountHint(detailId);
  }

  function setupSerialChip(chipEl, disabled) {
    initSerialChip(chipEl);   // đảm bảo đã tạo, KHÔNG tạo lại nếu đã tồn tại
    applyChipLockUI(chipEl, disabled);
    return chipInstances[chipEl.id];
  }

  function bindSerialChipEvents(chipEl) {
    const detailId = chipEl.dataset.detailId;
    const mode = chipEl.dataset.mode;

    chipEl.addEventListener('add.coreui.chip-input', event => {
      // Chặn thêm chip khi đang khóa — dùng cờ riêng, không phải field
      // nội bộ _disabled của thư viện.
      if (chipLocked[chipEl.id]) {
        event.preventDefault();
        return;
      }

      const ci = getChipInput(chipEl);

      // Chỉ áp whitelist cho mode "existing" (chênh lệch âm — chọn sê-ri
      // có sẵn, giống issue/form). Mode "new" (chênh lệch dương) không
      // giới hạn — người dùng tự đặt mã mới tự do, giống receipt/form.
      if (mode === 'existing') {
        let valid = [];
        try { valid = JSON.parse(chipEl.dataset.availableSerials || '[]'); } catch (e) {}

        if (!valid.includes(event.value)) {
          event.preventDefault();
          chipEl.classList.add('is-invalid');
          return;
        }
      }

      if (ci && ci.getValues().includes(event.value)) {
        event.preventDefault();
        chipEl.classList.add('is-invalid');
        return;
      }

      chipEl.classList.remove('is-invalid');
    });

    chipEl.addEventListener('remove.coreui.chip', event => {
      if (chipLocked[chipEl.id]) {
        event.preventDefault();
      }
    });

    chipEl.addEventListener('change.coreui.chip-input', () => {
      updateSerialCountHint(detailId);
      chipEl.classList.remove('is-invalid');

      // Loại mã đã chọn khỏi datalist gợi ý (chỉ mode "existing") — dùng
      // "hidden" thay vì remove() để có thể hiện lại nếu người dùng xóa
      // chip rồi muốn chọn lại từ dropdown.
      if (mode === 'existing') {
        const datalist = document.getElementById('serialSuggest_' + detailId);
        if (datalist) {
          const selected = getChipValues(chipEl);
          [...datalist.options].forEach(o => {
            o.hidden = selected.includes(o.value);
          });
        }
      }
    });
  }

  // Trả về chip ĐANG HIỂN THỊ (existing hoặc new) của 1 dòng — chỉ 1 trong
  // 2 khối hiển thị tại một thời điểm, xem recalcRowState().
  function getActiveChip(detailId) {
    const existing = document.getElementById('serialChipExisting_' + detailId);
    const newEl    = document.getElementById('serialChipNew_' + detailId);
    if (existing && existing.closest('.serial-mode-existing')?.style.display !== 'none') return existing;
    if (newEl && newEl.closest('.serial-mode-new')?.style.display !== 'none') return newEl;
    return null;
  }

  function updateSerialCountHint(detailId) {
    const chipEl = getActiveChip(detailId);
    const checkbox = document.querySelector('.detail-cb[value="' + detailId + '"]');
    const hint = document.querySelector('.serial-count-hint[data-detail-id="' + detailId + '"]');
    if (!chipEl || !checkbox) {
      if (hint) hint.textContent = '';
      return;
    }

    const required = parseInt(chipEl.dataset.requiredCount || '0', 10);
    const selected = getChipValues(chipEl).length;

    if (hint) {
      const label = chipEl.dataset.mode === 'existing' ? 'sê-ri cần loại bỏ' : 'sê-ri mới cần thêm';
      hint.textContent = checkbox.checked ? `Đã chọn ${selected}/${required} ${label}.` : '';
      hint.classList.toggle('text-danger', checkbox.checked && selected !== required);
      hint.classList.toggle('text-success', checkbox.checked && selected === required);
    }
  }

  function mapExistingChipsToRealIds(form) {
    document.querySelectorAll('.serial-chip[data-mode="existing"]').forEach(chipEl => {
      const detailId = chipEl.dataset.detailId;
      const checkbox = document.querySelector('.detail-cb[value="' + detailId + '"]');

      form.querySelectorAll('input[name="existing_serial_ids[' + detailId + '][]"]').forEach(el => el.remove());

      // Chỉ gửi giá trị nếu dòng được chọn VÀ chip này đang thực sự hiển
      // thị (là chip active của dòng đó) — nếu actual_qty đã đổi dấu, chip
      // "existing" bị ẩn dù DOM vẫn còn giữ chip cũ (người dùng chưa xóa),
      // không được gửi lên kẻo lẫn dữ liệu của chế độ trước đó.
      if (!checkbox?.checked || getActiveChip(detailId) !== chipEl) return;

      let valueMap = {};
      try { valueMap = JSON.parse(chipEl.dataset.serialValueMap || '{}'); } catch (e) {}

      getChipValues(chipEl).forEach(serialNumber => {
        const realId = valueMap[serialNumber];
        if (!realId) return;
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'existing_serial_ids[' + detailId + '][]';
        hidden.value = realId;
        form.appendChild(hidden);
      });
    });
  }

  function mapNewSerialsToArrayInputs(form) {
    document.querySelectorAll('.serial-chip[data-mode="new"]').forEach(chipEl => {
      const detailId = chipEl.dataset.detailId;
      const checkbox = document.querySelector('.detail-cb[value="' + detailId + '"]');

      form.querySelectorAll('input[name="new_serial_numbers[' + detailId + '][]"]').forEach(el => el.remove());

      if (!checkbox?.checked || getActiveChip(detailId) !== chipEl) return;

      getChipValues(chipEl).forEach(serialNumber => {
        const trimmed = serialNumber.trim();
        if (!trimmed) return;
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'new_serial_numbers[' + detailId + '][]';
        hidden.value = trimmed;
        form.appendChild(hidden);
      });
    });
  }

  // ══════════════════════════════════════════════════════════════════
  // TỒN THỰC TẾ / VỊ TRÍ THỰC TẾ SỬA TAY — tính lại động
  //
  // Khi người dùng gõ lại "Tồn thực tế" (actual-qty-input), chênh lệch
  // (diff) của dòng đó phải tính lại NGAY trên client để:
  //  1. Cập nhật cột "Chênh lệch" hiển thị (số + màu).
  //  2. Đổi màu dòng (xanh thừa / đỏ thiếu / cam chỉ lệch vị trí).
  //  3. Với dòng gộp Lô+Sê-ri: BẬT đúng khối chip cần dùng (existing nếu
  //     thiếu, new nếu thừa) và cập nhật lại data-required-count =
  //     abs(diff mới) — số sê-ri cần chọn/nhập đổi theo NGAY LẬP TỨC,
  //     không đợi submit mới biết sai.
  // Toàn bộ tính toán này CHỈ có tác dụng UX (validate lại đầy đủ ở
  // server trong StockAdjustmentService::applyActualOverrides() +
  // expandLotSerialDetails() — không tin dữ liệu client).
  // ══════════════════════════════════════════════════════════════════

  function recalcRowState(detailId) {
    const qtyInput = document.getElementById('actualQty_' + detailId);
    if (!qtyInput) return;

    const systemQty = parseFloat(qtyInput.dataset.systemQty || '0');
    const actualQty = parseFloat(qtyInput.value);
    const validQty = isNaN(actualQty) ? systemQty : actualQty;
    const diff = validQty - systemQty;
    const hasQtyDiff = Math.abs(diff) > 0.0001;

    // ── Cột "Chênh lệch" ──────────────────────────────────────────
    const diffCell = document.querySelector('.diff-qty-cell[data-detail-id="' + detailId + '"] .diff-qty-value');
    const row = qtyInput.closest('tr');
    if (diffCell) {
      diffCell.classList.remove('text-success', 'text-danger', 'text-warning');
      if (hasQtyDiff) {
        diffCell.classList.add(diff > 0 ? 'text-success' : 'text-danger');
        diffCell.textContent = (diff > 0 ? '+' : '') + Math.round(diff).toLocaleString('vi-VN');
      } else {
        diffCell.classList.add('text-warning');
        diffCell.innerHTML = '<span class="small">Lệch vị trí</span>';
      }
    }

    // ── Màu dòng (giữ nguyên quy tắc Blade gốc) ─────────────────────
    const locSelect = document.querySelector('.actual-location-input[data-detail-id="' + detailId + '"]');
    const hasLocationDiff = locSelect && String(locSelect.value) !== String(locSelect.dataset.original);
    if (row) {
      row.classList.remove('table-success', 'table-danger', 'table-warning');
      if (hasQtyDiff) {
        row.classList.add(diff > 0 ? 'table-success' : 'table-danger');
      } else if (hasLocationDiff) {
        row.classList.add('table-warning');
      }
    }

    // ── Khối chip Lô+Sê-ri (nếu dòng thuộc nhóm này) ─────────────────
    const existingBlock = document.querySelector('.serial-mode-existing[data-detail-id="' + detailId + '"]');
    const newBlock = document.querySelector('.serial-mode-new[data-detail-id="' + detailId + '"]');
    if (existingBlock && newBlock) {
      const showExisting = diff < 0;
      existingBlock.style.display = showExisting ? '' : 'none';
      newBlock.style.display = showExisting ? 'none' : '';

      const requiredCount = String(Math.round(Math.abs(diff)));
      const existingChip = document.getElementById('serialChipExisting_' + detailId);
      const newChip = document.getElementById('serialChipNew_' + detailId);
      if (existingChip) existingChip.dataset.requiredCount = requiredCount;
      if (newChip) newChip.dataset.requiredCount = requiredCount;

      const checkbox = document.querySelector('.detail-cb[value="' + detailId + '"]');
      const activeChip = showExisting ? existingChip : newChip;
      const inactiveChip = showExisting ? newChip : existingChip;

      // Chip không còn active: khóa lại (không tính vào submit/validate).
      if (inactiveChip) setupSerialChip(inactiveChip, true);
      // Chip active: mở/khóa theo đúng trạng thái checkbox hiện tại.
      if (activeChip) setupSerialChip(activeChip, !checkbox?.checked);

      updateSerialCountHint(detailId);
    }
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.serial-chip').forEach(chipEl => {
      const detailId = chipEl.dataset.detailId;
      const checkbox = document.querySelector('.detail-cb[value="' + detailId + '"]');
      const isActive = getActiveChip(detailId) === chipEl;
      setupSerialChip(chipEl, !checkbox?.checked || !isActive);
    });

    document.querySelectorAll('.detail-cb').forEach(cb => {
      cb.addEventListener('change', function () {
        const detailId = this.value;

        if (this.dataset.needsSerial === '1') {
          recalcRowState(detailId);
        }

        // Chỉ cho sửa Vị trí thực tế / Tồn thực tế khi dòng đang được chọn
        // VÀ loại phiếu kiểm kê gốc cho phép sửa cột đó (data-locked="1"
        // nghĩa là cột này bị khoá vĩnh viễn theo InventoryCheckType — xem
        // $lockActualLocation/$lockActualQty ở đầu file Blade — không bao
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
        const chipEl = getActiveChip(cb.value);
        if (!chipEl) return;
        const required = parseInt(chipEl.dataset.requiredCount || '0', 10);
        const selected = getChipValues(chipEl).length;

        if (selected !== required) {
          hasError = true;
          chipEl.classList.add('is-invalid');
        }
      });

      if (hasError) {
        e.preventDefault();
        alert('Vui lòng nhập/chọn đúng số lượng sê-ri cho các dòng theo dõi Lô + Sê-ri trước khi lưu.');
        return;
      }

      mapExistingChipsToRealIds(this);
      mapNewSerialsToArrayInputs(this);
    });
  });
</script>
@endpush