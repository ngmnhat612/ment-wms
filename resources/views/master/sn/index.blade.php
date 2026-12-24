@extends('layouts.app')

@section('title', 'Dự án')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item active">Dự án</li>
@endsection

@section('content')


  {{-- HEADER --}}
  <div class="d-flex justify-content-end mb-4">
    @can('project.create')
    <button class="btn btn-primary" onclick="clearValidationErrors('snForm'); openModal()">
      <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
      Thêm mới
    </button>
    @endcan
  </div>

  {{-- BẢNG DANH SÁCH --}}
  <div class="card">
    <div class="card-header d-flex align-items-center gap-2">
      <span class="fw-semibold flex-shrink-0">Dự án</span>
      <form method="GET" action="{{ route('master.sn.index') }}"
            class="d-flex gap-2 flex-wrap align-items-center flex-grow-1 justify-content-end">
        <div class="input-group" style="min-width:260px;flex:2">
          <span class="input-group-text">
            <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
          </span>
          <input type="text" class="form-control" name="search" maxlength="200"
                 value="{{ request('search') }}" placeholder="Tìm theo mã hoặc tên dự án">
        </div>

        <select class="form-select" name="status" style="min-width:150px;flex:1" onchange="this.form.submit()">
          <option value="">Trạng thái</option>
          @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
            <option value="{{ $val }}" {{ request('status') === (string) $val ? 'selected' : '' }}>
              {{ $label }}
            </option>
          @endforeach
        </select>

        <x-ui.filter-button :fields="['search', 'status']" :reset-url="route('master.sn.index')" />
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
              <th style="width:32%">Ghi chú</th>
              <th class="text-center" style="width:8%">Trạng thái</th>
              <th class="text-center" style="width:10%">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($sns as $index => $sn)
              <tr>
                <td class="text-center text-body-secondary">
                  {{ ($sns->currentPage() - 1) * $sns->perPage() + $index + 1 }}
                </td>
                <td>
                  <code class="text-primary fw-medium">{{ $sn->code ?? '-' }}</code>
                </td>
                <td class="fw-medium">{{ $sn->name ?? '-' }}</td>
                <td class="small" title="{{ $sn->note }}">
                {{ truncate_text($sn->note) }}
                </td>
                <td class="text-center">
                  <x-ui.status-badge :status="$sn->status" />
                </td>
                <td class="text-center">
                  @can('project.edit')
                  <button class="btn btn-sm btn-outline-primary me-1"
                    onclick="clearValidationErrors('snForm'); openModal(
                      {{ $sn->id }},
                      '{{ addslashes($sn->code) }}',
                      '{{ addslashes($sn->name) }}',
                      '{{ addslashes($sn->note ?? '') }}',
                      {{ $sn->status->value }}
                    )"
                          title="Chỉnh sửa">
                    <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-pencil') }}"></use></svg>
                  </button>
                  @endcan
                  <a href="{{ route('master.sn.show', $sn) }}"
                     class="btn btn-sm btn-outline-primary me-1"
                     title="Xem chi tiết">
                    <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-list-rich') }}"></use></svg>
                  </a>
                  @can('project.delete')
                  <button class="btn btn-sm btn-outline-danger"
                          onclick="confirmDelete({{ $sn->id }}, '{{ addslashes($sn->name) }}')"
                          title="Xóa">
                    <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
                  </button>
                  @endcan
                </td>
              </tr>
            @empty
              <tr>
                <td colspan="6" class="text-center text-body-secondary py-5">
                  <svg class="icon icon-3xl d-block mx-auto mb-2 opacity-25">
                    <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-storage') }}"></use>
                  </svg>
                  Chưa có dự án nào
                </td>
              </tr>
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
                    placeholder="TỰ ĐỘNG" maxlength="20"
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

      modal.show();
      setTimeout(() => (id ? document.getElementById('sName') : codeEl).focus(), 300);
  }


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