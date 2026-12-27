@extends('layouts.app')

@section('title', 'Quyền của ' . $target->username)

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item">Phân quyền</li>
  <li class="breadcrumb-item"><a href="{{ route('permissions.accounts') }}">Quyền theo người dùng</a></li>
  <li class="breadcrumb-item active">{{ $target->username }}</li>
@endsection

@section('content')
  <x-ui.page-header :title="$target->employee?->name ?? $target->username">
    <x-slot:badge>
      <x-ui.code :value="$target->username" />
    </x-slot:badge>
    <x-slot:actions>
      <a href="{{ route('permissions.accounts') }}" class="btn btn-outline-secondary">Quay lại</a>
    </x-slot:actions>
  </x-ui.page-header>

  @php
    $readOnly = $target->hasRole('Admin');
    $catalog = config('permission_catalog');
    $hasOverrides = ! $readOnly && collect($explain)->whereNotNull('override')->isNotEmpty();
    $rowIndex = 0;
  @endphp

  @if ($readOnly)
    <div class="alert alert-info py-2 mb-3 d-flex align-items-center gap-2">
      <svg class="icon flex-shrink-0"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-info') }}"></use></svg>
      <span>Admin luôn có toàn quyền, không chỉnh được.</span>
    </div>
  @elseif ($target->status === \App\Enums\ActiveStatus::Inactive)
    <div class="alert alert-warning">Tài khoản đang bị khóa nên không có quyền nào có hiệu lực.</div>
  @endif

  <div class="card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div class="d-flex flex-wrap align-items-center gap-2">
        <select class="form-select wms-filter-select" aria-label="Chức vụ" disabled>
          <option>{{ $target->roles->pluck('name')->join(', ') ?: '-' }}</option>
        </select>
        <select class="form-select wms-filter-select" aria-label="Bộ phận" disabled>
          <option>{{ $target->employee?->department?->name ?? '-' }}</option>
        </select>
        <select class="form-select wms-filter-select" id="permissionFilter" aria-label="Lọc quyền">
          <option value="all">Tất cả quyền</option>
          <option value="overridden">Quyền riêng</option>
        </select>
      </div>

      @unless ($readOnly)
        <div class="d-flex flex-wrap align-items-start gap-2 flex-grow-1 justify-content-end">
          <div class="flex-grow-1 wms-filter-search">
            <input type="text" class="form-control @error('reason') is-invalid @enderror" name="reason" form="accountPermissionsForm"
                   maxlength="500" value="{{ old('reason') }}" placeholder="Lý do thay đổi" aria-label="Lý do thay đổi">
            @error('reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
          </div>
          <button type="submit" form="accountPermissionsForm" class="btn btn-primary text-nowrap">
            Lưu
          </button>
        </div>
      @endunless
    </div>

    <form method="POST" action="{{ route('permissions.account.save', $target) }}" id="accountPermissionsForm" data-submit-loading="Đang lưu...">
      @csrf
      @method('PUT')
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th class="text-center col-idx">#</th>
                <th>Quyền</th>
                <th class="text-center col-sm">Mặc định</th>
                <th class="col-lg">Quyền riêng</th>
                <th class="text-center col-status">Trạng thái</th>
              </tr>
            </thead>
            <tbody>
              @foreach ($explain as $name => $row)
                @continue($catalog[$name]['admin_only'] ?? false)
                @php
                  $rowIndex++;
                  $value = old("overrides.{$name}", $row['override']);
                @endphp
                <tr data-overridden="{{ $row['override'] ? 1 : 0 }}">
                  <th scope="row" class="text-center">{{ $rowIndex }}</th>
                  <td class="fw-medium">{{ $catalog[$name]['label'] }}</td>
                  <td class="text-center small">{{ $row['default'] ? 'Có' : 'Không' }}</td>
                  <td>
                    <select class="form-select form-select-sm" name="overrides[{{ $name }}]"
                            aria-label="Quyền riêng: {{ $catalog[$name]['label'] }}" @disabled($readOnly)>
                      <option value="">Mặc định</option>
                      <option value="allow" @selected($value === 'allow')>Cấp thêm</option>
                      <option value="deny" @selected($value === 'deny')>Từ chối</option>
                    </select>
                  </td>
                  <td class="text-center">
                    <x-ui.status-badge :status="$row['effective'] ? \App\Enums\ActiveStatus::Active : \App\Enums\ActiveStatus::Inactive" />
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </form>

    @if ($hasOverrides)
      <div class="card-footer">
        <form method="POST" action="{{ route('permissions.account.restore', $target) }}" id="restoreAccountForm" class="d-flex flex-wrap align-items-center gap-2">
          @csrf
          @method('DELETE')
          <input type="text" class="form-control flex-grow-1 wms-filter-search" name="reason" maxlength="500"
                 placeholder="Lý do khôi phục" aria-label="Lý do khôi phục">
          <button type="button" class="btn btn-outline-danger text-nowrap"
                  data-confirm-trigger
                  data-confirm-modal="restoreConfirmModal"
                  data-confirm-form="#restoreAccountForm"
                  data-confirm-title="Khôi phục quyền mặc định"
                  data-confirm-message="Xóa toàn bộ quyền riêng của tài khoản này và áp dụng lại quyền mặc định?"
                  data-confirm-label="Khôi phục"
                  data-confirm-variant="danger">
            Khôi phục mặc định
          </button>
        </form>
      </div>
    @endif
  </div>

  @if ($hasOverrides)
    <x-ui.confirm-modal id="restoreConfirmModal" variant="danger" />
  @endif
@endsection

@push('scripts')
<script>
  document.getElementById('permissionFilter')?.addEventListener('change', function () {
    const onlyOverridden = this.value === 'overridden';
    document.querySelectorAll('tr[data-overridden="0"]').forEach((tr) => tr.classList.toggle('d-none', onlyOverridden));
  });
</script>
@endpush
