@extends('layouts.app')

@section('title', 'Nhật ký #' . $log->id)

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item"><a href="{{ route('activity-log.index') }}">Nhật ký hệ thống</a></li>
  <li class="breadcrumb-item active">#{{ $log->id }}</li>
@endsection

@section('content')
  @php
    $changes = $presenter->changes($log);
    [$evLabel, $evColor] = $presenter->event($log->event);
    $subjectTypeLabel = $presenter->subjectType($log->subject_type);
    $subjectCode = $presenter->subjectCode($log);
    $subjectLabel = $log->properties->get('subject_label');
    $showSubjectLabel = filled($subjectLabel) && $subjectLabel !== $subjectCode;
    $isCreateOnly = $log->event === 'created' && collect($changes)->every(fn ($r) => $r['old'] === '-');
    $reason = $log->properties->get('reason');
    $username = $log->properties->get('username');
    $ip = $log->properties->get('ip');
    $userAgent = $log->properties->get('user_agent');
    $causerEmployee = $log->causer?->employee;
    $causerName = $causerEmployee?->name ?? $presenter->causer($log);
    $causerCode = $causerEmployee?->code;
  @endphp

  <x-ui.page-header :title="'#' . $log->id">
    <x-slot:badge>
      <x-ui.status-badge :label="$evLabel" :color="$evColor" />
    </x-slot:badge>
    <x-slot:actions>
      <a href="{{ route('activity-log.index') }}" class="btn btn-outline-secondary">Quay lại</a>
    </x-slot:actions>
  </x-ui.page-header>

  <x-ui.section-card title="Thông tin nhật ký" class="mb-3">
    <div class="row g-3">
      <div class="col-md-3">
        <span class="wms-meta-label">Người thực hiện</span>
        <div class="wms-meta-value">
          <div class="fw-medium">{{ $causerName }}</div>
          @if($causerCode)
            <div><x-ui.code :value="$causerCode" empty="" /></div>
          @endif
        </div>
      </div>
      <div class="col-md-3">
        <span class="wms-meta-label">Thời điểm</span>
        <div class="wms-meta-value">{{ $log->created_at ? format_date($log->created_at, 'd/m/Y H:i:s') : '-' }}</div>
      </div>
      <div class="col-md-3">
        <span class="wms-meta-label">Phân hệ</span>
        <div class="wms-meta-value">{{ $presenter->moduleLabel($log->log_name) }}</div>
      </div>
      <div class="col-md-3">
        <span class="wms-meta-label">Đối tượng</span>
        <div class="wms-meta-value">
          @if($subjectTypeLabel !== '-' || $subjectCode)
            <div class="fw-medium">{{ $subjectTypeLabel }}</div>
            @if($subjectCode)
              <div><x-ui.code :value="$subjectCode" empty="" /></div>
            @endif
          @else
            <span class="text-body-secondary">-</span>
          @endif
        </div>
      </div>

      @if($showSubjectLabel)
        <div class="col-md-6">
          <span class="wms-meta-label">Tên đối tượng</span>
          <div class="wms-meta-value">{{ $subjectLabel }}</div>
        </div>
        <div class="col-md-6">
          <span class="wms-meta-label">Mô tả</span>
          <div class="wms-meta-value">{{ $log->description ?: '-' }}</div>
        </div>
      @else
        <div class="col-12">
          <span class="wms-meta-label">Mô tả</span>
          <div class="wms-meta-value">{{ $log->description ?: '-' }}</div>
        </div>
      @endif

      @if($reason)
        <div class="col-12">
          <span class="wms-meta-label">Lý do</span>
          <div class="wms-meta-value">{{ $reason }}</div>
        </div>
      @endif

      @if($username || $ip || $userAgent)
        @if($username)
          <div class="col-md-3">
            <span class="wms-meta-label">Tên đăng nhập</span>
            <div class="wms-meta-value"><x-ui.code :value="$username" /></div>
          </div>
        @endif
        @if($ip)
          <div class="col-md-3">
            <span class="wms-meta-label">Địa chỉ IP</span>
            <div class="wms-meta-value"><x-ui.code :value="$ip" /></div>
          </div>
        @endif
        @if($userAgent)
          <div class="col-md-6">
            <span class="wms-meta-label">Trình duyệt</span>
            <div class="wms-meta-value small text-body-secondary">{{ $userAgent }}</div>
          </div>
        @endif
      @endif
    </div>
  </x-ui.section-card>

  <x-ui.section-card title="Dữ liệu thay đổi" flush>
    <div class="table-responsive" data-wms-datagrid="false">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light text-nowrap">
          <tr>
            <th class="text-center col-idx">#</th>
            <th class="col-xl">Trường</th>
            @if($isCreateOnly)
              <th>Giá trị</th>
            @else
              <th>Trước</th>
              <th>Sau</th>
            @endif
          </tr>
        </thead>
        <tbody>
          @forelse ($changes as $row)
            <tr @class(['table-warning' => ! $isCreateOnly && $row['changed']])>
              <th scope="row" class="text-center">{{ $loop->iteration }}</th>
              <td class="fw-medium">{{ $row['label'] }}</td>
              @if($isCreateOnly)
                <td><pre class="mb-0 text-wrap-pre">{{ $row['new'] }}</pre></td>
              @else
                <td><pre class="mb-0 text-wrap-pre">{{ $row['old'] }}</pre></td>
                <td><pre class="mb-0 text-wrap-pre">{{ $row['new'] }}</pre></td>
              @endif
            </tr>
          @empty
            <x-ui.empty-state :colspan="$isCreateOnly ? 3 : 4" icon="cil-list" text="Không có dữ liệu thay đổi" />
          @endforelse
        </tbody>
      </table>
    </div>
  </x-ui.section-card>
@endsection
