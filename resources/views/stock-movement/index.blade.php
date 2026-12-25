@extends('layouts.app')

@section('title', 'Nhập/Xuất')

@section('breadcrumb')
  <li class="breadcrumb-item">Nghiệp vụ kho</li>
  <li class="breadcrumb-item active">Nhập/Xuất</li>
@endsection

@section('content')

  {{-- HEADER --}}
  <x-ui.page-header>
    <x-slot:actions>
      @can('receipt.create')
      <a href="{{ route('receipts.create') }}" class="btn btn-primary">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
        Nhập
      </a>
      @endcan
      @can('issue.create')
      <a href="{{ route('issues.create') }}" class="btn btn-primary">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
        Xuất
      </a>
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  {{-- BẢNG DANH SÁCH --}}
  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar title="Nhập/Xuất" :action="route('stock-movements.index')" :reset-url="route('stock-movements.index')">
        <div class="col-md-3">
          <x-ui.form-field name="search" label="Tìm kiếm" :value="request('search')" maxlength="50" placeholder="Tìm theo mã phiếu" />
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="movement_type" label="Loại">
            <select class="form-select" name="movement_type" id="movement_type" onchange="this.form.submit()">
              <option value="">Nhập/Xuất</option>
              <option value="receipt" @selected(request('movement_type') == 'receipt')>Nhập</option>
              <option value="issue" @selected(request('movement_type') == 'issue')>Xuất</option>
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
              <th class="col-xs">Loại</th>
              <x-ui.sort-th col="code" label="Mã phiếu" class="col-md" />
              <x-ui.sort-th col="linked_code" label="Phiếu liên kết" class="col-md" />
              <x-ui.sort-th col="created_by" label="Người tạo" />
              <x-ui.sort-th col="approved_by" label="Người duyệt" />
              <x-ui.sort-th col="doc_date" label="Ngày" class="col-md" />
              <x-ui.sort-th col="note" label="Ghi chú" class="col-xl" />
              <th class="text-center col-status">Trạng thái</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($movements as $index => $movement)
              @php
                $status = $movement->status;
                $isReceipt = $movement->movement_type === 'receipt';
                $showRoute = $isReceipt ? 'receipts.show' : 'issues.show';
                $linkedRoute = $isReceipt ? 'stock-in-requests.show' : 'stock-out-requests.show';
              @endphp
              <tr>
                <td class="text-center text-body-secondary">
                  {{ ($movements->currentPage() - 1) * $movements->perPage() + $index + 1 }}
                </td>
                <td class="fw-medium">{{ $isReceipt ? 'Nhập' : 'Xuất' }}</td>
                <td>
                  <x-ui.code :value="$movement->code" :href="route($showRoute, $movement->id)" />
                </td>
                <td class="small">
                  <x-ui.code :value="$movement->linked_code" :href="$movement->linked_code ? route($linkedRoute, $movement->linked_id) : null" />
                </td>
                <td>
                  @if($movement->created_by)
                    <div class="fw-medium">{{ $movement->created_by }}</div>
                    <div class="small text-body-secondary font-monospace">{{ $movement->created_by_code }}</div>
                  @else
                    —
                  @endif
                </td>
                <td>
                  @if($movement->approved_by)
                    <div class="fw-medium">{{ $movement->approved_by }}</div>
                    <div class="small text-body-secondary font-monospace">{{ $movement->approved_by_code }}</div>
                  @else
                    —
                  @endif
                </td>
                <td class="small">
                  {{ format_date($movement->doc_date) }}
                </td>
                <td class="small text-body-secondary text-truncate cell-truncate" title="{{ $movement->note }}">
                  {{ $movement->note ?? '—' }}
                </td>
                <td class="text-center">
                  <x-ui.status-badge :status="$status" />
                </td>
                <td class="text-center">
                  <x-ui.row-actions>
                    <a href="{{ route($showRoute, $movement->id) }}"
                       class="btn btn-sm btn-outline-primary" title="Xem chi tiết" aria-label="Xem chi tiết">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list-rich') }}"></use></svg>
                    </a>
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="10" icon="cil-truck" text="Chưa có phiếu nhập/xuất nào" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$movements" label="phiếu" />
  </div>

@endsection
