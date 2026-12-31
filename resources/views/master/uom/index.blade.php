@extends('layouts.app')

@section('title', 'Đơn vị tính')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item">Quản lý</li>
  <li class="breadcrumb-item active">Đơn vị tính</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('uom.create')
        <x-ui.button variant="add" onclick="clearValidationErrors('uomForm'); openModal()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <x-ui.inline-filter :action="route('master.uom.index')" :fields="['search', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm kiếm theo mã hoặc tên đơn vị tính" />

      <select class="form-select wms-filter-select" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>
            {{ $label }}
          </option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$uoms" label="đơn vị tính" :nowrap-head="false">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="code" label="Mã" class="col-md" />
          <x-ui.sort-th col="name" label="Tên" />
          <x-ui.sort-th col="note" label="Ghi chú" class="col-xl" />
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @forelse ($uoms as $index => $uom)
        @php
          $uomPayload = [
              'id' => $uom->id,
              'code' => $uom->code,
              'name' => $uom->name,
              'note' => $uom->note ?? '',
              'status' => $uom->status->value,
              'lock_version' => (int) ($uom->lock_version ?? 1),
          ];
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($uoms->currentPage() - 1) * $uoms->perPage() + $index + 1 }}
          </th>
          <td><x-ui.code :value="$uom->code" /></td>
          <td class="fw-medium">{{ $uom->name ?? '-' }}</td>
          <td class="small" title="{{ $uom->note }}">
            {{ truncate_text($uom->note) }}
          </td>
          <td class="text-center">
            <x-ui.status-badge :status="$uom->status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              @can('uom.edit')
                <x-ui.row-action type="edit" :data-edit-uom="json_encode($uomPayload)" />
              @endcan
              @can('uom.delete')
                <x-ui.row-action type="delete" :delete-id="$uom->id" :delete-name="$uom->name" />
              @endcan
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="6" icon="cil-storage" text="Chưa có đơn vị tính nào" />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.form-modal id="uomModal" form-id="uomForm" title="Thêm đơn vị tính" record-id-field="uomFormId">
    <input type="hidden" name="lock_version" id="uomLockVersion" value="{{ old('lock_version') }}">
    <div class="mb-3">
      <label class="form-label fw-medium">Mã</label>
      <input type="text"
             class="form-control input-code {{ $errors->has('code') ? 'is-invalid' : '' }}"
             id="uomCode" name="code"
             value="{{ old('code') }}"
             placeholder="Tự động" maxlength="20"
            onblur="checkUomCodeUnique(this, 'uomCodeError')">
      <div class="invalid-feedback" id="uomCodeError">@error('code'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">
        Tên <span class="text-danger">*</span>
      </label>
      <input type="text"
             class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
             id="uomName" name="name"
             value="{{ old('name') }}"
             placeholder="Nhập tên" required maxlength="50"
             oninput="this.classList.remove('is-invalid')">
      <div class="invalid-feedback" id="uomNameError">@error('name'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Ghi chú</label>
      <textarea class="form-control {{ $errors->has('note') ? 'is-invalid' : '' }}"
                id="uomNote" name="note"
                rows="2" maxlength="500">{{ old('note') }}</textarea>
      @error('note')
          <div class="invalid-feedback">{{ $message }}</div>
      @enderror
    </div>

    <x-ui.status-radio name="status" id-prefix="uomStatus" />

    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
      <button type="submit" id="uomSubmitBtn" class="btn btn-primary">
        <span id="uomSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
        <span id="uomSubmitLabel">Lưu</span>
      </button>
    </x-slot:footer>
  </x-ui.form-modal>

  <x-ui.delete-modal noun="đơn vị tính" :base="url('master/uom')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.uom.store') }}';
  const routeBase  = '{{ url('master/uom') }}';

  function openModal(id = null, code = '', name = '', note = '', status = 1, lockVersion = null, preserveErrors = false) {
    const modal  = coreui.Modal.getOrCreateInstance(document.getElementById('uomModal'));
    const form   = document.getElementById('uomForm');
    const title  = document.getElementById('uomModalLabel');
    const method = document.getElementById('formMethod');
    const codeEl = document.getElementById('uomCode');

    setModalFormId('uomFormId', id);
    if (!preserveErrors) {
      clearValidationErrors('uomForm');
    }

    if (id) {
      title.textContent = 'Chỉnh sửa đơn vị tính';
      form.action       = `${routeBase}/${id}`;
      method.value      = 'PUT';
      document.getElementById('uomLockVersion').value = lockVersion ?? '';
      codeEl.value      = code;
      codeEl.readOnly   = true;
      codeEl.classList.add('bg-body-secondary');
    } else {
      title.textContent = 'Thêm đơn vị tính';
      form.action       = routeStore;
      method.value      = 'POST';
      if (!preserveErrors) form.reset();
      document.getElementById('uomLockVersion').value = '';
      codeEl.value      = preserveErrors ? code : '';
      codeEl.readOnly   = false;
      codeEl.classList.remove('bg-body-secondary');
    }

    document.getElementById('uomName').value = name;
    document.getElementById('uomNote').value = note;
    document.getElementById(status == 1 ? 'uomStatusActive' : 'uomStatusInactive').checked = true;

    const modalEl = document.getElementById('uomModal');
    focusOnShown(modalEl, id ? document.getElementById('uomName') : codeEl);
    modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-uom]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editUom);
    clearValidationErrors('uomForm');
    openModal(item.id, item.code, item.name, item.note, item.status, item.lock_version);
  });

  document.getElementById('uomCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('uomCodeError').textContent = '';
  });

  async function checkUomCodeUnique(inputEl, errorId) {
    const code = inputEl.value.trim();

    inputEl.classList.remove('is-invalid');
    document.getElementById(errorId).textContent = '';
    if (!code || inputEl.readOnly) return;

    try {
      const res = await fetch(
        `{{ route('master.uom.checkCode') }}?code=${encodeURIComponent(code)}`,
        { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
      );
      if (!res.ok) return; 
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã đơn vị tính đã tồn tại.';
      }
    } catch {}
  }

  @if ($errors->any())
      @php
        $reopenPayload = [
          'id' => old('id') ?: null,
          'code' => (string) old('code', ''),
          'name' => (string) old('name', ''),
          'note' => (string) old('note', ''),
          'status' => (int) old('status', 1),
          'lock_version' => old('lock_version') ?: null,
        ];
      @endphp
      document.addEventListener('DOMContentLoaded', function () {
        const reopen = @json($reopenPayload);
        openModal(reopen.id, reopen.code, reopen.name, reopen.note, reopen.status, reopen.lock_version, true);
      });
  @endif

  document.getElementById('uomForm').addEventListener('submit', function (e) {
    const uomCodeEl = document.getElementById('uomCode');
    if (uomCodeEl.classList.contains('is-invalid')) {
      e.preventDefault();
      uomCodeEl.focus();
      return;
    }

    const nameEl = document.getElementById('uomName');
    const name   = nameEl.value.trim();

    nameEl.classList.remove('is-invalid');

    if (!name) {
      nameEl.classList.add('is-invalid');
      document.getElementById('uomNameError').textContent = 'Vui lòng nhập tên đơn vị tính.';
      e.preventDefault();
      nameEl.focus();
      return;
    }

    const btn     = document.getElementById('uomSubmitBtn');
    const spinner = document.getElementById('uomSubmitSpinner');
    const label   = document.getElementById('uomSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('uomModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('uomSubmitBtn');
    const spinner = document.getElementById('uomSubmitSpinner');
    const label   = document.getElementById('uomSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush
