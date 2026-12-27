@extends('layouts.app')

@section('title', 'Quyền theo người dùng')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item">Phân quyền</li>
  <li class="breadcrumb-item active">Quyền theo người dùng</li>
@endsection

@section('content')
  <div class="card">
    <x-ui.inline-filter :action="route('permissions.accounts')" :fields="['search']">
      <div class="input-group wms-filter-search">
        <span class="input-group-text">
          <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
        </span>
        <input type="text" class="form-control" name="search" maxlength="200" value="{{ request('search') }}"
               placeholder="Tìm kiếm theo tên đăng nhập hoặc tên nhân viên"
               aria-label="Tìm kiếm theo tên đăng nhập hoặc tên nhân viên">
      </div>
    </x-ui.inline-filter>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center col-idx">#</th>
              <x-ui.sort-th col="username" label="Tên đăng nhập" class="col-lg" />
              <x-ui.sort-th col="employee" label="Nhân viên" />
              <x-ui.sort-th col="role" label="Chức vụ" class="col-md" />
              <x-ui.sort-th col="department" label="Bộ phận" class="col-lg" />
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($accounts as $index => $item)
              <tr>
                <th scope="row" class="text-center">
                  {{ ($accounts->currentPage() - 1) * $accounts->perPage() + $index + 1 }}
                </th>
                <td><x-ui.code :value="$item->username" /></td>
                <td>
                  @if ($item->employee)
                    <div class="fw-medium">{{ $item->employee->name }}</div>
                    <div><x-ui.code :value="$item->employee->code" empty="" /></div>
                  @else
                    <span class="text-body-secondary">-</span>
                  @endif
                </td>
                <td class="small">{{ $item->roles->pluck('name')->join(', ') ?: '-' }}</td>
                <td class="small">{{ $item->employee?->department?->name ?? '-' }}</td>
                <td class="text-center">
                  <x-ui.row-actions>
                    <a class="btn btn-sm btn-outline-primary"
                       href="{{ route('permissions.account', $item) }}"
                       title="Xem quyền" aria-label="Xem quyền">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-lock-locked') }}"></use></svg>
                    </a>
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="6" icon="cil-people" text="Không tìm thấy tài khoản" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$accounts" label="tài khoản" />
  </div>
@endsection
