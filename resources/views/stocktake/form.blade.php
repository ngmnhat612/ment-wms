@extends('layouts.app')

@php $isEdit = isset($inventoryCheck); @endphp

@section('title', $isEdit ? 'Chỉnh sửa phiếu kiểm kê' : 'Thêm phiếu kiểm kê')

@section('breadcrumb')
  <li class="breadcrumb-item">Nghiệp vụ kho</li>
  <li class="breadcrumb-item"><a href="{{ route('stocktakes.index') }}">Kiểm kê</a></li>
  @if($isEdit)
    <li class="breadcrumb-item"><a href="{{ route('stocktakes.show', $inventoryCheck) }}">{{ $inventoryCheck->code }}</a></li>
    <li class="breadcrumb-item active">Chỉnh sửa phiếu kiểm kê</li>
  @else
    <li class="breadcrumb-item active">Thêm phiếu kiểm kê</li>
  @endif
@endsection

@section('content')

{{-- HEADER --}}
<x-ui.page-header :title="$isEdit ? 'Chỉnh sửa phiếu kiểm kê' : 'Thêm phiếu kiểm kê'">
  <x-slot:actions>
    <a href="{{ $isEdit ? route('stocktakes.show', $inventoryCheck) : route('stocktakes.index') }}" class="btn btn-outline-secondary">
      Quay lại
    </a>
  </x-slot:actions>
</x-ui.page-header>

<x-ui.form-errors class="mb-3" />

<form method="POST" action="{{ $isEdit ? route('stocktakes.update', $inventoryCheck) : route('stocktakes.store') }}" id="stocktakeForm" data-submit-loading="Đang lưu...">
  @csrf
  @if($isEdit) @method('PUT') @endif

  {{-- THÔNG TIN PHIẾU --}}
  <x-ui.section-card title="Thông tin phiếu" class="mb-3">
    <div class="row g-3">
      <input type="hidden" name="warehouse_id" value="{{ old('warehouse_id', $inventoryCheck->warehouse_id ?? $warehouses->first()?->id) }}">

      <div class="col-md-4">
        <x-ui.form-field name="check_scope" label="Phạm vi" required>
          <select class="form-select @error('check_scope') is-invalid @enderror" id="check_scope" name="check_scope" required>
            @foreach(\App\Enums\InventoryCheckScope::cases() as $case)
              <option value="{{ $case->value }}"
                @selected(old('check_scope', $inventoryCheck->check_scope->value ?? \App\Enums\InventoryCheckScope::EntireWarehouse->value) == $case->value)>
                {{ $case->label() }}
              </option>
            @endforeach
          </select>
        </x-ui.form-field>
      </div>

      <div class="col-md-4">
        <x-ui.form-field name="check_type" label="Loại kiểm kê" required>
          <select class="form-select @error('check_type') is-invalid @enderror" id="check_type" name="check_type" required>
            @foreach(\App\Enums\InventoryCheckType::cases() as $case)
              <option value="{{ $case->value }}"
                @selected(old('check_type', $inventoryCheck->check_type->value ?? \App\Enums\InventoryCheckType::Quantity->value) == $case->value)>
                {{ $case->label() }}
              </option>
            @endforeach
          </select>
        </x-ui.form-field>
      </div>

      <div class="col-md-4">
        <x-ui.form-field name="check_date" label="Ngày kiểm kê" type="date" required
          :value="isset($inventoryCheck) ? format_date($inventoryCheck->check_date, 'Y-m-d') : now()->toDateString()" />
      </div>

      <div class="col-md-4">
        <x-ui.form-field name="purpose" label="Mục đích">
          <textarea class="form-control @error('purpose') is-invalid @enderror"
                    id="purpose" name="purpose" rows="2" maxlength="200"
                    placeholder="Nhập mục đích">{{ old('purpose', $inventoryCheck->purpose ?? '') }}</textarea>
        </x-ui.form-field>
      </div>

      <div class="col-md-8">
        <x-ui.form-field name="note" label="Ghi chú">
          <textarea class="form-control @error('note') is-invalid @enderror" id="note" name="note"
                    rows="2" maxlength="500" placeholder="Nhập ghi chú">{{ old('note', $inventoryCheck->note ?? '') }}</textarea>
        </x-ui.form-field>
      </div>
    </div>
  </x-ui.section-card>

  {{-- PHẠM VI: THEO KHU VỰC --}}
  <x-ui.section-card title="Vị trí kiểm kê" id="scope-area" class="mb-3 d-none">
    <x-slot:actions>
      <button type="button" class="btn btn-sm btn-primary" id="toggleLocationsBtn" onclick="toggleAllLocations()" title="Chọn tất cả" aria-label="Chọn tất cả">
        <svg class="icon" id="toggleLocationsIcon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-check-circle') }}"></use></svg>
      </button>
    </x-slot:actions>

    <div class="row g-2 wms-scroll-locations">
      @foreach($locations as $loc)
      <div class="col-sm-6 col-lg-3">
        <div class="form-check">
          <input class="form-check-input location-cb" type="checkbox"
                name="location_ids[]" value="{{ $loc->id }}"
                id="loc_{{ $loc->id }}"
                @checked(in_array($loc->id, old('location_ids', $selectedLocationIds ?? [])))>
          <label class="form-check-label" for="loc_{{ $loc->id }}">
            <span class="fw-semibold">{{ $loc->code }}</span>
            @if($loc->name !== $loc->code)
              <span class="fw-semibold">- {{ $loc->name }}</span>
            @endif
          </label>
        </div>
      </div>
      @endforeach
      @if($locations->isEmpty())
        <div class="col-12 text-body-secondary">Không có vị trí nào.</div>
      @endif
    </div>
  </x-ui.section-card>

  {{-- ACTIONS --}}
  <div class="d-flex justify-content-end gap-2">
    <a href="{{ $isEdit ? route('stocktakes.show', $inventoryCheck) : route('stocktakes.index') }}" class="btn btn-outline-secondary">Hủy</a>
    <button type="submit" class="btn btn-primary">
      <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
      Lưu
    </button>
  </div>

</form>

@endsection

@push('scripts')
<script>
  function updateScopeVisibility() {
    const val = document.getElementById('check_scope').value;
    document.getElementById('scope-area').classList.toggle('d-none', val != {{ \App\Enums\InventoryCheckScope::ByArea->value }});
  }

  document.getElementById('check_scope').addEventListener('change', updateScopeVisibility);
  updateScopeVisibility();

  function toggleAllLocations() {
    const checkboxes = document.querySelectorAll('.location-cb');
    const btn = document.getElementById('toggleLocationsBtn');
    const useEl = document.querySelector('#toggleLocationsIcon use');
    const isSelectAll = btn.dataset.state !== 'selected';

    checkboxes.forEach(cb => cb.checked = isSelectAll);

    if (isSelectAll) {
      useEl.setAttribute('xlink:href', '{{ asset('vendor/coreui/icons/sprites/free.svg#cil-x-circle') }}');
      btn.title = 'Bỏ chọn';
      btn.dataset.state = 'selected';
    } else {
      useEl.setAttribute('xlink:href', '{{ asset('vendor/coreui/icons/sprites/free.svg#cil-check-circle') }}');
      btn.title = 'Chọn tất cả';
      btn.dataset.state = '';
    }
  }
</script>
@endpush
