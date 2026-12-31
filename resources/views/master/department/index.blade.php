@extends('layouts.app')

@section('title', 'Bộ phận')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item">Quản lý</li>
  <li class="breadcrumb-item active">Bộ phận</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('department.create')
        <x-ui.button variant="add" onclick="clearValidationErrors('departmentForm'); openModal()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <x-ui.inline-filter :action="route('master.department.index')" :fields="['search', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm kiếm theo mã hoặc tên bộ phận" />

      <select class="form-select wms-filter-select" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>
            {{ $label }}
          </option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$departments" label="bộ phận" :nowrap-head="false">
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

      @forelse ($departments as $index => $department)
        @php
          $depPayload = [
              'id' => $department->id,
              'code' => $department->code,
              'name' => $department->name,
              'note' => $department->note ?? '',
              'status' => $department->status->value,
              'lock_version' => (int) ($department->lock_version ?? 1),
          ];
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($departments->currentPage() - 1) * $departments->perPage() + $index + 1 }}
          </th>
          <td><x-ui.code :value="$department->code" /></td>
          <td class="fw-medium">{{ $department->name ?? '-' }}</td>
          <td class="small" title="{{ $department->note }}">
            {{ truncate_text($department->note) }}
          </td>
          <td class="text-center">
            <x-ui.status-badge :status="$department->status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              @can('department.edit')
                <x-ui.row-action type="edit" :data-edit-department="json_encode($depPayload)" />
              @endcan
              @can('department.delete')
                <x-ui.row-action type="delete" :delete-id="$department->id" :delete-name="$department->name" />
              @endcan
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="6" icon="cil-storage" text="Chưa có bộ phận nào" />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.form-modal id="departmentModal" form-id="departmentForm" title="Thêm bộ phận" record-id-field="depFormId">
    <input type="hidden" name="lock_version" id="dLockVersion" value="{{ old('lock_version') }}">
    <div class="mb-3">
      <label class="form-label fw-medium">Mã</label>
      <input type="text"
            class="form-control input-code {{ $errors->has('code') ? 'is-invalid' : '' }}"
            id="dCode" name="code"
            value="{{ old('code') }}"
            placeholder="Tự động" maxlength="20"
            onblur="checkDepartmentCodeUnique(this, 'dCodeError')">
      <div class="invalid-feedback" id="dCodeError">@error('code'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">
        Tên <span class="text-danger">*</span>
      </label>
      <input type="text"
            class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
            id="dName" name="name"
            value="{{ old('name') }}"
            placeholder="Tên bộ phận" required maxlength="200"
            oninput="this.classList.remove('is-invalid')">
      <div class="invalid-feedback" id="dNameError">@error('name'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3 mt-3">
      <label class="form-label fw-medium">Ghi chú</label>
      <textarea class="form-control" id="dNote" name="note"
                rows="2" maxlength="500">{{ old('note') }}</textarea>
    </div>

    <x-ui.status-radio name="status" id-prefix="dStatus" />

    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
      <button type="submit" id="dSubmitBtn" class="btn btn-primary">
        <span id="dSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
        <span id="dSubmitLabel">Lưu</span>
      </button>
    </x-slot:footer>
  </x-ui.form-modal>

  <x-ui.delete-modal noun="bộ phận" :base="url('master/department')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.department.store') }}';
  const routeBase  = '{{ url('master/department') }}';

  function openModal(id = null, code = '', name = '', note = '', status = 1, lockVersion = null, preserveErrors = false) {
      const modal   = coreui.Modal.getOrCreateInstance(document.getElementById('departmentModal'));
      const form    = document.getElementById('departmentForm');
      const title   = document.getElementById('departmentModalLabel');
      const method  = document.getElementById('formMethod');
      const codeEl  = document.getElementById('dCode');

      setModalFormId('depFormId', id);
      if (!preserveErrors) {
          clearValidationErrors('departmentForm');
      }

      if (id) {
          title.textContent    = 'Chỉnh sửa bộ phận';
          form.action          = `${routeBase}/${id}`;
          method.value         = 'PUT';
          document.getElementById('dLockVersion').value = lockVersion ?? '';
          codeEl.value         = code;
          codeEl.readOnly      = true;
          codeEl.classList.add('bg-body-secondary');
      } else {
          title.textContent    = 'Thêm bộ phận';
          form.action          = routeStore;
          method.value         = 'POST';
          if (!preserveErrors) form.reset();
          document.getElementById('dLockVersion').value = '';
          codeEl.value         = preserveErrors ? code : '';
          codeEl.readOnly      = false;
          codeEl.classList.remove('bg-body-secondary');
      }

      document.getElementById('dName').value = name;
      document.getElementById('dNote').value = note;
      document.getElementById(status == 1 ? 'dStatusActive' : 'dStatusInactive').checked = true;

      const modalEl = document.getElementById('departmentModal');
      focusOnShown(modalEl, id ? document.getElementById('dName') : codeEl);
      modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-department]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editDepartment);
    clearValidationErrors('departmentForm');
    openModal(item.id, item.code, item.name, item.note, item.status, item.lock_version);
  });

  document.getElementById('dCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('dCodeError').textContent = '';
  });

  async function checkDepartmentCodeUnique(inputEl, errorId) {
    const code = inputEl.value.trim();

    inputEl.classList.remove('is-invalid');
    document.getElementById(errorId).textContent = '';
    if (!code || inputEl.readOnly) return;

    try {
      const res = await fetch(
        `{{ route('master.department.checkCode') }}?code=${encodeURIComponent(code)}`,
        { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
      );
      if (!res.ok) return; 
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã bộ phận đã tồn tại.';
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

  document.getElementById('departmentForm').addEventListener('submit', function (e) {
    const dCodeEl = document.getElementById('dCode');
    if (dCodeEl.classList.contains('is-invalid')) {
        e.preventDefault();
        dCodeEl.focus();
        return;
    }

    const nameEl = document.getElementById('dName');
    const name   = nameEl.value.trim();

    nameEl.classList.remove('is-invalid');

    if (!name) {
      nameEl.classList.add('is-invalid');
      document.getElementById('dNameError').textContent = 'Vui lòng nhập tên bộ phận.';
      e.preventDefault();
      nameEl.focus();
      return;
    }

    const btn     = document.getElementById('dSubmitBtn');
    const spinner = document.getElementById('dSubmitSpinner');
    const label   = document.getElementById('dSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('departmentModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('dSubmitBtn');
    const spinner = document.getElementById('dSubmitSpinner');
    const label   = document.getElementById('dSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush
