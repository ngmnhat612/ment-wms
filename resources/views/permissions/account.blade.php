@extends('layouts.app')

@section('title', 'Quyền của ' . $target->username)

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item"><a href="{{ route('permissions.accounts') }}">Phân quyền</a></li>
  <li class="breadcrumb-item active">{{ $target->username }}</li>
@endsection

@section('content')
  @include('permissions._tabs')

  @php
    $readOnly = $target->hasRole('Admin');
    $catalog = config('permission_catalog');
  @endphp

  <p class="mb-3">
    <span class="fw-semibold">{{ $target->employee?->name ?? $target->username }}</span><br>
    Chức vụ: {{ $target->roles->pluck('name')->join(', ') ?: 'chưa có' }}.
    Bộ phận: {{ $target->employee?->department?->name ?? 'chưa có' }}.
  </p>

  @if ($readOnly)
    <div class="alert alert-info">Admin luôn có toàn quyền, không chỉnh được.</div>
  @elseif ($target->status === \App\Enums\ActiveStatus::Inactive)
    <div class="alert alert-warning">Tài khoản đang bị khóa nên không có quyền nào có hiệu lực.</div>
  @endif

  <form method="POST" action="{{ route('permissions.account.save', $target) }}" class="card">
    @csrf
    @method('PUT')
    <div class="card-header">
      <label class="form-check mb-0">
        <input type="checkbox" class="form-check-input" id="onlyOverridden"> Chỉ hiện quyền đã chỉnh riêng
      </label>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr><th>Quyền</th><th class="text-center">Mặc định</th><th>Quyền riêng</th><th class="text-center">Hiệu lực hiện tại</th></tr>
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
                <span class="badge {{ $row['effective'] ? 'bg-success' : 'bg-secondary' }}">{{ $row['effective'] ? 'Được' : 'Không' }}</span>
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @unless ($readOnly)
      <div class="card-footer d-flex flex-wrap gap-2">
        <input type="text" class="form-control flex-grow-1 w-auto" name="reason" maxlength="500" required
               value="{{ old('reason') }}" placeholder="Lý do thay đổi (bắt buộc)">
        <button type="submit" class="btn btn-primary">Lưu quyền riêng</button>
      </div>
    @endunless
  </form>

  @if (! $readOnly && collect($explain)->whereNotNull('override')->isNotEmpty())
    <form method="POST" action="{{ route('permissions.account.restore', $target) }}" class="d-flex flex-wrap gap-2 mt-3"
          onsubmit="return confirm('Xóa toàn bộ quyền riêng của tài khoản này?')">
      @csrf
      @method('DELETE')
      <input type="text" class="form-control flex-grow-1 w-auto" name="reason" maxlength="500" required placeholder="Lý do khôi phục (bắt buộc)">
      <button type="submit" class="btn btn-outline-danger">Khôi phục mặc định</button>
    </form>
  @endif

  <script>
  document.getElementById('onlyOverridden').addEventListener('change', function () {
    document.querySelectorAll('tr[data-overridden="0"]').forEach(tr => tr.classList.toggle('d-none', this.checked));
  });
  </script>
@endsection
