@extends('layouts.app')

@section('title', 'Dashboard')

@section('breadcrumb')
  <li class="breadcrumb-item active">Dashboard</li>
@endsection

@section('content')
@php
  $cards = $summary['cards'];
  $transactionLabels = [1 => 'Nhập kho', 2 => 'Xuất kho', 3 => 'Điều chỉnh'];
@endphp

  <x-ui.page-header title="Dashboard" />

  {{-- 4 THẺ SỐ --}}
  <div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Vật tư đang hoạt động" :value="format_qty($cards['products'], 0)"
                      color="primary" icon="cil-library" :href="route('master.product.index')" />
    </div>
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Tổng tồn kho" :value="format_qty($cards['total_qty'])"
                      color="success" icon="cil-storage" :href="route('inventory.index')" />
    </div>
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Phiếu nhập/xuất chờ xử lý" :value="format_qty($cards['pending'], 0)"
                      color="warning" icon="cil-clock" :href="route('stock-movements.index', ['status' => \App\Enums\DocumentStatus::Draft->value])" />
    </div>
    <div class="col-sm-6 col-xl-3">
      <x-ui.stat-card label="Cảnh báo dưới định mức" :value="format_qty($cards['below_min'], 0)"
                      color="danger" icon="cil-warning" :href="route('reports.alerts.below_min')" />
    </div>
  </div>

  {{-- 2 BIỂU ĐỒ --}}
  <div class="row g-3 mb-4">
    <div class="col-lg-8">
      <div class="card h-100">
        <div class="card-header fw-semibold">Nhập/xuất {{ \App\Services\DashboardService::CHART_DAYS }} ngày gần nhất</div>
        <div class="card-body"><canvas id="movementChart" height="120"></canvas></div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="card h-100">
        <div class="card-header fw-semibold">Phiếu theo trạng thái</div>
        <div class="card-body"><canvas id="statusChart" height="200"></canvas></div>
      </div>
    </div>
  </div>

  {{-- 5 GIAO DỊCH GẦN NHẤT --}}
  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span class="fw-semibold">Giao dịch gần nhất</span>
      <a href="{{ route('inventory.ledger') }}" class="small">Xem nhật ký</a>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead>
          <tr>
            <th>Thời gian</th><th>Loại</th><th>Vật tư</th><th>Kho</th><th class="text-end">Số lượng</th><th>Chứng từ</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($summary['recent'] as $row)
            <tr>
              <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($row->transaction_date)->format('d/m/Y H:i') }}</td>
              <td>{{ $transactionLabels[$row->transaction_type] ?? '—' }}</td>
              <td>{{ $row->product_code }} — {{ $row->product_name }}</td>
              <td>{{ $row->warehouse_name }}</td>
              <td class="text-end {{ (int) $row->direction === 1 ? 'text-success' : 'text-danger' }}">
                {{ (int) $row->direction === 1 ? '+' : '−' }}{{ format_qty($row->quantity) }}
              </td>
              <td>{{ $row->reference_code ?? '—' }}</td>
            </tr>
          @empty
            <x-ui.empty-state :colspan="6" text="Chưa có giao dịch nào" />
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endsection

@push('scripts')
<script>
  (() => {
    const movement = @json($summary['movement']);
    const statuses = @json($summary['statuses']);

    new Chart(document.getElementById('movementChart'), {
      type: 'line',
      data: {
        labels: movement.labels,
        datasets: [
          { label: 'Vào', data: movement.in,  borderColor: '#2eb85c', backgroundColor: '#2eb85c33', fill: true, tension: .3 },
          { label: 'Ra',  data: movement.out, borderColor: '#e55353', backgroundColor: '#e5535333', fill: true, tension: .3 },
        ],
      },
      options: { responsive: true, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true } } },
    });

    new Chart(document.getElementById('statusChart'), {
      type: 'bar',
      data: {
        labels: statuses.labels,
        datasets: [
          { label: 'Phiếu nhập', data: statuses.receipts, backgroundColor: '#321fdb' },
          { label: 'Phiếu xuất', data: statuses.issues,   backgroundColor: '#f9b115' },
        ],
      },
      options: { responsive: true, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
    });
  })();
</script>
@endpush
