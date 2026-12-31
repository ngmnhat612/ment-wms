@extends('layouts.app')

@section('title', 'Thương hiệu')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item active">Thương hiệu</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('brand.create')
        <x-ui.button variant="add" onclick="openModal()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <x-ui.inline-filter title="Thương hiệu" :action="route('master.brand.index')" :fields="['search', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm theo mã hoặc tên thương hiệu" />

      <select class="form-select wms-filter-select" name="status" onchange="this.form.submit()">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>
            {{ $label }}
          </option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$brands" label="thương hiệu" :nowrap-head="false">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="code" label="Mã" class="col-md" />
          <x-ui.sort-th col="name" label="Tên" />
          <th class="col-xl">Ghi chú</th>
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @forelse ($brands as $index => $brand)
        @php
          $brandPayload = [
              'id' => $brand->id,
              'code' => $brand->code,
              'name' => $brand->name,
              'note' => $brand->note ?? '',
              'status' => $brand->status->value,
              'lock_version' => (int) ($brand->lock_version ?? 1),
          ];
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($brands->currentPage() - 1) * $brands->perPage() + $index + 1 }}
          </th>
          <td><x-ui.code :value="$brand->code" /></td>
          <td class="fw-medium">{{ $brand->name ?? '-' }}</td>
          <td class="small" title="{{ $brand->note }}">
            {{ truncate_text($brand->note) }}
          </td>
          <td class="text-center">
            <x-ui.status-badge :status="$brand->status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              @can('brand.edit')
                <x-ui.row-action type="edit" :data-edit-brand="json_encode($brandPayload)" />
              @endcan
              @can('brand.delete')
                <x-ui.row-action type="delete" :delete-id="$brand->id" :delete-name="$brand->name" />
              @endcan
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="6" icon="cil-storage" text="Chưa có thương hiệu nào" />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.form-modal id="brandModal" form-id="brandForm" title="Thêm thương hiệu" record-id-field="brandFormId">
    <input type="hidden" name="lock_version" id="bLockVersion" value="">
    <div class="mb-3">
      <label class="form-label fw-medium">Mã</label>
      <input type="text"
            class="form-control input-code {{ $errors->has('code') ? 'is-invalid' : '' }}"
            id="bCode" name="code"
            value="{{ old('code') }}"
            placeholder="Tự động" maxlength="20"
            onblur="checkBrandCodeUnique(this, 'bCodeError')">
      <div class="invalid-feedback" id="bCodeError">@error('code'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">
        Tên <span class="text-danger">*</span>
      </label>
      <input type="text"
            class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
            id="bName" name="name"
            value="{{ old('name') }}"
            placeholder="Nhập tên" required maxlength="200"
            oninput="this.classList.remove('is-invalid')">
      <div class="invalid-feedback" id="bNameError">@error('name'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3 mt-3">
      <label class="form-label fw-medium">Ghi chú</label>
      <textarea class="form-control" id="bNote" name="note"
                rows="2" maxlength="500">{{ old('note') }}</textarea>
    </div>

    <x-ui.status-radio name="status" id-prefix="bStatus" />

    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
      <button type="submit" id="bSubmitBtn" class="btn btn-primary">
        <span id="bSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
        <span id="bSubmitLabel">Lưu</span>
      </button>
    </x-slot:footer>
  </x-ui.form-modal>

  <x-ui.delete-modal noun="thương hiệu" :base="url('master/brand')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.brand.store') }}';
  const routeBase  = '{{ url('master/brand') }}';

  function openModal(id = null, code = '', name = '', note = '', status = 1, lockVersion = null) {
      const modal   = new coreui.Modal(document.getElementById('brandModal'));
      const form    = document.getElementById('brandForm');
      const title   = document.getElementById('brandModalLabel');
      const method  = document.getElementById('formMethod');
      const codeEl  = document.getElementById('bCode');

      clearValidationErrors('brandForm');
      setModalFormId('brandFormId', id);
      document.getElementById('bName').value = name;
      document.getElementById('bNote').value = note;
      document.getElementById(status == 1 ? 'bStatusActive' : 'bStatusInactive').checked = true;

      if (id) {
          title.textContent    = 'Chỉnh sửa thương hiệu';
          form.action          = `${routeBase}/${id}`;
          method.value         = 'PUT';
          document.getElementById('bLockVersion').value = lockVersion ?? '';
          codeEl.value         = code;
          codeEl.readOnly      = true;
          codeEl.classList.add('bg-body-secondary');
      } else {
          title.textContent    = 'Thêm thương hiệu';
          form.action          = routeStore;
          method.value         = 'POST';
          form.reset();
          document.getElementById('bLockVersion').value = '';
          codeEl.value         = '';
          codeEl.readOnly      = false;
          codeEl.classList.remove('bg-body-secondary');
          document.getElementById('bStatusActive').checked = true;
      }

      const modalEl = document.getElementById('brandModal');
      focusOnShown(modalEl, id ? document.getElementById('bName') : codeEl);
      modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-brand]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editBrand);
    openModal(item.id, item.code, item.name, item.note, item.status, item.lock_version);
  });

  document.getElementById('bCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('bCodeError').textContent = '';
  });

  async function checkBrandCodeUnique(inputEl, errorId) {
    const code = inputEl.value.trim();

    inputEl.classList.remove('is-invalid');
    document.getElementById(errorId).textContent = '';
    if (!code || inputEl.readOnly) return;

    try {
      const res = await fetch(
        `{{ route('master.brand.checkCode') }}?code=${encodeURIComponent(code)}`,
        { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
      );
      if (!res.ok) return; 
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã thương hiệu đã tồn tại.';
      }
    } catch {}
  }

  @if ($errors->any())

    document.addEventListener('DOMContentLoaded', function () {
      openModal(
        {{ old('id') ?: 'null' }},
        '{{ old("code") }}',
        '{{ addslashes(old("name")) }}',
        '{{ addslashes(old("note")) }}',
        {{ old("status", 1) }}
      );
    });
  @endif

  document.getElementById('brandForm').addEventListener('submit', function (e) {
    const bCodeEl = document.getElementById('bCode');
    if (bCodeEl.classList.contains('is-invalid')) {
      e.preventDefault();
      bCodeEl.focus();
      return;
    }

    const nameEl = document.getElementById('bName');
    const name   = nameEl.value.trim();

    nameEl.classList.remove('is-invalid');

    if (!name) {
      nameEl.classList.add('is-invalid');
      document.getElementById('bNameError').textContent = 'Vui lòng nhập tên thương hiệu.';
      e.preventDefault();
      nameEl.focus();
      return;
    }

    const btn     = document.getElementById('bSubmitBtn');
    const spinner = document.getElementById('bSubmitSpinner');
    const label   = document.getElementById('bSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('brandModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('bSubmitBtn');
    const spinner = document.getElementById('bSubmitSpinner');
    const label   = document.getElementById('bSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush
