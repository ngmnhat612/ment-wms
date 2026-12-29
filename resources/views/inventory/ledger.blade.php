@extends('layouts.app')

@section('title', 'Nhật ký giao dịch')

@section('breadcrumb')
  <li class="breadcrumb-item">Tồn kho</li>
  <li class="breadcrumb-item active">Nhật ký giao dịch</li>
@endsection

@section('content')

  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div class="d-flex flex-wrap align-items-stretch gap-3">
      <x-ui.stat-card variant="icon" label="Tổng nhập trong kỳ" :value="'+' . format_qty($totalIn ?? 0, 3, '0')" color="success" icon="cil-arrow-thick-bottom" />
      <x-ui.stat-card variant="icon" label="Tổng xuất trong kỳ" :value="'-' . format_qty($totalOut ?? 0, 3, '0')" color="warning" icon="cil-arrow-thick-top" />
    </div>
    @can('ledger.export')
    <div class="d-flex flex-wrap gap-2">
      <x-ui.button variant="excel" :href="route('inventory.ledger.export', request()->query())" />
    </div>
    @endcan
  </div>

  @php
    $todayStr = now()->toDateString();
    $weekStr  = now()->startOfWeek()->toDateString();
    $monthStr = now()->startOfMonth()->toDateString();
    $showWarehouse = ($warehouses ?? collect())->count() > 1;
    $hasExtraFilter = collect(['product_id', 'warehouse_id', 'location_id', 'transaction_type', 'causer_id', 'search'])
        ->contains(fn ($f) => filled(request($f)));
@endphp

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar
        :action="route('inventory.ledger')"
        :reset-url="route('inventory.ledger', ['date_from' => $dateFrom, 'date_to' => $dateTo])"
        :active="$hasExtraFilter">
        <div class="col-sm-12 col-xl-4">
          <select class="form-select" name="transaction_type" id="transaction_type" aria-label="Loại giao dịch">
            <option value="">Loại giao dịch</option>
            @foreach ($transactionTypes ?? [] as $key => $label)
              <option value="{{ $key }}" @selected(request('transaction_type') == $key)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-sm-6 col-xl-3">
          <x-ui.autocomplete name="product_id" id="product_id" :options="$products ?? []" :value="request('product_id')" option-code="code" placeholder="Vật tư" />
        </div>
        <div class="col-sm-6 col-xl-3">
          <x-ui.autocomplete name="causer_id" id="causer_id" :options="$users ?? []" :value="request('causer_id')" placeholder="Người thực hiện" />
        </div>
        <div class="col-sm-6 col-xl-2">
          <x-ui.autocomplete name="location_id" id="location_id" :options="$locations ?? []" :value="request('location_id')" option-code="code" placeholder="Vị trí" />
        </div>
        <div class="col-sm-6 col-xl-2">
          <x-ui.date-input prefix="Từ" name="date_from" id="date_from" :value="$dateFrom" />
        </div>
        <div class="col-sm-6 col-xl-2">
          <x-ui.date-input prefix="Đến" name="date_to" id="date_to" :value="$dateTo" />
        </div>
        <div class="col-sm-12 col-xl-8">
          <x-ui.search-input name="search" id="search" placeholder="Tìm kiếm theo mã phiếu, vật tư, lô, sê-ri" />
        </div>

        <x-slot:extra>
          <a href="{{ route('inventory.ledger', ['date_from' => $todayStr, 'date_to' => $todayStr]) }}"
             class="btn btn-sm btn-outline-secondary {{ $dateFrom == $todayStr && $dateTo == $todayStr ? 'active' : '' }}">
            Hôm nay
          </a>
          <a href="{{ route('inventory.ledger', ['date_from' => $weekStr, 'date_to' => $todayStr]) }}"
             class="btn btn-sm btn-outline-secondary {{ $dateFrom == $weekStr && $dateTo == $todayStr ? 'active' : '' }}">
            Tuần này
          </a>
          <a href="{{ route('inventory.ledger', ['date_from' => $monthStr, 'date_to' => $todayStr]) }}"
             class="btn btn-sm btn-outline-secondary {{ $dateFrom == $monthStr && $dateTo == $todayStr ? 'active' : '' }}">
            Tháng này
          </a>
        </x-slot:extra>
      </x-ui.filter-bar>
    </div>

    <x-ui.data-table :paginator="$ledgers" label="giao dịch">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="transaction_date" label="Thời gian" class="col-md" />
          <th class="text-center col-status">Loại giao dịch</th>
          <th class="col-md">Mã phiếu</th>
          <th class="col-lg">Vật tư</th>
          @if($showWarehouse)
            <th class="col-md">Kho</th>
          @endif
          <th class="col-md">Vị trí</th>
          <th class="text-center col-sm">Lô</th>
          <x-ui.sort-th col="uom_name" label="ĐVT" class="col-sm" />
          <x-ui.sort-th col="quantity" label="Số lượng" align="end" class="col-sm" />
          <th class="text-end col-sm">Tồn trước</th>
          <x-ui.sort-th col="balance_after" label="Tồn sau" align="end" class="col-sm" />
          <th class="col-md">Người thực hiện</th>
          <th class="col-lg">Ghi chú</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @forelse ($ledgers ?? [] as $row)
      @php
        $isIn = $row->direction === \App\Enums\LedgerDirection::In;
        $before = \App\Models\Inventory\StockLedger::balanceBefore((float) $row->balance_after, (float) $row->quantity, $row->direction);
      @endphp
      <tr>
        <th scope="row" class="text-center">{{ $ledgers->firstItem() + $loop->index }}</th>
        <td class="small text-body-secondary text-nowrap">
          {{ format_date($row->transaction_date, 'd/m/Y H:i') }}
        </td>
        <td class="text-center">
          <x-ui.status-badge :status="$row->transaction_type" />
        </td>
        <td>
          <x-ui.code :value="$row->reference_code" :href="$row->document_url" />
        </td>
        <td><x-ui.entity-cell :name="$row->product_name" :code="$row->product_code" /></td>
        @if($showWarehouse)
          <td class="small">{{ $row->warehouse_name }}</td>
        @endif
        <td><x-ui.entity-cell :name="$row->location_name" :code="$row->location_code" /></td>
        <td class="text-center"><x-ui.lot :value="$row->lot_number" /></td>
        <td class="small text-body-secondary">{{ $row->uom_name ?? '-' }}</td>
        <td class="text-end">
          <x-ui.qty :value="$row->quantity" :type="$isIn ? 'in' : 'out'" sign />
        </td>
        <td class="text-end text-body-secondary">{{ format_qty($before, 3, '0') }}</td>
        <td class="text-end"><x-ui.qty :value="$row->balance_after" empty="0" /></td>
        <td>
          <x-ui.entity-cell :name="$row->created_by_full_name ?? $row->created_by_name" :code="$row->created_by_code" />
        </td>
        <td class="small text-body-secondary">
          {{ filled($row->note) ? $row->note : '-' }}
        </td>
        <td class="text-center">
          @if((int) ($row->serial_count ?? 0) > 0)
            <x-ui.row-actions>
              <x-ui.row-action type="detail" title="Xem chi tiết Sê-ri"
                  :data-ledger-serials-url="route('inventory.ledger.serials', $row->id)" />
            </x-ui.row-actions>
          @else
            <span class="text-body-secondary">-</span>
          @endif
        </td>
      </tr>
      @empty
        <x-ui.empty-state :colspan="$showWarehouse ? 15 : 14" icon="cil-list" text="Không có giao dịch trong kỳ đã chọn." />
      @endforelse
    </x-ui.data-table>
  </div>

  <div class="modal fade" id="ledgerSerialsModal" tabindex="-1" aria-labelledby="ledgerSerialsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h6 class="modal-title fw-semibold" id="ledgerSerialsModalLabel">Chi tiết Sê-ri</h6>
          <button type="button" class="btn-close" data-coreui-dismiss="modal" aria-label="Đóng"></button>
        </div>
        <div class="modal-body">
          <x-ui.alert type="info" class="mb-3"><strong id="ledgerSerialsMeta"></strong></x-ui.alert>
          <div id="ledgerSerialsLoading" class="text-center py-4 text-body-secondary">
            <div class="spinner-border spinner-border-sm me-2"></div> Đang tải...
          </div>
          <div id="ledgerSerialsError" class="alert alert-danger small d-none mb-0"></div>
          <div id="ledgerSerialsList" class="d-none">
            <div class="table-responsive wms-scroll-locations border rounded" data-wms-datagrid="false">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th class="text-center col-idx">#</th>
                    <th>Sê-ri</th>
                  </tr>
                </thead>
                <tbody id="ledgerSerialsBody"></tbody>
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
  const modalEl   = document.getElementById('ledgerSerialsModal');
  const metaEl    = document.getElementById('ledgerSerialsMeta');
  const loadingEl = document.getElementById('ledgerSerialsLoading');
  const errorEl   = document.getElementById('ledgerSerialsError');
  const listEl    = document.getElementById('ledgerSerialsList');
  const bodyEl    = document.getElementById('ledgerSerialsBody');
  if (!modalEl || !bodyEl) return;

  document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-ledger-serials-url]');
    if (!btn) return;

    const url = btn.getAttribute('data-ledger-serials-url');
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
