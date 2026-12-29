@extends('layouts.app')

@section('title', 'Yêu cầu Nhập/Xuất')

@section('breadcrumb')
  <li class="breadcrumb-item">Nghiệp vụ kho</li>
  <li class="breadcrumb-item active">Yêu cầu Nhập/Xuất</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('stock_request.create')
        <x-ui.button variant="add" label="Yêu cầu nhập" :href="route('stock-in-requests.create')" />
        <x-ui.button variant="add" label="Yêu cầu xuất" :href="route('stock-out-requests.create')" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar :reset-url="route('stock-requests.index')">
        <div class="col-md-6 col-xl-3">
          <x-ui.search-input name="search" placeholder="Tìm kiếm theo mã phiếu" />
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
          <x-ui.date-input prefix="Từ" name="date_from" />
        </div>
        <div class="col-md-6 col-xl">
          <x-ui.date-input prefix="Đến" name="date_to" />
        </div>
      </x-ui.filter-bar>
    </div>

    <x-ui.data-table :paginator="$requests" label="phiếu">
      <x-slot:head>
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
      </x-slot:head>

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
          <td class="fw-medium">{{ $isIn ? 'Yêu cầu nhập' : 'Yêu cầu xuất' }}</td>
          <td>
            <x-ui.code :value="$stockRequest->code" :href="route($showRoute, $stockRequest->id)" />
          </td>
          <td>
            <x-ui.entity-cell :name="$stockRequest->created_by" :code="$stockRequest->created_by_code" />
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
              <x-ui.row-action type="detail" :href="route($showRoute, $stockRequest->id)" />
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="8" icon="cil-truck" text="Chưa có yêu cầu nhập/xuất nào" />
      @endforelse
    </x-ui.data-table>
  </div>

@endsection
