@extends('layouts.app')

@section('title', 'Nhà cung cấp')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item">Đối tác & Kho</li>
  <li class="breadcrumb-item active">Nhà cung cấp</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('supplier.create')
        <x-ui.button variant="add" onclick="clearValidationErrors('supplierForm'); openModal()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <x-ui.inline-filter :action="route('master.supplier.index')" :fields="['search', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm kiếm theo mã, tên, MST, SĐT hoặc email" />

      <select class="form-select wms-filter-select" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>
            {{ $label }}
          </option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$suppliers" label="nhà cung cấp" :nowrap-head="false">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="code" label="Mã" class="col-md" />
          <x-ui.sort-th col="name" label="Tên" />
          <th class="col-md">Mã số thuế</th>
          <th class="col-md">Số điện thoại</th>
          <th class="col-lg">Email</th>
          <x-ui.sort-th col="note" label="Ghi chú" class="col-lg" />
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @forelse ($suppliers as $index => $supplier)
        @php
          $supPayload = [
              'id' => $supplier->id,
              'code' => $supplier->code,
              'name' => $supplier->name,
              'tax_code' => $supplier->tax_code ?? '',
              'phone' => $supplier->phone ?? '',
              'email' => $supplier->email ?? '',
              'address' => $supplier->address ?? '',
              'note' => $supplier->note ?? '',
              'status' => $supplier->status->value,
              'lock_version' => (int) ($supplier->lock_version ?? 1),
          ];
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($suppliers->currentPage() - 1) * $suppliers->perPage() + $index + 1 }}
          </th>
          <td><x-ui.code :value="$supplier->code" /></td>
          <td>
            <div class="fw-medium">{{ $supplier->name ?? '-' }}</div>
            @if ($supplier->address)
              <div class="small text-body-secondary text-truncate cell-truncate-xl" title="{{ $supplier->address }}">
                <x-ui.icon name="cil-location-pin" size="sm" />
                {{ $supplier->address }}
              </div>
            @endif
          </td>
          <td class="small">{{ $supplier->tax_code ?? '-' }}</td>
          <td class="small">
            @if ($supplier->phone)
              <span class="text-body text-decoration-none">
                <x-ui.icon name="cil-phone" size="sm" class="me-1" />
                {{ $supplier->phone }}
              </span>
            @else
              -
            @endif
          </td>
          <td class="small">
            @if ($supplier->email)
              <span class="text-body text-decoration-none">
                <x-ui.icon name="cil-envelope-closed" size="sm" class="me-1" />
                {{ $supplier->email }}
              </span>
            @else
              -
            @endif
          </td>
          <td class="small" title="{{ $supplier->note }}">
            {{ truncate_text($supplier->note) }}
          </td>
          <td class="text-center">
            <x-ui.status-badge :status="$supplier->status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              @can('supplier.edit')
                <x-ui.row-action type="edit" :data-edit-supplier="json_encode($supPayload)" />
              @endcan
              @can('supplier.delete')
                <x-ui.row-action type="delete" :delete-id="$supplier->id" :delete-name="$supplier->name" />
              @endcan
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="9" icon="cil-storage" text="Chưa có nhà cung cấp nào" />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.form-modal id="supplierModal" form-id="supplierForm" title="Thêm nhà cung cấp" record-id-field="supFormId">
    <input type="hidden" name="lock_version" id="supLockVersion" value="{{ old('lock_version') }}">
    <div class="mb-3">
      <label class="form-label fw-medium">Mã</label>
      <input type="text"
            class="form-control input-code {{ $errors->has('code') ? 'is-invalid' : '' }}"
            id="sCode" name="code"
            value="{{ old('code') }}"
            placeholder="Tự động" maxlength="20"
            onblur="checkSupplierCodeUnique(this, 'sCodeError')">
      <div class="invalid-feedback" id="sCodeError">@error('code'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">
        Tên <span class="text-danger">*</span>
      </label>
      <input type="text"
            class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
            id="sName" name="name"
            value="{{ old('name') }}"
            placeholder="Tên công ty / cá nhân" required maxlength="200"
            oninput="this.classList.remove('is-invalid')">
      <div class="invalid-feedback" id="sSupplierNameError">@error('name'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Mã số thuế</label>
      <input type="text"
            class="form-control {{ $errors->has('tax_code') ? 'is-invalid' : '' }}"
            id="sTaxCode" name="tax_code"
            value="{{ old('tax_code') }}"
            placeholder="Nhập mã số thuế" maxlength="20">
      @error('tax_code')
        <div class="invalid-feedback">{{ $message }}</div>
      @enderror
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Số điện thoại</label>
      <input type="text"
            class="form-control {{ $errors->has('phone') ? 'is-invalid' : '' }}"
            id="sPhone" name="phone"
            value="{{ old('phone') }}"
            placeholder="Nhập số điện thoại" maxlength="20" pattern="[0-9+\- ]+" title="Chỉ gồm chữ số, dấu cách, + và -."
            inputmode="tel"
            oninput="sanitizePhone(this); this.classList.remove('is-invalid')">
      @error('phone')
        <div class="invalid-feedback">{{ $message }}</div>
      @enderror
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Email</label>
      <input type="email"
            class="form-control {{ $errors->has('email') ? 'is-invalid' : '' }}"
            id="sEmail" name="email"
            value="{{ old('email') }}"
            placeholder="Nhập email" maxlength="100"
            oninput="this.classList.remove('is-invalid')">
      <div class="invalid-feedback" id="sEmailError">@error('email'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3 mt-3">
      <label class="form-label fw-medium">Địa chỉ</label>
      <textarea class="form-control" id="sAddress" name="address"
                rows="1" maxlength="200"
                placeholder="Nhập địa chỉ">{{ old('address') }}</textarea>
    </div>

    <div class="mb-3 mt-3">
      <label class="form-label fw-medium">Ghi chú</label>
      <textarea class="form-control" id="sNote" name="note"
                rows="2" maxlength="500">{{ old('note') }}</textarea>
    </div>

    <x-ui.status-radio name="status" id-prefix="sStatus" />

    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
      <button type="submit" id="sSubmitBtn" class="btn btn-primary">
        <span id="sSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
        <span id="sSubmitLabel">Lưu</span>
      </button>
    </x-slot:footer>
  </x-ui.form-modal>

  <x-ui.delete-modal noun="nhà cung cấp" :base="url('master/supplier')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.supplier.store') }}';
  const routeBase  = '{{ url('master/supplier') }}';

  function openModal(id = null, code = '', name = '', taxCode = '', phone = '', email = '', address = '', note = '', status = 1, lockVersion = null, preserveErrors = false) {
      const modal   = coreui.Modal.getOrCreateInstance(document.getElementById('supplierModal'));
      const form    = document.getElementById('supplierForm');
      const title   = document.getElementById('supplierModalLabel');
      const method  = document.getElementById('formMethod');
      const codeEl  = document.getElementById('sCode');

      setModalFormId('supFormId', id);
      if (!preserveErrors) {
          clearValidationErrors('supplierForm');
      }

      if (id) {
          title.textContent    = 'Chỉnh sửa nhà cung cấp';
          form.action          = `${routeBase}/${id}`;
          method.value         = 'PUT';
          document.getElementById('supLockVersion').value = lockVersion ?? '';
          codeEl.value         = code;
          codeEl.readOnly      = true;
          codeEl.classList.add('bg-body-secondary');
      } else {
          title.textContent    = 'Thêm nhà cung cấp';
          form.action          = routeStore;
          method.value         = 'POST';
          if (!preserveErrors) form.reset();
          document.getElementById('supLockVersion').value = '';
          codeEl.value         = preserveErrors ? code : '';
          codeEl.readOnly      = false;
          codeEl.classList.remove('bg-body-secondary');
      }

      document.getElementById('sName').value    = name;
      document.getElementById('sTaxCode').value = taxCode;
      document.getElementById('sPhone').value   = phone;
      document.getElementById('sEmail').value   = email;
      document.getElementById('sAddress').value = address;
      document.getElementById('sNote').value    = note;
      document.getElementById(status == 1 ? 'sStatusActive' : 'sStatusInactive').checked = true;

      const modalEl = document.getElementById('supplierModal');
      focusOnShown(modalEl, id ? document.getElementById('sName') : codeEl);
      modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-supplier]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editSupplier);
    clearValidationErrors('supplierForm');
    openModal(item.id, item.code, item.name, item.tax_code, item.phone, item.email, item.address, item.note, item.status, item.lock_version);
  });

  document.getElementById('sCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('sCodeError').textContent = '';
  });

  async function checkSupplierCodeUnique(inputEl, errorId) {
    const code = inputEl.value.trim();

    inputEl.classList.remove('is-invalid');
    document.getElementById(errorId).textContent = '';
    if (!code || inputEl.readOnly) return;

    try {
      const res = await fetch(
        `{{ route('master.supplier.checkCode') }}?code=${encodeURIComponent(code)}`,
        { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
      );
      if (!res.ok) return; 
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã nhà cung cấp đã tồn tại.';
      }
    } catch {}
  }

  @if ($errors->any())
    @php
      $reopenPayload = [
        'id' => old('id') ?: null,
        'code' => (string) old('code', ''),
        'name' => (string) old('name', ''),
        'tax_code' => (string) old('tax_code', ''),
        'phone' => (string) old('phone', ''),
        'email' => (string) old('email', ''),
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
        reopen.tax_code,
        reopen.phone,
        reopen.email,
        reopen.address,
        reopen.note,
        reopen.status,
        reopen.lock_version,
        true
      );
    });
  @endif

  document.getElementById('supplierForm').addEventListener('submit', function (e) {
    const sCodeEl = document.getElementById('sCode');
    if (sCodeEl.classList.contains('is-invalid')) {
      e.preventDefault();
      sCodeEl.focus();
      return;
    }

    const nameEl  = document.getElementById('sName');
    const name    = nameEl.value.trim();
    const emailEl = document.getElementById('sEmail');
    const email   = emailEl.value.trim();

    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    nameEl.classList.remove('is-invalid');
    emailEl.classList.remove('is-invalid');
    document.getElementById('sEmailError').textContent = '';

    if (!name) {
      nameEl.classList.add('is-invalid');
      document.getElementById('sSupplierNameError').textContent = 'Vui lòng nhập tên nhà cung cấp.';
      e.preventDefault();
      nameEl.focus();
      return;
    }

    if (email && !emailPattern.test(email)) {
      emailEl.classList.add('is-invalid');
      document.getElementById('sEmailError').textContent = 'Email không hợp lệ.';
      e.preventDefault();
      emailEl.focus();
      return;
    }

    const btn     = document.getElementById('sSubmitBtn');
    const spinner = document.getElementById('sSubmitSpinner');
    const label   = document.getElementById('sSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('supplierModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('sSubmitBtn');
    const spinner = document.getElementById('sSubmitSpinner');
    const label   = document.getElementById('sSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush
