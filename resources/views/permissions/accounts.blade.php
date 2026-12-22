@extends('layouts.app')

@section('title', 'Quyền theo người dùng')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item active">Phân quyền</li>
@endsection

@section('content')
  @include('permissions._tabs')

  <div class="card">
    <div class="card-header">
      <form method="GET" class="input-group">
        <input type="text" class="form-control" name="search" maxlength="200" value="{{ request('search') }}"
               placeholder="Tìm theo tên đăng nhập hoặc tên nhân viên">
        <button type="submit" class="btn btn-primary">Tìm</button>
      </form>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr><th>Tên đăng nhập</th><th>Nhân viên</th><th>Chức vụ</th><th>Bộ phận</th><th></th></tr>
        </thead>
        <tbody>
          @forelse ($accounts as $item)
            <tr>
              <td class="fw-medium">{{ $item->username }}</td>
              <td>{{ $item->employee?->name ?? '—' }}</td>
              <td>{{ $item->roles->pluck('name')->join(', ') ?: '—' }}</td>
              <td>{{ $item->employee?->department?->name ?? '—' }}</td>
              <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('permissions.account', $item) }}">Xem quyền</a></td>
            </tr>
          @empty
            <x-ui.empty-state :colspan="5" text="Không tìm thấy tài khoản" />
          @endforelse
        </tbody>
      </table>
    </div>
    <x-ui.pagination :paginator="$accounts" label="tài khoản" />
  </div>
@endsection
