@extends('layouts.app')

@section('title', 'Nhật ký hệ thống')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item active">Nhật ký hệ thống</li>
@endsection

@section('content')
  <x-ui.form-errors class="mb-3" />

  @php
    $todayStr = now()->toDateString();
    $weekStr  = now()->startOfWeek()->toDateString();
    $monthStr = now()->startOfMonth()->toDateString();
    $dateFrom = request('date_from');
    $dateTo   = request('date_to');
    $hasFilter = collect(['date_from', 'date_to', 'causer_id', 'module', 'event', 'search'])
        ->contains(fn ($f) => filled(request($f)));
  @endphp

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar
        :action="route('activity-log.index')"
        :reset-url="route('activity-log.index')"
        :active="$hasFilter">
        <div class="col-sm-6 col-xl-4">
          <select class="form-select" name="causer_id" id="causer_id"
                  data-wms-autocomplete data-wms-cleaner="true" data-wms-placeholder="Người dùng" aria-label="Người dùng">
            <option value="">Người dùng</option>
            @foreach ($accounts as $id => $label)
              <option value="{{ $id }}" @selected(request('causer_id') == $id)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-sm-6 col-xl-4">
          <select class="form-select" name="event" id="event" aria-label="Hành động">
            <option value="">Hành động</option>
            @foreach ($eventGroups as $key => $label)
              <option value="{{ $key }}" @selected(request('event') === $key)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-sm-6 col-xl-4">
          <select class="form-select" name="module" id="module" aria-label="Phân hệ">
            <option value="">Phân hệ</option>
            @foreach ($modules as $key => $label)
              <option value="{{ $key }}" @selected(request('module') === $key)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-sm-6 col-xl-2">
          <div class="input-group">
            <span class="input-group-text">Từ</span>
            <input type="date" class="form-control" name="date_from" id="date_from" value="{{ $dateFrom }}" aria-label="Từ ngày">
          </div>
        </div>
        <div class="col-sm-6 col-xl-2">
          <div class="input-group">
            <span class="input-group-text">Đến</span>
            <input type="date" class="form-control" name="date_to" id="date_to" value="{{ $dateTo }}" aria-label="Đến ngày">
          </div>
        </div>
        <div class="col-sm-12 col-xl-8">
          <div class="input-group">
            <span class="input-group-text">
              <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
            </span>
            <input type="text" class="form-control" name="search" id="search"
                   value="{{ request('search') }}" maxlength="50"
                   placeholder="Tìm kiếm theo mã đối tượng, mô tả" aria-label="Tìm kiếm theo mã đối tượng, mô tả">
          </div>
        </div>

        <x-slot:extra>
          <a href="{{ route('activity-log.index', ['date_from' => $todayStr, 'date_to' => $todayStr]) }}"
             class="btn btn-sm btn-outline-secondary {{ $dateFrom == $todayStr && $dateTo == $todayStr ? 'active' : '' }}">
            Hôm nay
          </a>
          <a href="{{ route('activity-log.index', ['date_from' => $weekStr, 'date_to' => $todayStr]) }}"
             class="btn btn-sm btn-outline-secondary {{ $dateFrom == $weekStr && $dateTo == $todayStr ? 'active' : '' }}">
            Tuần này
          </a>
          <a href="{{ route('activity-log.index', ['date_from' => $monthStr, 'date_to' => $todayStr]) }}"
             class="btn btn-sm btn-outline-secondary {{ $dateFrom == $monthStr && $dateTo == $todayStr ? 'active' : '' }}">
            Tháng này
          </a>
        </x-slot:extra>
      </x-ui.filter-bar>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light text-nowrap">
            <tr>
              <th class="text-center col-idx">#</th>
              <x-ui.sort-th col="created_at" label="Thời gian" class="col-md" />
              <th class="col-md">Người dùng</th>
              <th class="text-center col-status">Hành động</th>
              <th class="col-md">Đối tượng</th>
              <th>Mô tả</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($logs as $log)
              @php
                [$evLabel, $evColor] = $presenter->event($log->event);
                $causerEmployee = $log->causer?->employee;
                $causerName = $causerEmployee?->name ?? $presenter->causer($log);
                $causerCode = $causerEmployee?->code;
                $subjectTypeLabel = $presenter->subjectType($log->subject_type);
                $subjectCode = $presenter->subjectCode($log);
              @endphp
              <tr>
                <th scope="row" class="text-center">{{ $log->id }}</th>
                <td class="text-nowrap small text-body-secondary">
                  {{ $log->created_at ? format_date($log->created_at, 'd/m/Y H:i:s') : '-' }}
                </td>
                <td>
                  <div class="fw-medium">{{ $causerName }}</div>
                  @if($causerCode)
                    <div><x-ui.code :value="$causerCode" empty="" /></div>
                  @endif
                </td>
                <td class="text-center">
                  <x-ui.status-badge :label="$evLabel" :color="$evColor" />
                </td>
                <td>
                  @if($subjectTypeLabel !== '-' || $subjectCode)
                    <div class="fw-medium">{{ $subjectTypeLabel }}</div>
                    @if($subjectCode)
                      <div><x-ui.code :value="$subjectCode" empty="" /></div>
                    @endif
                  @else
                    <span class="text-body-secondary">-</span>
                  @endif
                </td>
                <td class="small">{{ $log->description ?: '-' }}</td>
                <td class="text-center">
                  <x-ui.row-actions>
                    <a href="{{ route('activity-log.show', $log->id) }}"
                       class="btn btn-sm btn-outline-primary" title="Xem chi tiết" aria-label="Xem chi tiết">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list') }}"></use></svg>
                    </a>
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="7" icon="cil-list" text="Chưa có nhật ký nào" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$logs" label="nhật ký" />
  </div>
@endsection
