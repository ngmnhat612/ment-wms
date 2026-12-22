@extends('layouts.app')

@section('title', 'Chi tiết nhật ký')

@section('breadcrumb')
  <li class="breadcrumb-item"><a href="{{ route('activity-log.index') }}">Nhật ký hệ thống</a></li>
  <li class="breadcrumb-item active">#{{ $log->id }}</li>
@endsection

@section('content')
  @php
    $changes = $presenter->changes($log);
    $info = [
        'Người thực hiện' => $presenter->causer($log),
        'Thời điểm'       => $log->created_at?->format('d/m/Y H:i:s'),
        'Nhóm'            => $presenter->logName($log->log_name),
        'Hành động'       => $presenter->event($log->event)[0],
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

  <x-ui.page-header title="Chi tiết nhật ký" />

  <div class="card mb-3">
    <div class="card-body">
      <dl class="row mb-0">
        @foreach (array_filter($info) as $label => $value)
          <dt class="col-sm-3">{{ $label }}</dt>
          <dd class="col-sm-9">{{ $value }}</dd>
        @endforeach
      </dl>
    </div>
  </div>

  <div class="card">
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead>
          <tr><th>Trường</th><th>Trước</th><th>Sau</th></tr>
        </thead>
        <tbody>
          @forelse ($changes as $row)
            <tr @class(['table-warning' => $row['changed']])>
              <td class="fw-medium">{{ $row['label'] }}</td>
              <td><pre class="mb-0 text-wrap-pre">{{ $row['old'] }}</pre></td>
              <td><pre class="mb-0 text-wrap-pre">{{ $row['new'] }}</pre></td>
            </tr>
          @empty
            <x-ui.empty-state :colspan="3" text="Không có dữ liệu thay đổi" />
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endsection
