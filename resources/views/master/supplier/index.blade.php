@extends('layouts.app')

@section('title', 'Nhà cung cấp')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item">Đối tác & Kho</li>
  <li class="breadcrumb-item active">Nhà cung cấp</li>
@endsection

@section('content')


  {{-- HEADER --}}
  <x-ui.page-header>
    <x-slot:actions>
      @can('supplier.create')
      <button type="button" class="btn btn-primary" onclick="clearValidationErrors('supplierForm'); openModal()">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
        Thêm mới
      </button>
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  {{-- BẢNG DANH SÁCH --}}
  <div class="card">
    <x-ui.inline-filter title="Nhà cung cấp" :action="route('master.supplier.index')" :fields="['search', 'status']">
      <div class="input-group wms-filter-search">
        <span class="input-group-text">
          <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
        </span>
        <input type="text" class="form-control" name="search" maxlength="200"
               value="{{ request('search') }}" placeholder="Tìm theo mã, tên, MST, SĐT hoặc email">
      </div>

      <select class="form-select wms-filter-select" name="status" onchange="this.form.submit()">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>
            {{ $label }}
          </option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center col-idx">#</th>
              <x-ui.sort-th col="code" label="Mã" class="col-md" />
              <x-ui.sort-th col="name" label="Tên" />
              <th class="col-md">Mã số thuế</th>
              <th class="col-md">Số điện thoại</th>
              <th class="col-lg">Email</th>
              <th class="col-lg">Ghi chú</th>
              <th class="text-center col-status">Trạng thái</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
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
                ];
              @endphp
              <tr>
                <td class="text-center text-body-secondary">
                  {{ ($suppliers->currentPage() - 1) * $suppliers->perPage() + $index + 1 }}
                </td>
                <td><x-ui.code :value="$supplier->code" /></td>
                <td>
                  <div class="fw-medium">{{ $supplier->name ?? '—' }}</div>
                  @if ($supplier->address)
                    <div class="small text-body-secondary text-truncate cell-truncate-xl" title="{{ $supplier->address }}">
                      <svg class="icon icon-sm"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-location-pin') }}"></use></svg>
                      {{ $supplier->address }}
                    </div>
                  @endif
                </td>
                <td class="small">{{ $supplier->tax_code ?? '—' }}</td>
                <td class="small">
                  @if ($supplier->phone)
                    <span class="text-body text-decoration-none">
                      <svg class="icon icon-sm me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-phone') }}"></use></svg>
                      {{ $supplier->phone }}
                    </span>
                  @else
                    —
                  @endif
                </td>
                <td class="small">
                  @if ($supplier->email)
                    <span class="text-body text-decoration-none">
                      <svg class="icon icon-sm me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-envelope-closed') }}"></use></svg>
                      {{ $supplier->email }}
                    </span>
                  @else
                    —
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
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-edit-supplier='@json($supPayload)'
                            title="Chỉnh sửa" aria-label="Chỉnh sửa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-pencil') }}"></use></svg>
                    </button>
                    @endcan
                    @can('supplier.delete')
                    <button type="button" class="btn btn-sm btn-outline-danger"
                            data-delete-trigger
                            data-delete-id="{{ $supplier->id }}"
                            data-delete-name="{{ $supplier->name }}"
                            title="Xóa" aria-label="Xóa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
                    </button>
                    @endcan
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="9" icon="cil-storage" text="Chưa có nhà cung cấp nào" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$suppliers" label="nhà cung cấp" />
  </div>

  {{-- ===== MODAL TẠO / SỬA ===== --}}
  <div class="modal fade" id="supplierModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form id="supplierForm" method="POST">
          @csrf
          <input type="hidden" name="_method" id="formMethod" value="POST">
          <input type="hidden" name="id" id="snFormId" value="{{ old('id') }}">

          <div class="modal-header">
            <h5 class="modal-title" id="supplierModalLabel">Thêm nhà cung cấp</h5>
            <button type="button" class="btn-close" data-coreui-dismiss="modal"></button>
          </div>

          <div class="modal-body">
            <x-ui.form-errors />
            <div class="mb-3">
              <label class="form-label fw-medium">
                Mã
              </label>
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
                    inputmode="numeric"
                    onkeydown="blockInvalidNumberKeys(event)"
                    onpaste="blockInvalidNumberPaste(event)"
                    oninput="sanitizeDigitsOnly(this); this.classList.remove('is-invalid')">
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

            <div>
              <label class="form-label fw-medium">Trạng thái</label>
              <div class="d-flex gap-3">
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="sStatusActive" value="1" checked>
                  <label class="form-check-label text-success" for="sStatusActive">Hoạt động</label>
                </div>
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="sStatusInactive" value="0">
                  <label class="form-check-label text-secondary" for="sStatusInactive">Ngưng hoạt động</label>
                </div>
              </div>
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
            <button type="submit" id="sSubmitBtn" class="btn btn-primary">
              <span id="sSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
              <svg id="sSubmitIcon" class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
              <span id="sSubmitLabel">Lưu</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  {{-- ===== MODAL XÁC NHẬN XÓA ===== --}}
  <x-ui.delete-modal noun="nhà cung cấp" :base="url('master/supplier')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.supplier.store') }}';
  const routeBase  = '{{ url('master/supplier') }}';

  function openModal(id = null, code = '', name = '', taxCode = '', phone = '', email = '', address = '', note = '', status = 1) {
      const modal   = new coreui.Modal(document.getElementById('supplierModal'));
      const form    = document.getElementById('supplierForm');
      const title   = document.getElementById('supplierModalLabel');
      const method  = document.getElementById('formMethod');
      const codeEl  = document.getElementById('sCode');

      setModalFormId('snFormId', id);
      document.getElementById('sName').value    = name;
      document.getElementById('sTaxCode').value = taxCode;
      document.getElementById('sPhone').value   = phone;
      document.getElementById('sEmail').value   = email;
      document.getElementById('sAddress').value = address;
      document.getElementById('sNote').value    = note;
      document.getElementById(status == 1 ? 'sStatusActive' : 'sStatusInactive').checked = true;

      if (id) {
          title.textContent    = 'Chỉnh sửa nhà cung cấp';
          form.action          = `${routeBase}/${id}`;
          method.value         = 'PUT';
          codeEl.value         = code;
          codeEl.readOnly      = true;
          codeEl.classList.add('bg-body-secondary');
      } else {
          title.textContent    = 'Thêm nhà cung cấp';
          form.action          = routeStore;
          method.value         = 'POST';
          form.reset();
          codeEl.value         = '';
          codeEl.readOnly      = false;
          codeEl.classList.remove('bg-body-secondary');
          document.getElementById('sStatusActive').checked = true;
      }

      const modalEl = document.getElementById('supplierModal');
      focusOnShown(modalEl, id ? document.getElementById('sName') : codeEl);
      modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-supplier]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editSupplier);
    clearValidationErrors('supplierForm');
    openModal(item.id, item.code, item.name, item.tax_code, item.phone, item.email, item.address, item.note, item.status);
  });


  document.getElementById('sCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('sCodeError').textContent = '';
  });

  // ===== code.unique (AJAX, dùng lúc blur ở ô Mã) =====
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
      if (!res.ok) return; // lỗi mạng/server: để backend chặn thật lúc submit
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã nhà cung cấp đã tồn tại.';
      }
    } catch {}
  }

  @if ($errors->any())
    // Bọc trong DOMContentLoaded để đảm bảo resources/js/crud-modal-helpers.js
    // (build qua Vite dạng module, luôn chạy sau khi HTML parse xong) đã sẵn sàng
    // trước khi openModal() gọi setModalFormId().
    document.addEventListener('DOMContentLoaded', function () {
      openModal(
      //   null,
        {{ old('id') ?: 'null' }},
        '{{ old("code") }}',
        '{{ addslashes(old("name")) }}',
        '{{ addslashes(old("tax_code")) }}',
        '{{ addslashes(old("phone")) }}',
        '{{ addslashes(old("email")) }}',
        '{{ addslashes(old("address")) }}',
        '{{ addslashes(old("note")) }}',
        {{ old("status", 1) }}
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
    // Regex đơn giản đủ khớp mục đích của rule 'email' phía backend (chặn các
    // lỗi rõ ràng như thiếu @, thiếu domain...); không cần chính xác tuyệt đối
    // theo RFC vì backend vẫn là lớp validate cuối cùng.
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

    // email là nullable -> chỉ check định dạng khi có nhập
    if (email && !emailPattern.test(email)) {
      emailEl.classList.add('is-invalid');
      document.getElementById('sEmailError').textContent = 'Email không hợp lệ.';
      e.preventDefault();
      emailEl.focus();
      return;
    }

    // ===== CHẶN SUBMIT LIÊN TỤC =====
    const btn     = document.getElementById('sSubmitBtn');
    const spinner = document.getElementById('sSubmitSpinner');
    const icon    = document.getElementById('sSubmitIcon');
    const label   = document.getElementById('sSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    icon.classList.add('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('supplierModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('sSubmitBtn');
    const spinner = document.getElementById('sSubmitSpinner');
    const icon    = document.getElementById('sSubmitIcon');
    const label   = document.getElementById('sSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    icon.classList.remove('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush
