@extends('layouts.app')

@section('title', 'Đơn vị tính')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item">Quản lý</li>
  <li class="breadcrumb-item active">Đơn vị tính</li>
@endsection

@section('content')


  {{-- HEADER --}}
  <x-ui.page-header>
    <x-slot:actions>
      @can('uom.create')
      <button type="button" class="btn btn-primary" onclick="clearValidationErrors('uomForm'); openModal()">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
        Thêm mới
      </button>
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  {{-- BẢNG DANH SÁCH --}}
  <div class="card">
    <x-ui.inline-filter title="Đơn vị tính" :action="route('master.uom.index')" :fields="['search', 'status']">
      <div class="input-group wms-filter-search">
        <span class="input-group-text">
          <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
        </span>
        <input type="text" class="form-control" name="search" maxlength="200"
               value="{{ request('search') }}" placeholder="Tìm theo mã hoặc tên đơn vị tính">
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
            @forelse ($uoms as $index => $uom)
              @php
                $uomPayload = [
                    'id' => $uom->id,
                    'code' => $uom->code,
                    'name' => $uom->name,
                    'note' => $uom->note ?? '',
                    'status' => $uom->status->value,
                ];
              @endphp
              <tr>
                <td class="text-center text-body-secondary">
                  {{ ($uoms->currentPage() - 1) * $uoms->perPage() + $index + 1 }}
                </td>
                <td><x-ui.code :value="$uom->code" /></td>
                <td class="fw-medium">{{ $uom->name ?? '—' }}</td>
                <td class="small" title="{{ $uom->note }}">
                  {{ truncate_text($uom->note) }}
                </td>
                <td class="text-center">
                  <x-ui.status-badge :status="$uom->status" />
                </td>
                <td class="text-center">
                  <x-ui.row-actions>
                    @can('uom.edit')
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-edit-uom='@json($uomPayload)'
                            title="Chỉnh sửa" aria-label="Chỉnh sửa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-pencil') }}"></use></svg>
                    </button>
                    @endcan
                    @can('uom.delete')
                    <button type="button" class="btn btn-sm btn-outline-danger"
                            data-delete-trigger
                            data-delete-id="{{ $uom->id }}"
                            data-delete-name="{{ $uom->name }}"
                            title="Xóa" aria-label="Xóa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
                    </button>
                    @endcan
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="6" icon="cil-storage" text="Chưa có đơn vị tính nào" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$uoms" label="đơn vị tính" />
  </div>

  {{-- ===== MODAL TẠO / SỬA ===== --}}
  <div class="modal fade" id="uomModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form id="uomForm" method="POST">
          @csrf
          <input type="hidden" name="_method" id="formMethod" value="POST">
          <input type="hidden" name="id" id="uomFormId" value="{{ old('id') }}">

          <div class="modal-header">
            <h5 class="modal-title" id="uomModalLabel">Thêm đơn vị tính</h5>
            <button type="button" class="btn-close" data-coreui-dismiss="modal"></button>
          </div>

          <div class="modal-body">
            <x-ui.form-errors />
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
                        rows="2" maxlength="500"></textarea>
              @error('note')
                  <div class="invalid-feedback">{{ $message }}</div>
              @enderror
          </div>

            <div>
              <label class="form-label fw-medium">Trạng thái</label>
              <div class="d-flex gap-3">
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="uomStatusActive" value="1" checked>
                  <label class="form-check-label text-success" for="uomStatusActive">Hoạt động</label>
                </div>
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="uomStatusInactive" value="0">
                  <label class="form-check-label text-secondary" for="uomStatusInactive">Ngưng hoạt động</label>
                </div>
              </div>
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
            <button type="submit" id="uomSubmitBtn" class="btn btn-primary">
              <span id="uomSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
              <svg id="uomSubmitIcon" class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
              <span id="uomSubmitLabel">Lưu</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  {{-- ===== MODAL XÁC NHẬN XÓA ===== --}}
  <x-ui.delete-modal noun="đơn vị tính" :base="url('master/uom')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.uom.store') }}';
  const routeBase  = '{{ url('master/uom') }}';

  function openModal(id = null, code = '', name = '', note = '', status = 1) {
    const modal  = new coreui.Modal(document.getElementById('uomModal'));
    const form   = document.getElementById('uomForm');
    const title  = document.getElementById('uomModalLabel');
    const method = document.getElementById('formMethod');
    const codeEl = document.getElementById('uomCode');

    setModalFormId('uomFormId', id);
    document.getElementById('uomName').value = name;
    document.getElementById('uomNote').value = note;
    document.getElementById(status == 1 ? 'uomStatusActive' : 'uomStatusInactive').checked = true;


    if (id) {
      title.textContent = 'Chỉnh sửa đơn vị tính';
      form.action       = `${routeBase}/${id}`;
      method.value      = 'PUT';
      codeEl.value      = code;
      codeEl.readOnly   = true;
      codeEl.classList.add('bg-body-secondary');
    } else {
      title.textContent = 'Thêm đơn vị tính';
      form.action       = routeStore;
      method.value      = 'POST';
      form.reset();
      codeEl.value      = '';
      codeEl.readOnly   = false;
      codeEl.classList.remove('bg-body-secondary');
      document.getElementById('uomStatusActive').checked = true;
    }

    const modalEl = document.getElementById('uomModal');
    focusOnShown(modalEl, id ? document.getElementById('uomName') : codeEl);
    modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-uom]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editUom);
    clearValidationErrors('uomForm');
    openModal(item.id, item.code, item.name, item.note, item.status);
  });


  document.getElementById('uomCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('uomCodeError').textContent = '';
  });

  // ===== code.unique (AJAX, dùng lúc blur ở ô Mã) =====
  // Không check khi field đang readonly (đang Sửa -> mã bị khoá, luôn là mã
  // hiện tại của chính nó nên không thể trùng) hoặc khi để trống (hệ thống sẽ
  // tự sinh mã, không cần kiểm tra).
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
      if (!res.ok) return; // lỗi mạng/server: để backend chặn thật lúc submit
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã đơn vị tính đã tồn tại.';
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

    // ===== CHẶN SUBMIT LIÊN TỤC =====
    const btn     = document.getElementById('uomSubmitBtn');
    const spinner = document.getElementById('uomSubmitSpinner');
    const icon    = document.getElementById('uomSubmitIcon');
    const label   = document.getElementById('uomSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    icon.classList.add('d-none');
    label.textContent = 'Đang lưu...';
  });

  // Reset khi đóng modal (để lần mở sau vẫn hoạt động)
  document.getElementById('uomModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('uomSubmitBtn');
    const spinner = document.getElementById('uomSubmitSpinner');
    const icon    = document.getElementById('uomSubmitIcon');
    const label   = document.getElementById('uomSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    icon.classList.remove('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush
