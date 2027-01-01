@extends('layouts.app')

@section('title', 'Phiếu điều chỉnh ' . $adjustment->code)

@section('breadcrumb')
  @php $canViewStocktake = auth()->user()?->can('view', $inventoryCheck) ?? false; @endphp
  <li class="breadcrumb-item">Nghiệp vụ kho</li>
  <li class="breadcrumb-item">
    @if($canViewStocktake)
      <a href="{{ route('stocktakes.index') }}">Kiểm kê</a>
    @else
      Kiểm kê
    @endif
  </li>
  <li class="breadcrumb-item">
    @if($canViewStocktake)
      <a href="{{ route('stocktakes.show', $inventoryCheck) }}">{{ $inventoryCheck->code }}</a>
    @else
      {{ $inventoryCheck->code }}
    @endif
  </li>
  <li class="breadcrumb-item active">{{ $adjustment->code }}</li>
@endsection

@section('content')

@php
  $status      = $adjustment->status;
  $details     = $adjustment->details;
  $groupedDetails = $details->groupBy(fn ($d) => $d->check_detail_id ?? 'row_' . $d->id);

  $plusLines   = $details->filter(fn($d) => (float) $d->diff_qty > 0);
  $minusLines  = $details->filter(fn($d) => (float) $d->diff_qty < 0);
  $totalPlus   = $plusLines->sum(fn($d) => (float) $d->diff_qty);
  $totalMinus  = $minusLines->sum(fn($d) => (float) $d->diff_qty);
  $netTotal    = $totalPlus + $totalMinus;

  $canComplete = $status === \App\Enums\DocumentStatus::Draft;
  $canCancel   = $status === \App\Enums\DocumentStatus::Draft;
@endphp

<x-ui.page-header :title="$adjustment->code">
  <x-slot:badge>
    <x-ui.status-badge :status="$status" />
  </x-slot:badge>
  <x-slot:actions>
    @if($canComplete)
      @can('complete', $adjustment)
        <x-ui.button variant="approve" data-coreui-toggle="modal" data-coreui-target="#approveModal" />
      @endcan
    @endif

    @if($canCancel)
      @can('update', $adjustment)
        <x-ui.button variant="edit" :href="route('stocktakes.adjustment.edit', [$inventoryCheck, $adjustment])" />
      @endcan
    @endif

    @if(auth()->user()?->can('view', $inventoryCheck))
      <x-ui.button variant="back" :href="route('stocktakes.show', $inventoryCheck)" />
    @else
      <x-ui.button variant="back" :href="route('home')" />
    @endif
  </x-slot:actions>
</x-ui.page-header>

<x-ui.section-card title="Thông tin phiếu" class="mb-3">
  <div class="row g-3">
    <x-ui.meta-item label="Mã phiếu" class="col-md-3">
      <x-ui.code :value="$adjustment->code" />
    </x-ui.meta-item>
    <x-ui.meta-item label="Từ phiếu kiểm kê" class="col-md-3">
      @php
        $checkUrl = auth()->user()?->can('view', $inventoryCheck)
          ? route('stocktakes.show', $inventoryCheck)
          : null;
      @endphp
      <x-ui.code :value="$inventoryCheck->code" :href="$checkUrl" />
    </x-ui.meta-item>
    <x-ui.meta-item label="Ngày điều chỉnh" :value="format_date($adjustment->adjustment_date)" class="col-md-3" />
    <x-ui.meta-item label="Ghi chú" :value="$adjustment->note" class="col-md-3" />
  </div>
</x-ui.section-card>

<x-ui.section-card title="Chi tiết phiếu" flush class="mb-3">
  <x-ui.data-table :wrapped="false">
    <x-slot:head>
      <tr>
        <th class="text-center col-idx">#</th>
        <th>Vật tư</th>
        <th class="col-sm">ĐVT</th>
        <th class="text-center col-sm">Lô</th>
        <th class="col-min-180">Sê-ri</th>
        <th class="col-md">Vị trí hệ thống</th>
        <th class="col-md">Vị trí thực tế</th>
        <th class="text-end col-sm">Tồn hệ thống</th>
        <th class="text-end col-sm">Tồn thực tế</th>
        <th class="text-end col-sm">Chênh lệch</th>
      </tr>
    </x-slot:head>

    @forelse($groupedDetails as $group)
    @php
      $first           = $group->first();
      $diff            = (float) $group->sum('diff_qty');
      $hasQtyDiff      = abs($diff) > 0.0001;
      $isPlus          = $diff > 0;
      $hasLocationDiff = $first->actual_location_id !== null
        && $first->system_location_id !== null
        && (int) $first->actual_location_id !== (int) $first->system_location_id;
      $rowClass = $hasQtyDiff
        ? ($isPlus ? 'table-success' : 'table-danger')
        : ($hasLocationDiff ? 'table-warning' : '');
      $serials  = $group->pluck('serial.serial_number')->filter()->values();
    @endphp
    <tr class="{{ $rowClass }}">
      <th scope="row" class="text-center">{{ $loop->iteration }}</th>
      <td><x-ui.entity-cell :name="$first->product->name ?? null" :code="$first->product->code ?? null" /></td>
      <td class="small text-body-secondary">{{ $first->uom->name ?? '-' }}</td>
      <td class="text-center"><x-ui.lot :value="$first->lot?->lot_number" /></td>
      <td class="small text-body-secondary">
        @if($serials->isNotEmpty())
          <div class="d-flex flex-wrap gap-1">
            @foreach($serials as $sn)
              <x-ui.status-badge :label="$sn" color="secondary" class="fw-normal" />
            @endforeach
          </div>
        @else
          -
        @endif
      </td>
      <td><x-ui.entity-cell :name="$first->systemLocation?->name" :code="$first->systemLocation?->code" /></td>
      <td><x-ui.entity-cell :name="$first->actualLocation?->name" :code="$first->actualLocation?->code" /></td>
      <td class="text-end"><x-ui.qty :value="$group->sum('system_qty')" empty="0" /></td>
      <td class="text-end"><x-ui.qty :value="$group->sum('actual_qty')" empty="0" /></td>
      <td class="text-end">
        @if($hasQtyDiff)
          <div class="fw-bold {{ $isPlus ? 'text-success' : 'text-danger' }}">
            {{ $isPlus ? '+' : '' }}{{ format_qty($diff, 3, '0') }}
          </div>
        @elseif(! $hasLocationDiff)
          <span class="text-body-secondary">0</span>
        @endif
        @if($hasLocationDiff)
          <div class="fw-semibold text-warning small">Lệch vị trí</div>
        @endif
      </td>
    </tr>
    @empty
      <x-ui.empty-state :colspan="10" icon="cil-inbox" text="Không có dữ liệu." />
    @endforelse

    @if($details->count() > 0)
      <x-slot:foot>
        <tr>
          <td colspan="7" class="text-end">Tổng:</td>
          <td class="text-end">{{ format_qty($details->sum('system_qty'), 3, '0') }}</td>
          <td class="text-end">{{ format_qty($details->sum('actual_qty'), 3, '0') }}</td>
          <td class="text-end">
            @if($netTotal > 0)
              <span class="text-success">+{{ format_qty($netTotal, 3, '0') }}</span>
            @elseif($netTotal < 0)
              <span class="text-danger">{{ format_qty($netTotal, 3, '0') }}</span>
            @else
              <span class="text-body-secondary">0</span>
            @endif
          </td>
        </tr>
      </x-slot:foot>
    @endif
  </x-ui.data-table>
</x-ui.section-card>

@if($canComplete && auth()->user()->can('complete', $adjustment))
<x-ui.confirm-modal
  id="approveModal"
  title="Xác nhận duyệt"
  confirm-label="Duyệt"
  cancel-label="Đóng"
  variant="success"
  :action="route('stocktakes.adjustment.complete', [$inventoryCheck, $adjustment])"
  :lock-version="$adjustment->lock_version">
  <div class="text-center">
    <p class="text-body-secondary mb-1">
      Xác nhận duyệt phiếu điều chỉnh<br>
      <strong class="text-body">{{ $adjustment->code }}</strong>?
    </p>
    <p class="text-danger mb-0">Tồn kho sẽ được cập nhật ngay lập tức và không thể hoàn tác.</p>
  </div>
</x-ui.confirm-modal>
@endif

@if($canCancel)
<div class="d-flex gap-2 justify-content-end mt-3">
  @can('cancel', $adjustment)
    <x-ui.button variant="cancel" data-coreui-toggle="modal" data-coreui-target="#cancelModal" />
  @endcan
</div>

<x-ui.confirm-modal
  id="cancelModal"
  title="Xác nhận hủy"
  confirm-label="Hủy"
  cancel-label="Đóng"
  variant="danger"
  :action="route('stocktakes.adjustment.cancel', [$inventoryCheck, $adjustment])"
  :lock-version="$adjustment->lock_version">
  <div class="text-center">
    <p class="text-body-secondary mb-1">
      Bạn có chắc muốn hủy phiếu<br>
      <strong class="text-body">{{ $adjustment->code }}</strong>?
    </p>
    <p class="text-danger mb-0">Thao tác này không thể hoàn tác.</p>
  </div>
</x-ui.confirm-modal>
@endif

@endsection
