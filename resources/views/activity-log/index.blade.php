@extends('layouts.app')

@section('title', 'Nhật ký hệ thống')

@section('breadcrumb')
  <li class="breadcrumb-item">Nhật ký</li>
  <li class="breadcrumb-item active">Nhật ký hệ thống</li>
@endsection

@section('content')
@php
  $eventLabels = [
      'created' => ['Tạo', 'success'], 'updated' => ['Sửa', 'info'], 'deleted' => ['Xóa', 'danger'],
      'login' => ['Đăng nhập', 'primary'], 'logout' => ['Đăng xuất', 'secondary'],
      'login_failed' => ['Đăng nhập lỗi', 'warning'],
  ];
  $show = fn ($v) => is_null($v) ? '—' : (is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE));
@endphp

  <x-ui.page-header title="Nhật ký hệ thống" />

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar :action="route('activity-log.index')">
        <div class="col-md-2">
          <input type="date" class="form-control" name="date_from" value="{{ request('date_from') }}" title="Từ ngày">
        </div>
        <div class="col-md-2">
          <input type="date" class="form-control" name="date_to" value="{{ request('date_to') }}" title="Đến ngày">
        </div>
        <div class="col-md-2">
          <select class="form-select" name="causer_id">
            <option value="">Người dùng</option>
            @foreach ($accounts as $account)
              <option value="{{ $account->id }}" @selected(request('causer_id') == $account->id)>
                {{ $account->employee?->name ?? $account->username }} ({{ $account->username }})
              </option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <select class="form-select" name="event">
            <option value="">Hành động</option>
            @foreach ($events as $ev)
              <option value="{{ $ev }}" @selected(request('event') === $ev)>{{ $eventLabels[$ev][0] ?? $ev }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <select class="form-select" name="subject_type">
            <option value="">Đối tượng</option>
            @foreach ($subjectTypes as $type)
              <option value="{{ $type }}" @selected(request('subject_type') === $type)>{{ class_basename($type) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <input type="text" class="form-control" name="search" maxlength="50"
                 value="{{ request('search') }}" placeholder="Tìm trong mô tả">
        </div>
      </x-ui.filter-bar>
    </div>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead>
          <tr>
            <th style="width:150px">Thời gian</th>
            <th>Người dùng</th>
            <th style="width:130px">Hành động</th>
            <th>Mô tả</th>
            <th>Đối tượng</th>
            <th style="width:260px">Dữ liệu cũ → mới</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($logs as $log)
            @php
              $new = $log->properties->get('attributes', []);
              $old = $log->properties->get('old', []);
              [$evLabel, $evColor] = $eventLabels[$log->event] ?? [$log->event ?? '—', 'secondary'];
            @endphp
            <tr>
              <td class="text-nowrap">{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
              <td>
                @if ($log->causer)
                  {{ $log->causer->employee?->name ?? $log->causer->username }}
                  <div class="small text-body-secondary">{{ $log->causer->username }}</div>
                @else
                  <span class="text-body-secondary">{{ $log->properties->get('username') ?? 'Hệ thống' }}</span>
                @endif
              </td>
              <td><span class="badge text-bg-{{ $evColor }}">{{ $evLabel }}</span></td>
              <td>{{ $log->description }}</td>
              <td>
                @if ($log->subject_type)
                  {{ class_basename($log->subject_type) }} #{{ $log->subject_id }}
                @else
                  —
                @endif
              </td>
              <td>
                @if ($new || $old)
                  <details>
                    <summary class="small text-primary" style="cursor:pointer">Xem thay đổi</summary>
                    <table class="table table-sm mb-0 mt-1">
                      @foreach ($new as $field => $value)
                        <tr>
                          <td class="small fw-medium">{{ $field }}</td>
                          <td class="small text-danger">{{ $show($old[$field] ?? null) }}</td>
                          <td class="small text-success">{{ $show($value) }}</td>
                        </tr>
                      @endforeach
                    </table>
                  </details>
                @elseif ($log->properties->get('ip'))
                  <span class="small text-body-secondary">IP {{ $log->properties->get('ip') }}</span>
                @else
                  —
                @endif
              </td>
            </tr>
          @empty
            <x-ui.empty-state :colspan="6" text="Chưa có nhật ký nào" />
          @endforelse
        </tbody>
      </table>
    </div>

    @if ($logs->hasPages())
      <div class="card-footer">{{ $logs->links('pagination::bootstrap-5') }}</div>
    @endif
  </div>
@endsection
