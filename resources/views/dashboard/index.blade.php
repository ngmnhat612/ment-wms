@extends('layouts.app')

@section('title', 'Dashboard')

@section('breadcrumb')
  <li class="breadcrumb-item active">Dashboard</li>
@endsection

@section('content')
@php
  $tasks    = $summary['tasks'];
  $alerts   = $summary['alerts'];
  $period   = $summary['period'];
  $isIn     = \App\Enums\LedgerDirection::In->value;
  $draftVal = \App\Enums\DocumentStatus::Draft->value;

  $canMovements = auth()->user()->can('receipt.view') && auth()->user()->can('issue.view');
  $canRequests  = auth()->user()->can('stock_request.view');
  $canStocktake = auth()->user()->can('stocktake.view');
  $canReport    = auth()->user()->can('report.view');
  $canInventory = auth()->user()->can('inventory.view');
  $canLedger    = auth()->user()->can('ledger.view');

  $stocktakeTargetStatus = $tasks['stocktakes_adjusting'] > 0
      ? \App\Enums\InventoryCheckStatus::Adjusting->value
      : \App\Enums\InventoryCheckStatus::Draft->value;
@endphp

  {{-- 1. VIỆC CẦN LÀM (ĐẶT TRÊN CÙNG) --}}
  <div class="fw-semibold text-body-secondary small text-uppercase mb-2">Việc cần làm hôm nay</div>
  <div class="row g-3 mb-4">
    @if($canMovements)
      <div class="col-sm-6 col-xl-3">
        <x-ui.stat-card
          variant="icon"
          label="Phiếu nhập chờ duyệt"
          :value="format_qty($tasks['receipts_draft'], 0)"
          color="success"
          icon="cil-arrow-thick-bottom"
          :href="route('stock-movements.index', ['movement_type' => 'receipt', 'status' => $draftVal])" />
      </div>
      <div class="col-sm-6 col-xl-3">
        <x-ui.stat-card
          variant="icon"
          label="Phiếu xuất chờ duyệt"
          :value="format_qty($tasks['issues_draft'], 0)"
          color="warning"
          icon="cil-arrow-thick-top"
          :href="route('stock-movements.index', ['movement_type' => 'issue', 'status' => $draftVal])" />
      </div>
    @endif

    @if($canRequests)
      <div class="col-sm-6 col-xl-3">
        <x-ui.stat-card
          variant="icon"
          label="Phiếu yêu cầu chờ xử lý"
          :value="format_qty($tasks['requests_draft'], 0)"
          color="primary"
          icon="cil-description"
          :href="route('stock-requests.index', ['status' => $draftVal])" />
      </div>
    @endif

    @if($canStocktake)
      <div class="col-sm-6 col-xl-3">
        <x-ui.stat-card
          variant="icon"
          label="Kiểm kê nháp / điều chỉnh"
          :value="format_qty($tasks['stocktakes_open'], 0)"
          color="info"
          icon="cil-task"
          :href="route('stocktakes.index', ['status' => $stocktakeTargetStatus])" />
      </div>
    @endif
  </div>

  {{-- BẢNG VIỆC CẦN LÀM TƯƠNG ỨNG (CHỈ HIỂN THỊ PHIẾU NHÁP HOẶC ĐIỀU CHỈNH) --}}
  @if($canMovements || $canRequests || $canStocktake)
    <div class="row g-3 mb-4">
      @if($canMovements)
        <div class="col-md-6 col-xl-3">
          <x-ui.section-card title="Phiếu nhập nháp" flush class="h-100">
            <div class="table-responsive" data-wms-datagrid="false">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light text-nowrap">
                  <tr>
                    <th class="text-center col-idx">#</th>
                    <th>Mã phiếu</th>
                    <th class="text-end col-md">Ngày</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($tasks['receipt_items'] as $doc)
                    <tr>
                      <th scope="row" class="text-center">{{ $loop->iteration }}</th>
                      <td><x-ui.code :value="$doc->code" :href="route('receipts.show', $doc->id)" /></td>
                      <td class="text-end small text-body-secondary text-nowrap">{{ format_date($doc->doc_date) }}</td>
                    </tr>
                  @empty
                    <x-ui.empty-state :colspan="3" icon="cil-check-circle" text="Không có phiếu nháp" />
                  @endforelse
                </tbody>
              </table>
            </div>
          </x-ui.section-card>
        </div>

        <div class="col-md-6 col-xl-3">
          <x-ui.section-card title="Phiếu xuất nháp" flush class="h-100">
            <div class="table-responsive" data-wms-datagrid="false">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light text-nowrap">
                  <tr>
                    <th class="text-center col-idx">#</th>
                    <th>Mã phiếu</th>
                    <th class="text-end col-md">Ngày</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($tasks['issue_items'] as $doc)
                    <tr>
                      <th scope="row" class="text-center">{{ $loop->iteration }}</th>
                      <td><x-ui.code :value="$doc->code" :href="route('issues.show', $doc->id)" /></td>
                      <td class="text-end small text-body-secondary text-nowrap">{{ format_date($doc->doc_date) }}</td>
                    </tr>
                  @empty
                    <x-ui.empty-state :colspan="3" icon="cil-check-circle" text="Không có phiếu nháp" />
                  @endforelse
                </tbody>
              </table>
            </div>
          </x-ui.section-card>
        </div>
      @endif

      @if($canRequests)
        <div class="col-md-6 col-xl-3">
          <x-ui.section-card title="Yêu cầu nháp" flush class="h-100">
            <div class="table-responsive" data-wms-datagrid="false">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light text-nowrap">
                  <tr>
                    <th class="text-center col-idx">#</th>
                    <th>Mã phiếu</th>
                    <th class="text-end col-md">Ngày</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($tasks['request_items'] as $doc)
                    @php
                      $reqRoute = $doc->req_type === 'in' ? 'stock-in-requests.show' : 'stock-out-requests.show';
                    @endphp
                    <tr>
                      <th scope="row" class="text-center">{{ $loop->iteration }}</th>
                      <td><x-ui.code :value="$doc->code" :href="route($reqRoute, $doc->id)" /></td>
                      <td class="text-end small text-body-secondary text-nowrap">{{ format_date($doc->doc_date) }}</td>
                    </tr>
                  @empty
                    <x-ui.empty-state :colspan="3" icon="cil-check-circle" text="Không có yêu cầu nháp" />
                  @endforelse
                </tbody>
              </table>
            </div>
          </x-ui.section-card>
        </div>
      @endif

      @if($canStocktake)
        <div class="col-md-6 col-xl-3">
          <x-ui.section-card title="Kiểm kê nháp / điều chỉnh" flush class="h-100">
            <div class="table-responsive" data-wms-datagrid="false">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light text-nowrap">
                  <tr>
                    <th class="text-center col-idx">#</th>
                    <th>Mã phiếu</th>
                    <th class="text-center col-status">Trạng thái</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($tasks['stocktake_items'] as $doc)
                    @php
                      $stStatus = \App\Enums\InventoryCheckStatus::tryFrom((int) $doc->status);
                    @endphp
                    <tr>
                      <th scope="row" class="text-center">{{ $loop->iteration }}</th>
                      <td><x-ui.code :value="$doc->code" :href="route('stocktakes.show', $doc->id)" /></td>
                      <td class="text-center">
                        @if($stStatus)
                          <x-ui.status-badge :status="$stStatus" />
                        @else
                          <span class="text-body-secondary">-</span>
                        @endif
                      </td>
                    </tr>
                  @empty
                    <x-ui.empty-state :colspan="3" icon="cil-check-circle" text="Không có phiếu cần xử lý" />
                  @endforelse
                </tbody>
              </table>
            </div>
          </x-ui.section-card>
        </div>
      @endif
    </div>
  @endif

  {{-- 2. CẢNH BÁO TỒN KHO (BẤT THƯỜNG) --}}
  @if($canReport || $canInventory)
    <div class="fw-semibold text-body-secondary small text-uppercase mb-2">Cảnh báo tồn kho</div>
    <div class="row g-3 mb-3">
      <div class="col-md-4">
        <x-ui.stat-card
          variant="icon"
          :label="$alerts['out_of_stock_count'] > 0 ? 'Dưới định mức (' . $alerts['out_of_stock_count'] . ' hết hàng)' : 'Dưới định mức'"
          :value="format_qty($alerts['below_min_count'], 0)"
          color="danger"
          icon="cil-warning"
          :href="$canReport ? route('reports.alerts.below_min') : null" />
      </div>
      <div class="col-md-4">
        <x-ui.stat-card
          variant="icon"
          :label="$alerts['expired_count'] > 0 ? 'Sắp hết hạn (' . $alerts['expired_count'] . ' quá hạn)' : 'Sắp hết hạn'"
          :value="format_qty($alerts['near_expiry_count'], 0)"
          color="warning"
          icon="cil-clock"
          :href="$canReport ? route('reports.alerts.near_expiry') : null" />
      </div>
      <div class="col-md-4">
        <x-ui.stat-card
          variant="icon"
          :label="'Tồn đọng (≥ ' . $period['slow_days'] . ' ngày)'"
          :value="format_qty($alerts['slow_moving_count'], 0)"
          color="secondary"
          icon="cil-disabled"
          :href="$canReport ? route('reports.alerts.slow_moving') : null" />
      </div>
    </div>

    <div class="row g-3 mb-4">
      {{-- TOP HÀNG DƯỚI MIN (HẾT HÀNG XẾP TRƯỚC) --}}
      <div class="col-xl-4">
        <x-ui.section-card title="Vật tư dưới mức Min" flush class="h-100">
          <div class="table-responsive" data-wms-datagrid="false">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light text-nowrap">
                <tr>
                  <th class="text-center col-idx">#</th>
                  <th>Vật tư</th>
                  <th class="text-end col-sm">Tồn</th>
                  <th class="text-end col-sm">Min</th>
                  <th class="text-end col-sm">Thiếu</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($alerts['below_min_items'] as $item)
                  @php $isOut = (float) $item->qty <= 0; @endphp
                  <tr @class(['table-danger' => $isOut])>
                    <th scope="row" class="text-center">{{ $loop->iteration }}</th>
                    <td>
                      <div class="fw-medium">{{ $item->product_name }}</div>
                      <div>
                        <x-ui.code :value="$item->product_code" empty="" />
                        @if($item->uom_name)
                          <span class="small text-body-secondary ms-1">({{ $item->uom_name }})</span>
                        @endif
                      </div>
                    </td>
                    <td class="text-end fw-semibold {{ $isOut ? 'text-danger' : '' }}">{{ format_qty($item->qty, 3, '0') }}</td>
                    <td class="text-end text-body-secondary">{{ format_qty($item->min_qty, 3, '0') }}</td>
                    <td class="text-end fw-semibold text-danger">{{ format_qty($item->shortage, 3, '0') }}</td>
                  </tr>
                @empty
                  <x-ui.empty-state :colspan="5" icon="cil-check-circle" text="Không có vật tư dưới định mức" />
                @endforelse
              </tbody>
            </table>
          </div>
        </x-ui.section-card>
      </div>

      {{-- TOP LÔ SẮP / HẾT HẠN --}}
      <div class="col-xl-4">
        <x-ui.section-card title="Lô sắp / hết hạn" flush class="h-100">
          <div class="table-responsive" data-wms-datagrid="false">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light text-nowrap">
                <tr>
                  <th class="text-center col-idx">#</th>
                  <th>Vật tư</th>
                  <th class="text-center col-sm">Lô</th>
                  <th class="col-md">Hạn dùng</th>
                  <th class="text-center col-status">Tình trạng</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($alerts['near_expiry_items'] as $item)
                  @php
                    $daysLeft = (int) $item->days_left;
                    $expColor = $daysLeft <= 0 ? 'danger' : 'warning';
                    $expLabel = $daysLeft <= 0 ? 'Hết hạn' : 'Còn ' . $daysLeft . ' ngày';
                  @endphp
                  <tr>
                    <th scope="row" class="text-center">{{ $loop->iteration }}</th>
                    <td>
                      <div class="fw-medium">{{ $item->product_name }}</div>
                      <div>
                        <x-ui.code :value="$item->product_code" empty="" />
                        @if($item->uom_name)
                          <span class="small text-body-secondary ms-1">({{ $item->uom_name }})</span>
                        @endif
                      </div>
                    </td>
                    <td class="text-center fw-medium">{{ $item->lot_number ?? '-' }}</td>
                    <td class="small text-nowrap">{{ format_date($item->expiry_date) }}</td>
                    <td class="text-center">
                      <x-ui.status-badge :label="$expLabel" :color="$expColor" />
                    </td>
                  </tr>
                @empty
                  <x-ui.empty-state :colspan="5" icon="cil-check-circle" text="Không có lô sắp hết hạn" />
                @endforelse
              </tbody>
            </table>
          </div>
        </x-ui.section-card>
      </div>

      {{-- TOP HÀNG TỒN ĐỌNG --}}
      <div class="col-xl-4">
        <x-ui.section-card title="Hàng tồn đọng" flush class="h-100">
          <div class="table-responsive" data-wms-datagrid="false">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light text-nowrap">
                <tr>
                  <th class="text-center col-idx">#</th>
                  <th>Vật tư</th>
                  <th class="text-end col-sm">Tồn</th>
                  <th class="text-end col-md">Không xuất</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($alerts['slow_moving_items'] as $item)
                  <tr>
                    <th scope="row" class="text-center">{{ $loop->iteration }}</th>
                    <td>
                      <div class="fw-medium">{{ $item->product_name }}</div>
                      <div>
                        <x-ui.code :value="$item->product_code" empty="" />
                        @if($item->uom_name)
                          <span class="small text-body-secondary ms-1">({{ $item->uom_name }})</span>
                        @endif
                      </div>
                    </td>
                    <td class="text-end fw-semibold">{{ format_qty($item->qty, 3, '0') }}</td>
                    <td class="text-end text-nowrap text-body-secondary">{{ (int) $item->idle_days }} ngày</td>
                  </tr>
                @empty
                  <x-ui.empty-state :colspan="4" icon="cil-check-circle" text="Không có vật tư tồn đọng" />
                @endforelse
              </tbody>
            </table>
          </div>
        </x-ui.section-card>
      </div>
    </div>
  @endif

  {{-- 3. BIỂU ĐỒ XU HƯỚNG NHẬP / XUẤT --}}
  @if($canReport || $canInventory)
    <div class="mb-4">
      <x-ui.section-card title="Xu hướng Nhập / Xuất">
        <x-slot:actions>
          <span class="small text-body-secondary">{{ $period['chart_days'] }} ngày gần nhất</span>
        </x-slot:actions>
        <canvas id="movementChart" height="90"></canvas>
      </x-ui.section-card>
    </div>
  @endif

  {{-- 4. GIAO DỊCH GẦN ĐÂY --}}
  <x-ui.section-card title="Giao dịch gần đây" flush>
    <div class="table-responsive" data-wms-datagrid="false">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light text-nowrap">
          <tr>
            <th class="text-center col-idx">#</th>
            <th class="col-md">Thời gian</th>
            <th class="text-center col-status">Loại GD</th>
            <th class="col-md">Mã phiếu</th>
            <th>Vật tư</th>
            <th class="text-end col-sm">Số lượng</th>
            <th class="col-md">Người thực hiện</th>
          </tr>
        </thead>
        <tbody>
          @forelse ($summary['recent'] as $row)
            @php
              $txType    = \App\Enums\LedgerTransactionType::tryFrom((int) $row->transaction_type);
              $rowIsIn   = (int) $row->direction === $isIn;
              $actorName = $row->created_by_name ?? $row->created_by_username;
            @endphp
            <tr>
              <th scope="row" class="text-center">{{ $loop->iteration }}</th>
              <td class="small text-body-secondary text-nowrap">
                {{ format_date($row->transaction_date, 'd/m/Y H:i') }}
              </td>
              <td class="text-center">
                @if($txType)
                  <x-ui.status-badge :status="$txType" />
                @else
                  <span class="text-body-secondary">-</span>
                @endif
              </td>
              <td>
                <x-ui.code :value="$row->reference_code" />
              </td>
              <td>
                <div class="fw-medium">{{ $row->product_name }}</div>
                <div><x-ui.code :value="$row->product_code" empty="" /></div>
              </td>
              <td class="text-end fw-semibold text-nowrap {{ $rowIsIn ? 'text-success' : 'text-warning' }}">
                {{ $rowIsIn ? '+' : '-' }}{{ format_qty($row->quantity) }}
                @if($row->uom_name)
                  <span class="small fw-normal text-body-secondary">{{ $row->uom_name }}</span>
                @endif
              </td>
              <td>
                @if($actorName)
                  <div class="fw-medium">{{ $actorName }}</div>
                  @if($row->created_by_code)
                    <div><x-ui.code :value="$row->created_by_code" empty="" /></div>
                  @endif
                @else
                  <span class="text-body-secondary">-</span>
                @endif
              </td>
            </tr>
          @empty
            <x-ui.empty-state :colspan="7" icon="cil-list" text="Chưa có giao dịch nào" />
          @endforelse
        </tbody>
      </table>
    </div>
  </x-ui.section-card>
@endsection

@push('scripts')
<script>
  (() => {
    const css = getComputedStyle(document.documentElement);
    const color = (name) => css.getPropertyValue('--cui-' + name).trim();

    const movementEl = document.getElementById('movementChart');
    if (movementEl) {
      const movement = @json($summary['movement']);
      new Chart(movementEl, {
        type: 'line',
        data: {
          labels: movement.labels,
          datasets: [
            { label: 'Nhập', data: movement.in,  borderColor: color('success'), backgroundColor: color('success') + '22', fill: true, tension: .35, borderWidth: 2 },
            { label: 'Xuất', data: movement.out, borderColor: color('warning'), backgroundColor: color('warning') + '18', fill: true, tension: .35, borderWidth: 2 },
          ],
        },
        options: { responsive: true, plugins: { legend: { position: 'bottom' } }, scales: { y: { beginAtZero: true } } },
      });
    }
  })();
</script>
@endpush
