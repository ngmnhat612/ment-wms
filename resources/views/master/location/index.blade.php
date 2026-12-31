@extends('layouts.app')

@section('title', 'Vị trí kho')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item">Đối tác & Kho</li>
  <li class="breadcrumb-item active">Vị trí kho</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('location.create')
        <x-ui.button variant="add" onclick="clearValidationErrors('locationForm'); openModal()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <x-ui.inline-filter :action="route('master.location.index')" :fields="['search', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm kiếm theo mã hoặc tên vị trí kho" />
      <select class="form-select wms-filter-select-sm" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>
            {{ $label }}
          </option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$locations" label="vị trí" :nowrap-head="false">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="code" label="Mã" class="col-md" />
          <x-ui.sort-th col="name" label="Tên" />
          <x-ui.sort-th col="parent" label="Vị trí cha" class="col-lg" />
          <x-ui.sort-th col="note" label="Ghi chú" class="col-xl" />
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @forelse ($locations as $index => $loc)
        @php
          $locPayload = [
              'id' => $loc->id,
              'parent_id' => $loc->parent_id,
              'warehouse_id' => $loc->warehouse_id,
              'code' => $loc->code,
              'name' => $loc->name,
              'type' => $loc->type->value,
              'status' => $loc->status->value,
              'note' => $loc->note ?? '',
              'lock_version' => (int) ($loc->lock_version ?? 1),
          ];
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($locations->currentPage() - 1) * $locations->perPage() + $index + 1 }}
          </th>
          <td><x-ui.code :value="$loc->code" /></td>
          <td class="fw-medium">{{ $loc->name }}</td>
          <td>
            <x-ui.entity-cell :name="$loc->parent?->name" :code="$loc->parent?->code" empty="Gốc" />
          </td>
          <td class="small" title="{{ $loc->note }}">
            {{ truncate_text($loc->note) }}
          </td>
          <td class="text-center">
            <x-ui.status-badge :status="$loc->status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              @can('location.edit')
                <x-ui.row-action type="edit" :data-edit-location="json_encode($locPayload)" />
              @endcan
              @can('location.delete')
                <x-ui.row-action type="delete" :delete-id="$loc->id" :delete-name="$loc->name" />
              @endcan
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="7" icon="cil-storage" text="Chưa có vị trí nào" />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.form-modal id="locationModal" form-id="locationForm" title="Thêm vị trí kho" record-id-field="locFormId">
    <input type="hidden" name="warehouse_id" id="lWarehouseId" value="{{ $warehouses->first()?->id }}">
    <input type="hidden" name="type" id="lType" value="1">
    <input type="hidden" name="lock_version" id="lLockVersion" value="">

    <div class="mb-3">
      <label class="form-label fw-medium">Vị trí cha <span class="text-danger">*</span></label>
      <select class="form-select" id="lParentId" name="parent_id">
        @foreach ($parentOptions as $p)
          <option value="{{ $p->id }}" {{ $p->id === $defaultParentId ? 'selected' : '' }}>
            {!! str_repeat('&nbsp;&nbsp;&nbsp;&nbsp;', $p->depth ?? 0) !!}{{ ($p->depth ?? 0) > 0 ? '└─ ' : '' }}{{ $p->code }} - {{ $p->name }}
          </option>
        @endforeach
      </select>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Mã</label>
      <input type="text"
            class="form-control input-code {{ $errors->has('code') ? 'is-invalid' : '' }}"
            id="lCode" name="code"
            value="{{ old('code') }}"
            placeholder="Tự động" maxlength="20"
            onblur="checkLocationCodeUnique(this, 'lCodeError')">
      <div class="invalid-feedback" id="lCodeError">@error('code'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Tên <span class="text-danger">*</span></label>
      <input type="text"
            class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
            id="lName" name="name"
            value="{{ old('name') }}"
            placeholder="Nhập tên" required maxlength="100"
            oninput="this.classList.remove('is-invalid')">
      <div class="invalid-feedback" id="lNameError">@error('name'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Ghi chú</label>
      <textarea class="form-control" id="lNote" name="note"
                rows="2" maxlength="500">{{ old('note') }}</textarea>
    </div>

    <x-ui.status-radio name="status" id-prefix="lStatus" class="mb-3" />

    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
      <button type="submit" id="locSubmitBtn" class="btn btn-primary">
        <span id="locSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
        <span id="locSubmitLabel">Lưu</span>
      </button>
    </x-slot:footer>
  </x-ui.form-modal>

  <x-ui.delete-modal noun="vị trí" :base="url('master/location')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.location.store') }}';
  const routeBase  = '{{ url('master/location') }}';

  const typeHints = {
    1: 'Vị trí thực - có thể chứa vật tư thực tế.',
    2: 'Vị trí ảo - dùng làm điểm neo cho kho, không chứa vật tư trực tiếp.',
  };

  function openModal(id = null, parentId = null, warehouseId = null, code = '', name = '', type = 1, status = 1, note = '', lockVersion = null) {
    const modal  = new coreui.Modal(document.getElementById('locationModal'));
    const form   = document.getElementById('locationForm');
    const title  = document.getElementById('locationModalLabel');
    const method = document.getElementById('formMethod');
    const codeEl = document.getElementById('lCode');

    setModalFormId('locFormId', id);
    document.getElementById('lParentId').value    = parentId    ?? '';
    document.getElementById('lWarehouseId').value = warehouseId ?? '';
    document.getElementById('lName').value        = name;
    document.getElementById('lType').value        = type;
    document.getElementById('lNote').value        = note;
    document.getElementById(status == 1 ? 'lStatusActive' : 'lStatusInactive').checked = true;

    if (id) {
      title.textContent  = 'Chỉnh sửa vị trí kho';
      form.action        = `${routeBase}/${id}`;
      method.value       = 'PUT';
      document.getElementById('lLockVersion').value = lockVersion ?? '';
      codeEl.value       = code;
      codeEl.readOnly    = true;
      codeEl.classList.add('bg-body-secondary');
    } else {
      title.textContent  = 'Thêm vị trí kho';
      form.action        = routeStore;
      method.value       = 'POST';
      form.reset();
      document.getElementById('lLockVersion').value = '';
      codeEl.value       = '';
      codeEl.readOnly    = false;
      codeEl.classList.remove('bg-body-secondary');
      document.getElementById('lStatusActive').checked = true;
    }

    const modalEl = document.getElementById('locationModal');
    focusOnShown(modalEl, id ? document.getElementById('lName') : codeEl);
    modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-location]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editLocation);
    clearValidationErrors('locationForm');
    openModal(item.id, item.parent_id, item.warehouse_id, item.code, item.name, item.type, item.status, item.note, item.lock_version);
  });

  document.getElementById('lCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('lCodeError').textContent = '';
  });

  async function checkLocationCodeUnique(inputEl, errorId) {
    const code = inputEl.value.trim();

    inputEl.classList.remove('is-invalid');
    document.getElementById(errorId).textContent = '';
    if (!code || inputEl.readOnly) return;

    try {
      const res = await fetch(
        `{{ route('master.location.checkCode') }}?code=${encodeURIComponent(code)}`,
        { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
      );
      if (!res.ok) return; 
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã vị trí đã tồn tại.';
      }
    } catch {}
  }

  document.getElementById('locationForm').addEventListener('submit', function (e) {
    const lCodeEl = document.getElementById('lCode');
    if (lCodeEl.classList.contains('is-invalid')) {
      e.preventDefault();
      lCodeEl.focus();
      return;
    }

    const nameEl = document.getElementById('lName');
    const name   = nameEl.value.trim();

    nameEl.classList.remove('is-invalid');

    if (!name) {
      nameEl.classList.add('is-invalid');
      document.getElementById('lNameError').textContent = 'Vui lòng nhập tên vị trí.';
      e.preventDefault();
      nameEl.focus();
      return;
    }

    const btn     = document.getElementById('locSubmitBtn');
    const spinner = document.getElementById('locSubmitSpinner');
    const label   = document.getElementById('locSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('locationModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('locSubmitBtn');
    const spinner = document.getElementById('locSubmitSpinner');
    const label   = document.getElementById('locSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  });

  @if ($errors->any())

    document.addEventListener('DOMContentLoaded', function () {
      openModal(

        {{ old('id') ?: 'null' }},
        {{ old('parent_id') ?: 'null' }},
        {{ old('warehouse_id') ?: 'null' }},
        '{{ old('code') }}',
        '{{ addslashes(old('name')) }}',
        {{ old('type', 1) }},
        {{ old('status', 1) }},
        '{{ addslashes(old('note')) }}'
      );
    });
  @endif

  function treeExpandAll() {
    document.querySelectorAll('#locationTreeRoot .collapse').forEach(el => {
      coreui.Collapse.getOrCreateInstance(el, { toggle: false }).show();
    });
    document.querySelectorAll('#locationTreeRoot .tree-toggle-btn').forEach(btn => {
      btn.classList.remove('collapsed');
      btn.setAttribute('aria-expanded', 'true');
    });
  }

  function treeCollapseAll() {
    document.querySelectorAll('#locationTreeRoot .collapse').forEach(el => {
      coreui.Collapse.getOrCreateInstance(el, { toggle: false }).hide();
    });
    document.querySelectorAll('#locationTreeRoot .tree-toggle-btn').forEach(btn => {
      btn.classList.add('collapsed');
      btn.setAttribute('aria-expanded', 'false');
    });
  }
</script>
@endpush
