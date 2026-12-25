@extends('layouts.app')

@section('title', 'Nhật ký hệ thống')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item active">Nhật ký hệ thống</li>
@endsection

@section('content')
  <x-ui.form-errors class="mb-3" />
  <x-ui.page-header title="Nhật ký hệ thống" />

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar :action="route('activity-log.index')" :reset-url="route('activity-log.index')">
        <div class="col-md-2">
          <x-ui.form-field name="date_from" label="Từ ngày" type="date" :value="request('date_from')" />
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="date_to" label="Đến ngày" type="date" :value="request('date_to')" />
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="causer_id" label="Người dùng">
            <select class="form-select" name="causer_id" id="causer_id">
              <option value="">Tất cả</option>
              @foreach ($accounts as $id => $label)
                <option value="{{ $id }}" @selected(request('causer_id') == $id)>{{ $label }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="log_name" label="Nhóm hoạt động">
            <select class="form-select" name="log_name" id="log_name">
              <option value="">Tất cả</option>
              @foreach ($logNames as $name)
                <option value="{{ $name }}" @selected(request('log_name') === $name)>{{ $presenter->logName($name) }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="event" label="Hành động">
            <select class="form-select" name="event" id="event">
              <option value="">Tất cả</option>
              @foreach ($events as $ev)
                <option value="{{ $ev }}" @selected(request('event') === $ev)>{{ $presenter->event($ev)[0] }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-2">
          <x-ui.form-field name="subject_type" label="Loại đối tượng">
            <select class="form-select" name="subject_type" id="subject_type">
              <option value="">Tất cả</option>
              @foreach ($subjectTypes as $type)
                <option value="{{ $type }}" @selected(request('subject_type') === $type)>{{ $presenter->subjectType($type) }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-3">
          <x-ui.form-field name="subject_code" label="Mã đối tượng" :value="request('subject_code')" maxlength="50" placeholder="Mã đối tượng" />
        </div>
        <div class="col-md-3">
          <x-ui.form-field name="result" label="Kết quả">
            <select class="form-select" name="result" id="result">
              <option value="">Tất cả</option>
              <option value="success" @selected(request('result') === 'success')>Thành công</option>
              <option value="failed" @selected(request('result') === 'failed')>Thất bại</option>
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-md-6">
          <x-ui.form-field name="search" label="Tìm trong mô tả" :value="request('search')" maxlength="50" placeholder="Từ khóa mô tả..." />
        </div>
      </x-ui.filter-bar>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light text-nowrap">
            <tr>
              <th>Thời gian</th>
              <th>Người dùng</th>
              <th>Nhóm</th>
              <th>Hành động</th>
              <th>Đối tượng</th>
              <th>Mã</th>
              <th>Mô tả</th>
              <th class="text-center col-status">Kết quả</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($logs as $log)
              @php
                [$evLabel, $evColor] = $presenter->event($log->event);
                $isFailed = $presenter->failed($log);
              @endphp
              <tr>
                <td class="text-nowrap small">{{ $log->created_at ? format_date($log->created_at, 'd/m/Y H:i:s') : '—' }}</td>
                <td>{{ $presenter->causer($log) }}</td>
                <td class="small">{{ $presenter->logName($log->log_name) }}</td>
                <td><x-ui.status-badge :label="$evLabel" :color="$evColor" /></td>
                <td class="small">{{ $presenter->subjectType($log->subject_type) }}</td>
                <td>
                  <x-ui.code :value="$log->properties->get('subject_code') ?? ($log->subject_id ? '#' . $log->subject_id : null)" />
                </td>
                <td class="small">{{ $log->description }}</td>
                <td class="text-center">
                  <x-ui.status-badge :label="$isFailed ? 'Thất bại' : 'Thành công'" :color="$isFailed ? 'danger' : 'success'" />
                </td>
                <td class="text-center">
                  <x-ui.row-actions>
                    <a href="{{ route('activity-log.show', $log->id) }}"
                       class="btn btn-sm btn-outline-primary" title="Xem chi tiết" aria-label="Xem chi tiết">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list-rich') }}"></use></svg>
                    </a>
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="9" icon="cil-list" text="Chưa có nhật ký nào" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$logs" label="nhật ký" />
  </div>
@endsection
