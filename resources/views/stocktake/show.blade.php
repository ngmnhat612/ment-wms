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
    @if($canEdit)
      @can('manage', $inventoryCheck)
      <button type="button" class="btn btn-success" data-coreui-toggle="modal" data-coreui-target="#startModal">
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
         target="_blank" rel="noopener" class="btn btn-outline-secondary">
        <svg class="icon me-1">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-print') }}"></use>
        </svg>
        In phiếu kiểm kê
      </a>
    @endif

    @if(in_array($status, [\App\Enums\InventoryCheckStatus::InProgress, \App\Enums\InventoryCheckStatus::Completed], true))
      @can('export', $inventoryCheck)
      <a href="{{ route('stocktakes.export-discrepancy', ['stocktake' => $inventoryCheck, 'assignee' => request('assignee')]) }}"
         class="btn btn-outline-secondary">
        <svg class="icon me-1">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use>
        </svg>
        Xuất Excel chênh lệch
      </a>
      @endcan
    @endif

    @if($status === \App\Enums\InventoryCheckStatus::InProgress)
      @can('manage', $inventoryCheck)
      <button type="button" class="btn btn-success"
              data-coreui-toggle="modal" data-coreui-target="#completeModal"
              @disabled($uncountedCount > 0)>
        Hoàn thành
      </button>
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

{{-- THÔNG TIN PHIẾU --}}
<x-ui.section-card title="Thông tin phiếu" class="mb-3">
  <div class="row g-3">
    <div class="col-md-4">
      <span class="wms-meta-label">Phạm vi</span>
      <div class="wms-meta-value">{{ $scope?->label() ?? '—' }}</div>
    </div>
    <div class="col-md-4">
      <span class="wms-meta-label">Loại kiểm kê</span>
      <div class="wms-meta-value">{{ $type?->label() ?? '—' }}</div>
    </div>
    <div class="col-md-4">
      <span class="wms-meta-label">Ngày kiểm kê</span>
      <div class="wms-meta-value">{{ format_date($inventoryCheck->check_date) }}</div>
    </div>
    <div class="col-md-4">
      <span class="wms-meta-label">Mục đích</span>
      <div class="wms-meta-value">{{ $inventoryCheck->purpose ?? '—' }}</div>
    </div>
    <div class="col-md-8">
      <span class="wms-meta-label">Ghi chú</span>
      <div class="wms-meta-value">{{ $inventoryCheck->note ?? '—' }}</div>
    </div>
  </div>
</x-ui.section-card>

{{-- ĐÓNG BĂNG --}}
@if($inventoryCheck->freezes->isNotEmpty())
<x-ui.section-card title="Lịch sử đóng băng" flush class="mb-3">
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th class="text-center col-md">Phạm vi</th>
          <th>Người đóng băng</th>
          <th class="col-lg">Thời điểm đóng băng</th>
          <th class="col-lg">Kết thúc</th>
          <th class="text-center col-status">Trạng thái</th>
        </tr>
      </thead>
      <tbody>
        @foreach($inventoryCheck->freezes as $freeze)
        <tr>
          <td class="small text-center">{{ $freeze->check_type?->label() ?? '—' }}</td>
          <td class="small">{{ $freeze->frozenBy->employee->name ?? '—' }}</td>
          <td class="small">{{ $freeze->frozen_at ? format_date($freeze->frozen_at, 'H:i d/m/Y') : '—' }}</td>
          <td class="small">{{ $freeze->unfrozen_at ? format_date($freeze->unfrozen_at, 'H:i d/m/Y') : '—' }}</td>
          <td class="text-center">
            <x-ui.status-badge
              :label="$freeze->isActive() ? 'Đang đóng băng' : 'Kết thúc'"
              :color="$freeze->isActive() ? 'danger' : 'secondary'" />
          </td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</x-ui.section-card>
@endif

{{-- ĐIỀU CHỈNH LIÊN QUAN --}}
@if($inventoryCheck->adjustments->isNotEmpty())
<x-ui.section-card title="Phiếu điều chỉnh liên kết" flush class="mb-3">
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th class="text-center col-idx">#</th>
          <th class="col-md">Mã phiếu</th>
          <th>Người tạo</th>
          <th>Người duyệt</th>
          <th class="col-lg">Ngày điều chỉnh</th>
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </thead>
      <tbody>
        @foreach($inventoryCheck->adjustments as $index => $adj)
        <tr>
          <td class="text-center text-body-secondary">{{ $index + 1 }}</td>
          <td class="small">
            <x-ui.code :value="$adj->code" :href="route('stocktakes.adjustment.show', [$inventoryCheck, $adj])" />
          </td>
          <td class="small">{{ $adj->createdBy->employee->name ?? '—' }}</td>
          <td class="small">{{ $adj->approvedBy->employee->name ?? '—' }}</td>
          <td class="small">{{ format_date($adj->adjustment_date) }}</td>
          <td class="text-center">
            <x-ui.status-badge :status="$adj->status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              <a href="{{ route('stocktakes.adjustment.show', [$inventoryCheck, $adj]) }}"
                 class="btn btn-sm btn-outline-primary" title="Xem chi tiết" aria-label="Xem chi tiết">
                <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list-rich') }}"></use></svg>
              </a>
            </x-ui.row-actions>
          </td>
        </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</x-ui.section-card>
@endif

{{-- CHI TIẾT KIỂM KÊ --}}
<x-ui.section-card title="Chi tiết kiểm kê" flush>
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

  @php
    $canAssign = in_array($status, [
      \App\Enums\InventoryCheckStatus::Draft,
      \App\Enums\InventoryCheckStatus::InProgress
    ], true) && auth()->user()->can('manage', $inventoryCheck);
  @endphp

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

  <form method="POST" action="{{ route('stocktakes.details.update', $inventoryCheck) }}" id="detailsForm" data-submit-loading="Đang lưu...">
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
</x-ui.section-card>

{{-- NÚT HỦY --}}
@if($canCancel)
<div class="d-flex gap-2 justify-content-end mt-3">
  @can('cancel', $inventoryCheck)
  <button type="button" class="btn btn-outline-danger" data-coreui-toggle="modal" data-coreui-target="#cancelModal">
    Hủy
  </button>
  @endcan
</div>
@endif

{{-- MODALS XÁC NHẬN CHUẨN --}}
@if($canStart)
<x-ui.confirm-modal
  id="startModal"
  title="Xác nhận bắt đầu"
  confirm-label="Bắt đầu"
  cancel-label="Đóng"
  variant="success"
  :action="route('stocktakes.start', $inventoryCheck)">
  <div class="text-center">
    <p class="text-body-secondary mb-1">
      Bắt đầu kiểm kê phiếu<br>
      <strong class="text-body">{{ $inventoryCheck->code }}</strong>?
    </p>
    <p class="text-warning mb-0">Hệ thống sẽ đóng băng khu vực kiểm kê liên quan.</p>
  </div>
</x-ui.confirm-modal>
@endif

@if($status === \App\Enums\InventoryCheckStatus::InProgress)
<x-ui.confirm-modal
  id="completeModal"
  title="Xác nhận hoàn thành"
  confirm-label="Hoàn thành"
  cancel-label="Đóng"
  variant="success"
  :action="route('stocktakes.complete', $inventoryCheck)">
  <div class="text-center">
    <p class="text-body-secondary mb-1">
      Hoàn thành kiểm kê phiếu<br>
      <strong class="text-body">{{ $inventoryCheck->code }}</strong>?
    </p>
    <p class="text-success mb-0">Số liệu tồn thực tế sẽ được chốt lại.</p>
  </div>
</x-ui.confirm-modal>
@endif

@if($canCancel)
<x-ui.confirm-modal
  id="cancelModal"
  title="Xác nhận hủy"
  confirm-label="Hủy"
  cancel-label="Đóng"
  variant="danger"
  :action="route('stocktakes.cancel', $inventoryCheck)">
  <div class="text-center">
    <p class="text-body-secondary mb-1">
      Bạn có chắc muốn hủy phiếu<br>
      <strong class="text-body">{{ $inventoryCheck->code }}</strong>?
    </p>
    <p class="text-danger mb-0">Thao tác này không thể hoàn tác.</p>
  </div>
</x-ui.confirm-modal>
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
