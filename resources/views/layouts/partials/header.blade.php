<header class="header sticky p-0 shadow-sm"
        style="height: var(--cui-sidebar-brand-height)">
  <div class="container-fluid px-4">
    <button class="header-toggler" type="button"
      onclick="window.location.href='{{ route('dashboard') }}'"
      style="margin-inline-start: -14px;">
      <svg class="icon icon-lg">
        <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-home') }}"></use>
      </svg>
    </button>

    {{-- Breadcrumb ở header (desktop) --}}
    <nav class="d-none d-md-flex ms-3" aria-label="breadcrumb">
      <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item">
          <a href="{{ route('dashboard') }}">Trang chủ</a>
        </li>
        @yield('breadcrumb')
      </ol>
    </nav>

    <ul class="header-nav ms-auto">
      {{-- Thông báo (resources/js/notifications.js) --}}
      <li class="nav-item dropdown" id="notificationBell"
          data-account="{{ auth()->id() }}"
          data-base="{{ rtrim(url('/'), '/') }}"
          data-index="{{ route('notifications.index') }}"
          data-read-all="{{ route('notifications.read-all') }}">
        <a class="nav-link position-relative" href="#" role="button" aria-label="Thông báo"
           data-coreui-toggle="dropdown" data-coreui-auto-close="outside" data-coreui-display="static">
          <svg class="icon icon-lg">
            <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-bell') }}"></use>
          </svg>
          <span class="badge rounded-pill bg-danger notification-badge d-none" data-role="badge"></span>
        </a>
        <div class="dropdown-menu dropdown-menu-end pt-0 notification-menu">
          <div class="dropdown-header bg-body-tertiary d-flex justify-content-between align-items-center gap-3 py-2">
            <span class="fw-semibold">Thông báo</span>
            <button type="button" class="btn btn-link btn-sm p-0" data-role="read-all" disabled>Đánh dấu đã đọc tất cả</button>
          </div>
          <div class="notification-list" data-role="list"></div>
          <div class="dropdown-item-text text-body-secondary py-2" data-role="empty">Không có thông báo mới</div>
        </div>
      </li>

      {{-- Avatar + dropdown user --}}
      <li class="nav-item dropdown">
        <a class="nav-link" href="#" role="button" data-coreui-toggle="dropdown">
          <svg class="icon icon-lg text-body-secondary">
            <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-user') }}"></use>
          </svg>
        </a>
        <ul class="dropdown-menu dropdown-menu-end pt-0">
          <li class="dropdown-header bg-body-tertiary text-body-secondary fw-semibold rounded-top mb-2">
            {{ auth()->user()->display_name }}
            <div class="small text-body-secondary fw-normal">
              {{ auth()->user()->username }}
            </div>
          </li>
          <li>
            <a class="dropdown-item" href="{{ route('profile.edit') }}">
              <svg class="icon me-2">
                <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-settings') }}"></use>
              </svg>
              Cài đặt
            </a>
          </li>
          <li>
              <hr class="dropdown-divider">
          </li>
          <li>
              <button type="submit" form="logoutForm" class="dropdown-item">
                  <svg class="icon me-2">
                      <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-account-logout') }}"></use>
                  </svg>
                  Đăng xuất
              </button>
          </li>
        </ul>
      </li>
    </ul>
  </div>
</header>

{{-- Form logout — đặt ngoài header để tránh lồng form --}}
<form id="logoutForm" method="POST" action="{{ route('logout') }}" class="d-none">
    @csrf
</form>
