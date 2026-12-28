{{--
  Params:
    $details        - Collection<InventoryCheckDetail>
    $canEdit        - bool, hiện input nhập actual_qty (chỉ khi phiếu đang InProgress)
    $highlightDiff  - bool (optional, default false), tô màu dòng có chênh lệch + hiện tổng
    $checkType      - App\Enums\InventoryCheckType (optional)
--}}
@php
  $highlightDiff = $highlightDiff ?? false;
  $canAssign     = $canAssign ?? false;
  $checkType     = $checkType ?? \App\Enums\InventoryCheckType::Both;
  $canEditQty    = $canEdit && in_array($checkType, [\App\Enums\InventoryCheckType::Quantity, \App\Enums\InventoryCheckType::Both], true);
  $canEditLoc    = $canEdit && in_array($checkType, [\App\Enums\InventoryCheckType::Location, \App\Enums\InventoryCheckType::Both], true);
@endphp

<div class="table-responsive">
  <table class="table table-hover align-middle mb-0">
    <thead class="table-light text-nowrap">
      <tr>
        @if($canAssign)
        <th class="text-center col-idx">
          <input type="checkbox" class="form-check-input" id="checkAllDetails" aria-label="Chọn tất cả">
        </th>
        @endif
        <th class="text-center col-idx">#</th>
        <th class="col-min-180">Vật tư</th>
        <th class="col-sm">ĐVT</th>
        <th class="col-sm">Lô</th>
        <th class="col-md">Vị trí hệ thống</th>
        <th class="col-md">Vị trí thực tế</th>
        <th class="text-end col-md">Tồn hệ thống</th>
        <th class="text-end col-md">Tồn thực tế</th>
        <th class="text-end col-md">Chênh lệch</th>
        <th class="col-md">Người kiểm</th>
        <th class="text-center col-status">Trạng thái</th>
      </tr>
    </thead>
    <tbody>
      @forelse($details as $i => $detail)
      @php
        $diff = (float) $detail->diff_qty;

        $hasLocationValue = $detail->actual_location_id !== null;
        $hasLocationDiff  = $hasLocationValue
          && $detail->system_location_id !== null
          && (int) $detail->actual_location_id !== (int) $detail->system_location_id;

        $isCounted = match ($checkType) {
          \App\Enums\InventoryCheckType::Location => $hasLocationValue,
          \App\Enums\InventoryCheckType::Quantity => $detail->actual_qty !== null,
          \App\Enums\InventoryCheckType::Both     => $detail->actual_qty !== null && $hasLocationValue,
        };

        $hasDiff = match ($checkType) {
          \App\Enums\InventoryCheckType::Location => $isCounted && $hasLocationDiff,
          \App\Enums\InventoryCheckType::Quantity => $isCounted && $diff != 0,
          \App\Enums\InventoryCheckType::Both     => $isCounted && ($diff != 0 || $hasLocationDiff),
        };

        $rowClass = $highlightDiff && $hasDiff
          ? ($diff > 0 ? 'table-success' : ($diff < 0 ? 'table-danger' : 'table-warning'))
          : '';
      @endphp
      <tr class="{{ $rowClass }}">
        @if($canAssign)
          <td class="text-center">
            <input type="checkbox" class="form-check-input js-detail-check"
                   name="detail_ids[]" value="{{ $detail->id }}" form="assignForm"
                   aria-label="Chọn dòng {{ $detail->id }}">
          </td>
        @endif

        <th scope="row" class="text-center">{{ $loop->iteration }}</th>

        <td>
          <div class="fw-medium">{{ $detail->product->name ?? '-' }}</div>
          <div><x-ui.code :value="$detail->product->code ?? null" empty="" /></div>
        </td>

        <td class="small text-body-secondary">{{ $detail->uom->name ?? '-' }}</td>
        <td class="text-center">
          @if($detail->lot?->lot_number)
            <span class="fw-medium">{{ $detail->lot->lot_number }}</span>
          @else
            <span class="text-body-secondary">-</span>
          @endif
        </td>
        <td>
          @if($detail->systemLocation)
            <div class="fw-medium">{{ $detail->systemLocation->name }}</div>
            <div><x-ui.code :value="$detail->systemLocation->code" empty="" /></div>
          @else
            <span class="text-body-secondary">-</span>
          @endif
        </td>

        <td>
          @if($canEditLoc)
            <select name="details[{{ $loop->index }}][actual_location_id]"
                    class="form-select form-select-sm actual-location-select"
                    data-wms-autocomplete
                    data-wms-cleaner="true"
                    data-wms-placeholder="Chọn hoặc tìm vị trí"
                    data-detail-id="{{ $detail->id }}"
                    data-system-location="{{ $detail->system_location_id }}">
              <option value="">- Chưa kiểm -</option>
              @foreach($locationOptions ?? [] as $loc)
                <option value="{{ $loc->id }}"
                  @selected(old("details.{$loop->index}.actual_location_id", $detail->actual_location_id) == $loc->id)>
                  {{ $loc->code }} - {{ $loc->name }}@if((int) $loc->id === (int) $detail->system_location_id) (đúng vị trí)@endif
                </option>
              @endforeach
            </select>
          @elseif($detail->actualLocation)
            <div class="fw-medium">{{ $detail->actualLocation->name }}</div>
            <div><x-ui.code :value="$detail->actualLocation->code" empty="" /></div>
          @else
            <span class="text-body-secondary">-</span>
          @endif
        </td>

        <td class="text-end fw-semibold">{{ format_qty($detail->system_qty) }}</td>

        <td class="text-end">
          @if($canEditQty || $canEditLoc)
            <input type="hidden" name="details[{{ $loop->index }}][id]" value="{{ $detail->id }}">
            <input type="hidden" name="details[{{ $loop->index }}][lock_version]" value="{{ old("details.{$loop->index}.lock_version", $detail->lock_version) }}">
            <input type="hidden" name="details[{{ $loop->index }}][dirty]" value="{{ old("details.{$loop->index}.dirty", '0') }}" data-row-dirty>
          @endif
          @if($canEditQty)
            @php
              $actualQtyValue = $detail->actual_qty !== null
                ? rtrim(rtrim((string) $detail->actual_qty, '0'), '.')
                : '';
            @endphp
            <input type="number"
                   name="details[{{ $loop->index }}][actual_qty]"
                   class="form-control form-control-sm text-end actual-qty-input input-qty-sm"
                   min="0" step="1"
                   value="{{ old("details.{$loop->index}.actual_qty", $actualQtyValue) }}"
                   placeholder="Nhập"
                   data-detail-id="{{ $detail->id }}"
                   data-system="{{ $detail->system_qty }}">
          @else
            <span class="{{ $isCounted ? 'fw-semibold' : 'text-body-secondary' }}">
              {{ $isCounted ? format_qty($detail->actual_qty) : '-' }}
            </span>
          @endif
        </td>

        <td class="text-end">
          @if(! $isCounted)
            <span class="text-body-secondary">-</span>
          @elseif($checkType === \App\Enums\InventoryCheckType::Location)
            @if($hasLocationDiff)
              <span class="fw-semibold text-warning small">Lệch vị trí</span>
            @else
              <span class="text-body-secondary">Khớp</span>
            @endif
          @else
            @if($diff > 0)
              <div class="fw-bold text-success">+{{ format_qty($diff) }}</div>
            @elseif($diff < 0)
              <div class="fw-bold text-danger">{{ format_qty($diff) }}</div>
            @elseif(! $hasLocationDiff)
              <span class="text-body-secondary">0</span>
            @endif
            @if($hasLocationDiff)
              <div class="fw-semibold text-warning small">Lệch vị trí</div>
            @endif
          @endif
        </td>

        <td>
          @if($detail->assignment)
            <div class="fw-medium">{{ $detail->assignment->name }}</div>
            <div><x-ui.code :value="$detail->assignment->code" empty="" /></div>
          @else
            <span class="text-body-secondary">-</span>
          @endif
        </td>

        <td class="text-center">
          @if(! $isCounted)
            <x-ui.status-badge label="Chưa kiểm" color="secondary" />
          @elseif($hasDiff)
            <x-ui.status-badge label="Lệch" color="danger" />
          @else
            <x-ui.status-badge label="Khớp" color="success" />
          @endif
        </td>
      </tr>
      @empty
        <x-ui.empty-state :colspan="$canAssign ? 12 : 11" icon="cil-inbox" text="Không có dữ liệu." />
      @endforelse
    </tbody>

    @if($details->count() > 0 && $highlightDiff)
    <tfoot class="table-light fw-semibold">
      <tr>
        <td colspan="{{ $canAssign ? 7 : 6 }}" class="text-end">Tổng:</td>
        <td class="text-end">{{ format_qty($details->sum('system_qty'), 3, '0') }}</td>
        <td class="text-end">
          @php $totalActual = $details->whereNotNull('actual_qty')->sum('actual_qty'); @endphp
          {{ $totalActual > 0 ? format_qty($totalActual) : '-' }}
        </td>
        <td class="text-end">
          @php $totalDiff = $details->whereNotNull('actual_qty')->sum('diff_qty'); @endphp
          @if($totalDiff > 0)
            <span class="text-success">+{{ format_qty($totalDiff) }}</span>
          @elseif($totalDiff < 0)
            <span class="text-danger">{{ format_qty($totalDiff) }}</span>
          @else
            <span class="text-body-secondary">0</span>
          @endif
        </td>
        <td colspan="2"></td>
      </tr>
    </tfoot>
    @endif
  </table>
</div>
