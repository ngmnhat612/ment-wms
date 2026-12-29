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
          <x-ui.autocomplete name="causer_id" id="causer_id" :options="$accounts" :value="request('causer_id')" placeholder="Người dùng" />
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
          <x-ui.date-input prefix="Từ" name="date_from" id="date_from" :value="$dateFrom" />
        </div>
        <div class="col-sm-6 col-xl-2">
          <x-ui.date-input prefix="Đến" name="date_to" id="date_to" :value="$dateTo" />
        </div>
        <div class="col-sm-12 col-xl-8">
          <x-ui.search-input name="search" id="search" :maxlength="50" placeholder="Tìm kiếm theo mã đối tượng, mô tả" />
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

    <x-ui.data-table :paginator="$logs" label="nhật ký">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="created_at" label="Thời gian" class="col-md" />
          <th class="col-md">Người dùng</th>
          <th class="text-center col-status">Hành động</th>
          <th class="col-md">Đối tượng</th>
          <th>Mô tả</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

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
          <td><x-ui.entity-cell :name="$causerName" :code="$causerCode" /></td>
          <td class="text-center">
            <x-ui.status-badge :label="$evLabel" :color="$evColor" />
          </td>
          <td>
            <x-ui.entity-cell :name="$subjectTypeLabel !== '-' ? $subjectTypeLabel : null" :code="$subjectCode" />
          </td>
          <td class="small">{{ $log->description ?: '-' }}</td>
          <td class="text-center">
            <x-ui.row-actions>
              <x-ui.row-action type="detail" :href="route('activity-log.show', $log->id)" />
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="7" icon="cil-list" text="Chưa có nhật ký nào" />
      @endforelse
    </x-ui.data-table>
  </div>
@endsection
