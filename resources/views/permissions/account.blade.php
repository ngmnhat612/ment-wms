@extends('layouts.app')

@section('title', 'Quyền của ' . $target->username)

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item"><a href="{{ route('permissions.accounts') }}">Phân quyền</a></li>
  <li class="breadcrumb-item active">{{ $target->username }}</li>
@endsection

@section('content')
  <x-ui.page-header :title="$target->employee?->name ?? $target->username"
                    :subtitle="'Chức vụ: ' . ($target->roles->pluck('name')->join(', ') ?: 'chưa có') . ' · Bộ phận: ' . ($target->employee?->department?->name ?? 'chưa có')">
    <x-slot:badge>
      <x-ui.code :value="$target->username" />
    </x-slot:badge>
    <x-slot:actions>
      <a href="{{ route('permissions.accounts') }}" class="btn btn-outline-secondary">Quay lại</a>
    </x-slot:actions>
  </x-ui.page-header>

  @include('permissions._tabs')

  @php
    $readOnly = $target->hasRole('Admin');
    $catalog = config('permission_catalog');
  @endphp

  @if ($readOnly)
    <div class="alert alert-info">Admin luôn có toàn quyền, không chỉnh được.</div>
  @elseif ($target->status === \App\Enums\ActiveStatus::Inactive)
    <div class="alert alert-warning">Tài khoản đang bị khóa nên không có quyền nào có hiệu lực.</div>
  @endif

  <form method="POST" action="{{ route('permissions.account.save', $target) }}" class="card" data-submit-loading="Đang lưu...">
    @csrf
    @method('PUT')
    <div class="card-header d-flex align-items-center">
      <label class="form-check mb-0">
        <input type="checkbox" class="form-check-input" id="onlyOverridden"> Chỉ hiện quyền đã chỉnh riêng
      </label>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Quyền</th>
              <th class="text-center col-sm">Mặc định</th>
              <th class="col-xl">Quyền riêng</th>
              <th class="text-center col-status">Hiệu lực hiện tại</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($explain as $name => $row)
              @continue($catalog[$name]['admin_only'] ?? false)
              @php $value = old("overrides.{$name}", $row['override']); @endphp
              <tr data-overridden="{{ $row['override'] ? 1 : 0 }}">
                <td>{{ $catalog[$name]['label'] }}</td>
                <td class="text-center">{{ $row['default'] ? 'Có' : 'Không' }}</td>
                <td>
                  <select class="form-select form-select-sm" name="overrides[{{ $name }}]"
                          aria-label="Quyền riêng: {{ $catalog[$name]['label'] }}" @disabled($readOnly)>
                    <option value="">Theo mặc định</option>
                    <option value="allow" @selected($value === 'allow')>Cấp thêm</option>
                    <option value="deny" @selected($value === 'deny')>Từ chối</option>
                  </select>
                </td>
                <td class="text-center">
                  <x-ui.status-badge :label="$row['effective'] ? 'Được' : 'Không'" :color="$row['effective'] ? 'success' : 'secondary'" />
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
    @unless ($readOnly)
      <div class="card-footer d-flex flex-wrap gap-2">
        <input type="text" class="form-control flex-grow-1 w-auto" name="reason" maxlength="500" required
               value="{{ old('reason') }}" placeholder="Lý do thay đổi (bắt buộc)">
        <button type="submit" class="btn btn-primary">
          <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
          Lưu quyền riêng
        </button>
      </div>
    @endunless
  </form>

  @if (! $readOnly && collect($explain)->whereNotNull('override')->isNotEmpty())
    <form method="POST" action="{{ route('permissions.account.restore', $target) }}" id="restoreAccountForm" class="d-flex flex-wrap gap-2 mt-3">
      @csrf
      @method('DELETE')
      <input type="text" class="form-control flex-grow-1 w-auto" name="reason" maxlength="500" required placeholder="Lý do khôi phục (bắt buộc)">
      <button type="button" class="btn btn-outline-danger"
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

    <x-ui.confirm-modal id="restoreConfirmModal" variant="danger" />
  @endif
@endsection

@push('scripts')
<script>
  document.getElementById('onlyOverridden')?.addEventListener('change', function () {
    document.querySelectorAll('tr[data-overridden="0"]').forEach((tr) => tr.classList.toggle('d-none', this.checked));
  });
</script>
@endpush
