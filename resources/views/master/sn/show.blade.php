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
      <x-ui.status-badge :status="$sn->status" />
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
          <select class="form-select" name="direction" aria-label="Loại">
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
          <thead class="table-light text-nowrap">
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
          </thead>
          <tbody>
            @forelse ($ledgers as $row)
              @php
                $isIn = $row->direction === 'in';
                $docUrl = $isIn
                  ? route('receipts.show', $row->document_id)
                  : route('issues.show', $row->document_id);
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
                  <div class="fw-medium">{{ $row->product_name }}</div>
                  <div><x-ui.code :value="$row->product_code" empty="" /></div>
                </td>
                <td class="small text-body-secondary">{{ filled($row->specification) ? $row->specification : '-' }}</td>
                <td class="small text-body-secondary">{{ $row->uom_name }}</td>
                <td class="text-end fw-semibold {{ $isIn ? 'text-success' : 'text-warning' }}">
                  {{ $isIn ? '+' : '-' }}{{ format_qty($row->quantity) }}
                </td>
                <td>
                  @if ($row->receiver_name || $row->receiver_code)
                    <div class="fw-medium">{{ $row->receiver_name ?? '-' }}</div>
                    <div><x-ui.code :value="$row->receiver_code" empty="" /></div>
                  @else
                    <span class="text-body-secondary">-</span>
                  @endif
                </td>
                <td class="text-center">
                  @if (filled($row->lot_number))
                    <span class="fw-medium">{{ $row->lot_number }}</span>
                  @else
                    <span class="text-body-secondary">-</span>
                  @endif
                </td>
                <td class="small text-body-secondary">{{ filled($row->purpose) ? $row->purpose : '-' }}</td>
                <td class="text-center">
                  @if ($hasSerials)
                    <x-ui.row-actions>
                      <button type="button" class="btn btn-sm btn-outline-primary"
                              title="Xem chi tiết Sê-ri" aria-label="Xem chi tiết Sê-ri"
                              data-sn-serials-url="{{ route('master.sn.serials', ['sn' => $sn, 'direction' => $row->direction, 'line_id' => $row->line_id]) }}">
                        <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list') }}"></use></svg>
                      </button>
                    </x-ui.row-actions>
                  @else
                    <span class="text-body-secondary">-</span>
                  @endif
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="12" icon="cil-list" text="Chưa có vật tư Nhập/Xuất nào cho dự án này." />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$ledgers" label="dòng" />
  </div>

  {{-- MODAL: XEM CHI TIẾT SÊ-RI --}}
  <div class="modal fade" id="snSerialsModal" tabindex="-1" aria-labelledby="snSerialsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h6 class="modal-title fw-semibold" id="snSerialsModalLabel">Chi tiết Sê-ri</h6>
          <button type="button" class="btn-close" data-coreui-dismiss="modal" aria-label="Đóng"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-info py-2 mb-3">
            <svg class="icon icon-sm me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-info') }}"></use></svg>
            <strong id="snSerialsMeta"></strong>
          </div>
          <div id="snSerialsLoading" class="text-center py-4 text-body-secondary">
            <div class="spinner-border spinner-border-sm me-2"></div> Đang tải...
          </div>
          <div id="snSerialsError" class="alert alert-danger small d-none mb-0"></div>
          <div id="snSerialsList" class="d-none">
            <div class="table-responsive wms-scroll-locations border rounded" data-wms-datagrid="false">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th class="text-center col-idx">#</th>
                    <th>Sê-ri</th>
                  </tr>
                </thead>
                <tbody id="snSerialsBody"></tbody>
              </table>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary btn-sm" data-coreui-dismiss="modal">Đóng</button>
        </div>
      </div>
    </div>
  </div>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const modalEl   = document.getElementById('snSerialsModal');
  const metaEl    = document.getElementById('snSerialsMeta');
  const loadingEl = document.getElementById('snSerialsLoading');
  const errorEl   = document.getElementById('snSerialsError');
  const listEl    = document.getElementById('snSerialsList');
  const bodyEl    = document.getElementById('snSerialsBody');
  if (!modalEl || !bodyEl) return;

  document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-sn-serials-url]');
    if (!btn) return;

    const url = btn.getAttribute('data-sn-serials-url');
    metaEl.textContent = '';
    loadingEl.classList.remove('d-none');
    errorEl.classList.add('d-none');
    listEl.classList.add('d-none');
    bodyEl.innerHTML = '';

    coreui.Modal.getOrCreateInstance(modalEl).show();

    fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (res) {
        if (!res.ok) throw new Error('HTTP ' + res.status);
        return res.json();
      })
      .then(function (data) {
        loadingEl.classList.add('d-none');
        const lotPart = data.lot_number ? 'Lô ' + data.lot_number + ' - ' : '';
        metaEl.textContent = lotPart + (data.product_name || '-') + (data.product_code ? ' (' + data.product_code + ')' : '');

        const serials = Array.isArray(data.serials) ? data.serials : [];
        if (!serials.length) {
          errorEl.textContent = 'Không có Sê-ri nào.';
          errorEl.classList.remove('d-none');
          return;
        }

        serials.forEach(function (item, idx) {
          const tr = document.createElement('tr');
          const th = document.createElement('th');
          th.scope = 'row';
          th.className = 'text-center';
          th.textContent = String(idx + 1);

          const td = document.createElement('td');
          const code = document.createElement('code');
          code.className = 'text-primary fw-medium';
          code.textContent = item.serial_number;
          td.appendChild(code);

          tr.appendChild(th);
          tr.appendChild(td);
          bodyEl.appendChild(tr);
        });
        listEl.classList.remove('d-none');
      })
      .catch(function () {
        loadingEl.classList.add('d-none');
        errorEl.textContent = 'Có lỗi xảy ra khi tải dữ liệu Sê-ri.';
        errorEl.classList.remove('d-none');
      });
  });
});
</script>
@endpush
