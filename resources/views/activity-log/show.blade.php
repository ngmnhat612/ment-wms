@extends('layouts.app')

@section('title', 'Chi tiết nhật ký #' . $log->id)

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item"><a href="{{ route('activity-log.index') }}">Nhật ký hệ thống</a></li>
  <li class="breadcrumb-item active">#{{ $log->id }}</li>
@endsection

@section('content')
  @php
    $changes = $presenter->changes($log);
    [$evLabel, $evColor] = $presenter->event($log->event);
    $info = [
        'Người thực hiện' => $presenter->causer($log),
        'Thời điểm'       => $log->created_at ? format_date($log->created_at, 'd/m/Y H:i:s') : '—',
        'Nhóm'            => $presenter->logName($log->log_name),
        'Hành động'       => $evLabel,
        'Kết quả'         => $presenter->failed($log) ? 'Thất bại' : 'Thành công',
        'Đối tượng'       => $presenter->subjectType($log->subject_type),
        'Mã đối tượng'    => $log->properties->get('subject_code') ?? ($log->subject_id ? '#' . $log->subject_id : '—'),
        'Tên đối tượng'   => $log->properties->get('subject_label') ?? '—',
        'Mô tả'           => $log->description,
        'Lý do'           => $log->properties->get('reason'),
        'Tên đăng nhập'   => $log->properties->get('username'),
        'Địa chỉ IP'      => $log->properties->get('ip'),
        'Trình duyệt'     => $log->properties->get('user_agent'),
    ];
  @endphp

  <x-ui.page-header :title="'Chi tiết nhật ký #' . $log->id">
    <x-slot:badge>
      <x-ui.status-badge :label="$evLabel" :color="$evColor" />
    </x-slot:badge>
    <x-slot:actions>
      <a href="{{ route('activity-log.index') }}" class="btn btn-outline-secondary">Quay lại</a>
    </x-slot:actions>
  </x-ui.page-header>

  <x-ui.section-card title="Thông tin nhật ký" class="mb-3">
    <dl class="row mb-0">
      @foreach (array_filter($info) as $label => $value)
        <dt class="col-sm-3 text-body-secondary fw-medium">{{ $label }}</dt>
        <dd class="col-sm-9">{{ $value }}</dd>
      @endforeach
    </dl>
  </x-ui.section-card>

  <x-ui.section-card title="Dữ liệu thay đổi" flush>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th class="col-xl">Trường</th>
            <th>Trước</th>
            <th>Sau</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($changes as $row)
            <tr @class(['table-warning' => $row['changed']])>
              <td class="fw-medium">{{ $row['label'] }}</td>
              <td><pre class="mb-0 text-wrap-pre">{{ $row['old'] }}</pre></td>
              <td><pre class="mb-0 text-wrap-pre">{{ $row['new'] }}</pre></td>
            </tr>
          @empty
            <x-ui.empty-state :colspan="3" icon="cil-list" text="Không có dữ liệu thay đổi" />
          @endforelse
        </tbody>
      </table>
    </div>
  </x-ui.section-card>
@endsection
