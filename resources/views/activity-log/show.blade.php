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
      <x-ui.button variant="back" :href="route('activity-log.index')" />
    </x-slot:actions>
  </x-ui.page-header>

  <x-ui.section-card title="Thông tin nhật ký" class="mb-3">
    <div class="row g-3">
      <x-ui.meta-item label="Người thực hiện" class="col-md-3">
        <x-ui.entity-cell :name="$causerName" :code="$causerCode" />
      </x-ui.meta-item>
      <x-ui.meta-item label="Thời điểm" :value="$log->created_at ? format_date($log->created_at, 'd/m/Y H:i:s') : '-'" class="col-md-3" />
      <x-ui.meta-item label="Phân hệ" :value="$presenter->moduleLabel($log->log_name)" class="col-md-3" />
      <x-ui.meta-item label="Đối tượng" class="col-md-3">
        <x-ui.entity-cell :name="$subjectTypeLabel !== '-' ? $subjectTypeLabel : null" :code="$subjectCode" />
      </x-ui.meta-item>

      @if($showSubjectLabel)
        <x-ui.meta-item label="Tên đối tượng" :value="$subjectLabel" class="col-md-6" />
        <x-ui.meta-item label="Mô tả" :value="$log->description" class="col-md-6" />
      @else
        <x-ui.meta-item label="Mô tả" :value="$log->description" class="col-12" />
      @endif

      @if($reason)
        <x-ui.meta-item label="Lý do" :value="$reason" class="col-12" />
      @endif

      @if($username || $ip || $userAgent)
        @if($username)
          <x-ui.meta-item label="Tên đăng nhập" class="col-md-3">
            <x-ui.code :value="$username" />
          </x-ui.meta-item>
        @endif
        @if($ip)
          <x-ui.meta-item label="Địa chỉ IP" class="col-md-3">
            <x-ui.code :value="$ip" />
          </x-ui.meta-item>
        @endif
        @if($userAgent)
          <x-ui.meta-item label="Trình duyệt" class="col-md-6">
            <span class="small text-body-secondary">{{ $userAgent }}</span>
          </x-ui.meta-item>
        @endif
      @endif
    </div>
  </x-ui.section-card>

  <x-ui.section-card title="Dữ liệu thay đổi" flush>
    <x-ui.data-table :wrapped="false" :datagrid="false">
      <x-slot:head>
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
      </x-slot:head>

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
    </x-ui.data-table>
  </x-ui.section-card>
@endsection
