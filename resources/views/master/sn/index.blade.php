@extends('layouts.app')

@section('title', 'Dự án')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item active">Dự án</li>
@endsection

@section('content')


  {{-- HEADER --}}
  <x-ui.page-header>
    <x-slot:actions>
      @can('project.create')
      <button type="button" class="btn btn-primary" onclick="clearValidationErrors('snForm'); openModal()">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
        Thêm mới
      </button>
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  {{-- BẢNG DANH SÁCH --}}
  <div class="card">
    <x-ui.inline-filter title="Dự án" :action="route('master.sn.index')" :fields="['search', 'status']">
      <div class="input-group wms-filter-search">
        <span class="input-group-text">
          <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
        </span>
        <input type="text" class="form-control" name="search" maxlength="200"
               value="{{ request('search') }}" placeholder="Tìm theo mã hoặc tên dự án">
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
              <th class="text-center col-actions-lg">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($sns as $index => $sn)
              @php
                $snPayload = [
                    'id' => $sn->id,
                    'code' => $sn->code,
                    'name' => $sn->name,
                    'note' => $sn->note ?? '',
                    'status' => $sn->status->value,
                ];
              @endphp
              <tr>
                <td class="text-center text-body-secondary">
                  {{ ($sns->currentPage() - 1) * $sns->perPage() + $index + 1 }}
                </td>
                <td><x-ui.code :value="$sn->code" :href="route('master.sn.show', $sn)" /></td>
                <td class="fw-medium">{{ $sn->name ?? '—' }}</td>
                <td class="small" title="{{ $sn->note }}">
                  {{ truncate_text($sn->note) }}
                </td>
                <td class="text-center">
                  <x-ui.status-badge :status="$sn->status" />
                </td>
                <td class="text-center">
                  <x-ui.row-actions>
                    @can('project.edit')
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-edit-sn='@json($snPayload)'
                            title="Chỉnh sửa" aria-label="Chỉnh sửa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-pencil') }}"></use></svg>
                    </button>
                    @endcan
                    <a href="{{ route('master.sn.show', $sn) }}"
                       class="btn btn-sm btn-outline-primary"
                       title="Xem chi tiết" aria-label="Xem chi tiết">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list-rich') }}"></use></svg>
                    </a>
                    @can('project.delete')
                    <button type="button" class="btn btn-sm btn-outline-danger"
                            data-delete-trigger
                            data-delete-id="{{ $sn->id }}"
                            data-delete-name="{{ $sn->name }}"
                            title="Xóa" aria-label="Xóa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
                    </button>
                    @endcan
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="6" icon="cil-storage" text="Chưa có dự án nào" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$sns" label="dự án" />
  </div>

  {{-- ===== MODAL TẠO / SỬA ===== --}}
  <div class="modal fade" id="snModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form id="snForm" method="POST">
          @csrf
          <input type="hidden" name="_method" id="formMethod" value="POST">
          <input type="hidden" name="id" id="snFormId" value="{{ old('id') }}">

          <div class="modal-header">
            <h5 class="modal-title" id="snModalLabel">Thêm dự án</h5>
            <button type="button" class="btn-close" data-coreui-dismiss="modal"></button>
          </div>

          <div class="modal-body">
            <x-ui.form-errors />
            <div class="mb-3">
              <label class="form-label fw-medium">
                Mã
              </label>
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
  <x-ui.delete-modal noun="dự án" :base="url('master/sn')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.sn.store') }}';
  const routeBase  = '{{ url('master/sn') }}';

  function openModal(id = null, code = '', name = '', note = '', status = 1) {
      const modal   = new coreui.Modal(document.getElementById('snModal'));
      const form    = document.getElementById('snForm');
      const title   = document.getElementById('snModalLabel');
      const method  = document.getElementById('formMethod');
      const codeEl  = document.getElementById('sCode');

      setModalFormId('snFormId', id);
      document.getElementById('sName').value = name;
      document.getElementById('sNote').value = note;
      document.getElementById(status == 1 ? 'sStatusActive' : 'sStatusInactive').checked = true;

      if (id) {
          title.textContent    = 'Chỉnh sửa dự án';
          form.action          = `${routeBase}/${id}`;
          method.value         = 'PUT';
          codeEl.value         = code;
          codeEl.readOnly      = true;
          codeEl.classList.add('bg-body-secondary');
      } else {
          title.textContent    = 'Thêm dự án';
          form.action          = routeStore;
          method.value         = 'POST';
          form.reset();
          codeEl.value         = '';
          codeEl.readOnly      = false;
          codeEl.classList.remove('bg-body-secondary');
          document.getElementById('sStatusActive').checked = true;
      }

      const modalEl = document.getElementById('snModal');
      focusOnShown(modalEl, id ? document.getElementById('sName') : codeEl);
      modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-sn]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editSn);
    clearValidationErrors('snForm');
    openModal(item.id, item.code, item.name, item.note, item.status);
  });


  document.getElementById('sCode').addEventListener('input', function () {
    sanitizeSnCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('sCodeError').textContent = '';
  });

  // ===== code.unique (AJAX, dùng lúc blur ở ô Mã) =====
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
      if (!res.ok) return; // lỗi mạng/server: để backend chặn thật lúc submit
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã dự án đã tồn tại.';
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

  document.getElementById('snModal').addEventListener('hidden.coreui.modal', function () {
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