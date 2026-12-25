@extends('layouts.app')

@section('title', 'Bộ phận')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item">Quản lý</li>
  <li class="breadcrumb-item active">Bộ phận</li>
@endsection

@section('content')


  {{-- HEADER --}}
  <x-ui.page-header>
    <x-slot:actions>
      @can('department.create')
      <button type="button" class="btn btn-primary" onclick="clearValidationErrors('departmentForm'); openModal()">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
        Thêm mới
      </button>
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  {{-- BẢNG DANH SÁCH --}}
  <div class="card">
    <x-ui.inline-filter title="Bộ phận" :action="route('master.department.index')" :fields="['search', 'status']">
      <div class="input-group wms-filter-search">
        <span class="input-group-text">
          <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
        </span>
        <input type="text" class="form-control" name="search" maxlength="200"
               value="{{ request('search') }}" placeholder="Tìm theo mã hoặc tên bộ phận">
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
              <th class="col-xl">Ghi chú</th>
              <th class="text-center col-status">Trạng thái</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($departments as $index => $department)
              @php
                $depPayload = [
                    'id' => $department->id,
                    'code' => $department->code,
                    'name' => $department->name,
                    'note' => $department->note ?? '',
                    'status' => $department->status->value,
                ];
              @endphp
              <tr>
                <td class="text-center text-body-secondary">
                  {{ ($departments->currentPage() - 1) * $departments->perPage() + $index + 1 }}
                </td>
                <td><x-ui.code :value="$department->code" /></td>
                <td class="fw-medium">{{ $department->name ?? '—' }}</td>
                <td class="small" title="{{ $department->note }}">
                  {{ truncate_text($department->note) }}
                </td>
                <td class="text-center">
                  <x-ui.status-badge :status="$department->status" />
                </td>
                <td class="text-center">
                  <x-ui.row-actions>
                    @can('department.edit')
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-edit-department='@json($depPayload)'
                            title="Chỉnh sửa" aria-label="Chỉnh sửa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-pencil') }}"></use></svg>
                    </button>
                    @endcan
                    @can('department.delete')
                    <button type="button" class="btn btn-sm btn-outline-danger"
                            data-delete-trigger
                            data-delete-id="{{ $department->id }}"
                            data-delete-name="{{ $department->name }}"
                            title="Xóa" aria-label="Xóa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
                    </button>
                    @endcan
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="6" icon="cil-storage" text="Chưa có bộ phận nào" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$departments" label="bộ phận" />
  </div>

  {{-- ===== MODAL TẠO / SỬA ===== --}}
  <div class="modal fade" id="departmentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form id="departmentForm" method="POST">
          @csrf
          <input type="hidden" name="_method" id="formMethod" value="POST">
          <input type="hidden" name="id" id="depFormId" value="{{ old('id') }}">

          <div class="modal-header">
            <h5 class="modal-title" id="departmentModalLabel">Thêm bộ phận</h5>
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

            <div>
              <label class="form-label fw-medium">Trạng thái</label>
              <div class="d-flex gap-3">
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="dStatusActive" value="1" checked>
                  <label class="form-check-label text-success" for="dStatusActive">Hoạt động</label>
                </div>
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="dStatusInactive" value="0">
                  <label class="form-check-label text-secondary" for="dStatusInactive">Ngưng hoạt động</label>
                </div>
              </div>
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
            <button type="submit" id="dSubmitBtn" class="btn btn-primary">
              <span id="dSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
              <svg id="dSubmitIcon" class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
              <span id="dSubmitLabel">Lưu</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  {{-- ===== MODAL XÁC NHẬN XÓA ===== --}}
  <x-ui.delete-modal noun="bộ phận" :base="url('master/department')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.department.store') }}';
  const routeBase  = '{{ url('master/department') }}';

  function openModal(id = null, code = '', name = '', note = '', status = 1) {
      const modal   = new coreui.Modal(document.getElementById('departmentModal'));
      const form    = document.getElementById('departmentForm');
      const title   = document.getElementById('departmentModalLabel');
      const method  = document.getElementById('formMethod');
      const codeEl  = document.getElementById('dCode');

      setModalFormId('depFormId', id);
      document.getElementById('dName').value = name;
      document.getElementById('dNote').value = note;
      document.getElementById(status == 1 ? 'dStatusActive' : 'dStatusInactive').checked = true;

      if (id) {
          title.textContent    = 'Chỉnh sửa bộ phận';
          form.action          = `${routeBase}/${id}`;
          method.value         = 'PUT';
          codeEl.value         = code;
          codeEl.readOnly      = true;
          codeEl.classList.add('bg-body-secondary');
      } else {
          title.textContent    = 'Thêm bộ phận';
          form.action          = routeStore;
          method.value         = 'POST';
          form.reset();
          codeEl.value         = '';
          codeEl.readOnly      = false;
          codeEl.classList.remove('bg-body-secondary');
          document.getElementById('dStatusActive').checked = true;
      }

      const modalEl = document.getElementById('departmentModal');
      focusOnShown(modalEl, id ? document.getElementById('dName') : codeEl);
      modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-department]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editDepartment);
    clearValidationErrors('departmentForm');
    openModal(item.id, item.code, item.name, item.note, item.status);
  });


  document.getElementById('dCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('dCodeError').textContent = '';
  });

  // ===== code.unique (AJAX, dùng lúc blur ở ô Mã) =====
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
      if (!res.ok) return; // lỗi mạng/server: để backend chặn thật lúc submit
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã bộ phận đã tồn tại.';
      }
    } catch {}
  }

  @if ($errors->any())
    // Bọc trong DOMContentLoaded để đảm bảo resources/js/crud-modal-helpers.js
    // (build qua Vite dạng module, luôn chạy sau khi HTML parse xong) đã sẵn sàng
    // trước khi openModal() gọi setModalFormId().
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

    // ===== CHẶN SUBMIT LIÊN TỤC =====
    const btn     = document.getElementById('dSubmitBtn');
    const spinner = document.getElementById('dSubmitSpinner');
    const icon    = document.getElementById('dSubmitIcon');
    const label   = document.getElementById('dSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    icon.classList.add('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('departmentModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('dSubmitBtn');
    const spinner = document.getElementById('dSubmitSpinner');
    const icon    = document.getElementById('dSubmitIcon');
    const label   = document.getElementById('dSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    icon.classList.remove('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush
