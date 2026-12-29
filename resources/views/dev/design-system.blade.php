@extends('layouts.app')

@section('title', 'Design System Showcase')

@section('breadcrumb')
  <li class="breadcrumb-item">Dev</li>
  <li class="breadcrumb-item active">Design System</li>
@endsection

@section('content')
@php
  $samplePaginator = new \Illuminate\Pagination\LengthAwarePaginator(
      collect([
          (object) ['id' => 1, 'code' => 'VT-0001', 'name' => 'Cáp tín hiệu 2m', 'owner' => 'Nguyễn Thủ Kho', 'owner_code' => 'NV0002', 'qty' => 1250.5, 'status' => \App\Enums\ActiveStatus::Active],
          (object) ['id' => 2, 'code' => 'VT-0042', 'name' => 'Cảm biến quang E3Z', 'owner' => 'Trần Quản Lý', 'owner_code' => 'NV0005', 'qty' => 12, 'status' => \App\Enums\ActiveStatus::Inactive],
      ]),
      42,
      20,
      1,
      ['path' => url()->current()]
  );
@endphp

  <x-ui.page-header title="MenT WMS - Chuẩn CoreUI 5 Free" subtitle="Trang xem trực tiếp component x-ui.* thật (chỉ bật ở môi trường local)">
    <x-slot:badge>
      <x-ui.status-badge label="Local Dev" color="info" />
    </x-slot:badge>
    <x-slot:actions>
      <button type="button" class="btn btn-primary"
              data-confirm-trigger
              data-confirm-modal="demoConfirmModal"
              data-confirm-title="Xác nhận duyệt phiếu"
              data-confirm-message="Tồn kho sẽ được cập nhật ngay sau khi duyệt. Bạn có chắc muốn tiếp tục?"
              data-confirm-label="Duyệt"
              data-confirm-variant="success">
        Thử Confirm Modal
      </button>
      <button type="button" class="btn btn-outline-danger"
              data-delete-trigger
              data-delete-modal="demoDeleteModal"
              data-delete-id="1"
              data-delete-name="VT-0001 - Cáp tín hiệu 2m">
        Thử Delete Modal
      </button>
    </x-slot:actions>
  </x-ui.page-header>

  <div class="row g-4 mb-3">
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Vật tư đang hoạt động" :value="format_qty(1248, 0)" color="primary" icon="cil-library" />
    </div>
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Tổng tồn kho" :value="format_qty(48920.5)" color="info" icon="cil-storage" />
    </div>
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Phiếu chờ duyệt" :value="format_qty(14, 0)" color="warning" icon="cil-clock" />
    </div>
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Dưới định mức" :value="format_qty(5, 0)" color="danger" icon="cil-warning" />
    </div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-sm-6">
      <x-ui.stat-card variant="icon" label="Tổng nhập trong kỳ" value="+1,279" color="success" icon="cil-arrow-thick-bottom" />
    </div>
    <div class="col-sm-6">
      <x-ui.stat-card variant="icon" label="Tổng xuất trong kỳ" value="-40" color="warning" icon="cil-arrow-thick-top" />
    </div>
  </div>

  <x-ui.section-card title="Status Badges (100% từ Enum, chuẩn subtle)" icon="cil-tags" class="mb-4">
    <div class="row g-3">
      <div class="col-md-4">
        <span class="wms-meta-label">ActiveStatus</span>
        <div class="d-flex flex-wrap gap-2">
          @foreach (\App\Enums\ActiveStatus::cases() as $case)
            <x-ui.status-badge :status="$case" />
          @endforeach
        </div>
      </div>
      <div class="col-md-4">
        <span class="wms-meta-label">DocumentStatus</span>
        <div class="d-flex flex-wrap gap-2">
          @foreach (\App\Enums\DocumentStatus::cases() as $case)
            <x-ui.status-badge :status="$case" />
          @endforeach
        </div>
      </div>
      <div class="col-md-4">
        <span class="wms-meta-label">InventoryCheckStatus</span>
        <div class="d-flex flex-wrap gap-2">
          @foreach (\App\Enums\InventoryCheckStatus::cases() as $case)
            <x-ui.status-badge :status="$case" />
          @endforeach
        </div>
      </div>
      <div class="col-md-4">
        <span class="wms-meta-label">LedgerTransactionType</span>
        <div class="d-flex flex-wrap gap-2">
          @foreach (\App\Enums\LedgerTransactionType::cases() as $case)
            <x-ui.status-badge :status="$case" />
          @endforeach
        </div>
      </div>
      <div class="col-md-4">
        <span class="wms-meta-label">LotSerialStatus</span>
        <div class="d-flex flex-wrap gap-2">
          @foreach (\App\Enums\LotSerialStatus::cases() as $case)
            <x-ui.status-badge :status="$case" />
          @endforeach
        </div>
      </div>
      <div class="col-md-4">
        <span class="wms-meta-label">Lịch sử đóng băng</span>
        <div class="d-flex flex-wrap gap-2">
          <x-ui.status-badge label="Đóng băng" color="danger" />
          <x-ui.status-badge label="Kết thúc" color="secondary" />
        </div>
      </div>
      <div class="col-md-4">
        <span class="wms-meta-label">Chi tiết kiểm kê</span>
        <div class="d-flex flex-wrap gap-2">
          <x-ui.status-badge label="Chưa kiểm" color="secondary" />
          <x-ui.status-badge label="Khớp" color="success" />
          <x-ui.status-badge label="Lệch" color="danger" />
        </div>
      </div>
      <div class="col-md-4">
        <span class="wms-meta-label">Báo cáo - Sắp hết hạn</span>
        <div class="d-flex flex-wrap gap-2">
          <x-ui.status-badge label="Hết hạn" color="danger" />
          <x-ui.status-badge label="Còn 15 ngày" color="warning" />
        </div>
      </div>
      <div class="col-md-4">
        <span class="wms-meta-label">Nhật ký hệ thống - Kết quả</span>
        <div class="d-flex flex-wrap gap-2">
          <x-ui.status-badge label="Thành công" color="success" />
          <x-ui.status-badge label="Thất bại" color="danger" />
        </div>
      </div>
      <div class="col-12">
        <span class="wms-meta-label">Nhật ký hệ thống - Hành động</span>
        <div class="d-flex flex-wrap gap-2">
          @foreach (\App\Services\ActivityLogPresenter::eventBadges() as [$evLabel, $evColor])
            <x-ui.status-badge :label="$evLabel" :color="$evColor" />
          @endforeach
        </div>
      </div>
    </div>
  </x-ui.section-card>

  <x-ui.section-card title="Alerts chuẩn CoreUI 5 (Flash &amp; Inline Banner)" icon="cil-bell" class="mb-4">
    <div class="row g-4">
      <div class="col-lg-6">
        <span class="wms-meta-label">Flash Alerts (có nút đóng - <code>layouts/app.blade.php</code>)</span>
        <div class="alert alert-success alert-dismissible fade show mb-2" role="alert">
          <svg class="icon me-2"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-check-circle') }}"></use></svg>
          Đã duyệt phiếu nhập kho thành công.
          <button type="button" class="btn-close" data-coreui-dismiss="alert" aria-label="Đóng"></button>
        </div>
        <div class="alert alert-danger alert-dismissible fade show mb-2" role="alert">
          <svg class="icon me-2"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-warning') }}"></use></svg>
          Phiếu đã được người khác thay đổi. Vui lòng tải bản mới trước khi thao tác tiếp.
          <a href="#conflict-reload" class="alert-link ms-2">Tải bản mới</a>
          <button type="button" class="btn-close" data-coreui-dismiss="alert" aria-label="Đóng"></button>
        </div>
        <div class="alert alert-warning alert-dismissible fade show mb-0" role="alert">
          <svg class="icon me-2"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-bell') }}"></use></svg>
          Một số dòng vật tư chưa có vị trí gợi ý trong kho.
          <button type="button" class="btn-close" data-coreui-dismiss="alert" aria-label="Đóng"></button>
        </div>
      </div>
      <div class="col-lg-6">
        <span class="wms-meta-label">Inline Info / Warning &amp; Lỗi form (trong trang / modal)</span>
        <div class="alert alert-info py-2 mb-2 d-flex align-items-center gap-2" role="alert">
          <svg class="icon flex-shrink-0"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-info') }}"></use></svg>
          <span>Admin luôn có toàn quyền, không chỉnh được.</span>
        </div>
        <div class="alert alert-warning py-2 mb-2 d-flex align-items-center gap-2" role="alert">
          <svg class="icon flex-shrink-0"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-warning') }}"></use></svg>
          <span>Còn <strong>3</strong> dòng chưa nhập số thực tế. Không thể hoàn thành trước khi đếm hết.</span>
        </div>
        <div class="alert alert-danger alert-dismissible fade show mb-0" role="alert">
          <div class="d-flex align-items-start gap-2">
            <svg class="icon flex-shrink-0 mt-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-warning') }}"></use></svg>
            <div class="flex-grow-1">
              <strong class="d-block mb-1">Vui lòng kiểm tra lại thông tin:</strong>
              <ul class="mb-0 ps-3">
                <li>Mã vật tư không được để trống.</li>
                <li>Số lượng phải lớn hơn 0.</li>
              </ul>
            </div>
          </div>
          <button type="button" class="btn-close" data-coreui-dismiss="alert" aria-label="Đóng"></button>
        </div>
      </div>
    </div>
  </x-ui.section-card>

  <div class="card mb-4">
    <x-ui.inline-filter title="Mẫu 1: Thanh lọc gọn 1 dòng (Master Data)" :fields="['search', 'status']">
      <div class="input-group wms-filter-search">
        <span class="input-group-text">
          <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
        </span>
        <input type="text" class="form-control" name="search" value="{{ request('search') }}" placeholder="Tìm theo mã hoặc tên vật tư">
      </div>
      <select class="form-select wms-filter-select" name="status">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>{{ $label }}</option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <div class="card-body p-0">
      <div class="table-responsive"
           data-wms-datagrid
           data-wms-grid-id="dev-design-system-demo"
           data-wms-pin-start="0,1"
           data-wms-pin-end="-1"
           data-wms-max-height="22rem">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center col-idx">#</th>
              <x-ui.sort-th col="code" label="Mã" class="col-md" />
              <x-ui.sort-th col="name" label="Tên vật tư" />
              <x-ui.sort-th col="owner" label="Người phụ trách" class="col-lg" />
              <th class="text-end col-md">Tồn kho</th>
              <th class="text-center col-status">Trạng thái</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($samplePaginator as $idx => $item)
              <tr>
                <th scope="row" class="text-center">{{ $idx + 1 }}</th>
                <td><x-ui.code :value="$item->code" /></td>
                <td class="fw-medium">{{ $item->name }}</td>
                <td>
                  <div class="fw-medium">{{ $item->owner }}</div>
                  <div><x-ui.code :value="$item->owner_code" empty="" /></div>
                </td>
                <td class="text-end fw-semibold">{{ format_qty($item->qty) }}</td>
                <td class="text-center"><x-ui.status-badge :status="$item->status" /></td>
                <td class="text-center">
                  <x-ui.row-actions>
                    <button type="button" class="btn btn-sm btn-outline-primary" title="Chỉnh sửa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-pencil') }}"></use></svg>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger" title="Xóa"
                            data-delete-trigger
                            data-delete-modal="demoDeleteModal"
                            data-delete-id="{{ $item->id }}"
                            data-delete-name="{{ $item->name }}">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
                    </button>
                  </x-ui.row-actions>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$samplePaginator" label="vật tư" />
  </div>

  <div class="card mb-4">
    <div class="card-header">
      <x-ui.filter-bar>
        <div class="col-md-6 col-xl-3">
          <div class="input-group">
            <span class="input-group-text">
              <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
            </span>
            <input type="text" class="form-control" name="q" value="{{ request('q') }}" placeholder="Tìm kiếm theo mã hoặc tên vật tư" aria-label="Tìm kiếm theo mã hoặc tên vật tư">
          </div>
        </div>
        <div class="col-md-6 col-xl-3">
          <div class="input-group">
            <span class="input-group-text">
              <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
            </span>
            <input type="text" class="form-control" name="spec" value="{{ request('spec') }}" placeholder="Tìm kiếm theo thông số kỹ thuật" aria-label="Tìm kiếm theo thông số kỹ thuật">
          </div>
        </div>
        <div class="col-md-6 col-xl-3">
          <select class="form-select" name="tracking" aria-label="Theo dõi">
            <option value="">Theo dõi</option>
            @foreach (\App\Enums\TrackingType::options() as $val => $label)
              <option value="{{ $val }}" @selected(request('tracking') === (string) $val)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-6 col-xl-3">
          <select class="form-select" name="doc_status" aria-label="Trạng thái">
            <option value="">Trạng thái</option>
            @foreach (\App\Enums\DocumentStatus::cases() as $case)
              <option value="{{ $case->value }}" @selected(request('doc_status') == $case->value)>{{ $case->label() }}</option>
            @endforeach
          </select>
        </div>
        <x-slot:actions>
          <button type="button" class="btn btn-secondary">
            <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-print') }}"></use></svg>
            In phiếu
          </button>
          <button type="button" class="btn btn-secondary">
            <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use></svg>
            Mẫu
          </button>
          <button type="button" class="btn btn-success">
            <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-upload') }}"></use></svg>
            Excel
          </button>
          <button type="button" class="btn btn-success">
            <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use></svg>
            Excel
          </button>
          <button type="button" class="btn btn-danger">
            <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use></svg>
            PDF
          </button>
        </x-slot:actions>
        <x-slot:extra>
          <div class="d-flex flex-wrap align-items-center gap-3 w-100">
            <div class="d-flex flex-wrap gap-2">
              <button type="button" class="btn btn-sm btn-outline-secondary active">Hôm nay</button>
              <button type="button" class="btn btn-sm btn-outline-secondary">Tuần này</button>
              <button type="button" class="btn btn-sm btn-outline-secondary">Tháng này</button>
            </div>
            <div class="d-flex align-items-center gap-3 ms-auto text-body-secondary small">
              <span>Chưa lọc: <x-ui.filter-button :active="false" class="ms-1" /></span>
              <span>Đang lọc: <x-ui.filter-button :active="true" :reset-url="url()->current()" class="ms-1" /></span>
            </div>
          </div>
        </x-slot:extra>
      </x-ui.filter-bar>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center col-idx">#</th>
              <th>Mã phiếu</th>
              <th>Ngày</th>
              <th class="text-center col-status">Trạng thái</th>
            </tr>
          </thead>
          <tbody>
            <x-ui.empty-state :colspan="4" icon="cil-storage" text="Trạng thái rỗng chuẩn (x-ui.empty-state)" hint="Bấm 'Thêm mới' để tạo bản ghi đầu tiên." />
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <x-ui.section-card title="Form Fields &amp; Thông tin phiếu (x-ui.section-card)" icon="cil-description">
    <div class="row g-3">
      <div class="col-md-4">
        <x-ui.form-field name="demo_code" label="Mã phiếu (readonly)" value="PN-2026-001" readonly class="input-code" />
      </div>
      <div class="col-md-4">
        <x-ui.form-field name="demo_name" label="Tên vật tư" required placeholder="Nhập tên vật tư" help="Ví dụ: Cáp tín hiệu RS485 2m" />
      </div>
      <div class="col-md-4">
        <x-ui.form-field name="demo_date" label="Ngày chứng từ" type="date" :value="now()" required />
      </div>
      <div class="col-md-4">
        <label class="form-label fw-medium" for="demoAutocomplete">Autocomplete + Combobox (<code>select</code>)</label>
        <select id="demoAutocomplete" class="form-select"
                data-wms-autocomplete
                data-wms-cleaner="true"
                data-wms-placeholder="Chọn hoặc gõ tìm vị trí...">
          <option value="">- Chọn vị trí -</option>
          <option value="1">VT0001 - Khu A</option>
          <option value="2" selected>VT0002 - Khu B</option>
          <option value="3">VT0003 - Khu C</option>
          <option value="4">VT0004 - Kệ tầng 2</option>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label fw-medium" for="demoDatalistAc">Autocomplete + Combobox (từ <code>datalist</code> 2 dòng)</label>
        <input type="text" id="demoDatalistAc" class="form-control" list="demoProductList" placeholder="Nhập hoặc chọn vật tư">
        <datalist id="demoProductList">
          <option value="DD0073">Cosse tròn trăn 25, đường kính 8</option>
          <option value="DD0096">Mũ chụp cosse V14 màu đỏ</option>
          <option value="DD0097">Mũ chụp cosse V14 màu vàng</option>
        </datalist>
      </div>
      <div class="col-md-4">
        <label class="form-label fw-medium" for="demoMultiSelect">Multi Select chuẩn CoreUI 5 (chọn nhiều)</label>
        <select id="demoMultiSelect" class="form-select" multiple
                data-wms-multi-select
                data-wms-placeholder="Chọn sê-ri...">
          <option value="SN001" selected>SN001</option>
          <option value="SN002" selected>SN002</option>
          <option value="SN003">SN003</option>
          <option value="SN004">SN004</option>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label fw-medium">Multi Select tạo mới (Sê-ri nhập kho)</label>
        <div data-wms-multi-select
             data-wms-allow-create="true"
             data-wms-placeholder="Nhập mã, nhấn Enter/Space"
             data-wms-values='["SN-NEW-01","SN-NEW-02"]'></div>
      </div>
      <div class="col-md-4">
        <label class="form-label fw-medium" for="demoInvalidText">Validation lỗi (<code>.form-control.is-invalid</code>)</label>
        <input type="text" id="demoInvalidText" class="form-control is-invalid" placeholder="Nhập mã vật tư">
        <div class="invalid-feedback">Vui lòng nhập hoặc chọn trường này.</div>
      </div>
      <div class="col-md-4">
        <label class="form-label fw-medium" for="demoInvalidAc">Validation lỗi (Autocomplete <code>.wms-ac.is-invalid</code>)</label>
        <input type="text" id="demoInvalidAc" class="form-control is-invalid" list="demoProductList" placeholder="Nhập hoặc chọn">
        <div class="invalid-feedback d-block">Vui lòng nhập hoặc chọn trường này.</div>
      </div>
      <div class="col-md-4">
        <label class="form-label fw-medium" for="demoInvalidSelect">Validation lỗi (<code>.form-select.is-invalid</code>)</label>
        <select id="demoInvalidSelect" class="form-select is-invalid">
          <option value="">- Chọn -</option>
        </select>
        <div class="invalid-feedback">Vui lòng chọn giá trị hợp lệ.</div>
      </div>
    </div>
  </x-ui.section-card>

  <x-ui.delete-modal id="demoDeleteModal" noun="vật tư mẫu" :base="url('dev/design-system')" />
  <x-ui.confirm-modal id="demoConfirmModal" title="Xác nhận duyệt" message="Mẫu modal xác nhận hành động chuẩn CoreUI." confirm-label="Duyệt" variant="success" />
@endsection
