@extends('layouts.app')

@section('title', 'Dự án')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item active">Dự án</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('project.create')
        <x-ui.button variant="add" onclick="clearValidationErrors('snForm'); openModal()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <x-ui.inline-filter :action="route('master.sn.index')" :fields="['search', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm kiếm theo mã hoặc tên dự án" />

      <select class="form-select wms-filter-select" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>
            {{ $label }}
          </option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$sns" label="dự án" :nowrap-head="false">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="code" label="Mã" class="col-md" />
          <x-ui.sort-th col="name" label="Tên" />
          <x-ui.sort-th col="note" label="Ghi chú" class="col-xl" />
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions-lg">Thao tác</th>
        </tr>
      </x-slot:head>

      @forelse ($sns as $index => $sn)
        @php
          $snPayload = [
              'id' => $sn->id,
              'code' => $sn->code,
              'name' => $sn->name,
              'note' => $sn->note ?? '',
              'status' => $sn->status->value,
              'lock_version' => (int) ($sn->lock_version ?? 1),
          ];
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($sns->currentPage() - 1) * $sns->perPage() + $index + 1 }}
          </th>
          <td><x-ui.code :value="$sn->code" :href="route('master.sn.show', $sn)" /></td>
          <td class="fw-medium">{{ $sn->name ?? '-' }}</td>
          <td class="small" title="{{ $sn->note }}">
            {{ truncate_text($sn->note) }}
          </td>
          <td class="text-center">
            <x-ui.status-badge :status="$sn->status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              @can('project.edit')
                <x-ui.row-action type="edit" :data-edit-sn="json_encode($snPayload)" />
              @endcan
              <x-ui.row-action type="detail" :href="route('master.sn.show', $sn)" />
              @can('project.delete')
                <x-ui.row-action type="delete" :delete-id="$sn->id" :delete-name="$sn->name" />
              @endcan
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="6" icon="cil-storage" text="Chưa có dự án nào" />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.form-modal id="snModal" form-id="snForm" title="Thêm dự án" record-id-field="snFormId">
    <input type="hidden" name="lock_version" id="sLockVersion" value="{{ old('lock_version') }}">
    <div class="mb-3">
      <label class="form-label fw-medium">Mã</label>
      <input type="text"
            class="form-control {{ $errors->has('code') ? 'is-invalid' : '' }}"
            id="sCode" name="code"
            value="{{ old('code') }}"
            placeholder="Tự động" maxlength="20"
            onblur="checkSnCodeUnique(this, 'sCodeError')">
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
            placeholder="Tên dự án" required maxlength="200"
            oninput="this.classList.remove('is-invalid')">
      <div class="invalid-feedback" id="sNameError">@error('name'){{ $message }}@enderror</div>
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

  <x-ui.delete-modal noun="dự án" :base="url('master/sn')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.sn.store') }}';
  const routeBase  = '{{ url('master/sn') }}';

  function openModal(id = null, code = '', name = '', note = '', status = 1, lockVersion = null, preserveErrors = false) {
      const modal   = coreui.Modal.getOrCreateInstance(document.getElementById('snModal'));
      const form    = document.getElementById('snForm');
      const title   = document.getElementById('snModalLabel');
      const method  = document.getElementById('formMethod');
      const codeEl  = document.getElementById('sCode');

      setModalFormId('snFormId', id);
      if (!preserveErrors) {
          clearValidationErrors('snForm');
      }

      if (id) {
          title.textContent    = 'Chỉnh sửa dự án';
          form.action          = `${routeBase}/${id}`;
          method.value         = 'PUT';
          document.getElementById('sLockVersion').value = lockVersion ?? '';
          codeEl.value         = code;
          codeEl.readOnly      = true;
          codeEl.classList.add('bg-body-secondary');
      } else {
          title.textContent    = 'Thêm dự án';
          form.action          = routeStore;
          method.value         = 'POST';
          if (!preserveErrors) form.reset();
          document.getElementById('sLockVersion').value = '';
          codeEl.value         = preserveErrors ? code : '';
          codeEl.readOnly      = false;
          codeEl.classList.remove('bg-body-secondary');
      }

      document.getElementById('sName').value = name;
      document.getElementById('sNote').value = note;
      document.getElementById(status == 1 ? 'sStatusActive' : 'sStatusInactive').checked = true;

      const modalEl = document.getElementById('snModal');
      focusOnShown(modalEl, id ? document.getElementById('sName') : codeEl);
      modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-sn]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editSn);
    clearValidationErrors('snForm');
    openModal(item.id, item.code, item.name, item.note, item.status, item.lock_version);
  });

  document.getElementById('sCode').addEventListener('input', function () {
    sanitizeSnCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('sCodeError').textContent = '';
  });

  async function checkSnCodeUnique(inputEl, errorId) {
    const code = inputEl.value.trim();

    inputEl.classList.remove('is-invalid');
    document.getElementById(errorId).textContent = '';
    if (!code || inputEl.readOnly) return;

    try {
      const res = await fetch(
        `{{ route('master.sn.checkCode') }}?code=${encodeURIComponent(code)}`,
        { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
      );
      if (!res.ok) return; 
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã dự án đã tồn tại.';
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

  document.getElementById('snForm').addEventListener('submit', function (e) {
    const sCodeEl = document.getElementById('sCode');
    if (sCodeEl.classList.contains('is-invalid')) {
      e.preventDefault();
      sCodeEl.focus();
      return;
    }

    const nameEl = document.getElementById('sName');
    const name   = nameEl.value.trim();

    nameEl.classList.remove('is-invalid');

    if (!name) {
      nameEl.classList.add('is-invalid');
      document.getElementById('sNameError').textContent = 'Vui lòng nhập tên dự án.';
      e.preventDefault();
      nameEl.focus();
      return;
    }

    const btn     = document.getElementById('sSubmitBtn');
    const spinner = document.getElementById('sSubmitSpinner');
    const label   = document.getElementById('sSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('snModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('sSubmitBtn');
    const spinner = document.getElementById('sSubmitSpinner');
    const label   = document.getElementById('sSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush