<ul class="nav nav-tabs mb-3">
  <li class="nav-item">
    <a class="nav-link {{ request()->routeIs('permissions.defaults') ? 'active' : '' }}" href="{{ route('permissions.defaults') }}">Quyền mặc định</a>
  </li>
  <li class="nav-item">
    <a class="nav-link {{ request()->routeIs('permissions.account*') ? 'active' : '' }}" href="{{ route('permissions.accounts') }}">Quyền theo người dùng</a>
  </li>
</ul>
