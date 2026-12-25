@extends('layouts.app')

@section('title', 'Gán Min - Max')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item">Vật tư</li>
  <li class="breadcrumb-item active">Gán Min - Max</li>
@endsection

@section('content')


  {{-- HEADER --}}
  <x-ui.page-header>
    <x-slot:actions>
      @can('reorder_rule.create')
      <button type="button" class="btn btn-primary" onclick="openModal()">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
        Thêm mới
      </button>
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  {{-- BẢNG DANH SÁCH --}}
  <div class="card">
    <x-ui.inline-filter title="Gán Min - Max" :action="route('master.reorder-rule.index')" :fields="['search', 'status']">
      <div class="input-group wms-filter-search">
        <span class="input-group-text">
          <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
        </span>
        <input type="text" class="form-control" name="search" maxlength="200"
               value="{{ request('search') }}" placeholder="Tìm theo mã hoặc tên vật tư">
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
              <x-ui.sort-th col="code" label="Mã MenT" class="col-md" />
              <x-ui.sort-th col="product_name" label="Tên vật tư" />
              <x-ui.sort-th col="min_qty" label="Min" class="text-end col-sm" />
              <x-ui.sort-th col="max_qty" label="Max" class="text-end col-sm" />
              <th class="col-lg">Người phụ trách</th>
              <th class="col-lg">Ghi chú</th>
              <th class="text-center col-status">Trạng thái</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($rules as $index => $rule)
              @php
                $rulePayload = [
                    'id' => $rule->id,
                    'product_id' => $rule->product_id,
                    'employee_id' => $rule->employee_id,
                    'min_qty' => $rule->min_qty,
                    'max_qty' => $rule->max_qty,
                    'note' => $rule->note ?? '',
                    'status' => $rule->status->value,
                ];
              @endphp
              <tr>
                <td class="text-center text-body-secondary">
                  {{ ($rules->currentPage() - 1) * $rules->perPage() + $index + 1 }}
                </td>
                <td><x-ui.code :value="$rule->product->code ?? null" /></td>
                <td class="fw-medium">{{ $rule->product->name ?? '—' }}</td>
                <td class="text-end">{{ format_qty($rule->min_qty) }}</td>
                <td class="text-end">{{ format_qty($rule->max_qty) }}</td>
                <td>
                  @if ($rule->employee)
                    <div class="fw-medium">{{ $rule->employee->name }}</div>
                    <div class="small text-body-secondary font-monospace">{{ $rule->employee->code }}</div>
                  @else
                    <span class="text-body-secondary small">—</span>
                  @endif
                </td>
                <td class="small" title="{{ $rule->note }}">
                  {{ truncate_text($rule->note) }}
                </td>
                <td class="text-center">
                  <x-ui.status-badge :status="$rule->status" />
                </td>
                <td class="text-center">
                  <x-ui.row-actions>
                    @can('reorder_rule.edit')
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-edit-reorder='@json($rulePayload)'
                            title="Chỉnh sửa" aria-label="Chỉnh sửa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-pencil') }}"></use></svg>
                    </button>
                    @endcan
                    @can('reorder_rule.delete')
                    <button type="button" class="btn btn-sm btn-outline-danger"
                            data-delete-trigger
                            data-delete-id="{{ $rule->id }}"
                            data-delete-name="{{ $rule->product->name ?? '' }}"
                            title="Xóa" aria-label="Xóa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
                    </button>
                    @endcan
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="9" icon="cil-storage" text="Chưa có quy tắc nào" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$rules" label="quy tắc" />
  </div>

  {{-- ===== MODAL TẠO / SỬA ===== --}}
  <div class="modal fade" id="ruleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content">
        <form id="ruleForm" method="POST">
          @csrf
          <input type="hidden" name="_method" id="formMethod" value="POST">
          <input type="hidden" name="id" id="rId" value="{{ old('id') }}">

          {{-- warehouse_id luôn là kho mặc định, ẩn không hiển thị --}}
          <input type="hidden" name="warehouse_id" value="{{ $defaultWarehouse?->id }}">

          <div class="modal-header">
            <h5 class="modal-title" id="ruleModalLabel">Thêm quy tắc tái đặt hàng</h5>
            <button type="button" class="btn-close" data-coreui-dismiss="modal"></button>
          </div>

          <div class="modal-body">
            <x-ui.form-errors />

            <div class="mb-3">
                <label class="form-label fw-medium">Vật tư <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="rProductText"
                        placeholder="Nhập hoặc chọn"
                        list="productDatalist" autocomplete="off">
                    {{-- Datalist render sẵn (chỉ active) — JS sẽ ghi đè nội dung
                        động qua refreshDatalists() mỗi khi mở modal, thêm đúng 1
                        option Ngưng hoạt động nếu đó là giá trị hiện tại của rule --}}
                    <datalist id="productDatalist">
                        @foreach ($products as $p)
                            <option value="{{ $p->code }} - {{ $p->name }}"></option>
                        @endforeach
                    </datalist>
                    <input type="hidden" id="rProduct" name="product_id"
                        value="{{ old('product_id') }}">
                    <div class="invalid-feedback" id="rProductError"></div>
                @error('product_id')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="row g-3 mb-3">
              <div class="col-6">
                <label class="form-label fw-medium">Min <span class="text-danger">*</span></label>
                <input type="text" inputmode="numeric" pattern="[0-9]*"
                        class="form-control {{ $errors->has('min_qty') ? 'is-invalid' : '' }}"
                        id="rMinQty" name="min_qty"
                        onkeydown="blockInvalidNumberKeys(event)"
                        onpaste="blockInvalidNumberPaste(event)"
                        oninput="sanitizeNumberInput(this)"
                        data-max="99999999"
                        value="{{ old('min_qty', 0) }}">
                <div class="invalid-feedback" id="rMinQtyError"></div>
                @error('min_qty')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                </div>
                <div class="col-6">
                <label class="form-label fw-medium">Max <span class="text-danger">*</span></label>
                <input type="text" inputmode="numeric" pattern="[0-9]*"
                        class="form-control {{ $errors->has('max_qty') ? 'is-invalid' : '' }}"
                        id="rMaxQty" name="max_qty"
                        onkeydown="blockInvalidNumberKeys(event)"
                        onpaste="blockInvalidNumberPaste(event)"
                        oninput="sanitizeNumberInput(this)"
                        data-max="99999999"
                        value="{{ old('max_qty', 0) }}">
                <div class="invalid-feedback" id="rMaxQtyError"></div>
                @error('max_qty')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-medium">Người phụ trách <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="rEmployeeText"
                        placeholder="Nhập hoặc chọn"
                        list="employeeDatalist" autocomplete="off">
                    {{-- Datalist render sẵn (chỉ active) — JS sẽ ghi đè nội dung
                        động qua refreshDatalists() mỗi khi mở modal --}}
                    <datalist id="employeeDatalist">
                        @foreach ($employees as $emp)
                            <option value="{{ $emp->name }} ({{ $emp->code }})"></option>
                        @endforeach
                    </datalist>
                    <input type="hidden" id="rEmployee" name="employee_id"
                        value="{{ old('employee_id') }}">
                    <div class="invalid-feedback" id="rEmployeeError"></div>
                @error('employee_id')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-3">
              <label class="form-label fw-medium">Ghi chú</label>
              <textarea class="form-control {{ $errors->has('note') ? 'is-invalid' : '' }}"
                        id="rNote" name="note"
                        rows="2" maxlength="500">{{ old('note') }}</textarea>
              @error('note')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>

            <div>
              <label class="form-label fw-medium">Trạng thái</label>
              <div class="d-flex gap-3">
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="rStatusActive" value="1" checked>
                  <label class="form-check-label text-success" for="rStatusActive">Hoạt động</label>
                </div>
                <div class="form-check">
                  <input class="form-check-input" type="radio" name="status"
                         id="rStatusInactive" value="0">
                  <label class="form-check-label text-secondary" for="rStatusInactive">Ngưng hoạt động</label>
                </div>
              </div>
            </div>

          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
            <button type="submit" id="rSubmitBtn" class="btn btn-primary" {{ $defaultWarehouse ? '' : 'disabled' }}>
              <span id="rSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status"></span>
              <svg id="rSubmitIcon" class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-save') }}"></use></svg>
              <span id="rSubmitLabel">Lưu</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>

  {{-- ===== MODAL XÁC NHẬN XÓA ===== --}}
  <x-ui.delete-modal noun="quy tắc của" :base="url('master/reorder-rule')" />

@endsection

@php
  // Tính trước dữ liệu JS cho datalist "Chỉnh sửa" (active + inactive) ở đây,
  // vì @json() trải trên 1 dòng dài với toán tử ?-> lồng trong closure khiến
  // Blade's directive parser (paren-counter, không phải tokenizer PHP thật)
  // bị lệch khi đếm ngoặc và báo lỗi "Unclosed '[' does not match ')'".
  $allProductsJs = $allProducts->map(function ($p) {
      return [
          'id'       => $p->id,
          'code'     => $p->code,
          'name'     => $p->name,
          'inactive' => $p->status?->value !== \App\Enums\ActiveStatus::Active->value,
      ];
  });

  $allEmployeesJs = $allEmployees->map(function ($e) {
      return [
          'id'       => $e->id,
          'code'     => $e->code,
          'name'     => $e->name,
          'inactive' => $e->status?->value !== \App\Enums\ActiveStatus::Active->value,
      ];
  });
@endphp

@push('scripts')
<script>
  const routeIndex = '{{ route('master.reorder-rule.index') }}';
  const routeStore = '{{ route('master.reorder-rule.store') }}';
  const routeBase  = '{{ url('master/reorder-rule') }}';

  // Danh sách gốc — chỉ active. Đây là những gì được phép chọn khi TẠO MỚI,
  // và cũng là nền cho danh sách được phép chọn khi CHỈNH SỬA.
  const products  = @json($products->map(fn($p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name]));
  const employees = @json($employees->map(fn($e) => ['id' => $e->id, 'code' => $e->code, 'name' => $e->name]));

  // Danh sách đầy đủ (kể cả Ngưng hoạt động) — CHỈ dùng để tra cứu tên/mã của
  // 1 item cụ thể (item đang được gán sẵn cho rule khi mở form Chỉnh sửa).
  // Không dùng để hiển thị toàn bộ lựa chọn, để tránh cho phép gán MỚI một
  // vật tư/người phụ trách khác đang Ngưng hoạt động.
  const allProducts  = @json($allProductsJs);
  const allEmployees = @json($allEmployeesJs);

  const hasServerErrors = {{ $errors->any() ? 'true' : 'false' }};

  // ID của vật tư / người phụ trách hiện đang gán cho rule đang mở (nếu đang
  // Ngưng hoạt động) — item DUY NHẤT được phép giữ nguyên trong lựa chọn dù
  // đã Ngưng hoạt động. Reset về null mỗi khi mở modal.
  let currentInactiveProductId  = null;
  let currentInactiveEmployeeId = null;

  function productLabel(p, inactive = false) {
    const base = `${p.code} - ${p.name}`;
    return inactive ? `${base} (Ngưng hoạt động)` : base;
  }

  function employeeLabel(e, inactive = false) {
    const base = `${e.name} (${e.code})`;
    return inactive ? `${base} - Ngưng hoạt động` : base;
  }

  // Pool được phép CHỌN cho vật tư: active-only, cộng thêm đúng 1 item đang
  // Ngưng hoạt động nếu đó là item hiện tại của rule (để không mất lựa chọn
  // đang có sẵn khi mở form Chỉnh sửa).
  function allowedProductPool() {
    if (currentInactiveProductId == null) return products;
    const extra = allProducts.find(p => p.id == currentInactiveProductId);
    return extra ? [...products, extra] : products;
  }

  function allowedEmployeePool() {
    if (currentInactiveEmployeeId == null) return employees;
    const extra = allEmployees.find(e => e.id == currentInactiveEmployeeId);
    return extra ? [...employees, extra] : employees;
  }

  function resolveProduct(strict = false) {
    const text  = document.getElementById('rProductText').value.trim();
    const el    = document.getElementById('rProductText');
    const hid   = document.getElementById('rProduct');
    const err   = document.getElementById('rProductError');
    const pool  = allowedProductPool();
    const match = pool.find(p => {
      const inactive = p.id == currentInactiveProductId;
      return productLabel(p, inactive) === text;
    });

    if (match) {
      hid.value = match.id;
      if (strict) {
        el.classList.remove('is-invalid');
        err.textContent = '';
      }
    } else {
      hid.value = '';
      if (strict) {
        el.classList.add('is-invalid');
        err.textContent = text ? 'Vật tư không tồn tại trong hệ thống.' : 'Vui lòng chọn vật tư.';
      }
    }
  }

  function resolveEmployee(strict = false) {
    const text  = document.getElementById('rEmployeeText').value.trim();
    const el    = document.getElementById('rEmployeeText');
    const hid   = document.getElementById('rEmployee');
    const err   = document.getElementById('rEmployeeError');
    const pool  = allowedEmployeePool();
    const match = pool.find(e => {
      const inactive = e.id == currentInactiveEmployeeId;
      return employeeLabel(e, inactive) === text;
    });

    if (match) {
      hid.value = match.id;
      if (strict) {
        el.classList.remove('is-invalid');
        err.textContent = '';
      }
    } else {
      hid.value = '';
      if (strict) {
        el.classList.add('is-invalid');
        err.textContent = text ? 'Người phụ trách không tồn tại.' : 'Vui lòng chọn người phụ trách.';
      }
    }
  }

  function clearValidation() {
    document.querySelectorAll('#ruleForm .is-invalid').forEach(el => {
      el.classList.remove('is-invalid');
    });
    document.getElementById('rProductError').textContent  = '';
    document.getElementById('rEmployeeError').textContent = '';
    document.getElementById('rMinQtyError').textContent   = '';
    document.getElementById('rMaxQtyError').textContent   = '';
  }

  // Cập nhật lại nội dung datalist theo pool được phép chọn hiện tại — chạy
  // lại mỗi khi mở modal, vì "item inactive được phép" thay đổi theo rule.
  function refreshDatalists() {
    const prodDatalist = document.getElementById('productDatalist');
    prodDatalist.innerHTML = allowedProductPool().map(p => {
      const inactive = p.id == currentInactiveProductId;
      const opt = document.createElement('option');
      opt.value = productLabel(p, inactive);
      return opt.outerHTML;
    }).join('');

    const empDatalist = document.getElementById('employeeDatalist');
    empDatalist.innerHTML = allowedEmployeePool().map(e => {
      const inactive = e.id == currentInactiveEmployeeId;
      const opt = document.createElement('option');
      opt.value = employeeLabel(e, inactive);
      return opt.outerHTML;
    }).join('');
  }

  document.getElementById('rProductText').addEventListener('input', function () {
    this.classList.remove('is-invalid');
    document.getElementById('rProductError').textContent = '';
    resolveProduct(false);
  });

  document.getElementById('rEmployeeText').addEventListener('input', function () {
    this.classList.remove('is-invalid');
    document.getElementById('rEmployeeError').textContent = '';
    resolveEmployee(false);
  });

  // ─── Validate Min/Max khi TẠO MỚI: chỉ cần 1 trong 2 ô có giá trị khác 0
  // là được lưu. Báo lỗi CHỈ khi submit và CẢ HAI ô cùng bằng 0 (mặc định);
  // nhập lại bất kỳ ô nào (Min hoặc Max) đều xoá lỗi ở cả 2 ô ngay lập tức.
  function clearMinMaxValidation() {
    document.getElementById('rMinQty').classList.remove('is-invalid');
    document.getElementById('rMaxQty').classList.remove('is-invalid');
    document.getElementById('rMinQtyError').textContent = '';
    document.getElementById('rMaxQtyError').textContent = '';
  }

  document.getElementById('rMinQty').addEventListener('input', clearMinMaxValidation);
  document.getElementById('rMaxQty').addEventListener('input', clearMinMaxValidation);

  function openModal(id = null, productId = null, employeeId = null,
                minQty = 0, maxQty = 0, note = '', status = 1) {
    const modal  = new coreui.Modal(document.getElementById('ruleModal'));
    const form   = document.getElementById('ruleForm');
    const title  = document.getElementById('ruleModalLabel');
    const method = document.getElementById('formMethod');

    clearValidation();

    document.getElementById('rId').value = id ?? '';

    // Xác định vật tư/người phụ trách hiện tại của rule có đang Ngưng hoạt
    // động không — nếu có, đây là item DUY NHẤT được "mở khoá" tạm thời để
    // vẫn hiển thị đúng, các item inactive khác vẫn không được chọn.
    const isProductInactive  = productId != null && !products.some(p => p.id == productId);
    const isEmployeeInactive = employeeId != null && !employees.some(e => e.id == employeeId);
    currentInactiveProductId  = isProductInactive  ? productId  : null;
    currentInactiveEmployeeId = isEmployeeInactive ? employeeId : null;

    refreshDatalists();

    if (id) {
      title.textContent = 'Chỉnh sửa quy tắc';
      form.action       = `${routeBase}/${id}`;
      method.value      = 'PUT';
      document.getElementById('rProductText').setAttribute('disabled', true);
    } else {
      title.textContent = 'Thêm quy tắc';
      form.action       = routeStore;
      method.value      = 'POST';
      if (!hasServerErrors) form.reset();
      document.getElementById('rProductText').removeAttribute('disabled');
    }

    const pool = allowedProductPool();
    const prod = pool.find(p => p.id == productId);
    document.getElementById('rProductText').value = prod ? productLabel(prod, prod.id == currentInactiveProductId) : '';
    document.getElementById('rProduct').value     = productId ?? '';

    const empPool = allowedEmployeePool();
    const emp = empPool.find(e => e.id == employeeId);
    document.getElementById('rEmployeeText').value = emp ? employeeLabel(emp, emp.id == currentInactiveEmployeeId) : '';
    document.getElementById('rEmployee').value     = employeeId ?? '';

    document.getElementById('rMinQty').value  = minQty;
    document.getElementById('rMaxQty').value  = maxQty;
    document.getElementById('rNote').value    = note;
    document.getElementById(status == 1 ? 'rStatusActive' : 'rStatusInactive').checked = true;

    modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-reorder]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editReorder);
    openModal(item.id, item.product_id, item.employee_id, item.min_qty, item.max_qty, item.note, item.status);
  });


  @if ($errors->any())
    openModal(
      {{ old('id') ?? 'null' }},
      {{ old('product_id') ?? 'null' }},
      {{ old('employee_id') ?? 'null' }},
      {{ old('min_qty', 0) }},
      {{ old('max_qty', 0) }},
      '{{ addslashes(old('note')) }}',
      {{ old('status', 1) }}
    );

    @foreach ($errors->keys() as $field)
      document.getElementById(
        @switch($field)
          @case('min_qty')     'rMinQty'      @break
          @case('max_qty')     'rMaxQty'      @break
          @case('product_id')  'rProductText' @break
          @case('employee_id') 'rEmployeeText' @break
          @default             ''
        @endswitch
      )?.classList.add('is-invalid');
    @endforeach
  @endif

  // Map tên field trả về từ server -> {input, error} tương ứng trên form,
  // để hiển thị lỗi server (vd: "Vật tư này đã được gán quy tắc.",
  // "Ngưỡng tối thiểu không được vượt quá ngưỡng tối đa.") ngay tại chỗ,
  // giống hệt cách hiển thị lỗi client, không cần reload/redirect trang.
  const serverFieldMap = {
    product_id:  { input: 'rProductText', error: 'rProductError' },
    employee_id: { input: 'rEmployeeText', error: 'rEmployeeError' },
    min_qty:     { input: 'rMinQty', error: 'rMinQtyError' },
    max_qty:     { input: 'rMaxQty', error: 'rMaxQtyError' },
  };

  function showServerErrors(errors) {
    Object.keys(errors).forEach(field => {
      const map = serverFieldMap[field];
      if (!map) return;
      const input = document.getElementById(map.input);
      const err   = document.getElementById(map.error);
      if (input) input.classList.add('is-invalid');
      if (err)   err.textContent = errors[field][0];
    });

    // min_qty/max_qty dùng chung 1 cặp ô — nếu lỗi chỉ trả về ở max_qty
    // (vd. rule gte), vẫn tô đỏ luôn ô Min để người dùng thấy rõ cặp liên quan.
    if (errors.max_qty && !errors.min_qty) {
      document.getElementById('rMinQty').classList.add('is-invalid');
    }
  }

  document.getElementById('ruleForm').addEventListener('submit', function (e) {
    e.preventDefault();

    resolveProduct(true);
    resolveEmployee(true);

    if (!document.getElementById('rProduct').value) {
        return;
    }

    if (!document.getElementById('rEmployee').value) {
        return;
    }

    // Chỉ bắt buộc Min/Max khác 0 khi TẠO MỚI (rId rỗng). Khi CHỈNH SỬA
    // không áp dụng ràng buộc này.
    const isCreate = !document.getElementById('rId').value;
    if (isCreate) {
      const minEl = document.getElementById('rMinQty');
      const maxEl = document.getElementById('rMaxQty');
      const minVal = Number(minEl.value) || 0;
      const maxVal = Number(maxEl.value) || 0;

      if (minVal === 0 && maxVal === 0) {
        minEl.classList.add('is-invalid');
        maxEl.classList.add('is-invalid');
        document.getElementById('rMinQtyError').textContent = 'Vui lòng nhập Min hoặc Max.';
        document.getElementById('rMaxQtyError').textContent = 'Vui lòng nhập Min hoặc Max.';
        minEl.focus();
        return;
      }
    }

    const form    = document.getElementById('ruleForm');
    const btn     = document.getElementById('rSubmitBtn');
    const spinner = document.getElementById('rSubmitSpinner');
    const icon    = document.getElementById('rSubmitIcon');
    const label   = document.getElementById('rSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    icon.classList.add('d-none');
    label.textContent = 'Đang lưu...';

    fetch(form.action, {
      method: 'POST', // luôn POST thật; _method=PUT được Laravel spoof qua field ẩn
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: new FormData(form),
      redirect: 'manual', // không để fetch tự follow + "tiêu thụ" flash message;
                           // để chính trình duyệt điều hướng ở bước cuối
    })
      .then(async (res) => {
        if (res.status === 422) {
          const data = await res.json();
          showServerErrors(data.errors || {});
          return;
        }
        if (res.status === 0 || (res.status >= 300 && res.status < 400)) {
          // Thành công: server yêu cầu redirect (kèm flash 'success' trong
          // session). Để chính trình duyệt điều hướng tới đó, giữ nguyên
          // vẹn flash message thay vì để fetch() tự follow và tiêu thụ nó.
          window.location.href = routeIndex;
          return;
        }
        throw new Error('Request failed');
      })
      .catch(() => {
        document.getElementById('rProductText').classList.add('is-invalid');
        document.getElementById('rProductError').textContent = 'Không thể kết nối máy chủ, vui lòng thử lại.';
      })
      .finally(() => {
        btn.disabled = false;
        spinner.classList.add('d-none');
        icon.classList.remove('d-none');
        label.textContent = 'Lưu';
      });
  });


  document.getElementById('ruleModal').addEventListener('shown.coreui.modal', function () {
    document.getElementById('rProductText').focus();
  });

  document.getElementById('ruleModal').addEventListener('hidden.coreui.modal', function () {
    const btn     = document.getElementById('rSubmitBtn');
    const spinner = document.getElementById('rSubmitSpinner');
    const icon    = document.getElementById('rSubmitIcon');
    const label   = document.getElementById('rSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    icon.classList.remove('d-none');
    label.textContent = 'Lưu';
  });
</script>
@endpush
