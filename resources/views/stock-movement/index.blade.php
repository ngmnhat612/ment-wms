@extends('layouts.app')

@section('title', 'Nhập/Xuất')

@section('breadcrumb')
  <li class="breadcrumb-item">Nghiệp vụ kho</li>
  <li class="breadcrumb-item active">Nhập/Xuất</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('receipt.create')
        <x-ui.button variant="add" label="Nhập" :href="route('receipts.create')" />
      @endcan
      @can('issue.create')
        <x-ui.button variant="add" label="Xuất" :href="route('issues.create')" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar :action="route('stock-movements.index')" :reset-url="route('stock-movements.index')">
        <div class="col-md-6 col-xl-3">
          <x-ui.search-input name="search" :maxlength="50" placeholder="Tìm kiếm theo mã phiếu" />
        </div>
        <div class="col-md-6 col-xl-2">
          <select class="form-select" name="movement_type" aria-label="Loại" onchange="this.form.submit()">
            <option value="">Loại</option>
            @can('receipt.view')
              <option value="receipt" @selected(request('movement_type') == 'receipt')>Nhập</option>
            @endcan
            @can('issue.view')
              <option value="issue" @selected(request('movement_type') == 'issue')>Xuất</option>
            @endcan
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

    <x-ui.data-table :paginator="$movements" label="phiếu">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <th class="col-xs">Loại</th>
          <x-ui.sort-th col="code" label="Mã phiếu" class="col-md" />
          <x-ui.sort-th col="linked_code" label="Phiếu liên kết" class="col-md" />
          <x-ui.sort-th col="created_by" label="Người tạo" />
          <x-ui.sort-th col="approved_by" label="Người duyệt" />
          <x-ui.sort-th col="created_at" label="Ngày tạo" class="col-md" />
          <x-ui.sort-th col="note" label="Ghi chú" class="col-xl" />
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @php
        $canViewRequest = auth()->user()?->can('stock_request.view') ?? false;
      @endphp

      @forelse ($movements as $index => $movement)
        @php
          $status = $movement->status;
          $isReceipt = $movement->movement_type === 'receipt';
          $showRoute = $isReceipt ? 'receipts.show' : 'issues.show';
          $linkedRoute = $isReceipt ? 'stock-in-requests.show' : 'stock-out-requests.show';
          $linkedHref = ($movement->linked_code && $canViewRequest) ? route($linkedRoute, $movement->linked_id) : null;
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($movements->currentPage() - 1) * $movements->perPage() + $index + 1 }}
          </th>
          <td class="fw-medium">{{ $isReceipt ? 'Nhập' : 'Xuất' }}</td>
          <td>
            <x-ui.code :value="$movement->code" :href="route($showRoute, $movement->id)" />
          </td>
          <td class="small">
            <x-ui.code :value="$movement->linked_code" :href="$linkedHref" />
          </td>
          <td>
            <x-ui.entity-cell :name="$movement->created_by" :code="$movement->created_by_code" />
          </td>
          <td>
            <x-ui.entity-cell :name="$movement->approved_by" :code="$movement->approved_by_code" />
          </td>
          <td class="small">
            {{ format_date($movement->created_at) }}
          </td>
          <td class="small text-body-secondary text-truncate cell-truncate" title="{{ $movement->note }}">
            {{ $movement->note ?? '-' }}
          </td>
          <td class="text-center">
            <x-ui.status-badge :status="$status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              <x-ui.row-action type="detail" :href="route($showRoute, $movement->id)" />
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="10" icon="cil-truck" text="Chưa có phiếu nhập/xuất nào" />
      @endforelse
    </x-ui.data-table>
  </div>

@endsection
