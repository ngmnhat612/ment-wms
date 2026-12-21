@extends('layouts.app')

@section('title', 'Phiếu kiểm kê ' . $inventoryCheck->code)

@section('breadcrumb')
  <li class="breadcrumb-item">Nghiệp vụ kho</li>
  <li class="breadcrumb-item"><a href="{{ route('stocktakes.index') }}">Kiểm kê</a></li>
  <li class="breadcrumb-item active">{{ $inventoryCheck->code }}</li>
@endsection

@section('content')

@php
  $status       = $inventoryCheck->status;
  $scope        = $inventoryCheck->check_scope;
  $type         = $inventoryCheck->check_type;
  $activeFreeze = $inventoryCheck->activeFreeze;
  $details      = $inventoryCheck->details;
  $visibleDetails = $visibleDetails ?? $details;
  $uncountedCount = $uncountedCount ?? 0;

  // Nút "Điều chỉnh" hiển thị khi có BẤT KỲ dòng nào lệch SỐ LƯỢNG
  // (diff_qty != 0) HOẶC lệch VỊ TRÍ (actual_location_id đã kiểm khác
  // system_location_id). Trước đây chỉ xét diff_qty, nên kiểm kê "Theo
  // vị trí" (check_type=Location, actual_qty luôn = system_qty, diff_qty
  // luôn = 0) không bao giờ hiện nút dù thực tế có chênh lệch vị trí cần
  // xử lý. form.blade.php (adjustment) tự lọc đúng loại dòng phù hợp với
  // check_type của phiếu, nút này chỉ cần biết "có gì đó để điều chỉnh
  // hay không".
  $hasQtyDiff = $details->contains(fn($d) => (float) $d->diff_qty !== 0.0);

  $hasLocationDiff = $details->contains(fn($d) => $d->actual_location_id !== null
      && $d->system_location_id !== null
      && (int) $d->actual_location_id !== (int) $d->system_location_id);

  $hasDiff = $hasQtyDiff || $hasLocationDiff;

  $canEdit   = $status === \App\Enums\InventoryCheckStatus::Draft;
  $canStart  = $status === \App\Enums\InventoryCheckStatus::Draft;
  $canCancel = in_array($status, [\App\Enums\InventoryCheckStatus::Draft, \App\Enums\InventoryCheckStatus::InProgress]);
@endphp

{{-- HEADER --}}
<x-ui.page-header :title="$inventoryCheck->code">
  <x-slot:badge>
    <x-ui.status-badge :status="$status" />
  </x-slot:badge>

  <x-slot:actions>
    {{-- DRAFT --}}
    @if($canEdit)
      @can('manage', $inventoryCheck)
      <button type="button" class="btn btn-success"
              data-coreui-toggle="modal" data-coreui-target="#startModal">
        Bắt đầu
      </button>
      @endcan

      @can('update', $inventoryCheck)
      <a href="{{ route('stocktakes.edit', $inventoryCheck) }}" class="btn btn-primary">
        Chỉnh sửa
      </a>
      @endcan
    @endif

    @if($details->isNotEmpty())
      <a href="{{ route('stocktakes.print', ['stocktake' => $inventoryCheck, 'assignee' => request('assignee')]) }}"
         target="_blank" class="btn btn-outline-secondary">
        <svg class="icon me-1">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-print') }}"></use>
        </svg>
        In phiếu kiểm kê
      </a>
    @endif

    @if(in_array($status, [\App\Enums\InventoryCheckStatus::InProgress, \App\Enums\InventoryCheckStatus::Completed], true))
      @can('export', $inventoryCheck)
      <a href="{{ route('stocktakes.export-discrepancy', ['stocktake' => $inventoryCheck, 'assignee' => request('assignee')]) }}"
         class="btn btn-outline-success">
        <svg class="icon me-1">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use>
        </svg>
        Xuất Excel chênh lệch
      </a>
      @endcan
    @endif

    {{-- IN_PROGRESS --}}
    @if($status === \App\Enums\InventoryCheckStatus::InProgress)
      @can('manage', $inventoryCheck)
      <form method="POST" action="{{ route('stocktakes.complete', $inventoryCheck) }}"
            onsubmit="return confirm('Hoàn thành kiểm kê? Số liệu tồn thực tế sẽ được chốt lại.')">
        @csrf
        <button class="btn btn-success" @disabled($uncountedCount > 0)>
          Hoàn thành
        </button>
      </form>
      @endcan
    @endif

    @if($status === \App\Enums\InventoryCheckStatus::Completed && $hasDiff)
      @can('adjustment.create')
      <a href="{{ route('stocktakes.adjustment.create', $inventoryCheck) }}" class="btn btn-warning">
        Điều chỉnh
      </a>
      @endcan
    @endif

    <a href="{{ route('stocktakes.index') }}" class="btn btn-outline-secondary">
      Quay lại
    </a>
  </x-slot:actions>
</x-ui.page-header>

@if($status === \App\Enums\InventoryCheckStatus::InProgress && $uncountedCount > 0)
  <div class="alert alert-warning" role="alert">
    Còn <strong>{{ $uncountedCount }}</strong> dòng chưa đếm. Cần đếm hết các dòng trước khi hoàn thành kiểm kê.
  </div>
@endif

{{-- ── THÔNG TIN PHIẾU ── --}}
<div class="card mb-3">
  <div class="card-header fw-semibold d-flex align-items-center" style="min-height:44px">
    Thông tin phiếu
  </div>
  <div class="card-body">
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label mb-1 fw-semibold">Phạm vi</label>
        <div>{{ $scope?->label() ?? '-' }}</div>
      </div>
      <div class="col-md-4">
        <label class="form-label mb-1 fw-semibold">Loại kiểm kê</label>
        <div>{{ $type?->label() ?? '-' }}</div>
      </div>
      <div class="col-md-4">
        <label class="form-label mb-1 fw-semibold">Ngày kiểm kê</label>
        <div>{{ $inventoryCheck->check_date ? \Carbon\Carbon::parse($inventoryCheck->check_date)->format('d/m/Y') : '-' }}</div>
      </div>
      <div class="col-md-4">
        <label class="form-label mb-1 fw-semibold">Mục đích</label>
        <div>{{ $inventoryCheck->purpose ?? '-' }}</div>
      </div>
      <div class="col-md-8">
        <label class="form-label mb-1 fw-semibold">Ghi chú</label>
        <div>{{ $inventoryCheck->note ?? '-' }}</div>
      </div>
    </div>
  </div>
</div>

{{-- ── ĐÓNG BĂNG ── --}}
@if($inventoryCheck->freezes->isNotEmpty())
<div class="card mb-3">
  <div class="card-header fw-semibold d-flex align-items-center" style="min-height:44px">
    Lịch sử đóng băng
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="text-center" style="width:10%">Phạm vi</th>
            <th>Người đóng băng</th>
            <th style="width:14%">Thời điểm đóng băng</th>
            <th style="width:14%">Kết thúc</th>
            <th class="text-center" style="width:10%">Trạng thái</th>
          </tr>
        </thead>
        <tbody>
          @foreach($inventoryCheck->freezes as $freeze)
          <tr>
            <td class="small text-center">{{ $freeze->check_type?->label() ?? '-' }}</td>
            <td class="small">{{ $freeze->frozenBy->employee->name ?? '-' }}</td>
            <td class="small">{{ $freeze->frozen_at?->format('H:i d/m/Y') ?? '-' }}</td>
            <td class="small">{{ $freeze->unfrozen_at?->format('H:i d/m/Y') ?? '-' }}</td>
            <td class="text-center">
              @if($freeze->isActive())
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Đang đóng băng</span>
              @else
                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Kết thúc</span>
              @endif
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>
@endif

{{-- ── ĐIỀU CHỈNH LIÊN QUAN ── --}}
@if($inventoryCheck->adjustments->isNotEmpty())
<div class="card mb-3">
  <div class="card-header fw-semibold d-flex align-items-center" style="min-height:44px">
    Phiếu điều chỉnh liên kết
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="text-center" style="width:4%">#</th>
            <th style="width:10%">Mã phiếu</th>
            <th>Người tạo</th>
            <th>Người duyệt</th>
            <th style="width:14%">Ngày điều chỉnh</th>
            <th class="text-center" style="width:10%">Trạng thái</th>
            <th class="text-center" style="width:10%">Thao tác</th>
          </tr>
        </thead>
        <tbody>
          @foreach($inventoryCheck->adjustments as $index => $adj)
          <tr>
            <td class="text-center text-body-secondary">{{ $index + 1 }}</td>
            <td class="small"><code>{{ $adj->code }}</code></td>
            <td class="small">{{ $adj->createdBy->employee->name ?? '-' }}</td>
            <td class="small">{{ $adj->approvedBy->employee->name ?? '-' }}</td>
            <td class="small">{{ $adj->adjustment_date ? \Carbon\Carbon::parse($adj->adjustment_date)->format('d/m/Y') : '-' }}</td>
            <td class="text-center">
              <x-ui.status-badge :status="$adj->status" />
            </td>
            <td class="text-center">
              <a href="{{ route('stocktakes.adjustment.show', [$inventoryCheck, $adj]) }}" class="btn btn-sm btn-outline-primary">
                <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list-rich') }}"></use></svg>
              </a>
            </td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>
</div>
@endif

{{-- ── CHI TIẾT KIỂM KÊ ── --}}
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center" style="min-height:44px">
    <span class="fw-semibold">Chi tiết kiểm kê</span>
  </div>

  <div class="p-3 border-bottom">
    <x-ui.filter-bar>
        <div class="col-md-4">
        <select class="form-select" name="assignee" aria-label="Lọc theo người đếm" onchange="this.form.submit()">
            <option value="">Tất cả người đếm</option>
            <option value="none" @selected(request('assignee') === 'none')>Chưa giao</option>
            @foreach($counterOptions as $emp)
            <option value="{{ $emp->id }}" @selected((string) request('assignee') === (string) $emp->id)>{{ $emp->name }}</option>
            @endforeach
        </select>
        </div>
        <div class="col-md-4">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="only_diff" id="onlyDiff" value="1"
                @checked(request()->boolean('only_diff')) onchange="this.form.submit()">
            <label class="form-check-label" for="onlyDiff">Chỉ dòng chênh lệch</label>
        </div>
        </div>
    </x-ui.filter-bar>
    </div>

  <div class="card-body p-0">
    @php
      $canAssign = in_array($status, [
        \App\Enums\InventoryCheckStatus::Draft,
        \App\Enums\InventoryCheckStatus::InProgress
      ], true) && auth()->user()->can('manage', $inventoryCheck);
    @endphp

    {{-- Form giao người đếm --}}
    @if($canAssign)
    <form method="POST" action="{{ route('stocktakes.assign-counter', $inventoryCheck) }}"
          id="assignForm" class="d-flex flex-wrap gap-2 align-items-center p-3 border-bottom">
      @csrf

      <label for="assignEmployee" class="form-label mb-0 fw-semibold">Giao người đếm</label>

      <select name="employee_id" id="assignEmployee" class="form-select w-auto">
        <option value="">— Bỏ gán —</option>
        @foreach($counterOptions as $emp)
          <option value="{{ $emp->id }}">{{ $emp->name }}</option>
        @endforeach
      </select>

      <button type="submit" class="btn btn-outline-primary">Gán cho dòng đã chọn</button>

      @error('detail_ids')
        <div class="text-danger small w-100">{{ $message }}</div>
      @enderror
    </form>
    @endif

    @if($status === \App\Enums\InventoryCheckStatus::InProgress
        && in_array($type, [\App\Enums\InventoryCheckType::Location, \App\Enums\InventoryCheckType::Both], true))
    <div class="px-3 pt-3">
        @can('manage', $inventoryCheck)
        <button type="button" class="btn btn-sm btn-outline-secondary" id="markAllInPlace">
        Đánh dấu tất cả đúng vị trí
        </button>
        @endcan
        <small class="text-body-secondary ms-2">Chỉ điền cho dòng chưa chọn vị trí thực tế. Sau đó bấm Lưu.</small>
    </div>
    @endif

    {{-- Form cập nhật số liệu kiểm kê --}}
    <form method="POST" action="{{ route('stocktakes.details.update', $inventoryCheck) }}" id="detailsForm">
      @csrf
      @method('PUT')

      @include('stocktake.partials.lines-table', [
        'details'         => $visibleDetails,
        'canEdit'         => $status === \App\Enums\InventoryCheckStatus::InProgress && auth()->user()->can('manage', $inventoryCheck),
        'highlightDiff'   => in_array($status, [\App\Enums\InventoryCheckStatus::Completed, \App\Enums\InventoryCheckStatus::InProgress]),
        'checkType'       => $type,
        'locationOptions' => $locationOptions ?? [],
        'canAssign'       => $canAssign,
      ])

      @if($status === \App\Enums\InventoryCheckStatus::InProgress && auth()->user()->can('manage', $inventoryCheck))
      <div class="card-footer d-flex justify-content-end">
        <button type="submit" class="btn btn-primary">
          <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
          Lưu số liệu
        </button>
      </div>
      @endif
    </form>
  </div>
</div>

{{-- ── NÚT HỦY ── --}}
@if($canCancel)
<div class="d-flex gap-2 justify-content-end mt-3">
  @can('cancel', $inventoryCheck)
  <button type="button" class="btn btn-outline-danger" data-coreui-toggle="modal" data-coreui-target="#cancelModal">
    Hủy
  </button>
  @endcan
</div>
@endif

{{-- MODAL XÁC NHẬN BẮT ĐẦU --}}
@if($canStart)
<div class="modal fade" id="startModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-header border-0 pb-0">
        <button type="button" class="btn-close" data-coreui-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center px-4 pb-2">
        <svg class="icon icon-3xl text-success mb-3">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-check-circle') }}"></use>
        </svg>
        <h6 class="fw-semibold mb-1">Xác nhận bắt đầu</h6>
        <p class="text-body-secondary small mb-0">
          Bắt đầu kiểm kê phiếu<br>
          <strong class="text-body">{{ $inventoryCheck->code }}</strong>?
        </p>
        <p class="text-warning small mt-1">Hệ thống sẽ đóng băng khu vực kiểm kê liên quan.</p>
      </div>
      <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-coreui-dismiss="modal">Đóng</button>
        <form method="POST" action="{{ route('stocktakes.start', $inventoryCheck) }}" class="d-inline">
          @csrf
          <button type="submit" class="btn btn-success btn-sm">Bắt đầu</button>
        </form>
      </div>
    </div>
  </div>
</div>
@endif

{{-- MODAL XÁC NHẬN HỦY PHIẾU --}}
@if($canCancel)
<div class="modal fade" id="cancelModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-sm">
    <div class="modal-content">
      <div class="modal-header border-0 pb-0">
        <button type="button" class="btn-close" data-coreui-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center px-4 pb-2">
        <svg class="icon icon-3xl text-danger mb-3">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-warning') }}"></use>
        </svg>
        <h6 class="fw-semibold mb-1">Xác nhận hủy</h6>
        <p class="text-body-secondary small mb-0">
          Bạn có chắc muốn hủy phiếu<br>
          <strong class="text-body">{{ $inventoryCheck->code }}</strong>?
        </p>
        <p class="text-danger small mt-1">Thao tác này không thể hoàn tác.</p>
      </div>
      <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-coreui-dismiss="modal">Đóng</button>
        <form method="POST" action="{{ route('stocktakes.cancel', $inventoryCheck) }}" class="d-inline">
          @csrf
          <button type="submit" class="btn btn-danger btn-sm">Hủy</button>
        </form>
      </div>
    </div>
  </div>
</div>
@endif

@endsection

@push('scripts')
<script>
  document.getElementById('checkAllDetails')?.addEventListener('change', (e) => {
    document.querySelectorAll('.js-detail-check').forEach((c) => {
      c.checked = e.target.checked;
    });
  });

  document.getElementById('markAllInPlace')?.addEventListener('click', () => {
    document.querySelectorAll('.actual-location-select').forEach((s) => {
        if (s.value === '' && s.dataset.systemLocation) {
        s.value = s.dataset.systemLocation;
        s.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
  });
</script>
@endpush
