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

<x-ui.page-header :title="$inventoryCheck->code">
  <x-slot:badge>
    <x-ui.status-badge :status="$status" />
  </x-slot:badge>

  <x-slot:actions>
    @if($canEdit)
      @can('manage', $inventoryCheck)
        <x-ui.button variant="complete" label="Bắt đầu"
                data-coreui-toggle="modal" data-coreui-target="#startModal"
                :disabled="($unassignedCount ?? 0) > 0" />
      @endcan

      @can('update', $inventoryCheck)
        <x-ui.button variant="edit" :href="route('stocktakes.edit', $inventoryCheck)" />
      @endcan
    @endif

    @if($status === \App\Enums\InventoryCheckStatus::InProgress)
      @can('manage', $inventoryCheck)
        <x-ui.button variant="complete"
                data-coreui-toggle="modal" data-coreui-target="#completeModal"
                :disabled="$uncountedCount > 0" />
      @endcan
    @endif

    @if(in_array($status, [\App\Enums\InventoryCheckStatus::Adjusting, \App\Enums\InventoryCheckStatus::Completed], true) && $hasDiff)
      @can('adjustment.create')
        <x-ui.button variant="custom" color="warning" label="Điều chỉnh" :href="route('stocktakes.adjustment.create', $inventoryCheck)" />
      @endcan
    @endif

    @if(in_array($status, [\App\Enums\InventoryCheckStatus::InProgress, \App\Enums\InventoryCheckStatus::Adjusting, \App\Enums\InventoryCheckStatus::Completed], true))
      @can('export', $inventoryCheck)
        <x-ui.button variant="excel" :href="route('stocktakes.export-discrepancy', ['stocktake' => $inventoryCheck, 'assignee' => request('assignee')])" title="Xuất Excel chênh lệch" />
      @endcan
    @endif

    @if($details->isNotEmpty() && $status !== \App\Enums\InventoryCheckStatus::Cancelled)
      @can('print', $inventoryCheck)
        <x-ui.button variant="print" :href="route('stocktakes.print', ['stocktake' => $inventoryCheck, 'assignee' => request('assignee')])" target="_blank" rel="noopener" />
      @endcan
    @endif

    <x-ui.button variant="back" :href="route('stocktakes.index')" />
  </x-slot:actions>
</x-ui.page-header>

<x-ui.form-errors class="mb-3" />

@if($status === \App\Enums\InventoryCheckStatus::Draft && ($unassignedCount ?? 0) > 0)
  <x-ui.alert type="warning" class="mb-3">
    Còn <strong>{{ $unassignedCount }}</strong> dòng chưa gán người kiểm. Cần gán đủ người kiểm trước khi bắt đầu kiểm kê.
  </x-ui.alert>
@endif

@if($status === \App\Enums\InventoryCheckStatus::InProgress && $uncountedCount > 0)
  <x-ui.alert type="warning" class="mb-3">
    Còn <strong>{{ $uncountedCount }}</strong> dòng chưa đếm. Cần đếm hết các dòng trước khi hoàn thành kiểm kê.
  </x-ui.alert>
@endif

<x-ui.section-card title="Thông tin phiếu" class="mb-3">
  <div class="row g-3">
    <x-ui.meta-item label="Phạm vi" :value="$scope?->label()" class="col-md-4" />
    <x-ui.meta-item label="Loại kiểm kê" :value="$type?->label()" class="col-md-4" />
    <x-ui.meta-item label="Ngày kiểm kê" :value="format_date($inventoryCheck->check_date)" class="col-md-4" />
    <x-ui.meta-item label="Mục đích" :value="$inventoryCheck->purpose" class="col-md-4" />
    <x-ui.meta-item label="Ghi chú" :value="$inventoryCheck->note" class="col-md-8" />
  </div>
</x-ui.section-card>

@if($inventoryCheck->freezes->isNotEmpty())
<x-ui.section-card title="Lịch sử đóng băng" flush class="mb-3">
  <x-ui.data-table :wrapped="false">
    <x-slot:head>
      <tr>
        <th class="text-center col-idx">#</th>
        <th class="text-center col-md">Phạm vi</th>
        <th>Người đóng băng</th>
        <th class="col-lg">Thời điểm đóng băng</th>
        <th class="col-lg">Kết thúc</th>
        <th class="text-center col-status">Trạng thái</th>
      </tr>
    </x-slot:head>
    @foreach($inventoryCheck->freezes as $freeze)
    <tr>
      <th scope="row" class="text-center">{{ $loop->iteration }}</th>
      <td class="small text-center">{{ $freeze->check_type?->label() ?? '-' }}</td>
      <td><x-ui.entity-cell :name="$freeze->frozenBy?->employee?->name" :code="$freeze->frozenBy?->employee?->code" /></td>
      <td class="small">{{ $freeze->frozen_at ? format_date($freeze->frozen_at, 'H:i d/m/Y') : '-' }}</td>
      <td class="small">{{ $freeze->unfrozen_at ? format_date($freeze->unfrozen_at, 'H:i d/m/Y') : '-' }}</td>
      <td class="text-center">
        <x-ui.status-badge
          :label="$freeze->isActive() ? 'Đóng băng' : 'Kết thúc'"
          :color="$freeze->isActive() ? 'danger' : 'secondary'" />
      </td>
    </tr>
    @endforeach
  </x-ui.data-table>
</x-ui.section-card>
@endif

@if($inventoryCheck->adjustments->isNotEmpty())
<x-ui.section-card title="Phiếu điều chỉnh liên kết" flush class="mb-3">
  <x-ui.data-table :wrapped="false">
    <x-slot:head>
      <tr>
        <th class="text-center col-idx">#</th>
        <th class="col-md">Mã phiếu</th>
        <th>Người tạo</th>
        <th>Người duyệt</th>
        <th class="col-lg">Ngày tạo</th>
        <th class="text-center col-status">Trạng thái</th>
        <th class="text-center col-actions">Thao tác</th>
      </tr>
    </x-slot:head>
    @foreach($inventoryCheck->adjustments as $index => $adj)
    @php
      $canViewAdj = auth()->user()?->can('view', $adj) ?? false;
      $adjUrl = $canViewAdj ? route('stocktakes.adjustment.show', [$inventoryCheck, $adj]) : null;
    @endphp
    <tr>
      <th scope="row" class="text-center">{{ $index + 1 }}</th>
      <td>
        <x-ui.code :value="$adj->code" :href="$adjUrl" />
      </td>
      <td><x-ui.entity-cell :name="$adj->createdBy?->employee?->name" :code="$adj->createdBy?->employee?->code" /></td>
      <td><x-ui.entity-cell :name="$adj->approvedBy?->employee?->name" :code="$adj->approvedBy?->employee?->code" /></td>
      <td class="small">{{ format_date($adj->created_at) }}</td>
      <td class="text-center">
        <x-ui.status-badge :status="$adj->status" />
      </td>
      <td class="text-center">
        @if ($canViewAdj)
          <x-ui.row-actions>
            <x-ui.row-action type="detail" :href="$adjUrl" />
          </x-ui.row-actions>
        @else
          <span class="text-body-secondary">-</span>
        @endif
      </td>
    </tr>
    @endforeach
  </x-ui.data-table>
</x-ui.section-card>
@endif

<x-ui.section-card title="Chi tiết kiểm kê" flush>
  @php
    $canAssign = $status === \App\Enums\InventoryCheckStatus::Draft
      && auth()->user()->can('manage', $inventoryCheck);
@endphp

  <div class="p-3 border-bottom">
    <x-ui.filter-bar>
      <div class="col-md-4">
        <select class="form-select" name="assignee" aria-label="Người kiểm" onchange="this.form.submit()">
          <option value="">Người kiểm</option>
          <option value="none" @selected(request('assignee') === 'none')>Chưa giao</option>
          @foreach($counterOptions as $emp)
            <option value="{{ $emp->id }}" @selected((string) request('assignee') === (string) $emp->id)>{{ $emp->code }} - {{ $emp->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-4">
        <select class="form-select" name="only_diff" aria-label="Chênh lệch" onchange="this.form.submit()">
          <option value="">Tất cả dòng</option>
          <option value="1" @selected(request()->boolean('only_diff'))>Chỉ dòng chênh lệch</option>
        </select>
      </div>
    </x-ui.filter-bar>

    @if($canAssign)
    <form method="POST" action="{{ route('stocktakes.assign-counter', $inventoryCheck) }}"
          id="assignForm" class="mt-3 pt-3 border-top">
      @csrf
      <input type="hidden" name="lock_version" value="{{ $inventoryCheck->lock_version }}">
      <div class="wms-filter-layout">
        <div class="wms-filter-fields d-flex flex-wrap gap-2 align-items-center">
          <label for="assignEmployee" class="form-label mb-0 fw-semibold">Giao người kiểm</label>

          <div class="wms-filter-search">
            <x-ui.autocomplete name="employee_id" id="assignEmployee" :options="$counterOptions" option-code="code" placeholder="Bỏ gán hoặc tìm người kiểm" empty-label="- Bỏ gán -" />
          </div>
        </div>
        <div class="wms-filter-actions">
          <button type="submit" class="btn btn-primary">Gán</button>
        </div>
      </div>

      @error('detail_ids')
        <div class="text-danger small mt-2">{{ $message }}</div>
      @enderror
    </form>
    @endif
  </div>

  <form method="POST" action="{{ route('stocktakes.details.update', $inventoryCheck) }}" id="detailsForm" data-submit-loading="Đang lưu...">
    @csrf
    @method('PUT')

    @include('stocktake.partials.lines-table', [
      'details'         => $visibleDetails,
      'canEdit'         => $status === \App\Enums\InventoryCheckStatus::InProgress && auth()->user()->can('recordCount', $inventoryCheck),
      'highlightDiff'   => in_array($status, [\App\Enums\InventoryCheckStatus::InProgress, \App\Enums\InventoryCheckStatus::Adjusting, \App\Enums\InventoryCheckStatus::Completed], true),
      'checkType'       => $type,
      'locationOptions' => $locationOptions ?? [],
      'canAssign'       => $canAssign,
    ])

    @if($status === \App\Enums\InventoryCheckStatus::InProgress && auth()->user()->can('recordCount', $inventoryCheck))
    <div class="card-footer d-flex justify-content-end">
      <x-ui.button variant="save" />
    </div>
    @endif
  </form>
</x-ui.section-card>

@if($canCancel)
<div class="d-flex gap-2 justify-content-end mt-3">
  @can('cancel', $inventoryCheck)
    <x-ui.button variant="cancel" data-coreui-toggle="modal" data-coreui-target="#cancelModal" />
  @endcan
</div>
@endif

@if($canStart)
<x-ui.confirm-modal
  id="startModal"
  title="Xác nhận bắt đầu"
  confirm-label="Bắt đầu"
  cancel-label="Đóng"
  variant="success"
  :action="route('stocktakes.start', $inventoryCheck)"
  :lock-version="$inventoryCheck->lock_version">
  <div class="text-center">
    <p class="text-body-secondary mb-1">
      Bắt đầu kiểm kê phiếu<br>
      <strong class="text-body">{{ $inventoryCheck->code }}</strong>?
    </p>
    <p class="text-warning mb-0">Hệ thống sẽ đóng băng khu vực kiểm kê liên quan.</p>
  </div>
</x-ui.confirm-modal>
@endif

@if($status === \App\Enums\InventoryCheckStatus::InProgress && auth()->user()->can('manage', $inventoryCheck))
<x-ui.confirm-modal
  id="completeModal"
  title="Xác nhận hoàn thành"
  confirm-label="Hoàn thành"
  cancel-label="Đóng"
  variant="success"
  :action="route('stocktakes.complete', $inventoryCheck)"
  :lock-version="$inventoryCheck->lock_version">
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
  :action="route('stocktakes.cancel', $inventoryCheck)"
  :lock-version="$inventoryCheck->lock_version">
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

  document.getElementById('detailsForm')?.addEventListener('input', (e) => {
    const dirtyInput = e.target.closest('tr')?.querySelector('[data-row-dirty]');
    if (dirtyInput) dirtyInput.value = '1';
  });

  document.getElementById('detailsForm')?.addEventListener('change', (e) => {
    const dirtyInput = e.target.closest('tr')?.querySelector('[data-row-dirty]');
    if (dirtyInput) dirtyInput.value = '1';
  });
</script>
@endpush
