@extends('layouts.app')

@section('title', 'Thương hiệu')

@section('breadcrumb')
  <li class="breadcrumb-item">Admin</li>
  <li class="breadcrumb-item active">Thương hiệu</li>
@endsection

@section('content')


  {{-- HEADER --}}
  <div class="d-flex justify-content-end mb-4">
    @can('brand.create')
    <button class="btn btn-primary" onclick="openModal()">
      <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
      Thêm mới
    </button>
    @endcan
  </div>

  {{-- BẢNG DANH SÁCH --}}
  <div class="card">
    <div class="card-header d-flex align-items-center gap-2">
      <span class="fw-semibold flex-shrink-0">Thương hiệu</span>
      <form method="GET" action="{{ route('master.brand.index') }}"
            class="d-flex gap-2 flex-wrap align-items-center flex-grow-1 justify-content-end">
        <div class="input-group" style="min-width:260px;flex:2">
          <span class="input-group-text">
            <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
          </span>
          <input type="text" class="form-control" name="search" maxlength="200"
                 value="{{ request('search') }}" placeholder="Tìm theo mã hoặc tên thương hiệu">
        </div>

        <select class="form-select" name="status" style="min-width:150px;flex:1" onchange="this.form.submit()">
          <option value="">Trạng thái</option>
          @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
            <option value="{{ $val }}" {{ request('status') === (string) $val ? 'selected' : '' }}>
              {{ $label }}
            </option>
          @endforeach
        </select>

        <x-ui.filter-button :fields="['search', 'status']" :reset-url="route('master.brand.index')" />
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
              <th class="text-center" style="width:8%">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($brands as $index => $brand)
              <tr>
                <td class="text-center text-body-secondary">
                  {{ ($brands->currentPage() - 1) * $brands->perPage() + $index + 1 }}
                </td>
                <td>
                  <code class="text-primary fw-medium">{{ $brand->code ?? '-' }}</code>
                </td>
                <td class="fw-medium">{{ $brand->name ?? '-' }}</td>
                <td class="small" title="{{ $brand->note }}">
                {{ truncate_text($brand->note) }}
                </td>
                <td class="text-center">
                  <x-ui.status-badge :status="$brand->status" />
                </td>
                <td class="text-center">
                  @can('brand.edit')
                  <button class="btn btn-sm btn-outline-primary me-1"
                    onclick="openModal(
                      {{ $brand->id }},
                      '{{ addslashes($brand->code) }}',
                      '{{ addslashes($brand->name) }}',
                      '{{ addslashes($brand->note ?? '') }}',
                      {{ $brand->status->value }}
                    )"
                          title="Chỉnh sửa">
                    <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-pencil') }}"></use></svg>
                  </button>
                  @endcan
                  @can('brand.delete')
                  <button class="btn btn-sm btn-outline-danger"
                          onclick="confirmDelete({{ $brand->id }}, '{{ addslashes($brand->name) }}')"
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
                  Chưa có thương hiệu nào
                </td>
              </tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$brands" label="thương hiệu" />
  </div>

  {{-- ===== MODAL TẠO / SỬA ===== --}}
  <div class="modal fade" id="brandModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form id="brandForm" method="POST">
          @csrf
          <input type="hidden" name="_method" id="formMethod" value="POST">
          <input type="hidden" name="id" id="brandFormId" value="{{ old('id') }}">

          <div class="modal-header">
            <h5 class="modal-title" id="brandModalLabel">Thêm thương hiệu</h5>
            <button type="button" class="btn-close" data-coreui-dismiss="modal"></button>
          </div>

          <div class="modal-body">
            <x-ui.form-errors />
            <div class="mb-3">
              <label class="form-label fw-medium">
                Mã
              </label>
              <input type="text"
                    class="form-control text-uppercase {{ $errors->has('code') ? 'is-invalid' : '' }}"
                    id="bCode" name="code"
                    value="{{ old('code') }}"
                    placeholder="Tự động" maxlength="20" style="letter-spacing:1px"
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

            <div>
              <label class="form-label fw-medium">Trạng thái</label>
              <div class="d-flex gap-3">
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="bStatusActive" value="1" checked>
                  <label class="form-check-label text-success" for="bStatusActive">Hoạt động</label>
                </div>
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="bStatusInactive" value="0">
                  <label class="form-check-label text-secondary" for="bStatusInactive">Ngưng hoạt động</label>
                </div>
              </div>
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
            <button type="submit" id="bSubmitBtn" class="btn btn-primary">
              <span id="bSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
              <svg id="bSubmitIcon" class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
              <span id="bSubmitLabel">Lưu</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  {{-- ===== MODAL XÁC NHẬN XÓA ===== --}}
  <x-ui.delete-modal noun="thương hiệu" :base="url('master/brand')" />

@endsection

@push('scripts')
<script>
  const routeStore = '{{ route('master.brand.store') }}';
  const routeBase  = '{{ url('master/brand') }}';

  function openModal(id = null, code = '', name = '', note = '', status = 1) {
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
          codeEl.value         = code;
          codeEl.readOnly      = true;
          codeEl.classList.add('bg-body-secondary');
      } else {
          title.textContent    = 'Thêm thương hiệu';
          form.action          = routeStore;
          method.value         = 'POST';
          form.reset();
          codeEl.value         = '';
          codeEl.readOnly      = false;
          codeEl.classList.remove('bg-body-secondary');
          document.getElementById('bStatusActive').checked = true;
      }

      modal.show();
      setTimeout(() => (id ? document.getElementById('bName') : codeEl).focus(), 300);
  }


  document.getElementById('bCode').addEventListener('input', function () {
    sanitizeCodeInput(this);
    this.classList.remove('is-invalid');
    document.getElementById('bCodeError').textContent = '';
  });

  // ===== code.unique (AJAX, dùng lúc blur ở ô Mã) =====
  // Không check khi field đang readonly (đang Sửa -> mã bị khoá, luôn là mã
  // hiện tại của chính nó nên không thể trùng) hoặc khi để trống (hệ thống sẽ
  // tự sinh mã, không cần kiểm tra).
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
      if (!res.ok) return; // lỗi mạng/server: để backend chặn thật lúc submit
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã thương hiệu đã tồn tại.';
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

    // ===== CHẶN SUBMIT LIÊN TỤC =====
    const btn     = document.getElementById('bSubmitBtn');
    const spinner = document.getElementById('bSubmitSpinner');
    const icon    = document.getElementById('bSubmitIcon');
    const label   = document.getElementById('bSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    icon.classList.add('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('brandModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('bSubmitBtn');
    const spinner = document.getElementById('bSubmitSpinner');
    const icon    = document.getElementById('bSubmitIcon');
    const label   = document.getElementById('bSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    icon.classList.remove('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush
