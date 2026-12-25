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
      <x-ui.filter-bar title="Yêu cầu Nhập/Xuất" :reset-url="route('stock-requests.index')">
        <div class="col-md-3">
          <x-ui.form-field name="search" label="Tìm kiếm" :value="request('search')" placeholder="Tìm theo mã phiếu" />
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="request_type" label="Loại">
            <select class="form-select" name="request_type" id="request_type" onchange="this.form.submit()">
              <option value="">Nhập/Xuất</option>
              <option value="in" @selected(request('request_type') == 'in')>Nhập</option>
              <option value="out" @selected(request('request_type') == 'out')>Xuất</option>
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="status" label="Trạng thái">
            <select class="form-select" name="status" id="status" onchange="this.form.submit()">
              <option value="">Tất cả</option>
              @foreach (\App\Enums\DocumentStatus::cases() as $case)
                <option value="{{ $case->value }}" @selected(request('status') == $case->value)>{{ $case->label() }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="date_from" label="Từ ngày" type="date" :value="request('date_from')" />
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="date_to" label="Đến ngày" type="date" :value="request('date_to')" />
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
              <x-ui.sort-th col="doc_date" label="Ngày yêu cầu" class="col-md" />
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
                <td class="text-center text-body-secondary">
                  {{ ($requests->currentPage() - 1) * $requests->perPage() + $index + 1 }}
                </td>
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
                    <div class="small text-body-secondary font-monospace">{{ $stockRequest->created_by_code }}</div>
                  @else
                    —
                  @endif
                </td>
                <td class="small">
                  {{ format_date($stockRequest->doc_date) }}
                </td>
                <td class="small text-body-secondary text-truncate cell-truncate" title="{{ $stockRequest->note }}">
                  {{ $stockRequest->note ?? '—' }}
                </td>
                <td class="text-center">
                  <x-ui.status-badge :status="$status" />
                </td>
                <td class="text-center">
                  <x-ui.row-actions>
                    <a href="{{ route($showRoute, $stockRequest->id) }}"
                       class="btn btn-sm btn-outline-primary" title="Xem chi tiết" aria-label="Xem chi tiết">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list-rich') }}"></use></svg>
                    </a>
                    @if ($status === \App\Enums\DocumentStatus::Draft)
                      @can('stock_request.delete')
                      <button type="button" class="btn btn-sm btn-outline-danger"
                              data-delete-trigger
                              data-delete-modal="{{ $isIn ? 'deleteModalIn' : 'deleteModalOut' }}"
                              data-delete-id="{{ $stockRequest->id }}"
                              data-delete-name="{{ $stockRequest->code }}"
                              title="Xóa" aria-label="Xóa">
                        <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
                      </button>
                      @endcan
                    @endif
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

  {{-- MODAL XÁC NHẬN XÓA (hai loại phiếu có hai địa chỉ xóa khác nhau) --}}
  <x-ui.delete-modal id="deleteModalIn" noun="phiếu yêu cầu nhập" :base="url('stock-in-requests')" />
  <x-ui.delete-modal id="deleteModalOut" noun="phiếu yêu cầu xuất" :base="url('stock-out-requests')" />

@endsection
