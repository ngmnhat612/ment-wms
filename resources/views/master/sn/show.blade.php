@extends('layouts.app')

@section('title', 'Chi tiết dự án - ' . $sn->name)

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item"><a href="{{ route('master.sn.index') }}">Dự án</a></li>
  <li class="breadcrumb-item active">{{ $sn->name }}</li>
@endsection

@section('content')

  {{-- HEADER --}}
  <x-ui.page-header :title="$sn->name">
    <x-slot:badge>
      <x-ui.code :value="$sn->code" />
    </x-slot:badge>
    <x-slot:actions>
      <a href="{{ route('master.sn.index') }}" class="btn btn-outline-secondary">Quay lại</a>
    </x-slot:actions>
  </x-ui.page-header>

  {{-- BẢNG + BỘ LỌC MẪU 2 --}}
  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar
        :action="route('master.sn.show', $sn)"
        :reset-url="route('master.sn.show', $sn)"
        :active="(bool) ($direction || $search || $dateFrom || $dateTo)">
        <div class="col-md-6 col-xl-4">
          <div class="input-group">
            <span class="input-group-text">
              <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
            </span>
            <input type="text" class="form-control" name="search" maxlength="200"
                   value="{{ $search }}"
                   placeholder="Tìm kiếm theo mã phiếu, mã MenT, tên vật tư hoặc sê-ri"
                   aria-label="Tìm kiếm theo mã phiếu, mã MenT, tên vật tư hoặc sê-ri">
          </div>
        </div>
        <div class="col-md-6 col-xl-2">
          <select class="form-select" name="direction" aria-label="Loại" onchange="this.form.submit()">
            <option value="">Loại</option>
            <option value="in" @selected($direction === 'in')>Nhập</option>
            <option value="out" @selected($direction === 'out')>Xuất</option>
          </select>
        </div>
        <div class="col-md-6 col-xl-3">
          <div class="input-group">
            <span class="input-group-text">Từ</span>
            <input type="date" class="form-control" name="date_from" value="{{ $dateFrom }}" title="Từ ngày" aria-label="Từ ngày">
          </div>
        </div>
        <div class="col-md-6 col-xl-3">
          <div class="input-group">
            <span class="input-group-text">Đến</span>
            <input type="date" class="form-control" name="date_to" value="{{ $dateTo }}" title="Đến ngày" aria-label="Đến ngày">
          </div>
        </div>
      </x-ui.filter-bar>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center col-idx">#</th>
              <x-ui.sort-th col="transaction_date" label="Ngày" class="text-nowrap col-md" />
              <th class="col-sm">Loại</th>
              <x-ui.sort-th col="product_code" label="Mã MenT" class="col-md" />
              <x-ui.sort-th col="product_name" label="Tên vật tư" class="col-min-180" />
              <x-ui.sort-th col="specification" label="TSKT" class="col-lg" />
              <x-ui.sort-th col="uom_name" label="ĐVT" class="col-sm" />
              <x-ui.sort-th col="receiver_name" label="Người nhận" class="col-md" />
              <x-ui.sort-th col="lot_number" label="Lô" class="col-sm" />
              <x-ui.sort-th col="purpose" label="Mục đích sử dụng" class="col-lg" />
              <x-ui.sort-th col="serial_number" label="Sê-ri" class="col-md" />
            </tr>
          </thead>
          <tbody>
            @forelse ($ledgers as $index => $row)
              @php $isIn = $row->direction === 'in'; @endphp
              <tr>
                <th scope="row" class="text-center">
                  {{ ($ledgers->currentPage() - 1) * $ledgers->perPage() + $index + 1 }}
                </th>
                <td class="small text-body-secondary text-nowrap">
                  {{ format_date($row->transaction_date) }}
                </td>
                <td>
                  <x-ui.status-badge :label="$isIn ? 'Nhập' : 'Xuất'" :color="$isIn ? 'success' : 'warning'" />
                </td>
                <td><x-ui.code :value="$row->product_code" /></td>
                <td class="fw-medium small">{{ $row->product_name }}</td>
                <td class="small text-body-secondary">{{ $row->specification ?? '-' }}</td>
                <td class="small text-body-secondary">{{ $row->uom_name }}</td>
                <td class="small text-body-secondary">{{ $row->receiver_name ?? '-' }}</td>
                <td class="small">
                  <x-ui.code :value="$row->lot_number" />
                </td>
                <td class="small text-body-secondary">{{ $row->purpose ?? '-' }}</td>
                <td class="small">
                  <x-ui.code :value="$row->serial_number" />
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="11" icon="cil-list" text="Chưa có vật tư Nhập/Xuất nào cho dự án này." />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$ledgers" label="dòng" />
  </div>

@endsection
