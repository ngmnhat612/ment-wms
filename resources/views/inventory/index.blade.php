@extends('layouts.app')

@section('title', 'Tồn kho hiện tại')

@section('breadcrumb')
  <li class="breadcrumb-item">Tồn kho</li>
  <li class="breadcrumb-item active">Tồn kho hiện tại</li>
@endsection

@section('content')

  @error('to_location_id')
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
      {{ $message }}
      <button type="button" class="btn-close" data-coreui-dismiss="alert" aria-label="Đóng"></button>
    </div>
  @enderror

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar :action="route('inventory.index')" :reset-url="route('inventory.index')">
        <div class="col-md-6 col-xl-4">
          <div class="input-group">
            <span class="input-group-text">
              <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
            </span>
            <input type="text" class="form-control" name="search" maxlength="200"
                   value="{{ request('search') }}"
                   placeholder="Tìm kiếm theo mã, tên vật tư, lô hoặc sê-ri"
                   aria-label="Tìm kiếm theo mã, tên vật tư, lô hoặc sê-ri">
          </div>
        </div>
        <div class="col-md-6 col-xl-3">
          <select class="form-select" name="category_id"
                  data-wms-autocomplete data-wms-cleaner="true" data-wms-placeholder="Danh mục"
                  aria-label="Danh mục" onchange="this.form.submit()">
            <option value="">Danh mục</option>
            @foreach ($categories ?? [] as $cat)
              <option value="{{ $cat->id }}" @selected(request('category_id') == $cat->id)>{{ $cat->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-6 col-xl-3">
          <select class="form-select" name="location_id"
                  data-wms-autocomplete data-wms-cleaner="true" data-wms-placeholder="Vị trí"
                  aria-label="Vị trí" onchange="this.form.submit()">
            <option value="">Vị trí</option>
            @foreach ($locations ?? [] as $loc)
              <option value="{{ $loc->id }}" @selected(request('location_id') == $loc->id)>{{ $loc->code }} - {{ $loc->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-6 col-xl-2">
          <select class="form-select" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
            <option value="">Trạng thái</option>
            @foreach (\App\Enums\LotSerialStatus::options() as $val => $label)
              <option value="{{ $val }}" @selected(request('status') == (string) $val)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
      </x-ui.filter-bar>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center align-middle col-idx">#</th>
              <x-ui.sort-th col="product_code" label="Mã" class="align-middle col-md" />
              <x-ui.sort-th col="product_name" label="Tên" class="align-middle col-min-200" />
              <th class="align-middle col-sm">Danh mục</th>
              <x-ui.sort-th col="uom" label="ĐVT" class="align-middle col-sm" />
              <th class="text-center col-xl">
                Vị trí
                <div class="d-flex mt-1">
                  <span class="flex-fill">Trước</span>
                  <span class="flex-fill">Hiện tại</span>
                </div>
              </th>
              <x-ui.sort-th col="lot_number" label="Lô" class="text-center align-middle col-sm" />
              <x-ui.sort-th col="expiry_date" label="HSD" class="text-end align-middle col-md" />
              <x-ui.sort-th col="quantity" label="Tồn kho" class="text-end align-middle col-sm" />
              <x-ui.sort-th col="reserved_qty" label="Đang giữ" class="text-end align-middle col-sm" />
              <x-ui.sort-th col="available_qty" label="Khả dụng" class="text-end align-middle col-sm" />
              <th class="text-center align-middle col-status">Trạng thái</th>
              <th class="text-center align-middle col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($stocks ?? [] as $row)
            @php
              $statusEnum  = $row->status instanceof \App\Enums\LotSerialStatus
                  ? $row->status
                  : \App\Enums\LotSerialStatus::tryFrom((int) $row->status);

              $available = (float) $row->available_qty;
              $qty       = (float) $row->quantity;
              $minStock  = (float) ($row->min_stock ?? 0);
              $hasSerials = (int) ($row->serial_count ?? 0) > 0;

              $stockAlert = '';
              if ($qty == 0) {
                  $stockAlert = 'zero';
              } elseif ($minStock > 0 && $qty <= $minStock) {
                  $stockAlert = 'low';
              }

              $expiryDays  = null;
              $expiryClass = '';
              if ($row->expiry_date) {
                  $expiryDays  = now()->diffInDays($row->expiry_date, false);
                  $expiryClass = $expiryDays <= 7 ? 'danger' : ($expiryDays <= 30 ? 'warning' : 'success');
              }
@endphp
            <tr class="{{ $stockAlert === 'zero' ? 'table-secondary opacity-75' : ($stockAlert === 'low' ? 'table-warning' : '') }}">
              <th scope="row" class="text-center">
                {{ method_exists($stocks, 'currentPage') ? ($stocks->currentPage() - 1) * $stocks->perPage() + $loop->iteration : $loop->iteration }}
              </th>
              <td><x-ui.code :value="$row->product_code" /></td>
              <td>
                <div class="fw-medium">{{ $row->product_name }}</div>
                @if($stockAlert === 'low')
                  <div class="wms-cell-sub text-danger">
                    <svg class="icon icon-sm"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-warning') }}"></use></svg>
                    Dưới ngưỡng tối thiểu (min: {{ format_qty($minStock) }})
                  </div>
                @endif
              </td>
              <td class="small" title="{{ $row->category_name ?? '' }}">{{ $row->category_code ?? '-' }}</td>
              <td class="small">{{ $row->uom_name }}</td>
              <td>
                <div class="d-flex align-items-center">
                  <div class="text-center col-half">
                    @if($row->prev_location_code || $row->prev_location_name)
                      <div class="fw-medium">{{ $row->prev_location_name }}</div>
                      <div><x-ui.code :value="$row->prev_location_code" empty="" /></div>
                    @else
                      <span class="text-body-secondary small">-</span>
                    @endif
                  </div>
                  <div class="text-center col-half">
                    @if($row->location_code || $row->location_name)
                      <div class="fw-medium">{{ $row->location_name }}</div>
                      <div><x-ui.code :value="$row->location_code" empty="" /></div>
                    @else
                      <span class="text-body-secondary small">-</span>
                    @endif
                  </div>
                </div>
              </td>
              <td class="text-center">
                @if($row->lot_id)
                  <span class="fw-medium">{{ $row->lot_number }}</span>
                @else
                  <span class="text-body-secondary">-</span>
                @endif
              </td>
              <td class="text-end">
                @if($row->expiry_date)
                  <x-ui.status-badge :label="format_date($row->expiry_date)" :color="$expiryClass" />
                @else
                  <span class="text-body-secondary small">-</span>
                @endif
              </td>
              <td class="text-end fw-semibold {{ $qty == 0 ? 'text-body-secondary' : '' }}">
                {{ format_qty($qty) }}
              </td>
              <td class="text-end">
                @if((float) $row->reserved_qty > 0)
                  <span class="text-warning fw-medium">{{ format_qty($row->reserved_qty) }}</span>
                @else
                  <span class="text-body-secondary">-</span>
                @endif
              </td>
              <td class="text-end fw-bold {{ $available <= 0 ? 'text-danger' : 'text-primary' }}">
                {{ format_qty($available) }}
              </td>
              <td class="text-center">
                @if($statusEnum)
                  <x-ui.status-badge :status="$statusEnum" />
                @else
                  <x-ui.status-badge label="?" color="secondary" />
                @endif
              </td>
              <td class="text-center">
                <x-ui.row-actions>
                  @if($hasSerials)
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            title="Xem chi tiết Sê-ri" aria-label="Xem chi tiết Sê-ri"
                            data-product-id="{{ $row->product_id }}"
                            data-location-id="{{ $row->current_location_id }}"
                            data-lot-id="{{ $row->lot_id }}"
                            data-product-name="{{ $row->product_name }}"
                            data-product-code="{{ $row->product_code }}"
                            data-lot-number="{{ $row->lot_number }}"
                            onclick="openSerialDetailModal(this)">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list') }}"></use></svg>
                    </button>
                  @endif
                  @can('inventory.relocate')
                  <button type="button" class="btn btn-sm btn-outline-primary"
                          title="Chỉnh sửa vị trí" aria-label="Chỉnh sửa vị trí"
                          data-product-id="{{ $row->product_id }}"
                          data-location-id="{{ $row->current_location_id }}"
                          data-lot-id="{{ $row->lot_id }}"
                          data-product-name="{{ $row->product_name }}"
                          data-product-code="{{ $row->product_code }}"
                          data-lot-number="{{ $row->lot_number }}"
                          data-location-name="{{ $row->location_name }}"
                          data-location-code="{{ $row->location_code }}"
                          onclick="openEditLocationModal(this)">
                    <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-pencil') }}"></use></svg>
                  </button>
                  @endcan
                </x-ui.row-actions>
              </td>
            </tr>
            @empty
              <x-ui.empty-state :colspan="13" icon="cil-storage" text="Không tìm thấy dữ liệu tồn kho." />
            @endforelse
          </tbody>
          @if(isset($stocks) && $stocks->count() > 0)
          <tfoot class="table-light fw-semibold">
            <tr>
              <td colspan="8" class="text-end">Tổng số lượng:</td>
              <td class="text-end">{{ format_qty($filteredTotalQuantity ?? 0, 3, '0') }}</td>
              <td class="text-end text-warning">{{ format_qty($filteredTotalReservedQty ?? 0, 3, '0') }}</td>
              <td class="text-end text-primary">{{ format_qty($filteredTotalAvailableQty ?? 0, 3, '0') }}</td>
              <td colspan="2"></td>
            </tr>
          </tfoot>
          @endif
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$stocks" label="dòng" />
  </div>

  <div class="modal fade" id="serialDetailModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <div class="modal-header">
          <h6 class="modal-title fw-semibold">Chi tiết Sê-ri</h6>
          <button type="button" class="btn-close" data-coreui-dismiss="modal" aria-label="Đóng"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-info py-2 mb-3">
            <svg class="icon icon-sm me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-info') }}"></use></svg>
            <strong id="serialDetailInfo"></strong>
          </div>
          <div id="serialDetailLoading" class="text-center py-4 text-body-secondary">
            <div class="spinner-border spinner-border-sm me-2"></div> Đang tải...
          </div>
          <div id="serialDetailError" class="alert alert-danger small d-none mb-0"></div>
          <div id="serialDetailList" class="d-none">
            <div class="table-responsive border rounded">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th class="text-center col-idx">#</th>
                    <th>Sê-ri</th>
                    <th class="text-center col-status">Trạng thái</th>
                  </tr>
                </thead>
                <tbody id="serialDetailTbody"></tbody>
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

  <div class="modal fade" id="editLocationModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form id="editLocationForm" method="POST" action="{{ route('inventory.updateLocation') }}" data-submit-loading="Đang lưu...">
          @csrf
          @foreach(request()->query() as $qKey => $qVal)
            <input type="hidden" name="{{ $qKey }}" value="{{ $qVal }}">
          @endforeach
          <input type="hidden" name="product_id" id="editProductId">
          <input type="hidden" name="lot_id" id="editLotId">
          <input type="hidden" name="from_location_id" id="editFromLocationId">

          <div class="modal-header">
            <h5 class="modal-title" id="editLocationModalLabel">Chỉnh sửa vị trí</h5>
            <button type="button" class="btn-close" data-coreui-dismiss="modal" aria-label="Đóng"></button>
          </div>

          <div class="modal-body">
            <div class="mb-3">
              <label class="form-label fw-medium">Vật tư</label>
              <input type="text" class="form-control" id="editProductLabel" value="" disabled>
            </div>

            <div class="mb-3">
              <label class="form-label fw-medium">Lô</label>
              <input type="text" class="form-control" id="editLotLabel" value="" disabled>
            </div>

            <div class="mb-3">
              <label class="form-label fw-medium">Vị trí hiện tại</label>
              <input type="text" class="form-control" id="editCurrentLocationLabel" value="" disabled>
            </div>

            <div>
              <label class="form-label fw-medium" for="editToLocationId">
                Vị trí mới <span class="text-danger">*</span>
              </label>
              <select class="form-select {{ $errors->has('to_location_id') ? 'is-invalid' : '' }}"
                      name="to_location_id" id="editToLocationId" required>
                <option value="">- Chọn vị trí -</option>
                @foreach ($locations ?? [] as $loc)
                  <option value="{{ $loc->id }}">{{ $loc->code }} - {{ $loc->name }}</option>
                @endforeach
              </select>
              @error('to_location_id')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
            <button type="submit" id="editLocationSubmitBtn" class="btn btn-primary">
              Lưu
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

@endsection

@push('scripts')
<script>
  function openSerialDetailModal(btn) {
    const productId    = btn.dataset.productId;
    const locationId    = btn.dataset.locationId;
    const lotId         = btn.dataset.lotId;
    const productName   = btn.dataset.productName;
    const productCode   = btn.dataset.productCode;
    const lotNumber     = btn.dataset.lotNumber;

    const lotPart = lotNumber ? 'Lô ' + lotNumber + ' - ' : '';
    document.getElementById('serialDetailInfo').textContent =
      lotPart + productName + (productCode ? ' (' + productCode + ')' : '');

    const loadingEl = document.getElementById('serialDetailLoading');
    const errorEl   = document.getElementById('serialDetailError');
    const listEl    = document.getElementById('serialDetailList');
    const tbody     = document.getElementById('serialDetailTbody');

    loadingEl.classList.remove('d-none');
    errorEl.classList.add('d-none');
    listEl.classList.add('d-none');
    tbody.innerHTML = '';

    const modalEl = document.getElementById('serialDetailModal');
    coreui.Modal.getOrCreateInstance(modalEl).show();

    const params = new URLSearchParams({
      product_id: productId,
      location_id: locationId,
    });
    if (lotId) params.append('lot_id', lotId);

    fetch("{{ route('inventory.lotSerials') }}?" + params.toString(), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then(res => {
        if (!res.ok) throw new Error('Không tải được dữ liệu.');
        return res.json();
      })
      .then(data => {
        loadingEl.classList.add('d-none');
        if (!data.serials || data.serials.length === 0) {
          errorEl.textContent = 'Không có Sê-ri nào.';
          errorEl.classList.remove('d-none');
          return;
        }
        data.serials.forEach((s, index) => {
          const tr = document.createElement('tr');

          const th = document.createElement('th');
          th.scope = 'row';
          th.className = 'text-center';
          th.textContent = String(index + 1);

          const tdSerial = document.createElement('td');
          const code = document.createElement('code');
          code.className = 'text-primary fw-medium';
          code.textContent = s.serial_number ?? '';
          tdSerial.appendChild(code);

          const tdStatus = document.createElement('td');
          tdStatus.className = 'text-center';
          const badge = document.createElement('span');
          badge.className = s.status_badge ?? 'badge bg-secondary-subtle';
          badge.textContent = s.status_label ?? '';
          tdStatus.appendChild(badge);

          tr.appendChild(th);
          tr.appendChild(tdSerial);
          tr.appendChild(tdStatus);
          tbody.appendChild(tr);
        });
        listEl.classList.remove('d-none');
      })
      .catch(() => {
        loadingEl.classList.add('d-none');
        errorEl.textContent = 'Có lỗi xảy ra khi tải dữ liệu Sê-ri.';
        errorEl.classList.remove('d-none');
      });
  }

  function openEditLocationModal(btn) {
    document.getElementById('editProductId').value = btn.dataset.productId;
    document.getElementById('editLotId').value = btn.dataset.lotId || '';
    document.getElementById('editFromLocationId').value = btn.dataset.locationId;

    document.getElementById('editProductLabel').value =
      (btn.dataset.productCode ? btn.dataset.productCode + ' - ' : '') + (btn.dataset.productName || '-');

    document.getElementById('editLotLabel').value = btn.dataset.lotNumber || '-';

    document.getElementById('editCurrentLocationLabel').value =
      (btn.dataset.locationCode ? btn.dataset.locationCode + ' - ' : '') + (btn.dataset.locationName || '-');

    const select = document.getElementById('editToLocationId');
    select.value = '';
    Array.from(select.options).forEach(opt => {
      opt.disabled = opt.value === btn.dataset.locationId;
    });

    const modalEl = document.getElementById('editLocationModal');
    focusOnShown(modalEl, select);
    coreui.Modal.getOrCreateInstance(modalEl).show();
  }
</script>
@endpush
