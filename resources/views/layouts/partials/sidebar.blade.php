<div class="sidebar sidebar-dark sidebar-fixed border-end" id="sidebar">
  <div class="sidebar-header border-bottom">
    <div class="sidebar-brand d-flex align-items-center gap-2">
      <img src="{{ asset('images/MENT.ico') }}" alt="MenT WMS" class="wms-brand-logo flex-shrink-0">
      <span class="sidebar-brand-full fw-semibold fs-5 text-nowrap">MenT WMS</span>
    </div>
    <button class="btn-close d-lg-none" type="button"
      data-coreui-theme="dark"
      aria-label="Đóng"
      onclick="coreui.Sidebar.getOrCreateInstance(document.querySelector('#sidebar')).toggle()">
    </button>
  </div>

  <ul class="sidebar-nav" data-coreui="navigation">

    @can('dashboard.view')
    <li class="nav-item">
      <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}"
         href="{{ route('dashboard') }}">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-speedometer') }}"></use>
        </svg>
        Dashboard
      </a>
    </li>
    @else
    <li class="nav-item">
      <a class="nav-link {{ request()->routeIs('home') ? 'active' : '' }}"
         href="{{ route('home') }}">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-home') }}"></use>
        </svg>
        Trang chủ
      </a>
    </li>
    @endcan

    @canany(['stock_request.view', 'receipt.view', 'issue.view', 'stocktake.view'])
    <li class="nav-title">Nghiệp vụ kho</li>

    @can('stock_request.view')
    <li class="nav-item">
      <a class="nav-link {{ request()->routeIs('stock-requests.*', 'stock-in-requests.*', 'stock-out-requests.*') ? 'active' : '' }}"
         href="{{ route('stock-requests.index') }}">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-description') }}"></use>
        </svg>
        Yêu cầu Nhập/Xuất
      </a>
    </li>
    @endcan

    @canany(['receipt.view', 'issue.view'])
    <li class="nav-item">
      <a class="nav-link {{ request()->routeIs('stock-movements.*', 'receipts.*', 'issues.*') ? 'active' : '' }}"
         href="{{ route('stock-movements.index') }}">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-truck') }}"></use>
        </svg>
        Nhập/Xuất
      </a>
    </li>
    @endcanany

    @can('stocktake.view')
    <li class="nav-item">
      <a class="nav-link {{ request()->routeIs('stocktakes.*') ? 'active' : '' }}"
         href="{{ route('stocktakes.index') }}">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-clipboard') }}"></use>
        </svg>
        Kiểm kê
      </a>
    </li>
    @endcan
    @endcanany

    @canany(['inventory.view', 'ledger.view'])
    <li class="nav-title">Tồn kho</li>

    @can('inventory.view')
    <li class="nav-item">
      <a class="nav-link {{ request()->routeIs('inventory.index') ? 'active' : '' }}"
         href="{{ route('inventory.index') }}">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-storage') }}"></use>
        </svg>
        Tồn kho hiện tại
      </a>
    </li>
    @endcan

    @can('ledger.view')
    <li class="nav-item">
      <a class="nav-link {{ request()->routeIs('inventory.ledger') ? 'active' : '' }}"
         href="{{ route('inventory.ledger') }}">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list-rich') }}"></use>
        </svg>
        Nhật ký giao dịch
      </a>
    </li>
    @endcan
    @endcanany

    @canany(['project.view', 'product.view', 'category.view', 'reorder_rule.view', 'putaway_rule.view', 'supplier.view', 'location.view'])
    <li class="nav-title">Danh mục</li>

    @can('project.view')
    <li class="nav-item">
      <a class="nav-link {{ request()->routeIs('master.sn.*') ? 'active' : '' }}"
        href="{{ route('master.sn.index') }}">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-briefcase') }}"></use>
        </svg>
        Dự án
      </a>
    </li>
    @endcan

    @canany(['product.view', 'category.view', 'reorder_rule.view', 'putaway_rule.view'])
    <li class="nav-group {{ request()->routeIs('master.product.*', 'master.category.*', 'master.reorder-rule.*', 'master.putaway-rule.*') ? 'show' : '' }}">
      <a class="nav-link nav-group-toggle" href="#">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-tags') }}"></use>
        </svg>
        Vật tư
      </a>
      <ul class="nav-group-items compact">
    @can('product.view')
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('master.product.*') ? 'active' : '' }}"
             href="{{ route('master.product.index') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Danh sách vật tư
          </a>
        </li>
    @endcan
    @can('category.view')
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('master.category.*') ? 'active' : '' }}"
             href="{{ route('master.category.index') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Danh mục vật tư
          </a>
        </li>
    @endcan
    @can('reorder_rule.view')
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('master.reorder-rule.*') ? 'active' : '' }}"
             href="{{ route('master.reorder-rule.index') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Gán Min - Max
          </a>
        </li>
    @endcan
    @can('putaway_rule.view')
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('master.putaway-rule.*') ? 'active' : '' }}"
             href="{{ route('master.putaway-rule.index') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Gán gợi ý vị trí nhập
          </a>
        </li>
    @endcan
      </ul>
    </li>
    @endcanany

    @canany(['supplier.view', 'location.view'])
    <li class="nav-group {{ request()->routeIs('master.supplier.*', 'master.location.*') ? 'show' : '' }}">
      <a class="nav-link nav-group-toggle" href="#">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-building') }}"></use>
        </svg>
        Đối tác & Kho
      </a>
      <ul class="nav-group-items compact">
    @can('supplier.view')
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('master.supplier.*') ? 'active' : '' }}"
             href="{{ route('master.supplier.index') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Nhà cung cấp
          </a>
        </li>
    @endcan
    @can('location.view')
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('master.location.*') ? 'active' : '' }}"
             href="{{ route('master.location.index') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Vị trí kho
          </a>
        </li>
    @endcan
      </ul>
    </li>
    @endcanany
    @endcanany

    @canany(['report.view'])
    <li class="nav-title">Báo cáo</li>

    <li class="nav-group {{ request()->routeIs('reports.*') ? 'show' : '' }}">
      <a class="nav-link nav-group-toggle" href="#">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-chart-pie') }}"></use>
        </svg>
        Báo cáo
      </a>
      <ul class="nav-group-items compact">
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('reports.index') ? 'active' : '' }}"
             href="{{ route('reports.index') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Nhập - Xuất - Tồn
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('reports.alerts.below_min') ? 'active' : '' }}"
             href="{{ route('reports.alerts.below_min') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Dưới định mức
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('reports.alerts.near_expiry') ? 'active' : '' }}"
             href="{{ route('reports.alerts.near_expiry') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Sắp hết hạn
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('reports.alerts.slow_moving') ? 'active' : '' }}"
             href="{{ route('reports.alerts.slow_moving') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Tồn đọng
          </a>
        </li>
      </ul>
    </li>

    @endcanany

    @canany(['uom.view', 'department.view', 'employee.view', 'permission.manage', 'activity_log.view'])
    <li class="nav-divider"></li>
    <li class="nav-title">Admin</li>

    @canany(['uom.view', 'department.view', 'employee.view'])
    <li class="nav-group {{ request()->routeIs('master.uom.*', 'master.department.*', 'master.employee.*', 'master.warehouse.*') ? 'show' : '' }}">
      <a class="nav-link nav-group-toggle" href="#">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-settings') }}"></use>
        </svg>
        Quản lý
      </a>
      <ul class="nav-group-items compact">
    @can('uom.view')
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('master.uom.index') ? 'active' : '' }}"
             href="{{ route('master.uom.index') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Đơn vị tính
          </a>
        </li>
    @endcan

    @can('department.view')
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('master.department.*') ? 'active' : '' }}"
             href="{{ route('master.department.index') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Bộ phận
          </a>
        </li>
    @endcan

    @can('employee.view')
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('master.employee.*') ? 'active' : '' }}"
             href="{{ route('master.employee.index') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Nhân viên
          </a>
        </li>
    @endcan
      </ul>
    </li>
    @endcanany

    @can('permission.manage')
    <li class="nav-group {{ request()->routeIs('permissions.*') ? 'show' : '' }}">
      <a class="nav-link nav-group-toggle" href="#">
        <svg class="nav-icon">
          <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-lock-locked') }}"></use>
        </svg>
        Phân quyền
      </a>
      <ul class="nav-group-items compact">
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('permissions.defaults') ? 'active' : '' }}"
             href="{{ route('permissions.defaults') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Quyền mặc định
          </a>
        </li>
        <li class="nav-item">
          <a class="nav-link {{ request()->routeIs('permissions.account*') ? 'active' : '' }}"
             href="{{ route('permissions.accounts') }}">
            <span class="nav-icon"><span class="nav-icon-bullet"></span></span>
            Quyền theo người dùng
          </a>
        </li>
      </ul>
    </li>
    @endcan

    @can('activity_log.view')
    <li class="nav-item">
        <a class="nav-link {{ request()->routeIs('activity-log.*') ? 'active' : '' }}"
        href="{{ route('activity-log.index') }}">
        <svg class="nav-icon">
            <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list-rich') }}"></use>
        </svg>
        Nhật ký hệ thống
        </a>
    </li>
    @endcan

    @endcanany
  </ul>

  <div class="sidebar-footer border-top d-none d-md-flex">
    <button class="sidebar-toggler" type="button" data-coreui-toggle="narrow"></button>
  </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const sidebar    = document.getElementById('sidebar');
  const sidebarObj = () => coreui.Sidebar.getOrCreateInstance(sidebar);

  sidebar.addEventListener('click', function (e) {
    if (!sidebar.classList.contains('sidebar-narrow')) return;

    const toggle = e.target.closest('.nav-group-toggle');
    if (!toggle) return;

    e.preventDefault();
    e.stopPropagation();

    const navGroup = toggle.closest('.nav-group');

    sidebarObj().reset();

    setTimeout(function () {
      if (!navGroup.classList.contains('show')) {
        const navEl = sidebar.querySelector('[data-coreui="navigation"]');
        if (navEl) {
          coreui.Navigation.getOrCreateInstance(navEl);
          toggle.click();
        }
      }
    }, 200);
  });
});
</script>
@endpush

<script>

(function () {
  const sidebar = document.getElementById('sidebar');
  const KEY = 'ment.sidebar';
  const groups = () => [...sidebar.querySelectorAll('.nav-group')];
  const name = g => g.querySelector('.nav-group-toggle').textContent.trim();
  const nav = sidebar.querySelector('.sidebar-nav');

  let saved = {};
  try { saved = JSON.parse(sessionStorage.getItem(KEY)) || {}; } catch (e) {}

  if (saved.narrow) sidebar.classList.add('sidebar-narrow');
  else groups().forEach(g => {
    if (saved.open?.includes(name(g))) g.classList.add('show');
  });

  nav.scrollTop = saved.top || 0;

  window.addEventListener('pagehide', () => {
    try {
      sessionStorage.setItem(KEY, JSON.stringify({
        narrow: sidebar.classList.contains('sidebar-narrow'),
        open: groups().filter(g => g.classList.contains('show')).map(name),
        top: nav.scrollTop,
      }));
    } catch (e) {}
  });
})();
</script>
