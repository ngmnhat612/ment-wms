@extends('layouts.app')

@section('title', 'Quyền mặc định')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item">Phân quyền</li>
  <li class="breadcrumb-item active">Quyền mặc định</li>
@endsection

@section('content')

  @php
    $modules = [
      'dashboard' => 'Dashboard', 'stock_request' => 'Yêu cầu Nhập/Xuất', 'receipt' => 'Phiếu nhập', 'issue' => 'Phiếu xuất',
      'stocktake' => 'Kiểm kê', 'adjustment' => 'Điều chỉnh tồn', 'inventory' => 'Tồn kho', 'ledger' => 'Nhật ký giao dịch',
      'report' => 'Báo cáo', 'project' => 'Dự án', 'product' => 'Vật tư', 'category' => 'Danh mục vật tư',
      'reorder_rule' => 'Min/Max', 'putaway_rule' => 'Gợi ý vị trí nhập', 'supplier' => 'Nhà cung cấp', 'location' => 'Vị trí kho',
      'uom' => 'Đơn vị tính', 'brand' => 'Thương hiệu', 'department' => 'Bộ phận', 'employee' => 'Nhân viên',
    ];
    $actions = [
      'view' => 'Xem', 'create' => 'Thêm', 'edit' => 'Sửa', 'delete' => 'Xóa', 'cancel' => 'Hủy', 'approve' => 'Duyệt',
      'complete' => 'Hoàn thành', 'manage' => 'Vận hành', 'relocate' => 'Đổi vị trí', 'export' => 'Xuất file',
    ];
    $checked = old('permissions', $current);
@endphp

  @if ($role && $department)
    <div class="card">
      <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <form method="GET" action="{{ route('permissions.defaults') }}" class="d-flex flex-wrap align-items-center gap-2">
          <select class="form-select wms-filter-select" name="role_id" aria-label="Chức vụ" onchange="this.form.submit()">
            @foreach ($roles as $r)
              <option value="{{ $r->id }}" @selected($role?->id === $r->id)>{{ $r->name }}</option>
            @endforeach
          </select>
          <select class="form-select wms-filter-select-lg" name="department_id" aria-label="Bộ phận" onchange="this.form.submit()">
            @foreach ($departments as $d)
              <option value="{{ $d->id }}" @selected($department?->id === $d->id)>{{ $d->name }}</option>
            @endforeach
          </select>
        </form>

        <div class="d-flex flex-wrap align-items-start gap-2 flex-grow-1 justify-content-end">
          <div class="flex-grow-1 wms-filter-search">
            <input type="text" class="form-control @error('reason') is-invalid @enderror" name="reason" form="defaultsForm"
                   maxlength="500" value="{{ old('reason') }}" placeholder="Lý do thay đổi"
                   aria-label="Lý do thay đổi">
            @error('reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
          </div>
          <button type="submit" form="defaultsForm" class="btn btn-primary text-nowrap">
            Lưu
          </button>
        </div>
      </div>

      <form method="POST" action="{{ route('permissions.defaults.save') }}" id="defaultsForm">
        @csrf
        @method('PUT')
        <input type="hidden" name="role_id" value="{{ $role->id }}">
        <input type="hidden" name="department_id" value="{{ $department->id }}">

        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th class="text-center col-idx">#</th>
                  <th>Chức năng</th>
                  @foreach ($actions as $label)
                    <th class="text-center">{{ $label }}</th>
                  @endforeach
                </tr>
              </thead>
              <tbody>
                @foreach ($modules as $module => $moduleLabel)
                  <tr>
                    <th scope="row" class="text-center">{{ $loop->iteration }}</th>
                    <td class="fw-medium text-nowrap">{{ $moduleLabel }}</td>
                    @foreach ($actions as $action => $label)
                      @php $name = "{$module}.{$action}"; @endphp
                      <td class="text-center">
                        @isset($editable[$name])
                          <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $name }}"
                                 title="{{ $editable[$name]['label'] }}" aria-label="{{ $editable[$name]['label'] }}"
                                 data-saved="{{ in_array($name, $current, true) ? 1 : 0 }}" @checked(in_array($name, $checked, true))>
                        @endisset
                      </td>
                    @endforeach
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </div>
      </form>
    </div>

    <x-ui.confirm-modal
      id="defaultsConfirmModal"
      title="Xác nhận lưu quyền mặc định"
      confirm-label="Lưu"
      variant="primary"
      size="" />
  @else
    <div class="alert alert-info py-2 mb-3 d-flex align-items-center gap-2">
      <svg class="icon flex-shrink-0"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-info') }}"></use></svg>
      <span>Chưa có chức vụ hoặc bộ phận.</span>
    </div>
  @endif
@endsection

@push('scripts')
<script>
  const defaultsForm = document.getElementById('defaultsForm');
  let defaultsConfirmed = false;

  defaultsForm?.addEventListener('submit', function (e) {
    if (defaultsConfirmed) return;
    e.preventDefault();

    const boxes = [...this.querySelectorAll('input[type=checkbox]')];
    const names = (on) => boxes
      .filter((b) => b.checked === on && b.dataset.saved === (on ? '0' : '1'))
      .map((b) => '- ' + b.title);

    const added = names(true);
    const removed = names(false);
    const text = `Thêm ${added.length} quyền:\n${added.length ? added.join('\n') : '(Không có)'}`
      + `\n\nBỏ ${removed.length} quyền:\n${removed.length ? removed.join('\n') : '(Không có)'}`
      + `\n\nẢnh hưởng {{ $affected }} tài khoản. Lưu thay đổi?`;

    openConfirmModal({
      modalId: 'defaultsConfirmModal',
      message: text,
      onConfirm: () => {
        defaultsConfirmed = true;
        defaultsForm.submit();
      },
    });
  });
</script>
@endpush
