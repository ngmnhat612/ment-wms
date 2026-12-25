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
      <x-ui.filter-bar title="Kiểm kê" :action="route('stocktakes.index')" :reset-url="route('stocktakes.index')">
        <div class="col-md-4">
          <x-ui.form-field name="search" label="Tìm kiếm" :value="request('search')" placeholder="Mã phiếu, mục đích..." />
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="check_scope" label="Phạm vi">
            <select class="form-select" name="check_scope" id="check_scope" onchange="this.form.submit()">
              <option value="">Tất cả</option>
              @foreach (\App\Enums\InventoryCheckScope::cases() as $case)
                <option value="{{ $case->value }}" @selected(request('check_scope') == $case->value)>{{ $case->label() }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="check_type" label="Loại kiểm kê">
            <select class="form-select" name="check_type" id="check_type" onchange="this.form.submit()">
              <option value="">Tất cả</option>
              @foreach (\App\Enums\InventoryCheckType::cases() as $case)
                <option value="{{ $case->value }}" @selected(request('check_type') == $case->value)>{{ $case->label() }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="status" label="Trạng thái">
            <select class="form-select" name="status" id="status" onchange="this.form.submit()">
              <option value="">Tất cả</option>
              @foreach (\App\Enums\InventoryCheckStatus::cases() as $case)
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
              <x-ui.sort-th col="code" label="Mã phiếu" class="col-md" />
              <th class="col-md">Phạm vi</th>
              <x-ui.sort-th col="check_type" label="Loại kiểm kê" class="col-md" />
              <x-ui.sort-th col="created_by" label="Người tạo" />
              <x-ui.sort-th col="check_date" label="Ngày kiểm" class="col-md" />
              <x-ui.sort-th col="purpose" label="Mục đích" class="col-lg" />
              <x-ui.sort-th col="note" label="Ghi chú" class="col-lg" />
              <th class="text-center col-status">Trạng thái</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($checks as $index => $check)
              <tr>
                <td class="text-center text-body-secondary">
                  {{ ($checks->currentPage() - 1) * $checks->perPage() + $index + 1 }}
                </td>
                <td>
                  <x-ui.code :value="$check->code" :href="route('stocktakes.show', $check->id)" />
                </td>
                <td class="small">{{ $check->check_scope?->label() ?? '—' }}</td>
                <td class="small">{{ $check->check_type?->label() ?? '—' }}</td>
                <td>
                  @if($check->created_by)
                    <div class="fw-medium">{{ $check->created_by }}</div>
                    <div class="small text-body-secondary font-monospace">{{ $check->created_by_code }}</div>
                  @else
                    —
                  @endif
                </td>
                <td class="small">{{ format_date($check->check_date) }}</td>
                <td class="small text-body-secondary text-truncate cell-truncate" title="{{ $check->purpose }}">
                  {{ $check->purpose ?? '—' }}
                </td>
                <td class="small text-body-secondary text-truncate cell-truncate" title="{{ $check->note }}">
                  {{ $check->note ?? '—' }}
                </td>
                <td class="text-center">
                  <x-ui.status-badge :status="$check->status" />
                </td>
                <td class="text-center">
                  <x-ui.row-actions>
                    <a href="{{ route('stocktakes.show', $check->id) }}"
                       class="btn btn-sm btn-outline-primary" title="Xem chi tiết" aria-label="Xem chi tiết">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list-rich') }}"></use></svg>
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
