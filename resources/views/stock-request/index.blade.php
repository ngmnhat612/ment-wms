@extends('layouts.app')

@section('title', 'Yêu cầu Nhập/Xuất')

@section('breadcrumb')
  <li class="breadcrumb-item">Nghiệp vụ kho</li>
  <li class="breadcrumb-item active">Yêu cầu Nhập/Xuất</li>
@endsection

@section('content')

  {{-- HEADER --}}
  <x-ui.page-header>
    <x-slot:actions>
      @can('stock_request.create')
      <a href="{{ route('stock-in-requests.create') }}" class="btn btn-primary">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
        Yêu cầu nhập
      </a>
      @endcan
      @can('stock_request.create')
      <a href="{{ route('stock-out-requests.create') }}" class="btn btn-primary">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
        Yêu cầu xuất
      </a>
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  {{-- BẢNG DANH SÁCH --}}
  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar :reset-url="route('stock-requests.index')">
        <div class="col-md-6 col-xl-3">
          <div class="input-group">
            <span class="input-group-text">
              <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
            </span>
            <input type="text" class="form-control" name="search" maxlength="200"
                   value="{{ request('search') }}"
                   placeholder="Tìm kiếm theo mã phiếu"
                   aria-label="Tìm kiếm theo mã phiếu">
          </div>
        </div>
        <div class="col-md-6 col-xl-2">
          <select class="form-select" name="request_type" aria-label="Loại" onchange="this.form.submit()">
            <option value="">Loại</option>
            <option value="in" @selected(request('request_type') == 'in')>Nhập</option>
            <option value="out" @selected(request('request_type') == 'out')>Xuất</option>
          </select>
        </div>
        <div class="col-md-6 col-xl-2">
          <select class="form-select" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
            <option value="">Trạng thái</option>
            @foreach (\App\Enums\DocumentStatus::cases() as $case)
              <option value="{{ $case->value }}" @selected(request('status') == $case->value)>{{ $case->label() }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-6 col-xl">
          <div class="input-group">
            <span class="input-group-text">Từ</span>
            <input type="date" class="form-control" name="date_from" value="{{ request('date_from') }}" title="Từ ngày" aria-label="Từ ngày">
          </div>
        </div>
        <div class="col-md-6 col-xl">
          <div class="input-group">
            <span class="input-group-text">Đến</span>
            <input type="date" class="form-control" name="date_to" value="{{ request('date_to') }}" title="Đến ngày" aria-label="Đến ngày">
          </div>
        </div>
      </x-ui.filter-bar>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light text-nowrap">
            <tr>
              <th class="text-center col-idx">#</th>
              <th class="col-md">Loại</th>
              <x-ui.sort-th col="code" label="Mã phiếu" class="col-md" />
              <x-ui.sort-th col="created_by" label="Người tạo" />
              <x-ui.sort-th col="created_at" label="Ngày tạo" class="col-md" />
              <x-ui.sort-th col="note" label="Ghi chú" />
              <th class="text-center col-status">Trạng thái</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($requests as $index => $stockRequest)
              @php
                  $status = $stockRequest->status;
                  $isIn = $stockRequest->request_type === 'in';
                  $showRoute = $isIn ? 'stock-in-requests.show' : 'stock-out-requests.show';
              @endphp
              <tr>
                <th scope="row" class="text-center">
                  {{ ($requests->currentPage() - 1) * $requests->perPage() + $index + 1 }}
                </th>
                <td class="fw-medium">
                  @if ($isIn)
                      Yêu cầu nhập
                  @else
                      Yêu cầu xuất
                  @endif
                </td>
                <td>
                  <x-ui.code :value="$stockRequest->code" :href="route($showRoute, $stockRequest->id)" />
                </td>
                <td>
                  @if($stockRequest->created_by)
                    <div class="fw-medium">{{ $stockRequest->created_by }}</div>
                    <div><x-ui.code :value="$stockRequest->created_by_code" empty="" /></div>
                  @else
                    -
                  @endif
                </td>
                <td class="small">
                  {{ format_date($stockRequest->created_at) }}
                </td>
                <td class="small text-body-secondary text-truncate cell-truncate" title="{{ $stockRequest->note }}">
                  {{ $stockRequest->note ?? '-' }}
                </td>
                <td class="text-center">
                  <x-ui.status-badge :status="$status" />
                </td>
                <td class="text-center">
                  <x-ui.row-actions>
                    <a href="{{ route($showRoute, $stockRequest->id) }}"
                       class="btn btn-sm btn-outline-primary" title="Xem chi tiết" aria-label="Xem chi tiết">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list') }}"></use></svg>
                    </a>
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="8" icon="cil-truck" text="Chưa có yêu cầu nhập/xuất nào" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$requests" label="phiếu" />
  </div>

@endsection
