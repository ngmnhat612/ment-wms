@extends('layouts.app')

@section('title', 'Chi tiết dự án — ' . $sn->name)

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item"><a href="{{ route('master.sn.index') }}">Dự án</a></li>
  <li class="breadcrumb-item active">{{ $sn->name }}</li>
@endsection

@section('content')

  {{-- HEADER --}}
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h4 class="mb-0 fw-semibold">{{ $sn->name }}</h4>
      <small class="text-body-secondary">Vật tư đã Nhập/Xuất cho dự án này</small>
    </div>
    <a href="{{ route('master.sn.index') }}" class="btn btn-outline-secondary">
      <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-arrow-left') }}"></use></svg>
      Quay lại
    </a>
  </div>

  {{-- BỘ LỌC --}}
  <div class="card mb-3">
    <div class="card-body py-2">
      <form method="GET" action="{{ route('master.sn.show', $sn) }}">
        <div class="row g-2 align-items-end">

          <div class="col-sm-6 col-lg-2">
            <label class="form-label mb-1 small fw-medium">Từ ngày</label>
            <input type="date" class="form-control" name="date_from" value="{{ $dateFrom }}">
          </div>

          <div class="col-sm-6 col-lg-2">
            <label class="form-label mb-1 small fw-medium">Đến ngày</label>
            <input type="date" class="form-control" name="date_to" value="{{ $dateTo }}">
          </div>

          <div class="col-sm-6 col-lg-2">
            <label class="form-label mb-1 small fw-medium">Loại</label>
            <select class="form-select" name="direction">
              <option value="">Tất cả</option>
              <option value="in" {{ $direction === 'in' ? 'selected' : '' }}>Nhập</option>
              <option value="out" {{ $direction === 'out' ? 'selected' : '' }}>Xuất</option>
            </select>
          </div>

          <div class="col-sm-6 col-lg-4">
            <label class="form-label mb-1 small fw-medium">Tìm kiếm</label>
            <div class="input-group">
              <span class="input-group-text">
                <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
              </span>
              <input type="text" class="form-control" name="search"
                     value="{{ $search }}"
                     placeholder="Mã phiếu / Mã MenT / tên vật tư / Sê-ri...">
            </div>
          </div>

          <div class="col-sm-6 col-lg-2 d-flex gap-1">
            <button type="submit" class="btn btn-primary flex-fill">
              <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-filter') }}"></use></svg>
            </button>
            @if($direction || $search || $dateFrom || $dateTo)
              <a href="{{ route('master.sn.show', $sn) }}" class="btn btn-outline-danger" title="Xóa lọc">
                <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-x') }}"></use></svg>
              </a>
            @endif
          </div>

        </div>
      </form>
    </div>
  </div>

  {{-- BẢNG --}}
  <div class="card">
    <div class="card-header d-flex align-items-center gap-2">
      <span class="fw-semibold flex-shrink-0">{{ $sn->name }}</span>
      <code class="text-primary">{{ $sn->code }}</code>
      @if(method_exists($ledgers, 'total'))
        <small class="text-body-secondary ms-auto">{{ number_format($ledgers->total()) }} dòng</small>
      @endif
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center" style="width:4%">#</th>
              <th class="text-nowrap">Ngày</th>
              <th style="width:90px">Loại</th>
              <th style="width:110px">Mã MenT</th>
              <th style="min-width:180px">Tên vật tư</th>
              <th>Thông số kỹ thuật</th>
              <th style="width:55px">ĐVT</th>
              <th>Người nhận</th>
              <th>Lô</th>
              <th>Mục đích sử dụng</th>
              <th>Sê-ri</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($ledgers as $index => $row)
              @php
                $isIn = $row->direction === 'in';
              @endphp
              <tr>
                <td class="text-center text-body-secondary">
                  {{ ($ledgers->currentPage() - 1) * $ledgers->perPage() + $index + 1 }}
                </td>
                <td class="small text-body-secondary text-nowrap">
                  {{ \Carbon\Carbon::parse($row->transaction_date)->format('d/m/Y') }}
                </td>
                <td>
                  @if($isIn)
                    <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle rounded-pill" style="font-size:11px">Nhập</span>
                  @else
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill" style="font-size:11px">Xuất</span>
                  @endif
                </td>
                <td>
                  <code class="small text-primary">{{ $row->product_code }}</code>
                </td>
                <td class="fw-medium small">{{ $row->product_name }}</td>
                <td class="small text-body-secondary">{{ $row->specification ?? '—' }}</td>
                <td class="small text-body-secondary">{{ $row->uom_name }}</td>
                <td class="small text-body-secondary">{{ $row->receiver_name ?? '—' }}</td>
                <td class="small">
                  @if($row->lot_number)
                    <code>{{ $row->lot_number }}</code>
                  @else
                    <span class="text-body-secondary">—</span>
                  @endif
                </td>
                <td class="small text-body-secondary">{{ $row->purpose ?? '—' }}</td>
                <td class="small">
                  @if($row->serial_number)
                    <code>{{ $row->serial_number }}</code>
                  @else
                    <span class="text-body-secondary">—</span>
                  @endif
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="11" class="text-center text-body-secondary py-5">
                  <svg class="icon icon-3xl d-block mx-auto mb-2 opacity-25">
                    <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list') }}"></use>
                  </svg>
                  Chưa có vật tư Nhập/Xuất nào cho dự án này.
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    @if(method_exists($ledgers, 'hasPages') && $ledgers->hasPages())
    <div class="card-footer d-flex justify-content-between align-items-center">
      <small class="text-body-secondary">
        Hiển thị {{ $ledgers->firstItem() }}–{{ $ledgers->lastItem() }}
        trong tổng số {{ $ledgers->total() }} dòng
      </small>
      {{ $ledgers->appends(request()->query())->links('pagination::bootstrap-5') }}
    </div>
    @endif
  </div>

@endsection