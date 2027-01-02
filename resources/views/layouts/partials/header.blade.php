@php
  $displayName = auth()->user()->display_name ?: auth()->user()->username;
  $parts = preg_split('/\s+/u', trim($displayName), -1, PREG_SPLIT_NO_EMPTY);
  $initials = mb_strtoupper(
      count($parts) >= 2
          ? mb_substr($parts[0], 0, 1) . mb_substr($parts[count($parts) - 1], 0, 1)
          : mb_substr($displayName, 0, 2)
  );
@endphp

<header class="header header-sticky p-0 mb-4">
  <div class="container-fluid px-4">
    <button class="header-toggler d-lg-none me-2" type="button" aria-label="Mở menu điều hướng"
      onclick="coreui.Sidebar.getOrCreateInstance(document.querySelector('#sidebar')).toggle()">
      <x-ui.icon name="cil-menu" size="lg" />
    </button>

    <nav class="d-none d-md-flex" aria-label="breadcrumb">
      <ol class="breadcrumb my-0">
        @if(request()->routeIs('home'))
          <li class="breadcrumb-item active">Trang chủ</li>
        @else
          <li class="breadcrumb-item">
            <a href="{{ auth()->user()->can('dashboard.view') ? route('dashboard') : route('home') }}">Trang chủ</a>
          </li>
          @yield('breadcrumb')
        @endif
      </ol>
    </nav>

    <ul class="header-nav ms-auto">

      <li class="nav-item dropdown" id="notificationBell"
          data-account="{{ auth()->id() }}"
          data-base="{{ rtrim(url('/'), '/') }}"
          data-index="{{ route('notifications.index') }}"
          data-read-all="{{ route('notifications.read-all') }}">
        <a class="nav-link position-relative" href="#" role="button" aria-label="Thông báo"
           data-coreui-toggle="dropdown" data-coreui-auto-close="outside" data-coreui-display="static">
          <x-ui.icon name="cil-bell" size="lg" />
          <span class="badge rounded-pill bg-danger notification-badge d-none" data-role="badge"></span>
        </a>
        <div class="dropdown-menu dropdown-menu-end pt-0 notification-menu">
          <div class="dropdown-header bg-body-tertiary text-body-secondary fw-semibold rounded-top d-flex justify-content-between align-items-center gap-3 py-2">
            <span>Thông báo</span>
            <button type="button" class="btn btn-link btn-sm p-0" data-role="read-all" disabled>Đánh dấu đã đọc tất cả</button>
          </div>
          <div class="notification-list" data-role="list"></div>
          <div class="dropdown-item-text text-body-secondary py-2" data-role="empty">Không có thông báo mới</div>
        </div>
      </li>
    </ul>

    <ul class="header-nav">
      <li class="nav-item py-1">
        <div class="vr h-100 mx-2 text-body text-opacity-75"></div>
      </li>

      <li class="nav-item dropdown">
        <a class="nav-link py-0 pe-0" href="#" role="button" data-coreui-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="Tài khoản">
          <div class="avatar avatar-md bg-primary text-white fw-semibold">
            {{ $initials }}
          </div>
        </a>
        <ul class="dropdown-menu dropdown-menu-end pt-0">
          <li class="dropdown-header bg-body-tertiary text-body-secondary fw-semibold rounded-top mb-2">
            {{ $displayName }}
            <div class="small text-body-secondary fw-normal">
              {{ auth()->user()->username }}
            </div>
          </li>
          <li>
            <a class="dropdown-item" href="{{ route('profile.edit') }}">
              <x-ui.icon name="cil-settings" class="me-2" />
              Cài đặt tài khoản
            </a>
          </li>
          <li>
            <a class="dropdown-item" href="{{ route('user-guide') }}" target="_blank" rel="noopener">
              <x-ui.icon name="cil-book" class="me-2" />
              Hướng dẫn sử dụng
            </a>
          </li>
          <li>
            <hr class="dropdown-divider">
          </li>
          <li>
            <button type="submit" form="logoutForm" class="dropdown-item">
              <x-ui.icon name="cil-account-logout" class="me-2" />
              Đăng xuất
            </button>
          </li>
        </ul>
      </li>
    </ul>
  </div>
</header>

<form id="logoutForm" method="POST" action="{{ route('logout') }}" class="d-none">
  @csrf
</form>
