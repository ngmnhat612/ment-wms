@extends('layouts.app')

@section('title', 'Vị trí kho')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item">Đối tác & Kho</li>
  <li class="breadcrumb-item active">Vị trí kho</li>
@endsection

@section('content')


  {{-- HEADER --}}
  <div class="d-flex justify-content-end mb-4">
    @can('location.create')
    <button class="btn btn-primary" onclick="clearValidationErrors('locationForm'); openModal()">
      <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
      Thêm vị trí
    </button>
    @endcan
  </div>

      <div class="card">
        <div class="card-header d-flex align-items-center gap-2">
          <span class="fw-semibold flex-shrink-0">Vị trí kho</span>
          <form method="GET" action="{{ route('master.location.index') }}"
                class="d-flex gap-2 flex-wrap align-items-center flex-grow-1 justify-content-end">

            <div class="input-group" style="min-width:220px;flex:2">
              <span class="input-group-text">
                <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
              </span>
              <input type="text" class="form-control" name="search" maxlength="200"
                     value="{{ request('search') }}" placeholder="Tìm theo mã hoặc tên vị trí kho">
            </div>
            <select class="form-select" name="status" style="min-width:130px;flex:1" onchange="this.form.submit()">
              <option value="">Trạng thái</option>
              @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
                <option value="{{ $val }}" {{ request('status') === (string) $val ? 'selected' : '' }}>
                  {{ $label }}
                </option>
              @endforeach
            </select>

            <x-ui.filter-button :fields="['search', 'status']" :reset-url="route('master.location.index')" />
          </form>
        </div>

        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th class="text-center" style="width:4%">#</th>
                  <x-ui.sort-th col="code" label="Mã" style="width:8%" />
                  <x-ui.sort-th col="name" label="Tên" />
                  <th style="width:15%">Vị trí cha</th>
                  <th style="width:20%">Ghi chú</th>
                  <th class="text-center" style="width:8%">Trạng thái</th>
                  <th class="text-center" style="width:8%">Thao tác</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($locations as $index => $loc)
                  <tr>
                    <td class="text-center text-body-secondary">
                      {{ ($locations->currentPage() - 1) * $locations->perPage() + $index + 1 }}
                    </td>
                    <td>
                      <code class="text-primary fw-medium">{{ $loc->code }}</code>
                    </td>
                    <td class="fw-medium">{{ $loc->name }}</td>
                    <td>
                      @if ($loc->parent)
                        <div class="fw-medium">{{ $loc->parent->name }}</div>
                        <div class="small text-body-secondary font-monospace">{{ $loc->parent->code }}</div>
                      @else
                        <span class="text-body-secondary small">Gốc</span>
                      @endif
                    </td>
                    <td class="small" title="{{ $loc->note }}">
                    {{ truncate_text($loc->note) }}
                    </td>
                    <td class="text-center">
                      <x-ui.status-badge :status="$loc->status" />
                    </td>
                    <td class="text-center">
                      @can('location.edit')
                      <button class="btn btn-sm btn-outline-primary me-1"
                              onclick="clearValidationErrors('locationForm'); openModal(
                                {{ $loc->id }},
                                {{ $loc->parent_id ?? 'null' }},
                                {{ $loc->warehouse_id ?? 'null' }},
                                '{{ addslashes($loc->code) }}',
                                '{{ addslashes($loc->name) }}',
                                {{ $loc->type->value }},
                                {{ $loc->status->value }},
                                '{{ addslashes($loc->note ?? '') }}'
                              )"
                              title="Chỉnh sửa">
                        <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-pencil') }}"></use></svg>
                      </button>
                      @endcan
                      @can('location.delete')
                      <button class="btn btn-sm btn-outline-danger"
                              onclick="confirmDelete({{ $loc->id }}, '{{ addslashes($loc->name) }}')"
                              title="Xóa">
                        <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
                      </button>
                      @endcan
                    </td>
                  </tr>
                @empty
                  <tr>
                    <td colspan="7" class="text-center text-body-secondary py-5">
                      <svg class="icon icon-3xl d-block mx-auto mb-2 opacity-25">
                        <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-storage') }}"></use>
                      </svg>
                      Chưa có vị trí nào
                    </td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </div>

        <x-ui.pagination :paginator="$locations" label="vị trí" />
      </div>

  {{-- ===== MODAL TẠO / SỬA ===== --}}
  <div class="modal fade" id="locationModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form id="locationForm" method="POST">
          @csrf
          <input type="hidden" name="_method" id="formMethod" value="POST">
          <input type="hidden" name="id" id="locFormId" value="{{ old('id') }}">
          <input type="hidden" name="warehouse_id" id="lWarehouseId" value="{{ $warehouses->first()?->id }}">
          <input type="hidden" name="type" id="lType" value="1">

          <div class="modal-header">
            <h5 class="modal-title" id="locationModalLabel">Thêm vị trí kho</h5>
            <button type="button" class="btn-close" data-coreui-dismiss="modal"></button>
          </div>

          <div class="modal-body">
            <x-ui.form-errors />

            {{-- Vị trí cha --}}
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

            {{-- Mã + Tên --}}
            <div class="mb-3">
              <label class="form-label fw-medium">Mã</label>
              <input type="text"
                    class="form-control text-uppercase {{ $errors->has('code') ? 'is-invalid' : '' }}"
                    id="lCode" name="code"
                    value="{{ old('code') }}"
                    placeholder="Tự động" maxlength="20" style="letter-spacing:1px"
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

            {{-- Ghi chú --}}
            <div class="mb-3">
              <label class="form-label fw-medium">Ghi chú</label>
              <textarea class="form-control" id="lNote" name="note"
                        rows="2" maxlength="500">{{ old('note') }}</textarea>
            </div>

            {{-- Trạng thái --}}
            <div class="mb-3">
              <label class="form-label fw-medium">Trạng thái</label>
              <div class="d-flex gap-3">
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="lStatusActive" value="1" checked>
                  <label class="form-check-label text-success" for="lStatusActive">Hoạt động</label>
                </div>
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="lStatusInactive" value="0">
                  <label class="form-check-label text-secondary" for="lStatusInactive">Ngưng hoạt động</label>
                </div>
              </div>
            </div>

          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
            <button type="submit" id="locSubmitBtn" class="btn btn-primary">
              <span id="locSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
              <svg id="locSubmitIcon" class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
              <span id="locSubmitLabel">Lưu</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  {{-- ===== MODAL XÁC NHẬN XÓA ===== --}}
  <x-ui.delete-modal noun="vị trí" :base="url('master/location')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.location.store') }}';
  const routeBase  = '{{ url('master/location') }}';

  const typeHints = {
    1: 'Vị trí thực - có thể chứa hàng hóa thực tế.',
    2: 'Vị trí ảo - dùng làm điểm neo cho kho, không chứa hàng trực tiếp.',
  };

  function openModal(id = null, parentId = null, warehouseId = null, code = '', name = '', type = 1, status = 1, note = '') {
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
      codeEl.value       = code;
      codeEl.readOnly    = true;
      codeEl.classList.add('bg-body-secondary');
    } else {
      title.textContent  = 'Thêm vị trí kho';
      form.action        = routeStore;
      method.value       = 'POST';
      form.reset();
      codeEl.value       = '';
      codeEl.readOnly    = false;
      codeEl.classList.remove('bg-body-secondary');
      document.getElementById('lStatusActive').checked = true;
    }

    modal.show();
    setTimeout(() => (id ? document.getElementById('lName') : codeEl).focus(), 300);
  }


  // Auto viết hoa mã
  document.getElementById('lCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('lCodeError').textContent = '';
  });

  // ===== code.unique (AJAX, dùng lúc blur ở ô Mã) =====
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
      if (!res.ok) return; // lỗi mạng/server: để backend chặn thật lúc submit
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

    // ===== CHẶN SUBMIT LIÊN TỤC =====
    const btn     = document.getElementById('locSubmitBtn');
    const spinner = document.getElementById('locSubmitSpinner');
    const icon    = document.getElementById('locSubmitIcon');
    const label   = document.getElementById('locSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    icon.classList.add('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('locationModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('locSubmitBtn');
    const spinner = document.getElementById('locSubmitSpinner');
    const icon    = document.getElementById('locSubmitIcon');
    const label   = document.getElementById('locSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    icon.classList.remove('d-none');
    label.textContent = 'Lưu';
  });

  @if ($errors->any())
    // Bọc trong DOMContentLoaded để đảm bảo resources/js/crud-modal-helpers.js
    // (build qua Vite dạng module, luôn chạy sau khi HTML parse xong) đã sẵn sàng
    // trước khi openModal() gọi setModalFormId().
    document.addEventListener('DOMContentLoaded', function () {
      openModal(
      //   null, null, null,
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

  // ===== TREE HELPERS =====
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
