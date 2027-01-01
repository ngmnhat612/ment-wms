@extends('layouts.app')

@section('title', 'Danh mục vật tư')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item">Vật tư</li>
  <li class="breadcrumb-item active">Danh mục vật tư</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('category.create')
        <x-ui.button variant="add" onclick="clearValidationErrors('categoryForm'); openModal()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <x-ui.inline-filter :action="route('master.category.index')" :fields="['search', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm kiếm theo mã hoặc tên danh mục" />

      <select class="form-select wms-filter-select" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>
            {{ $label }}
          </option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$categories" label="danh mục" :nowrap-head="false">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <x-ui.sort-th col="code" label="Mã" class="col-md" />
          <x-ui.sort-th col="name" label="Tên" />
          <x-ui.sort-th col="location" label="Vị trí gợi ý" class="col-xl" />
          <x-ui.sort-th col="note" label="Ghi chú" class="col-xl" />
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @forelse ($categories as $index => $cat)
        @php
          $locText = $cat->putawayRule && $cat->putawayRule->destinationLocation
              ? '[' . $cat->putawayRule->destinationLocation->code . '] ' . $cat->putawayRule->destinationLocation->name
              : '';
          $catPayload = [
              'id' => $cat->id,
              'code' => $cat->code,
              'name' => $cat->name,
              'note' => $cat->note ?? '',
              'status' => $cat->status->value,
              'location_id' => $cat->putawayRule->location_id ?? null,
              'location_text' => $locText,
              'lock_version' => (int) ($cat->lock_version ?? 1),
          ];
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($categories->currentPage() - 1) * $categories->perPage() + $index + 1 }}
          </th>
          <td><x-ui.code :value="$cat->code" /></td>
          <td class="fw-medium">
            @if ($cat->parent)
              <span class="text-body-secondary me-1 wms-cell-sub">
                <x-ui.icon name="cil-level-down" size="sm" />
              </span>
            @endif
            {{ $cat->name ?? '-' }}
          </td>
          <td class="small">
            @if ($cat->putawayRule && $cat->putawayRule->destinationLocation)
              <code class="text-body-secondary">[{{ $cat->putawayRule->destinationLocation->code }}]</code>
              {{ $cat->putawayRule->destinationLocation->name }}
            @else
              <span class="text-body-secondary">-</span>
            @endif
          </td>
          <td class="small" title="{{ $cat->note }}">
            {{ truncate_text($cat->note) }}
          </td>
          <td class="text-center">
            <x-ui.status-badge :status="$cat->status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              @can('category.edit')
                <x-ui.row-action type="edit" :data-edit-category="json_encode($catPayload)" />
              @endcan
              @can('category.delete')
                <x-ui.row-action type="delete" :delete-id="$cat->id" :delete-name="$cat->name" />
              @endcan
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="7" icon="cil-storage" text="Chưa có danh mục nào" />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.form-modal id="categoryModal" form-id="categoryForm" title="Thêm danh mục" record-id-field="catFormId">
    <input type="hidden" name="lock_version" id="catLockVersion" value="{{ old('lock_version') }}">
    <div class="mb-3">
      <label class="form-label fw-medium">Mã</label>
      <input type="text"
            class="form-control input-code {{ $errors->has('code') ? 'is-invalid' : '' }}"
            id="catCode" name="code"
            value="{{ old('code') }}"
            placeholder="Tự động" maxlength="20"
            onblur="checkCategoryCodeUnique(this, 'catCodeError')">
      <div class="invalid-feedback" id="catCodeError">@error('code'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">
        Tên <span class="text-danger">*</span>
      </label>
      <input type="text"
            class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
            id="catName" name="name"
            value="{{ old('name') }}"
            placeholder="Nhập tên" required maxlength="200"
            oninput="this.classList.remove('is-invalid')">
      <div class="invalid-feedback" id="catNameError">@error('name'){{ $message }}@enderror</div>
    </div>

    <div class="mb-3">
      <label class="form-label fw-medium">Gợi ý vị trí</label>
      <input type="text"
            class="form-control {{ $errors->has('location_id') ? 'is-invalid' : '' }}"
            id="catLocationText"
            placeholder="Nhập hoặc chọn"
            list="catLocationDatalist" autocomplete="off"
            oninput="resolveCategoryLocation()" onblur="resolveCategoryLocation()">
      <datalist id="catLocationDatalist">
        @foreach ($locations as $loc)
          <option value="[{{ $loc->code }}] {{ $loc->name }}"></option>
        @endforeach
      </datalist>
      <input type="hidden" id="catLocation" name="location_id" value="{{ old('location_id') }}">
      <div class="invalid-feedback" id="catLocationError">@error('location_id'){{ $message }}@enderror</div>
      <div class="form-text">Vị trí đích gợi ý áp dụng cho toàn bộ vật tư thuộc danh mục này (nếu vật tư chưa gán riêng).</div>
    </div>

    <div class="mb-3 mt-3">
      <label class="form-label fw-medium">Ghi chú</label>
      <textarea class="form-control" id="catDesc" name="note"
                rows="2" maxlength="500">{{ old('note') }}</textarea>
    </div>

    <x-ui.status-radio name="status" id-prefix="catStatus" />

    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
      <button type="submit" id="catSubmitBtn" class="btn btn-primary">
        <span id="catSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
        <span id="catSubmitLabel">Lưu</span>
      </button>
    </x-slot:footer>
  </x-ui.form-modal>

  <x-ui.delete-modal noun="danh mục" :base="url('master/category')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.category.store') }}';
  const routeBase  = '{{ url('master/category') }}';

  const catLocations = @json($locations->map(fn($l) => ['id' => $l->id, 'code' => $l->code, 'name' => $l->name]));

  function openModal(id = null, code = '', name = '', desc = '', status = 1, locationId = null, locationText = '', lockVersion = null, preserveErrors = false) {
      const modal   = coreui.Modal.getOrCreateInstance(document.getElementById('categoryModal'));
      const form    = document.getElementById('categoryForm');
      const title   = document.getElementById('categoryModalLabel');
      const method  = document.getElementById('formMethod');
      const codeEl  = document.getElementById('catCode');

      setModalFormId('catFormId', id);
      if (!preserveErrors) {
          clearValidationErrors('categoryForm');
      }

      if (id) {
          title.textContent    = 'Chỉnh sửa danh mục';
          form.action          = `${routeBase}/${id}`;
          method.value         = 'PUT';
          document.getElementById('catLockVersion').value = lockVersion ?? '';
          codeEl.value         = code;
          codeEl.readOnly      = true;
          codeEl.classList.add('bg-body-secondary');
      } else {
          title.textContent    = 'Thêm danh mục';
          form.action          = routeStore;
          method.value         = 'POST';
          if (!preserveErrors) form.reset();
          document.getElementById('catLockVersion').value = '';
          codeEl.value         = preserveErrors ? code : '';
          codeEl.readOnly      = false;
          codeEl.classList.remove('bg-body-secondary');
      }

      document.getElementById('catName').value = name;
      document.getElementById('catDesc').value = desc;
      document.getElementById(status == 1 ? 'catStatusActive' : 'catStatusInactive').checked = true;
      document.getElementById('catLocationText').value = locationText ?? '';
      document.getElementById('catLocation').value      = locationId ?? '';

      const modalEl = document.getElementById('categoryModal');
      focusOnShown(modalEl, id ? document.getElementById('catName') : codeEl);
      modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-category]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editCategory);
    clearValidationErrors('categoryForm');
    openModal(item.id, item.code, item.name, item.note, item.status, item.location_id, item.location_text, item.lock_version);
  });

  function resolveCategoryLocation() {
    const text  = document.getElementById('catLocationText').value.trim();
    const el    = document.getElementById('catLocationText');
    const hid   = document.getElementById('catLocation');
    const err   = document.getElementById('catLocationError');
    const match = catLocations.find(l => `[${l.code}] ${l.name}` === text);

    if (match) {
      hid.value = match.id;
      el.classList.remove('is-invalid');
      err.textContent = '';
    } else {
      hid.value = '';
      if (text) {
        el.classList.add('is-invalid');
        err.textContent = 'Vị trí không tồn tại trong hệ thống.';
      } else {
        el.classList.remove('is-invalid');
        err.textContent = '';
      }
    }
  }

  document.getElementById('catCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('catCodeError').textContent = '';
  });

  async function checkCategoryCodeUnique(inputEl, errorId) {
    const code = inputEl.value.trim();

    inputEl.classList.remove('is-invalid');
    document.getElementById(errorId).textContent = '';
    if (!code || inputEl.readOnly) return;

    try {
      const res = await fetch(
        `{{ route('master.category.checkCode') }}?code=${encodeURIComponent(code)}`,
        { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
      );
      if (!res.ok) return; 
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã danh mục đã tồn tại.';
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
        'location_id' => old('location_id') ?: null,
        'lock_version' => old('lock_version') ?: null,
      ];
    @endphp
    document.addEventListener('DOMContentLoaded', function () {
      const reopen = @json($reopenPayload);
      const oldLocationMatch = catLocations.find(l => l.id == reopen.location_id);
      openModal(
        reopen.id,
        reopen.code,
        reopen.name,
        reopen.note,
        reopen.status,
        reopen.location_id,
        oldLocationMatch ? `[${oldLocationMatch.code}] ${oldLocationMatch.name}` : '',
        reopen.lock_version,
        true
      );
    });
  @endif

  document.getElementById('categoryForm').addEventListener('submit', function (e) {
    const codeEl = document.getElementById('catCode');

    if (codeEl.classList.contains('is-invalid')) {
        e.preventDefault();
        codeEl.focus();
        return;
    }

    const nameEl = document.getElementById('catName');
    const name   = nameEl.value.trim();

    nameEl.classList.remove('is-invalid');

    if (!name) {
      nameEl.classList.add('is-invalid');
      document.getElementById('catNameError').textContent = 'Vui lòng nhập tên danh mục.';
      e.preventDefault();
      nameEl.focus();
      return;
    }

    const locationText = document.getElementById('catLocationText').value.trim();
    const locationId    = document.getElementById('catLocation').value;
    if (locationText && !locationId) {
      document.getElementById('catLocationText').classList.add('is-invalid');
      document.getElementById('catLocationError').textContent = 'Vị trí không tồn tại trong hệ thống.';
      e.preventDefault();
      document.getElementById('catLocationText').focus();
      return;
    }

    const btn     = document.getElementById('catSubmitBtn');
    const spinner = document.getElementById('catSubmitSpinner');
    const label   = document.getElementById('catSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('categoryModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('catSubmitBtn');
    const spinner = document.getElementById('catSubmitSpinner');
    const label   = document.getElementById('catSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush
