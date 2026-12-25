@extends('layouts.app')

@section('title', 'Phân quyền')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item active">Phân quyền</li>
@endsection

@section('content')
  <x-ui.page-header title="Phân quyền" />

  @include('permissions._tabs')

  @php
    $modules = [
      'dashboard' => 'Dashboard', 'stock_request' => 'Yêu cầu Nhập/Xuất', 'receipt' => 'Phiếu nhập', 'issue' => 'Phiếu xuất',
      'stocktake' => 'Kiểm kê', 'adjustment' => 'Điều chỉnh tồn', 'inventory' => 'Tồn kho', 'ledger' => 'Nhật ký giao dịch',
      'report' => 'Báo cáo', 'project' => 'Dự án', 'product' => 'Vật tư', 'category' => 'Danh mục vật tư',
      'reorder_rule' => 'Min/Max', 'putaway_rule' => 'Gợi ý vị trí', 'supplier' => 'Nhà cung cấp', 'location' => 'Vị trí kho',
      'uom' => 'Đơn vị tính', 'brand' => 'Thương hiệu', 'department' => 'Bộ phận',
    ];
    $actions = [
      'view' => 'Xem', 'create' => 'Thêm', 'edit' => 'Sửa', 'delete' => 'Xóa', 'cancel' => 'Hủy', 'approve' => 'Duyệt',
      'complete' => 'Hoàn thành', 'manage' => 'Vận hành', 'relocate' => 'Đổi vị trí', 'export' => 'Xuất file',
    ];
    $checked = old('permissions', $current);
  @endphp

  <form method="GET" action="{{ route('permissions.defaults') }}" class="row g-2 mb-3">
    <div class="col-md-3">
      <select class="form-select" name="role_id" aria-label="Chức vụ" onchange="this.form.submit()">
        @foreach ($roles as $r)
          <option value="{{ $r->id }}" @selected($role?->id === $r->id)>{{ $r->name }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-md-3">
      <select class="form-select" name="department_id" aria-label="Bộ phận" onchange="this.form.submit()">
        @foreach ($departments as $d)
          <option value="{{ $d->id }}" @selected($department?->id === $d->id)>{{ $d->name }}</option>
        @endforeach
      </select>
    </div>
    <div class="col-md-6 align-self-center text-body-secondary">{{ $affected }} tài khoản chịu ảnh hưởng</div>
  </form>

  @if ($role && $department)
    <form method="POST" action="{{ route('permissions.defaults.save') }}" id="defaultsForm" class="card">
      @csrf
      @method('PUT')
      <input type="hidden" name="role_id" value="{{ $role->id }}">
      <input type="hidden" name="department_id" value="{{ $department->id }}">

      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Chức năng</th>
                @foreach ($actions as $label)
                  <th class="text-center">{{ $label }}</th>
                @endforeach
              </tr>
            </thead>
            <tbody>
              @foreach ($modules as $module => $moduleLabel)
                <tr>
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

      <div class="card-footer d-flex flex-wrap gap-2 align-items-start">
        <div class="flex-grow-1">
          <input type="text" class="form-control @error('reason') is-invalid @enderror" name="reason" maxlength="500" required
                 value="{{ old('reason') }}" placeholder="Lý do thay đổi (bắt buộc)">
          @error('reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <button type="submit" class="btn btn-primary">
          <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
          Lưu quyền mặc định
        </button>
      </div>
    </form>

    <x-ui.confirm-modal
      id="defaultsConfirmModal"
      title="Xác nhận lưu quyền mặc định"
      confirm-label="Lưu thay đổi"
      variant="primary"
      size="" />
  @else
    <div class="alert alert-info">Chưa có chức vụ hoặc bộ phận.</div>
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
