@extends('layouts.app')

@section('title', 'Chi tiết dự án — ' . $sn->name)

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item"><a href="{{ route('master.sn.index') }}">Dự án</a></li>
  <li class="breadcrumb-item active">{{ $sn->name }}</li>
@endsection

@section('content')

  {{-- HEADER --}}
  <x-ui.page-header :title="$sn->name" subtitle="Vật tư đã Nhập/Xuất cho dự án này">
    <x-slot:badge>
      <x-ui.code :value="$sn->code" />
    </x-slot:badge>
    <x-slot:actions>
      <a href="{{ route('master.sn.index') }}" class="btn btn-outline-secondary">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-arrow-left') }}"></use></svg>
        Quay lại
      </a>
    </x-slot:actions>
  </x-ui.page-header>

  {{-- BẢNG + BỘ LỌC MẪU 2 --}}
  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar
        title="Lịch sử vật tư"
        :action="route('master.sn.show', $sn)"
        :reset-url="route('master.sn.show', $sn)"
        :active="(bool) ($direction || $search || $dateFrom || $dateTo)">
        <div class="col-sm-6 col-lg-2">
          <x-ui.form-field name="date_from" label="Từ ngày" type="date" :value="$dateFrom" />
        </div>
        <div class="col-sm-6 col-lg-2">
          <x-ui.form-field name="date_to" label="Đến ngày" type="date" :value="$dateTo" />
        </div>
        <div class="col-sm-6 col-lg-2">
          <x-ui.form-field name="direction" label="Loại">
            <select class="form-select" name="direction" id="direction">
              <option value="">Tất cả</option>
              <option value="in" @selected($direction === 'in')>Nhập</option>
              <option value="out" @selected($direction === 'out')>Xuất</option>
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-sm-6 col-lg-6">
          <x-ui.form-field name="search" label="Tìm kiếm" :value="$search" placeholder="Mã phiếu / Mã MenT / tên vật tư / Sê-ri..." />
        </div>
      </x-ui.filter-bar>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center col-idx">#</th>
              <th class="text-nowrap col-md">Ngày</th>
              <th class="col-sm">Loại</th>
              <th class="col-md">Mã MenT</th>
              <th class="col-min-180">Tên vật tư</th>
              <th>Thông số kỹ thuật</th>
              <th class="col-xs">ĐVT</th>
              <th>Người nhận</th>
              <th>Lô</th>
              <th>Mục đích sử dụng</th>
              <th>Sê-ri</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($ledgers as $index => $row)
              @php $isIn = $row->direction === 'in'; @endphp
              <tr>
                <td class="text-center text-body-secondary">
                  {{ ($ledgers->currentPage() - 1) * $ledgers->perPage() + $index + 1 }}
                </td>
                <td class="small text-body-secondary text-nowrap">
                  {{ format_date($row->transaction_date) }}
                </td>
                <td>
                  <x-ui.status-badge :label="$isIn ? 'Nhập' : 'Xuất'" :color="$isIn ? 'success' : 'warning'" />
                </td>
                <td><x-ui.code :value="$row->product_code" /></td>
                <td class="fw-medium small">{{ $row->product_name }}</td>
                <td class="small text-body-secondary">{{ $row->specification ?? '—' }}</td>
                <td class="small text-body-secondary">{{ $row->uom_name }}</td>
                <td class="small text-body-secondary">{{ $row->receiver_name ?? '—' }}</td>
                <td class="small">
                  @if($row->lot_number)
                    <code>{{ $row->lot_number }}</code>
                  @else
                    <span class="text-body-secondary">—</span>
                  @endif
                </td>
                <td class="small text-body-secondary">{{ $row->purpose ?? '—' }}</td>
                <td class="small">
                  @if($row->serial_number)
                    <code>{{ $row->serial_number }}</code>
                  @else
                    <span class="text-body-secondary">—</span>
                  @endif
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
