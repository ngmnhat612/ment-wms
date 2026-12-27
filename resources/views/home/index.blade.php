@extends('layouts.app')

@section('title', 'Trang chủ')

@section('content')
  <div class="card">
    <div class="card-body py-5 text-center">
      <img src="{{ asset('images/MENT.ico') }}" alt="MenT WMS" class="wms-login-logo mb-3">
      <h4 class="fw-semibold mb-3">{{ $greeting }}, {{ $displayName }}!</h4>

      <p class="text-body-secondary mb-0">
        Chào mừng bạn đến với Hệ thống Quản lý Kho <strong>MenT WMS</strong>.
        @if($hasAnyMenu)
          Vui lòng chọn chức năng ở thanh điều hướng bên trái để bắt đầu làm việc.
        @endif
      </p>

      @if(! $hasAnyMenu)
        <div class="alert alert-info py-2 mt-4 mb-0 d-inline-flex align-items-center gap-2 small">
          <svg class="icon flex-shrink-0"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-info') }}"></use></svg>
          <span>Tài khoản của bạn chưa được phân quyền chức năng. Vui lòng liên hệ Quản trị viên để được cấp quyền.</span>
        </div>
      @endif
    </div>
  </div>
@endsection
