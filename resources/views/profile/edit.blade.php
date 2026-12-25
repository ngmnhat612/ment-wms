@extends('layouts.app')

@section('title', 'Cài đặt tài khoản')

@section('breadcrumb')
  <li class="breadcrumb-item active">Cài đặt tài khoản</li>
@endsection

@section('content')

  <x-ui.page-header title="Cài đặt tài khoản" />

  <div class="row g-4">

    {{-- Thông tin cá nhân --}}
    <div class="col-lg-6">
      <x-ui.section-card title="Thông tin cá nhân" icon="cil-user" icon-color="primary" class="h-100">
        <form method="POST" action="{{ route('profile.update') }}" data-submit-loading="Đang lưu...">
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
      </x-ui.section-card>
    </div>

    {{-- Đổi mật khẩu --}}
    <div class="col-lg-6">
      <x-ui.section-card title="Đổi mật khẩu" icon="cil-lock-locked" icon-color="warning" class="h-100">
        <form method="POST" action="{{ route('password.update') }}" data-submit-loading="Đang lưu...">
          @csrf
          @method('PUT')

          <div class="mb-3">
            <x-ui.form-field name="current_password" label="Mật khẩu hiện tại" type="password" required
              error-bag="updatePassword" autocomplete="current-password" />
          </div>

          <div class="mb-3">
            <x-ui.form-field name="password" label="Mật khẩu mới" type="password" required
              error-bag="updatePassword" autocomplete="new-password" />
          </div>

          <div class="mb-4">
            <x-ui.form-field name="password_confirmation" label="Xác nhận mật khẩu" type="password" required
              error-bag="updatePassword" autocomplete="new-password" />
          </div>

          @if (session('status') === 'password-updated')
            <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
              Mật khẩu đã được cập nhật.
              <button type="button" class="btn-close" data-coreui-dismiss="alert" aria-label="Đóng"></button>
            </div>
          @endif

          <button type="submit" class="btn btn-primary">
            <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-lock-locked') }}"></use></svg>
            Đổi mật khẩu
          </button>
        </form>
      </x-ui.section-card>
    </div>

  </div>

@endsection
