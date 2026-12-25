@extends('layouts.app')

@section('title', 'Quyền theo người dùng')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item active">Phân quyền</li>
@endsection

@section('content')
  <x-ui.page-header title="Phân quyền" />

  @include('permissions._tabs')

  <div class="card">
    <x-ui.inline-filter title="Tài khoản người dùng" :action="route('permissions.accounts')" :fields="['search']">
      <div class="input-group wms-filter-search">
        <span class="input-group-text">
          <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
        </span>
        <input type="text" class="form-control" name="search" maxlength="200" value="{{ request('search') }}"
               placeholder="Tìm theo tên đăng nhập hoặc tên nhân viên">
      </div>
    </x-ui.inline-filter>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Tên đăng nhập</th>
              <th>Nhân viên</th>
              <th>Chức vụ</th>
              <th>Bộ phận</th>
              <th class="text-center col-actions-lg">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($accounts as $item)
              <tr>
                <td class="fw-medium">{{ $item->username }}</td>
                <td>{{ $item->employee?->name ?? '—' }}</td>
                <td>{{ $item->roles->pluck('name')->join(', ') ?: '—' }}</td>
                <td>{{ $item->employee?->department?->name ?? '—' }}</td>
                <td class="text-center">
                  <a class="btn btn-sm btn-outline-primary" href="{{ route('permissions.account', $item) }}">
                    <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-lock-locked') }}"></use></svg>
                    Xem quyền
                  </a>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="5" icon="cil-people" text="Không tìm thấy tài khoản" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$accounts" label="tài khoản" />
  </div>
@endsection
