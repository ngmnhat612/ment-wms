@extends('layouts.app')

@section('title', 'Kho hàng')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item active">Kho hàng</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('warehouse.create')
        <x-ui.button variant="add" onclick="openModal()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <x-ui.inline-filter title="Kho hàng" :action="route('master.warehouse.index')" :fields="['search', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm theo mã hoặc tên kho hàng" />

      <select class="form-select wms-filter-select" name="status" onchange="this.form.submit()">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>
            {{ $label }}
          </option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$warehouses" label="kho" :nowrap-head="false">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="code" label="Mã" class="col-md" />
          <x-ui.sort-th col="name" label="Tên" />
          <th class="col-lg">Quản lý</th>
          <th class="col-md">Số điện thoại</th>
          <th class="col-xl">Địa chỉ</th>
          <th class="col-lg">Ghi chú</th>
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @forelse ($warehouses as $index => $wh)
        @php
          $whPayload = [
              'id' => $wh->id,
              'code' => $wh->code,
              'name' => $wh->name,
              'manager_id' => $wh->manager_id,
              'phone' => $wh->phone ?? '',
              'address' => $wh->address ?? '',
              'note' => $wh->note ?? '',
              'status' => $wh->status->value,
              'lock_version' => (int) ($wh->lock_version ?? 1),
          ];
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($warehouses->currentPage() - 1) * $warehouses->perPage() + $index + 1 }}
          </th>
          <td><x-ui.code :value="$wh->code" /></td>
          <td class="fw-medium">{{ $wh->name ?? '-' }}</td>
          <td><x-ui.entity-cell :name="$wh->manager?->name" :code="$wh->manager?->code" /></td>
          <td class="small">
            @if ($wh->phone)
              <a href="tel:{{ $wh->phone }}" class="text-body text-decoration-none">
                <x-ui.icon name="cil-phone" size="sm" class="me-1" />
                {{ $wh->phone }}
              </a>
            @else
              -
            @endif
          </td>
          <td class="small text-truncate cell-truncate" title="{{ $wh->address }}">
            {{ $wh->address ?: '-' }}
          </td>
          <td class="small" title="{{ $wh->note }}">{{ truncate_text($wh->note) }}</td>
          <td class="text-center">
            <x-ui.status-badge :status="$wh->status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              @can('warehouse.edit')
                <x-ui.row-action type="edit" :data-edit-warehouse="json_encode($whPayload)" />
              @endcan
              @can('warehouse.delete')
                <x-ui.row-action type="delete" :delete-id="$wh->id" :delete-name="$wh->name" />
              @endcan
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="9" icon="cil-storage" text="Chưa có kho nào" />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.form-modal id="warehouseModal" form-id="warehouseForm" title="Thêm kho hàng" record-id-field="whFormId">
    <input type="hidden" name="lock_version" id="wLockVersion" value="{{ old('lock_version') }}">
    <div class="mb-3">
      <label class="form-label fw-medium">Mã</label>
      <input type="text"
            class="form-control input-code {{ $errors->has('code') ? 'is-invalid' : '' }}"
            id="wCode" name="code"
            value="{{ old('code') }}"
            placeholder="Tự động" maxlength="50"
          onblur="checkWarehouseCodeUnique(this, 'wCodeError')">
      <div class="invalid-feedback" id="wCodeError">@error('code'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Tên <span class="text-danger">*</span></label>
      <input type="text"
            class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
            id="wName" name="name"
            value="{{ old('name') }}"
            placeholder="Tên kho" required maxlength="200"
            oninput="this.classList.remove('is-invalid')">
      <div class="invalid-feedback" id="wNameError">@error('name'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Quản lý kho <span class="text-danger">*</span></label>
      <select class="form-select {{ $errors->has('manager_id') ? 'is-invalid' : '' }}"
              id="wManager" name="manager_id">
        <option value="">- Chưa phân công -</option>
        @foreach ($employees as $emp)
          <option value="{{ $emp->id }}" {{ old('manager_id') == $emp->id ? 'selected' : '' }}>
            {{ $emp->name }} ({{ $emp->code }})
          </option>
        @endforeach
      </select>
      @error('manager_id')
        <div class="invalid-feedback">{{ $message }}</div>
      @enderror
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Số điện thoại</label>
      <div class="input-group">
        <span class="input-group-text">
          <x-ui.icon name="cil-phone" />
        </span>
        <input type="text"
               class="form-control {{ $errors->has('phone') ? 'is-invalid' : '' }}"
               id="wPhone" name="phone"
               value="{{ old('phone') }}"
               placeholder="Nhập số điện thoại" maxlength="20" pattern="[0-9+\- ]+" title="Chỉ gồm chữ số, dấu cách, + và -.">
        @error('phone')
          <div class="invalid-feedback">{{ $message }}</div>
        @enderror
      </div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Địa chỉ</label>
      <div class="input-group">
        <span class="input-group-text">
          <x-ui.icon name="cil-location-pin" />
        </span>
        <textarea class="form-control {{ $errors->has('address') ? 'is-invalid' : '' }}"
                  id="wAddress" name="address"
                  rows="1" maxlength="500"
                  placeholder="Nhập địa chỉ">{{ old('address') }}</textarea>
        @error('address')
          <div class="invalid-feedback">{{ $message }}</div>
        @enderror
      </div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Ghi chú</label>
      <textarea class="form-control {{ $errors->has('note') ? 'is-invalid' : '' }}"
                id="wNote" name="note"
                rows="2" maxlength="500">{{ old('note') }}</textarea>
      @error('note')
          <div class="invalid-feedback">{{ $message }}</div>
      @enderror
    </div>

    <x-ui.status-radio name="status" id-prefix="wStatus" />

    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
      <button type="submit" id="wSubmitBtn" class="btn btn-primary">
        <span id="wSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
        <span id="wSubmitLabel">Lưu</span>
      </button>
    </x-slot:footer>
  </x-ui.form-modal>

  <x-ui.delete-modal noun="kho" :base="url('master/warehouse')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.warehouse.store') }}';
  const routeBase  = '{{ url('master/warehouse') }}';

  function openModal(id = null, code = '', name = '', managerId = null, phone = '', address = '', note = '', status = 1, lockVersion = null, preserveErrors = false) {
    const modal  = coreui.Modal.getOrCreateInstance(document.getElementById('warehouseModal'));
    const form   = document.getElementById('warehouseForm');
    const title  = document.getElementById('warehouseModalLabel');
    const method = document.getElementById('formMethod');
    const codeEl = document.getElementById('wCode');

    if (!preserveErrors) {
        clearValidationErrors('warehouseForm');
    }
    setModalFormId('whFormId', id);

    if (id) {
        title.textContent = 'Chỉnh sửa kho hàng';
        form.action       = `${routeBase}/${id}`;
        method.value      = 'PUT';
        document.getElementById('wLockVersion').value = lockVersion ?? '';
        codeEl.value      = code;
        codeEl.readOnly   = true;
        codeEl.classList.add('bg-body-secondary');
    } else {
        title.textContent = 'Thêm kho hàng';
        form.action       = routeStore;
        method.value      = 'POST';
        if (!preserveErrors) form.reset();
        document.getElementById('wLockVersion').value = '';
        codeEl.readOnly   = false;
        codeEl.classList.remove('bg-body-secondary');
    }

    codeEl.value = code;
    document.getElementById('wName').value    = name;
    document.getElementById('wManager').value = managerId ?? '';
    document.getElementById('wPhone').value   = phone;
    document.getElementById('wAddress').value = address;
    document.getElementById('wNote').value    = note;
    document.getElementById(status == 1 ? 'wStatusActive' : 'wStatusInactive').checked = true;

    const modalEl = document.getElementById('warehouseModal');
    focusOnShown(modalEl, id ? document.getElementById('wName') : codeEl);
    modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-warehouse]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editWarehouse);
    openModal(item.id, item.code, item.name, item.manager_id, item.phone, item.address, item.note, item.status, item.lock_version);
  });

  document.getElementById('wCode').addEventListener('input', function () {
    const pos = this.selectionStart;
    this.value = this.value.toUpperCase();
    this.setSelectionRange(pos, pos);
    this.classList.remove('is-invalid');
    document.getElementById('wCodeError').textContent = '';
  });

  async function checkWarehouseCodeUnique(inputEl, errorId) {
    const code = inputEl.value.trim();

    inputEl.classList.remove('is-invalid');
    document.getElementById(errorId).textContent = '';
    if (!code || inputEl.readOnly) return;

    try {
      const res = await fetch(
        `{{ route('master.warehouse.checkCode') }}?code=${encodeURIComponent(code)}`,
        { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
      );
      if (!res.ok) return; 
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã kho đã tồn tại.';
      }
    } catch {}
  }

  @if ($errors->any())
      @php
        $reopenPayload = [
          'id' => old('id') ?: null,
          'code' => (string) old('code', ''),
          'name' => (string) old('name', ''),
          'manager_id' => old('manager_id') ?: null,
          'phone' => (string) old('phone', ''),
          'address' => (string) old('address', ''),
          'note' => (string) old('note', ''),
          'status' => (int) old('status', 1),
          'lock_version' => old('lock_version') ?: null,
        ];
      @endphp
      document.addEventListener('DOMContentLoaded', function () {
        const reopen = @json($reopenPayload);
        openModal(
            reopen.id,
            reopen.code,
            reopen.name,
            reopen.manager_id,
            reopen.phone,
            reopen.address,
            reopen.note,
            reopen.status,
            reopen.lock_version,
            true
        );
      });
  @endif

  document.getElementById('warehouseForm').addEventListener('submit', function (e) {
    const wCodeEl = document.getElementById('wCode');
    if (wCodeEl.classList.contains('is-invalid')) {
      e.preventDefault();
      wCodeEl.focus();
      return;
    }

    const nameEl = document.getElementById('wName');
    const name   = nameEl.value.trim();

    nameEl.classList.remove('is-invalid');

    if (!name) {
      nameEl.classList.add('is-invalid');
      document.getElementById('wNameError').textContent = 'Vui lòng nhập tên kho hàng.';
      e.preventDefault();
      nameEl.focus();
      return;
    }

    const btn     = document.getElementById('wSubmitBtn');
    const spinner = document.getElementById('wSubmitSpinner');
    const label   = document.getElementById('wSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('warehouseModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('wSubmitBtn');
    const spinner = document.getElementById('wSubmitSpinner');
    const label   = document.getElementById('wSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush
