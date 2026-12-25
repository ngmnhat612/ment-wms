@extends('layouts.app')

@section('title', 'Phiếu điều chỉnh ' . $adjustment->code)

@section('breadcrumb')
  <li class="breadcrumb-item">Nghiệp vụ kho</li>
  <li class="breadcrumb-item"><a href="{{ route('stocktakes.index') }}">Kiểm kê</a></li>
  <li class="breadcrumb-item"><a href="{{ route('stocktakes.show', $inventoryCheck) }}">{{ $inventoryCheck->code }}</a></li>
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

{{-- HEADER --}}
<x-ui.page-header :title="$adjustment->code">
  <x-slot:badge>
    <x-ui.status-badge :status="$status" />
  </x-slot:badge>
  <x-slot:actions>
    @if($canComplete)
      @can('complete', $adjustment)
      <button type="button" class="btn btn-success" data-coreui-toggle="modal" data-coreui-target="#approveModal">
        Duyệt
      </button>
      @endcan
    @endif

    @if($canCancel)
      @can('update', $adjustment)
      <a href="{{ route('stocktakes.adjustment.edit', [$inventoryCheck, $adjustment]) }}" class="btn btn-primary">
        Chỉnh sửa
      </a>
      @endcan
    @endif

    <a href="{{ route('stocktakes.show', $inventoryCheck) }}" class="btn btn-outline-secondary">
      Quay lại
    </a>
  </x-slot:actions>
</x-ui.page-header>

{{-- THÔNG TIN PHIẾU --}}
<x-ui.section-card title="Thông tin phiếu" class="mb-3">
  <div class="row g-3">
    <div class="col-md-3">
      <span class="wms-meta-label">Mã phiếu</span>
      <div class="wms-meta-value"><x-ui.code :value="$adjustment->code" /></div>
    </div>
    <div class="col-md-3">
      <span class="wms-meta-label">Từ phiếu kiểm kê</span>
      <div class="wms-meta-value">
        <x-ui.code :value="$inventoryCheck->code" :href="route('stocktakes.show', $inventoryCheck)" />
      </div>
    </div>
    <div class="col-md-3">
      <span class="wms-meta-label">Ngày điều chỉnh</span>
      <div class="wms-meta-value">{{ format_date($adjustment->adjustment_date) }}</div>
    </div>
    <div class="col-md-3">
      <span class="wms-meta-label">Ghi chú</span>
      <div class="wms-meta-value">{{ $adjustment->note ?? '—' }}</div>
    </div>
  </div>
</x-ui.section-card>

{{-- BẢNG CHÊNH LỆCH --}}
<x-ui.section-card title="Chi tiết điều chỉnh tồn kho" flush class="mb-3">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light text-nowrap">
        <tr>
          <th class="text-center col-idx">#</th>
          <th>Vật tư</th>
          <th class="col-sm text-center">ĐVT</th>
          <th class="col-sm">Lô</th>
          <th class="col-min-180">Sê-ri</th>
          <th class="col-md">Vị trí hệ thống</th>
          <th class="col-md">Vị trí thực tế</th>
          <th class="text-end col-sm">Tồn hệ thống</th>
          <th class="text-end col-sm">Tồn thực tế</th>
          <th class="text-end col-sm">Chênh lệch</th>
        </tr>
      </thead>
      <tbody>
        @forelse($groupedDetails as $group)
        @php
          $first    = $group->first();
          $diff     = (float) $group->sum('diff_qty');
          $isPlus   = $diff > 0;
          $rowClass = $isPlus ? 'table-success' : 'table-danger';
          $serials  = $group->pluck('serial.serial_number')->filter()->values();
        @endphp
        <tr class="{{ $rowClass }}">
          <td class="text-center text-body-secondary">{{ $loop->iteration }}</td>
          <td>
            <div class="fw-semibold small">{{ $first->product->name ?? '—' }}</div>
            <div class="text-body-secondary wms-cell-sub font-monospace">{{ $first->product->code ?? '' }}</div>
          </td>
          <td class="small text-center text-body-secondary">{{ $first->uom->name ?? '—' }}</td>
          <td class="small text-body-secondary">{{ $first->lot->lot_code ?? '—' }}</td>
          <td class="small text-body-secondary">
            @if($serials->isNotEmpty())
              <div class="d-flex flex-wrap gap-1">
                @foreach($serials as $sn)
                  <x-ui.status-badge :label="$sn" color="secondary" class="fw-normal" />
                @endforeach
              </div>
            @else
              —
            @endif
          </td>
          <td class="small text-body-secondary">{{ $first->systemLocation->code ?? '—' }}</td>
          <td class="small text-body-secondary">{{ $first->actualLocation->code ?? '—' }}</td>
          <td class="text-end">{{ format_qty($group->sum('system_qty'), 3, '0') }}</td>
          <td class="text-end fw-semibold">{{ format_qty($group->sum('actual_qty'), 3, '0') }}</td>
          <td class="text-end fw-bold {{ $isPlus ? 'text-success' : 'text-danger' }}">
            {{ $isPlus ? '+' : '' }}{{ format_qty($diff, 3, '0') }}
          </td>
        </tr>
        @empty
          <x-ui.empty-state :colspan="10" icon="cil-inbox" text="Không có dữ liệu." />
        @endforelse
      </tbody>
      @if($details->count() > 0)
      <tfoot class="table-light fw-semibold">
        <tr>
          <td colspan="7" class="text-end">Tổng:</td>
          <td class="text-end">{{ format_qty($details->sum('system_qty'), 3, '0') }}</td>
          <td class="text-end">{{ format_qty($details->sum('actual_qty'), 3, '0') }}</td>
          <td class="text-end">
            <span class="{{ $netTotal >= 0 ? 'text-success' : 'text-danger' }}">
              {{ $netTotal >= 0 ? '+' : '' }}{{ format_qty($netTotal, 3, '0') }}
            </span>
          </td>
        </tr>
      </tfoot>
      @endif
    </table>
  </div>
</x-ui.section-card>

@if($canComplete)
<x-ui.confirm-modal
  id="approveModal"
  title="Xác nhận duyệt"
  confirm-label="Duyệt"
  cancel-label="Đóng"
  variant="success"
  :action="route('stocktakes.adjustment.complete', [$inventoryCheck, $adjustment])">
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
  <button type="button" class="btn btn-outline-danger" data-coreui-toggle="modal" data-coreui-target="#cancelModal">
    Hủy
  </button>
  @endcan
</div>

<x-ui.confirm-modal
  id="cancelModal"
  title="Xác nhận hủy"
  confirm-label="Hủy"
  cancel-label="Đóng"
  variant="danger"
  :action="route('stocktakes.adjustment.cancel', [$inventoryCheck, $adjustment])">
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
