@extends('layouts.app')

@section('title', 'Nhật ký hệ thống')

@section('breadcrumb')
  <li class="breadcrumb-item">Nhật ký</li>
  <li class="breadcrumb-item active">Nhật ký hệ thống</li>
@endsection

@section('content')
  <x-ui.form-errors />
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
            @foreach ($accounts as $id => $label)
              <option value="{{ $id }}" @selected(request('causer_id') == $id)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <select class="form-select" name="log_name">
            <option value="">Nhóm hoạt động</option>
            @foreach ($logNames as $name)
              <option value="{{ $name }}" @selected(request('log_name') === $name)>{{ $presenter->logName($name) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <select class="form-select" name="event">
            <option value="">Hành động</option>
            @foreach ($events as $ev)
              <option value="{{ $ev }}" @selected(request('event') === $ev)>{{ $presenter->event($ev)[0] }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <select class="form-select" name="subject_type">
            <option value="">Loại đối tượng</option>
            @foreach ($subjectTypes as $type)
              <option value="{{ $type }}" @selected(request('subject_type') === $type)>{{ $presenter->subjectType($type) }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-2">
          <input type="text" class="form-control" name="subject_code" maxlength="50"
                 value="{{ request('subject_code') }}" placeholder="Mã đối tượng">
        </div>
        <div class="col-md-2">
          <select class="form-select" name="result">
            <option value="">Kết quả</option>
            <option value="success" @selected(request('result') === 'success')>Thành công</option>
            <option value="failed" @selected(request('result') === 'failed')>Thất bại</option>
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
            <th>Thời gian</th>
            <th>Người dùng</th>
            <th>Nhóm</th>
            <th>Hành động</th>
            <th>Đối tượng</th>
            <th>Mã</th>
            <th>Mô tả</th>
            <th>Kết quả</th>
            <th class="text-center">Chi tiết</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($logs as $log)
            @php [$evLabel, $evColor] = $presenter->event($log->event); @endphp
            <tr>
              <td class="text-nowrap">{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
              <td>{{ $presenter->causer($log) }}</td>
              <td>{{ $presenter->logName($log->log_name) }}</td>
              <td><span class="badge bg-{{ $evColor }}-subtle text-{{ $evColor }} border border-{{ $evColor }}-subtle">{{ $evLabel }}</span></td>
              <td>{{ $presenter->subjectType($log->subject_type) }}</td>
              <td>{{ $log->properties->get('subject_code') ?? ($log->subject_id ? '#' . $log->subject_id : '—') }}</td>
              <td>{{ $log->description }}</td>
              <td>{{ $presenter->failed($log) ? 'Thất bại' : 'Thành công' }}</td>
              <td class="text-center">
                <a href="{{ route('activity-log.show', $log->id) }}">Xem</a>
              </td>
            </tr>
          @empty
            <x-ui.empty-state :colspan="9" text="Chưa có nhật ký nào" />
          @endforelse
        </tbody>
      </table>
    </div>

    <x-ui.pagination :paginator="$logs" label="nhật ký" />
  </div>
@endsection
