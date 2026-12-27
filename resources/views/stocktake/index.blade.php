@extends('layouts.app')

@section('title', 'Kiểm kê')

@section('breadcrumb')
  <li class="breadcrumb-item">Nghiệp vụ kho</li>
  <li class="breadcrumb-item active">Kiểm kê</li>
@endsection

@section('content')

  {{-- HEADER --}}
  <x-ui.page-header>
    <x-slot:actions>
      @can('stocktake.create')
      <a href="{{ route('stocktakes.create') }}" class="btn btn-primary">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
        Kiểm kê
      </a>
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  {{-- BẢNG DANH SÁCH --}}
  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar :action="route('stocktakes.index')" :reset-url="route('stocktakes.index')">
        <div class="col-md-6 col-xl-4">
          <div class="input-group">
            <span class="input-group-text">
              <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
            </span>
            <input type="text" class="form-control" name="search" maxlength="200"
                   value="{{ request('search') }}"
                   placeholder="Tìm kiếm theo mã phiếu hoặc mục đích"
                   aria-label="Tìm kiếm theo mã phiếu hoặc mục đích">
          </div>
        </div>
        <div class="col-md-4 col-xl-2">
          <select class="form-select" name="check_scope" aria-label="Phạm vi" onchange="this.form.submit()">
            <option value="">Phạm vi</option>
            @foreach (\App\Enums\InventoryCheckScope::cases() as $case)
              <option value="{{ $case->value }}" @selected(request('check_scope') == $case->value)>{{ $case->label() }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-4 col-xl-3">
          <select class="form-select" name="check_type" aria-label="Loại kiểm kê" onchange="this.form.submit()">
            <option value="">Loại kiểm kê</option>
            @foreach (\App\Enums\InventoryCheckType::cases() as $case)
              <option value="{{ $case->value }}" @selected(request('check_type') == $case->value)>{{ $case->label() }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-4 col-xl-3">
          <select class="form-select" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
            <option value="">Trạng thái</option>
            @foreach (\App\Enums\InventoryCheckStatus::cases() as $case)
              <option value="{{ $case->value }}" @selected(request('status') == $case->value)>{{ $case->label() }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-6 col-xl-3">
          <div class="input-group">
            <span class="input-group-text">Từ</span>
            <input type="date" class="form-control" name="date_from" value="{{ request('date_from') }}" title="Từ ngày" aria-label="Từ ngày">
          </div>
        </div>
        <div class="col-md-6 col-xl-3">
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
              <x-ui.sort-th col="code" label="Mã phiếu" class="col-md" />
              <th class="col-md">Phạm vi</th>
              <x-ui.sort-th col="check_type" label="Loại kiểm kê" class="col-md" />
              <x-ui.sort-th col="created_by" label="Người tạo" />
              <x-ui.sort-th col="created_at" label="Ngày tạo" class="col-md" />
              <x-ui.sort-th col="purpose" label="Mục đích" class="col-lg" />
              <x-ui.sort-th col="note" label="Ghi chú" class="col-lg" />
              <th class="text-center col-status">Trạng thái</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($checks as $index => $check)
              <tr>
                <th scope="row" class="text-center">
                  {{ ($checks->currentPage() - 1) * $checks->perPage() + $index + 1 }}
                </th>
                <td>
                  <x-ui.code :value="$check->code" :href="route('stocktakes.show', $check->id)" />
                </td>
                <td class="small">{{ $check->check_scope?->label() ?? '-' }}</td>
                <td class="small">{{ $check->check_type?->label() ?? '-' }}</td>
                <td>
                  @if($check->created_by_name)
                    <div class="fw-medium">{{ $check->created_by_name }}</div>
                    @if($check->created_by_code)
                      <div><x-ui.code :value="$check->created_by_code" empty="" /></div>
                    @endif
                  @else
                    <span class="text-body-secondary">-</span>
                  @endif
                </td>
                <td class="small">{{ format_date($check->created_at) }}</td>
                <td class="small text-body-secondary text-truncate cell-truncate" title="{{ $check->purpose }}">
                  {{ $check->purpose ?? '-' }}
                </td>
                <td class="small text-body-secondary text-truncate cell-truncate" title="{{ $check->note }}">
                  {{ $check->note ?? '-' }}
                </td>
                <td class="text-center">
                  <x-ui.status-badge :status="$check->status" />
                </td>
                <td class="text-center">
                  <x-ui.row-actions>
                    <a href="{{ route('stocktakes.show', $check->id) }}"
                       class="btn btn-sm btn-outline-primary" title="Xem chi tiết" aria-label="Xem chi tiết">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list') }}"></use></svg>
                    </a>
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="10" icon="cil-clipboard" text="Chưa có phiếu kiểm kê nào" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$checks" label="phiếu" />
  </div>

@endsection
