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

  // Gộp các dòng đã bị tách theo sê-ri (StockAdjustmentService::expandLotSerialDetails())
  // trở lại thành 1 dòng hiển thị mỗi group, giống đúng cách form.blade.php
  // hiển thị lúc nhập/chọn. Các dòng thuộc cùng 1 dòng chênh lệch gốc được
  // Backend cố ý giữ chung check_detail_id (xem comment tại buildExpandedDetail()
  // trong StockAdjustmentService) — dùng lại đúng key đó để nhóm ngược lại
  // trên UI. Dòng không theo dõi lô+sê-ri (chỉ có 1 dòng duy nhất trong
  // group) vẫn hiển thị bình thường, không bị ảnh hưởng.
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
<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
  <div>
    <div class="d-flex align-items-center gap-2 mb-1">
      <h4 class="mb-0 fw-semibold">{{ $adjustment->code }}</h4>
      <span class="{{ $status->badgeClass() }}" style="font-size: 0.8rem;">
        {{ $status->label() }}
      </span>
    </div>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    @if($canComplete)
      @can('complete', $adjustment)
      <form method="POST" action="{{ route('stocktakes.adjustment.complete', [$inventoryCheck, $adjustment]) }}"
            onsubmit="return confirm('Xác nhận điều chỉnh? Tồn kho sẽ được cập nhật ngay lập tức và không thể hoàn tác.')">
        @csrf
        <button class="btn btn-success">
          Duyệt
        </button>
      </form>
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
  </div>
</div>

{{-- THÔNG TIN PHIẾU --}}
<div class="card mb-3">
  <div class="card-header fw-semibold d-flex align-items-center" style="min-height:44px">
    Thông tin phiếu
  </div>
  <div class="card-body">
    <div class="row g-3">
      <div class="col-sm-3">
        <label class="form-label mb-1 d-block fw-semibold">Mã phiếu</label>
        <input type="text" class="form-control" value="{{ $adjustment->code }}" disabled>
      </div>
      <div class="col-sm-3">
        <label class="form-label mb-1 d-block fw-semibold">Từ phiếu kiểm kê</label>
        <input type="text" class="form-control" value="{{ $inventoryCheck->code }}" disabled>
      </div>
      <div class="col-sm-3">
        <label class="form-label fw-semibold">Ngày điều chỉnh</label>
        <input type="text" class="form-control"
               value="{{ $adjustment->adjustment_date ? \Carbon\Carbon::parse($adjustment->adjustment_date)->format('d/m/Y') : '—' }}" disabled>
      </div>
      <div class="col-sm-3">
        <label class="form-label fw-semibold">Ghi chú</label>
        <textarea class="form-control" rows="1" disabled>{{ $adjustment->note }}</textarea>
      </div>
    </div>
  </div>
</div>

{{-- BẢNG CHÊNH LỆCH --}}
<div class="card mb-3">
  <div class="card-header fw-semibold d-flex justify-content-between align-items-center" style="min-height:44px">
    <span class="fw-semibold">Chi tiết điều chỉnh tồn kho</span>
  </div>

  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="text-center" style="width:4%">#</th>
            <th>Vật tư</th>
            <th style="width:8%">ĐVT</th>
            <th style="width:4%">Lô</th>
            <th style="min-width:180px">Sê-ri</th>
            <th style="width:10%">Vị trí hệ thống</th>
            <th style="width:10%">Vị trí thực tế</th>
            <th class="text-end" style="width:8%">Tồn hệ thống</th>
            <th class="text-end" style="width:8%">Tồn thực tế</th>
            <th class="text-end" style="width:8%">Chênh lệch</th>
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
              <div class="text-body-secondary" style="font-size:11px">{{ $first->product->code ?? '' }}</div>
            </td>
            <td class="small text-center text-body-secondary">{{ $first->uom->name ?? '—' }}</td>
            <td class="small text-body-secondary">{{ $first->lot->lot_code ?? '—' }}</td>
            <td class="small text-body-secondary">
              @if($serials->isNotEmpty())
                <div class="d-flex flex-wrap gap-1">
                  @foreach($serials as $sn)
                    <span class="badge bg-secondary-subtle text-secondary-emphasis fw-normal">{{ $sn }}</span>
                  @endforeach
                </div>
              @else
                —
              @endif
            </td>
            <td class="small text-body-secondary">{{ $first->systemLocation->code ?? '—' }}</td>
            <td class="small text-body-secondary">{{ $first->actualLocation->code ?? '—' }}</td>
            <td class="text-end">{{ number_format($group->sum('system_qty'), 0) }}</td>
            <td class="text-end fw-semibold">{{ number_format($group->sum('actual_qty'), 0) }}</td>
            <td class="text-end fw-bold {{ $isPlus ? 'text-success' : 'text-danger' }}">
              {{ $isPlus ? '+' : '' }}{{ number_format($diff, 0) }}
            </td>
          </tr>
          @empty
          <tr>
            <td colspan="10" class="text-center text-body-secondary py-5">Không có dữ liệu.</td>
          </tr>
          @endforelse
        </tbody>
        @if($details->count() > 0)
        <tfoot class="table-light fw-semibold">
          <tr>
            <td colspan="7" class="text-end">Tổng:</td>
            <td class="text-end">{{ number_format($details->sum('system_qty'), 0) }}</td>
            <td class="text-end">{{ number_format($details->sum('actual_qty'), 0) }}</td>
            <td class="text-end">
              <span class="{{ $netTotal >= 0 ? 'text-success' : 'text-danger' }}">
                {{ $netTotal >= 0 ? '+' : '' }}{{ number_format($netTotal, 0) }}
              </span>
            </td>
          </tr>
        </tfoot>
        @endif
      </table>
    </div>
  </div>
</div>

@if($canCancel)
<div class="d-flex gap-2 justify-content-end mt-3">
  @can('cancel', $adjustment)
  <button type="button" class="btn btn-outline-danger" data-coreui-toggle="modal" data-coreui-target="#cancelModal">
    Hủy
  </button>
  @endcan
</div>

{{-- Modal xác nhận Hủy — nút bên trên chỉ mở modal này, KHÔNG submit trực
     tiếp, để tránh Hủy nhầm (thao tác không thể hoàn tác: mở khóa dòng
     InventoryCheckDetail + xoá sê-ri "thừa" đã tạo, xem
     StockAdjustmentService::cancel()). Cùng pattern với modal Hủy của
     stocktake/show.blade.php (phiếu kiểm kê gốc). --}}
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
          <strong class="text-body">{{ $adjustment->code }}</strong>?
        </p>
        <p class="text-danger small mt-1">Thao tác này không thể hoàn tác.</p>
      </div>
      <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-coreui-dismiss="modal">Đóng</button>
        <form method="POST" action="{{ route('stocktakes.adjustment.cancel', [$inventoryCheck, $adjustment]) }}" class="d-inline">
          @csrf
          <button type="submit" class="btn btn-danger btn-sm">Hủy</button>
        </form>
      </div>
    </div>
  </div>
</div>
@endif

@endsection