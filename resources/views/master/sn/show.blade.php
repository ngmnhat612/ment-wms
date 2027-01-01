@extends('layouts.app')

@section('title', 'Chi tiết dự án - ' . $sn->name)

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item"><a href="{{ route('master.sn.index') }}">Dự án</a></li>
  <li class="breadcrumb-item active">{{ $sn->name }}</li>
@endsection

@section('content')

  <x-ui.page-header :title="$sn->name">
    <x-slot:badge>
      <x-ui.code :value="$sn->code" />
      <x-ui.status-badge :status="$sn->status" />
    </x-slot:badge>
    <x-slot:actions>
      <x-ui.button variant="back" :href="route('master.sn.index')" />
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar
        :action="route('master.sn.show', $sn)"
        :reset-url="route('master.sn.show', $sn)"
        :active="(bool) ($direction || $search || $dateFrom || $dateTo)">
        <div class="col-md-6 col-xl-4">
          <x-ui.search-input name="search" :value="$search" placeholder="Tìm kiếm theo mã phiếu, mã MenT, tên vật tư hoặc sê-ri" />
        </div>
        <div class="col-md-6 col-xl-2">
          <select class="form-select" name="direction" aria-label="Loại">
            <option value="">Loại</option>
            <option value="in" @selected($direction === 'in')>Nhập</option>
            <option value="out" @selected($direction === 'out')>Xuất</option>
          </select>
        </div>
        <div class="col-md-6 col-xl-3">
          <x-ui.date-input prefix="Từ" name="date_from" :value="$dateFrom" />
        </div>
        <div class="col-md-6 col-xl-3">
          <x-ui.date-input prefix="Đến" name="date_to" :value="$dateTo" />
        </div>
      </x-ui.filter-bar>
    </div>

    <x-ui.data-table :paginator="$ledgers" label="dòng">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="transaction_date" label="Ngày" class="text-nowrap col-md" />
          <th class="text-center col-status">Loại</th>
          <x-ui.sort-th col="reference_code" label="Mã phiếu" class="col-md" />
          <x-ui.sort-th col="product_name" label="Vật tư" class="col-min-180" />
          <x-ui.sort-th col="specification" label="TSKT" class="col-lg" />
          <x-ui.sort-th col="uom_name" label="ĐVT" class="col-sm" />
          <x-ui.sort-th col="quantity" label="Số lượng" align="end" class="col-sm" />
          <x-ui.sort-th col="receiver_name" label="Người nhận" class="col-md" />
          <x-ui.sort-th col="lot_number" label="Lô" align="center" class="col-sm" />
          <x-ui.sort-th col="purpose" label="Mục đích sử dụng" class="col-lg" />
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @php
        $canViewReceipt = auth()->user()?->can('receipt.view') ?? false;
        $canViewIssue = auth()->user()?->can('issue.view') ?? false;
      @endphp

      @forelse ($ledgers as $row)
        @php
          $isIn = $row->direction === 'in';
          $docUrl = $isIn
            ? ($canViewReceipt ? route('receipts.show', $row->document_id) : null)
            : ($canViewIssue ? route('issues.show', $row->document_id) : null);
          $hasSerials = (int) ($row->serial_count ?? 0) > 0;
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ $ledgers->firstItem() + $loop->index }}
          </th>
          <td class="small text-body-secondary text-nowrap">
            {{ format_date($row->transaction_date) }}
          </td>
          <td class="text-center">
            <x-ui.status-badge :label="$isIn ? 'Nhập' : 'Xuất'" :color="$isIn ? 'success' : 'warning'" />
          </td>
          <td>
            <x-ui.code :value="$row->reference_code" :href="$docUrl" />
          </td>
          <td>
            <x-ui.entity-cell :name="$row->product_name" :code="$row->product_code" />
          </td>
          <td class="small text-body-secondary">{{ filled($row->specification) ? $row->specification : '-' }}</td>
          <td class="small text-body-secondary">{{ $row->uom_name }}</td>
          <td class="text-end">
            <x-ui.qty :value="$row->quantity" :type="$isIn ? 'in' : 'out'" sign />
          </td>
          <td>
            <x-ui.entity-cell :name="$row->receiver_name" :code="$row->receiver_code" />
          </td>
          <td class="text-center">
            <x-ui.lot :value="$row->lot_number" />
          </td>
          <td class="small text-body-secondary">{{ filled($row->purpose) ? $row->purpose : '-' }}</td>
          <td class="text-center">
            @if ($hasSerials)
              <x-ui.row-actions>
                <x-ui.row-action type="detail" title="Xem chi tiết Sê-ri"
                  :data-serial-modal-url="route('master.sn.serials', ['sn' => $sn, 'direction' => $row->direction, 'line_id' => $row->line_id])" />
              </x-ui.row-actions>
            @else
              <span class="text-body-secondary">-</span>
            @endif
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="12" icon="cil-list" text="Chưa có vật tư Nhập/Xuất nào cho dự án này." />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.serial-detail-modal />

@endsection
