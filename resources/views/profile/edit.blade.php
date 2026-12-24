@extends('layouts.app')

@section('title', 'Cài đặt tài khoản — Warehouse System')

@section('breadcrumb')
  <li class="breadcrumb-item active">Cài đặt tài khoản</li>
@endsection

@section('content')

  <x-ui.page-header title="Cài đặt tài khoản" />

  <div class="row g-4">

    {{-- Thông tin cá nhân --}}
    <div class="col-lg-6">
      <div class="card h-100">
        <div class="card-header fw-semibold">
          <svg class="icon me-2 text-primary"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-user') }}"></use></svg>
          Thông tin cá nhân
        </div>
        <div class="card-body">
          <form method="POST" action="{{ route('profile.update') }}">
            @csrf
            @method('PATCH')

            <div class="mb-3">
              <x-ui.form-field name="username" label="Tên đăng nhập" :value="$account->username" disabled
                help="Tên đăng nhập không thể thay đổi." />
            </div>

            <div class="mb-3">
              <x-ui.form-field name="name" label="Họ và tên" :value="$employee->name" required
                maxlength="200" autocomplete="name" />
            </div>

            <div class="mb-3">
              <x-ui.form-field name="phone_number" label="Số điện thoại" :value="$employee->phone_number"
                maxlength="20" autocomplete="tel" pattern="[0-9+\- ]+" title="Chỉ gồm chữ số, dấu cách, + và -." />
            </div>

            <div class="mb-4">
              <x-ui.form-field name="department" label="Bộ phận" :value="$employee->department?->name ?? '—'" disabled />
            </div>

            <button type="submit" class="btn btn-primary">
              <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
              Lưu thay đổi
            </button>
          </form>
        </div>
      </div>
    </div>

    {{-- Đổi mật khẩu --}}
    <div class="col-lg-6">
      <div class="card h-100">
        <div class="card-header fw-semibold">
          <svg class="icon me-2 text-warning"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-lock-locked') }}"></use></svg>
          Đổi mật khẩu
        </div>
        <div class="card-body">
          <form method="POST" action="{{ route('password.update') }}">
            @csrf
            @method('PUT')

            <div class="mb-3">
              <label for="current_password" class="form-label fw-medium">Mật khẩu hiện tại <span class="text-danger">*</span></label>
              <input type="password" id="current_password" name="current_password"
                class="form-control @error('current_password', 'updatePassword') is-invalid @enderror"
                autocomplete="current-password">
              @error('current_password', 'updatePassword')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>

            <div class="mb-3">
              <label for="password" class="form-label fw-medium">Mật khẩu mới <span class="text-danger">*</span></label>
              <input type="password" id="password" name="password"
                class="form-control @error('password', 'updatePassword') is-invalid @enderror"
                autocomplete="new-password">
              @error('password', 'updatePassword')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>

            <div class="mb-4">
              <label for="password_confirmation" class="form-label fw-medium">Xác nhận mật khẩu <span class="text-danger">*</span></label>
              <input type="password" id="password_confirmation" name="password_confirmation"
                class="form-control @error('password_confirmation', 'updatePassword') is-invalid @enderror"
                autocomplete="new-password">
              @error('password_confirmation', 'updatePassword')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>

            @if (session('status') === 'password-updated')
              <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                Mật khẩu đã được cập nhật.
                <button type="button" class="btn-close" data-coreui-dismiss="alert"></button>
              </div>
            @endif

            <button type="submit" class="btn btn-warning">
              <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-lock-locked') }}"></use></svg>
              Đổi mật khẩu
            </button>
          </form>
        </div>
      </div>
    </div>

  </div>

@endsection
