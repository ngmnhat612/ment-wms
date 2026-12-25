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
          (object) ['id' => 1, 'code' => 'VT-0001', 'name' => 'Cáp tín hiệu 2m', 'qty' => 1250.5, 'status' => \App\Enums\ActiveStatus::Active],
          (object) ['id' => 2, 'code' => 'VT-0042', 'name' => 'Cảm biến quang E3Z', 'qty' => 12, 'status' => \App\Enums\ActiveStatus::Inactive],
      ]),
      42,
      20,
      1,
      ['path' => url()->current()]
  );
@endphp

  <x-ui.page-header title="MenT WMS Design System v2.0" subtitle="Trang xem trực tiếp component x-ui.* thật (chỉ bật ở môi trường local)">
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
              data-delete-name="VT-0001 — Cáp tín hiệu 2m">
        Thử Delete Modal
      </button>
    </x-slot:actions>
  </x-ui.page-header>

  {{-- 1. STAT CARDS --}}
  <div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Vật tư đang hoạt động" :value="format_qty(1248, 0)" color="primary" icon="cil-library" />
    </div>
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Tổng tồn kho" :value="format_qty(48920.5)" color="success" icon="cil-storage" />
    </div>
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Phiếu chờ duyệt" :value="format_qty(14, 0)" color="warning" icon="cil-clock" />
    </div>
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Dưới định mức" :value="format_qty(5, 0)" color="danger" icon="cil-warning" />
    </div>
  </div>

  {{-- 2. ENUM BADGES --}}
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
        <span class="wms-meta-label">LedgerDirection</span>
        <div class="d-flex flex-wrap gap-2">
          @foreach (\App\Enums\LedgerDirection::cases() as $case)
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
    </div>
  </x-ui.section-card>

  {{-- 3. FILTER MẪU 1 + BẢNG + PAGINATION --}}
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
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center col-idx">#</th>
              <x-ui.sort-th col="code" label="Mã" class="col-md" />
              <x-ui.sort-th col="name" label="Tên vật tư" />
              <th class="text-end col-md">Tồn kho</th>
              <th class="text-center col-status">Trạng thái</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($samplePaginator as $idx => $item)
              <tr>
                <td class="text-center text-body-secondary">{{ $idx + 1 }}</td>
                <td><x-ui.code :value="$item->code" /></td>
                <td class="fw-medium">{{ $item->name }}</td>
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

  {{-- 4. FILTER MẪU 2 + EMPTY STATE --}}
  <div class="card mb-4">
    <div class="card-header">
      <x-ui.filter-bar title="Mẫu 2: Lưới lọc có nhãn (Chứng từ / Tồn kho / Báo cáo)">
        <div class="col-md-3">
          <x-ui.form-field name="q" label="Tìm kiếm" :value="request('q')" placeholder="Mã phiếu..." />
        </div>
        <div class="col-md-3">
          <x-ui.form-field name="doc_status" label="Trạng thái">
            <select class="form-select" name="doc_status" id="doc_status">
              <option value="">Tất cả</option>
              @foreach (\App\Enums\DocumentStatus::cases() as $case)
                <option value="{{ $case->value }}" @selected(request('doc_status') == $case->value)>{{ $case->label() }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-3">
          <x-ui.form-field name="date_from" label="Từ ngày" type="date" :value="request('date_from')" />
        </div>
        <div class="col-md-3">
          <x-ui.form-field name="date_to" label="Đến ngày" type="date" :value="request('date_to')" />
        </div>
        <x-slot:actions>
          <button type="button" class="btn btn-outline-secondary">
            <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use></svg>
            Xuất Excel
          </button>
        </x-slot:actions>
        <x-slot:extra>
          <button type="button" class="btn btn-sm btn-outline-secondary active">Hôm nay</button>
          <button type="button" class="btn btn-sm btn-outline-secondary">Tuần này</button>
          <button type="button" class="btn btn-sm btn-outline-secondary">Tháng này</button>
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

  {{-- 5. FORM FIELDS & SECTION CARD --}}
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
    </div>
  </x-ui.section-card>

  {{-- DEMO MODALS --}}
  <x-ui.delete-modal id="demoDeleteModal" noun="vật tư mẫu" :base="url('dev/design-system')" />
  <x-ui.confirm-modal id="demoConfirmModal" title="Xác nhận duyệt" message="Mẫu modal xác nhận hành động chuẩn CoreUI." confirm-label="Duyệt" variant="success" />
@endsection
