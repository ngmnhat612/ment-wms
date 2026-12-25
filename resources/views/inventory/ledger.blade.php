@extends('layouts.app')

@section('title', 'Nhật ký giao dịch')

@section('breadcrumb')
  <li class="breadcrumb-item">Tồn kho</li>
  <li class="breadcrumb-item"><a href="{{ route('inventory.index') }}">Tồn kho hiện tại</a></li>
  <li class="breadcrumb-item active">Nhật ký giao dịch</li>
@endsection

@section('content')

  {{-- HEADER --}}
  <x-ui.page-header title="Nhật ký giao dịch" subtitle="Nhật ký kho — mọi biến động tồn kho">
    <x-slot:actions>
      @can('ledger.export')
      <a href="{{ route('inventory.ledger.export', request()->query()) }}" class="btn btn-outline-secondary">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-cloud-download') }}"></use></svg>
        Xuất Excel
      </a>
      @endcan
      <a href="{{ route('inventory.index') }}" class="btn btn-outline-secondary">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-storage') }}"></use></svg>
        Tồn kho hiện tại
      </a>
    </x-slot:actions>
  </x-ui.page-header>

  {{-- CARDS KPI --}}
  <div class="row g-3 mb-4">
    <div class="col-sm-6">
      <x-ui.stat-card label="Tổng nhập trong kỳ" :value="'+' . format_qty($totalIn ?? 0, 3, '0')" color="success" icon="cil-arrow-thick-bottom" />
    </div>
    <div class="col-sm-6">
      <x-ui.stat-card label="Tổng xuất trong kỳ" :value="'-' . format_qty($totalOut ?? 0, 3, '0')" color="warning" icon="cil-arrow-thick-top" />
    </div>
  </div>

  {{-- BẢNG + BỘ LỌC MẪU 2 --}}
  @php
    $todayStr = now()->toDateString();
    $weekStr  = now()->startOfWeek()->toDateString();
    $monthStr = now()->startOfMonth()->toDateString();
    $hasExtraFilter = collect(['product_id', 'warehouse_id', 'location_id', 'transaction_type', 'direction', 'causer_id', 'search'])
        ->contains(fn ($f) => filled(request($f)));
  @endphp

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar
        title="Nhật ký kho"
        :action="route('inventory.ledger')"
        :reset-url="route('inventory.ledger', ['date_from' => $dateFrom, 'date_to' => $dateTo])"
        :active="$hasExtraFilter">
        <div class="col-sm-6 col-lg-2">
          <x-ui.form-field name="date_from" label="Từ ngày" type="date" :value="$dateFrom" />
        </div>
        <div class="col-sm-6 col-lg-2">
          <x-ui.form-field name="date_to" label="Đến ngày" type="date" :value="$dateTo" />
        </div>
        <div class="col-sm-6 col-lg-2">
          <x-ui.form-field name="product_id" label="Vật tư">
            <select class="form-select" name="product_id" id="product_id">
              <option value="">Tất cả</option>
              @foreach ($products ?? [] as $prod)
                <option value="{{ $prod->id }}" @selected(request('product_id') == $prod->id)>{{ $prod->name }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-sm-6 col-lg-2">
          <x-ui.form-field name="warehouse_id" label="Kho">
            <select class="form-select" name="warehouse_id" id="warehouse_id">
              <option value="">Tất cả</option>
              @foreach ($warehouses as $wh)
                <option value="{{ $wh->id }}" @selected(request('warehouse_id') == $wh->id)>{{ $wh->name }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-sm-6 col-lg-2">
          <x-ui.form-field name="location_id" label="Vị trí">
            <select class="form-select" name="location_id" id="location_id">
              <option value="">Tất cả</option>
              @foreach ($locations ?? [] as $loc)
                <option value="{{ $loc->id }}" @selected(request('location_id') == $loc->id)>{{ $loc->code }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-sm-6 col-lg-2">
          <x-ui.form-field name="transaction_type" label="Loại GD">
            <select class="form-select" name="transaction_type" id="transaction_type">
              <option value="">Tất cả</option>
              @foreach ($transactionTypes ?? [] as $key => $label)
                <option value="{{ $key }}" @selected(request('transaction_type') == $key)>{{ $label }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-sm-6 col-lg-2">
          <x-ui.form-field name="direction" label="Chiều">
            <select class="form-select" name="direction" id="direction">
              <option value="">Tất cả</option>
              <option value="1" @selected(request('direction') == '1')>Nhập</option>
              <option value="2" @selected(request('direction') == '2')>Xuất</option>
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-sm-6 col-lg-3">
          <x-ui.form-field name="causer_id" label="Người thực hiện">
            <select class="form-select" name="causer_id" id="causer_id">
              <option value="">Tất cả</option>
              @foreach ($users ?? [] as $u)
                <option value="{{ $u->id }}" @selected(request('causer_id') == $u->id)>{{ $u->name }}</option>
              @endforeach
            </select>
          </x-ui.form-field>
        </div>
        <div class="col-sm-12 col-lg-7">
          <x-ui.form-field name="search" label="Tìm kiếm" :value="request('search')" placeholder="Mã phiếu / tên vật tư / Lô / Sê-ri..." />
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

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Mã GD</th>
              <th class="text-nowrap">Thời gian</th>
              <th>Loại GD</th>
              <th>Mã phiếu</th>
              <th>Vật tư</th>
              <th>Kho</th>
              <th>Vị trí</th>
              <th>Lô / Sê-ri</th>
              <th>ĐVT</th>
              <th class="text-end">Số lượng</th>
              <th class="text-end">Tồn trước</th>
              <th class="text-end">Tồn sau</th>
              <th>Người thực hiện</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($ledgers ?? [] as $row)
            @php
              $isIn = $row->direction === \App\Enums\LedgerDirection::In;
              $before = \App\Models\Inventory\StockLedger::balanceBefore((float) $row->balance_after, (float) $row->quantity, $row->direction);
            @endphp
            <tr>
              <td><a href="{{ route('inventory.ledger.show', $row->id) }}" class="fw-medium text-decoration-none">#{{ $row->id }}</a></td>
              <td class="small text-body-secondary text-nowrap">
                {{ format_date($row->transaction_date, 'd/m/Y H:i') }}
              </td>
              <td>
                <x-ui.status-badge :status="$row->transaction_type" />
              </td>
              <td>
                <x-ui.code :value="$row->reference_code" />
              </td>
              <td>
                <div class="fw-medium small">{{ $row->product_name }}</div>
                <div class="text-body-secondary small font-monospace">{{ $row->product_code }}</div>
              </td>
              <td class="small">{{ $row->warehouse_name }}</td>
              <td class="small">
                <code class="text-secondary">{{ $row->location_code }}</code>
                <span class="text-body-secondary">{{ $row->location_name }}</span>
              </td>
              <td class="small">
                @if($row->lot_number && $row->serial_number)
                  <div class="text-body-secondary">Lô: {{ $row->lot_number }}</div>
                  <code>S/N: {{ $row->serial_number }}</code>
                @elseif($row->lot_number)
                  <code>{{ $row->lot_number }}</code>
                @elseif($row->serial_number)
                  <code>S/N: {{ $row->serial_number }}</code>
                @else
                  <span class="text-body-secondary">—</span>
                @endif
              </td>
              <td class="small text-body-secondary">{{ $row->uom_name }}</td>
              <td class="text-end fw-semibold {{ $isIn ? 'text-success' : 'text-warning' }}">
                {{ $isIn ? '+' : '-' }}{{ format_qty($row->quantity) }}
              </td>
              <td class="text-end text-body-secondary small font-monospace">{{ format_qty($before, 3, '0') }}</td>
              <td class="text-end text-body-secondary small font-monospace">
                {{ format_qty($row->balance_after, 3, '0') }}
              </td>
              <td class="small text-body-secondary">
                {{ $row->created_by_name ?? '—' }}
              </td>
            </tr>
            @empty
              <x-ui.empty-state :colspan="13" icon="cil-list" text="Không có giao dịch trong kỳ đã chọn." />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$ledgers" label="giao dịch" />
  </div>

@endsection
