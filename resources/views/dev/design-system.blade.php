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
          (object) [
              'id' => 1,
              'code' => 'VT-0001',
              'name' => 'Cáp tín hiệu RS485 2m',
              'owner' => 'Nguyễn Thủ Kho',
              'owner_code' => 'NV0002',
              'lot' => 3,
              'in_qty' => 250,
              'out_qty' => 45.5,
              'qty' => 1250.5,
              'status' => \App\Enums\ActiveStatus::Active,
          ],
          (object) [
              'id' => 2,
              'code' => 'VT-0042',
              'name' => 'Cảm biến quang E3Z',
              'owner' => 'Trần Quản Lý',
              'owner_code' => 'NV0005',
              'lot' => null,
              'in_qty' => 0,
              'out_qty' => 12,
              'qty' => 12,
              'status' => \App\Enums\ActiveStatus::Inactive,
          ],
      ]),
      42,
      20,
      1,
      ['path' => url()->current()]
  );

  $sampleLocations = [
      (object) ['id' => 1, 'code' => 'VT0001', 'name' => 'Khu A'],
      (object) ['id' => 2, 'code' => 'VT0002', 'name' => 'Khu B'],
      (object) ['id' => 3, 'code' => 'VT0003', 'name' => 'Khu C'],
      (object) ['id' => 4, 'code' => 'VT0004', 'name' => 'Kệ tầng 2'],
  ];
@endphp

  <x-ui.page-header title="MenT WMS - Design System (34 Component x-ui.*)" subtitle="Trang xem trực tiếp toàn bộ component dùng chung chuẩn CoreUI 5 Free (chỉ bật ở môi trường local)">
    <x-slot:badge>
      <x-ui.status-badge label="Local Dev" color="info" />
    </x-slot:badge>
    <x-slot:actions>
      <x-ui.button variant="add" label="Form Modal" data-coreui-toggle="modal" data-coreui-target="#demoFormModal" />
      <x-ui.button variant="custom" color="secondary" outline label="Offcanvas (500px)" data-coreui-toggle="offcanvas" data-coreui-target="#demoOffcanvas" />
      <x-ui.button variant="approve" label="Confirm Modal"
                   data-confirm-trigger
                   data-confirm-modal="demoConfirmModal"
                   data-confirm-title="Xác nhận duyệt phiếu"
                   data-confirm-message="Tồn kho sẽ được cập nhật ngay sau khi duyệt. Bạn có chắc muốn tiếp tục?"
                   data-confirm-label="Duyệt"
                   data-confirm-variant="success" />
      <x-ui.button variant="cancel" label="Delete Modal"
                   data-delete-trigger
                   data-delete-modal="demoDeleteModal"
                   data-delete-id="1"
                   data-delete-name="VT-0001 - Cáp tín hiệu RS485 2m" />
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

  <x-ui.section-card title="Nút thao tác chuẩn (x-ui.button &amp; x-ui.row-action)" icon="cil-cursor" class="mb-4">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
      <x-ui.button variant="add" />
      <x-ui.button variant="add" label="Nhập" />
      <x-ui.button variant="approve" />
      <x-ui.button variant="complete" />
      <x-ui.button variant="save" type="button" />
      <x-ui.button variant="edit" />
      <x-ui.button variant="print" />
      <x-ui.button variant="template" />
      <x-ui.button variant="excel-import" />
      <x-ui.button variant="excel" />
      <x-ui.button variant="pdf" />
      <x-ui.button variant="cancel" label="Hủy phiếu" />
      <x-ui.button variant="back" />
    </div>
    <div class="d-flex flex-wrap align-items-center gap-4 pt-2 border-top small text-body-secondary">
      <span>Nhóm nút dòng bảng (<code>x-ui.row-actions</code> + <code>x-ui.row-action</code>):
        <x-ui.row-actions class="ms-2">
          <x-ui.row-action type="detail" />
          <x-ui.row-action type="edit" />
          <x-ui.row-action type="delete" delete-id="1" delete-name="Bản ghi mẫu" delete-modal="demoDeleteModal" />
        </x-ui.row-actions>
      </span>
      <span>Icon chuẩn (<code>x-ui.icon</code>):
        <span class="ms-2 d-inline-flex align-items-center gap-2 text-primary">
          <x-ui.icon name="cil-storage" size="sm" />
          <x-ui.icon name="cil-truck" />
          <x-ui.icon name="cil-print" size="lg" />
          <x-ui.icon name="cil-check-circle" size="xl" />
        </span>
      </span>
    </div>
  </x-ui.section-card>

  <x-ui.section-card title="Status Badges (100% từ Enum, chuẩn subtle - x-ui.status-badge)" icon="cil-tags" class="mb-4">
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
        <span class="wms-meta-label">Lịch sử đóng băng &amp; Chi tiết kiểm kê</span>
        <div class="d-flex flex-wrap gap-2">
          <x-ui.status-badge label="Đóng băng" color="danger" />
          <x-ui.status-badge label="Kết thúc" color="secondary" />
          <x-ui.status-badge label="Chưa kiểm" color="secondary" />
          <x-ui.status-badge label="Khớp" color="success" />
          <x-ui.status-badge label="Lệch" color="danger" />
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

  <x-ui.section-card title="Alerts chuẩn CoreUI 5 (x-ui.alert &amp; x-ui.form-errors)" icon="cil-bell" class="mb-4">
    <div class="row g-4">
      <div class="col-lg-6">
        <span class="wms-meta-label">Flash Alerts (<code>dismissible</code> - dùng trong <code>layouts/app.blade.php</code>)</span>
        <x-ui.alert type="success" dismissible class="mb-2">Đã duyệt phiếu nhập kho thành công.</x-ui.alert>
        <x-ui.alert type="danger" dismissible action-label="Tải bản mới" action-url="#conflict-reload" class="mb-2">
          Phiếu đã được người khác thay đổi. Vui lòng tải bản mới trước khi thao tác tiếp.
        </x-ui.alert>
        <x-ui.alert type="warning" dismissible class="mb-0">Một số dòng vật tư chưa có vị trí gợi ý trong kho.</x-ui.alert>
      </div>
      <div class="col-lg-6">
        <span class="wms-meta-label">Inline Notice Banners (<code>compact</code> mặc định)</span>
        <x-ui.alert type="info" class="mb-2">Admin luôn có toàn quyền, không chỉnh được.</x-ui.alert>
        <x-ui.alert type="warning" class="mb-2">Còn <strong>3</strong> dòng chưa nhập số thực tế. Không thể hoàn thành trước khi đếm hết.</x-ui.alert>
        <x-ui.alert type="danger" class="mb-0">Không đủ tồn khả dụng để xuất lô hàng đã chọn.</x-ui.alert>
      </div>
    </div>
  </x-ui.section-card>

  <x-ui.section-card title="Thông tin phiếu (x-ui.meta-item &amp; x-ui.code)" icon="cil-description" class="mb-4">
    <div class="row g-3">
      <x-ui.meta-item label="Mã phiếu" class="col-md-3">
        <x-ui.code value="PN-202612-0001" />
      </x-ui.meta-item>
      <x-ui.meta-item label="Phiếu liên kết" class="col-md-3">
        <x-ui.code value="YCN-202612-0004" href="#linked-doc" />
      </x-ui.meta-item>
      <x-ui.meta-item label="Ngày nhập" :value="format_date(now())" class="col-md-3" />
      <x-ui.meta-item label="Ghi chú" :value="null" class="col-md-3" />
    </div>
  </x-ui.section-card>

  <div class="card mb-4">
    <x-ui.inline-filter title="Mẫu 1: Thanh lọc gọn 1 dòng + Bảng dữ liệu chuẩn (x-ui.data-table)" :fields="['search', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm theo mã hoặc tên vật tư" />
      <select class="form-select wms-filter-select" name="status" aria-label="Trạng thái">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>{{ $label }}</option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$samplePaginator" label="vật tư" grid-id="dev-design-system-demo" pin-start="0,1" pin-end="-1" max-height="22rem">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="code" label="Mã" class="col-md" />
          <x-ui.sort-th col="name" label="Vật tư" />
          <x-ui.sort-th col="owner" label="Người phụ trách" class="col-lg" />
          <th class="text-center col-sm">Lô</th>
          <th class="text-end col-sm">Thực nhập</th>
          <th class="text-end col-sm">Thực xuất</th>
          <th class="text-end col-sm">Tồn kho</th>
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @foreach ($samplePaginator as $idx => $item)
        <tr>
          <th scope="row" class="text-center">{{ $idx + 1 }}</th>
          <td><x-ui.code :value="$item->code" /></td>
          <td class="fw-medium">{{ $item->name }}</td>
          <td><x-ui.entity-cell :name="$item->owner" :code="$item->owner_code" /></td>
          <td class="text-center"><x-ui.lot :value="$item->lot" /></td>
          <td class="text-end"><x-ui.qty :value="$item->in_qty" type="in" sign /></td>
          <td class="text-end"><x-ui.qty :value="$item->out_qty" type="out" sign /></td>
          <td class="text-end"><x-ui.qty :value="$item->qty" /></td>
          <td class="text-center"><x-ui.status-badge :status="$item->status" /></td>
          <td class="text-center">
            <x-ui.row-actions>
              <x-ui.row-action type="detail" />
              <x-ui.row-action type="edit" />
              <x-ui.row-action type="delete" :delete-id="$item->id" :delete-name="$item->name" delete-modal="demoDeleteModal" />
            </x-ui.row-actions>
          </td>
        </tr>
      @endforeach
    </x-ui.data-table>
  </div>

  <div class="card mb-4">
    <div class="card-header">
      <x-ui.filter-bar>
        <div class="col-md-6 col-xl-3">
          <x-ui.search-input name="q" placeholder="Tìm kiếm theo mã hoặc tên vật tư" />
        </div>
        <div class="col-md-6 col-xl-3">
          <x-ui.autocomplete name="loc" :options="$sampleLocations" option-code="code" placeholder="Vị trí" />
        </div>
        <div class="col-md-6 col-xl-2">
          <x-ui.date-input prefix="Từ" name="date_from" />
        </div>
        <div class="col-md-6 col-xl-2">
          <x-ui.date-input prefix="Đến" name="date_to" />
        </div>
        <div class="col-md-6 col-xl-2">
          <select class="form-select" name="doc_status" aria-label="Trạng thái">
            <option value="">Trạng thái</option>
            @foreach (\App\Enums\DocumentStatus::cases() as $case)
              <option value="{{ $case->value }}" @selected(request('doc_status') == $case->value)>{{ $case->label() }}</option>
            @endforeach
          </select>
        </div>
        <x-slot:actions>
          <x-ui.button variant="excel" />
          <x-ui.button variant="pdf" />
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

    <x-ui.data-table :datagrid="false">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <th>Mã phiếu</th>
          <th>Ngày</th>
          <th class="text-center col-status">Trạng thái</th>
        </tr>
      </x-slot:head>
      <x-ui.empty-state :colspan="4" icon="cil-storage" text="Trạng thái rỗng chuẩn (x-ui.empty-state)" hint="Bấm 'Thêm mới' để tạo bản ghi đầu tiên." />
    </x-ui.data-table>
  </div>

  <x-ui.section-card title="Form Controls, Autocomplete, Multi Select &amp; Validation (CoreUI 5)" icon="cil-pencil" class="mb-4">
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
        <label class="form-label fw-medium" for="demoAutocomplete">Autocomplete (<code>x-ui.autocomplete</code>)</label>
        <x-ui.autocomplete name="demo_location" id="demoAutocomplete" :options="$sampleLocations" :value="2" option-code="code" placeholder="Chọn hoặc gõ tìm vị trí..." />
      </div>
      <div class="col-md-4">
        <label class="form-label fw-medium" for="demoDatalistAc">Autocomplete 2 dòng (từ <code>datalist</code>)</label>
        <input type="text" id="demoDatalistAc" class="form-control" list="demoProductList" placeholder="Nhập hoặc chọn vật tư">
        <datalist id="demoProductList">
          <option value="DD0073">Cosse tròn trăn 25, đường kính 8</option>
          <option value="DD0096">Mũ chụp cosse V14 màu đỏ</option>
          <option value="DD0097">Mũ chụp cosse V14 màu vàng</option>
        </datalist>
      </div>
      <div class="col-md-4">
        <label class="form-label fw-medium" for="demoMultiSelect">Multi Select chọn sẵn (<code>x-ui.multi-select</code>)</label>
        <x-ui.multi-select name="demo_serials[]" id="demoMultiSelect" :options="['SN001', 'SN002', 'SN003', 'SN004']" :values="['SN001', 'SN002']" placeholder="Chọn sê-ri..." />
      </div>
      <div class="col-md-4">
        <label class="form-label fw-medium">Multi Select tạo mới (<code>allow-create</code>)</label>
        <x-ui.multi-select name="demo_new_serials" allow-create :values="['SN-NEW-01', 'SN-NEW-02']" />
      </div>
      <div class="col-md-4">
        <x-ui.status-radio name="demo_status" id-prefix="demoStatus" :value="1" />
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

  <x-ui.section-card title="Table Auto-Fill kiểu Excel (x-ui.data-table autofill)" icon="cil-spreadsheet" flush class="mb-4">
    <x-slot:actions>
      <span class="small text-body-secondary">Di chuột vào ô và kéo góc dưới-phải xuống (hoặc nháy đúp) để điền nhanh</span>
    </x-slot:actions>
    <x-ui.data-table :wrapped="false" :datagrid="false" autofill>
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <th class="col-md">Ngày nhận</th>
          <th class="col-lg">Vị trí</th>
          <th class="col-sm">Số lượng</th>
          <th>Ghi chú</th>
        </tr>
      </x-slot:head>
      @for ($r = 1; $r <= 3; $r++)
        <tr>
          <th scope="row" class="text-center">{{ $r }}</th>
          <td><input type="date" class="form-control form-control-sm" value="{{ $r === 1 ? now()->toDateString() : '' }}"></td>
          <td>
            <x-ui.autocomplete name="af_loc_{{ $r }}" :options="$sampleLocations" :value="$r === 1 ? 1 : ''" option-code="code" placeholder="Chọn vị trí" class="form-select-sm" />
          </td>
          <td><input type="number" class="form-control form-control-sm text-end" value="{{ $r === 1 ? 10 : '' }}" min="0"></td>
          <td><input type="text" class="form-control form-control-sm" value="{{ $r === 1 ? 'Đợt 1' : '' }}" placeholder="Ghi chú"></td>
        </tr>
      @endfor
    </x-ui.data-table>
  </x-ui.section-card>

  <x-ui.form-modal id="demoFormModal" form-id="demoModalForm" title="Mẫu Modal Thêm / Sửa (x-ui.form-modal)" record-id-field="demoRecordId">
    <div class="mb-3">
      <x-ui.form-field name="modal_code" label="Mã" placeholder="Tự động" class="input-code" />
    </div>
    <div class="mb-3">
      <x-ui.form-field name="modal_name" label="Tên" required placeholder="Nhập tên" />
    </div>
    <x-ui.status-radio name="modal_status" id-prefix="modalStatus" />
    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
      <x-ui.button variant="save" type="button" data-coreui-dismiss="modal" />
    </x-slot:footer>
  </x-ui.form-modal>

  <x-ui.offcanvas id="demoOffcanvas" title="Mẫu Offcanvas 500px (x-ui.offcanvas)">
    <x-ui.alert type="info" class="mb-3">Dùng cho form nhiều trường (VD: Vật tư, Cấu hình phức tạp).</x-ui.alert>
    <div class="mb-3">
      <x-ui.form-field name="oc_code" label="Mã vật tư" placeholder="Tự động" class="input-code" />
    </div>
    <div class="mb-3">
      <x-ui.form-field name="oc_name" label="Tên vật tư" required placeholder="Nhập tên vật tư" />
    </div>
    <div class="mb-3">
      <label class="form-label fw-medium">Vị trí gợi ý nhập</label>
      <x-ui.autocomplete name="oc_loc" :options="$sampleLocations" option-code="code" placeholder="Chọn vị trí..." />
    </div>
    <x-ui.status-radio name="oc_status" id-prefix="ocStatus" />
    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="offcanvas">Đóng</button>
      <x-ui.button variant="save" type="button" data-coreui-dismiss="offcanvas" />
    </x-slot:footer>
  </x-ui.offcanvas>

  <x-ui.delete-modal id="demoDeleteModal" noun="vật tư mẫu" :base="url('dev/design-system')" />
  <x-ui.confirm-modal id="demoConfirmModal" title="Xác nhận duyệt" message="Mẫu modal xác nhận hành động chuẩn CoreUI." confirm-label="Duyệt" variant="success" />
  <x-ui.serial-detail-modal id="demoSerialDetailModal" show-status />
@endsection
