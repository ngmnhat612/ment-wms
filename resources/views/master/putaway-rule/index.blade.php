@extends('layouts.app')

@section('title', 'Gán gợi ý vị trí nhập')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item">Vật tư</li>
  <li class="breadcrumb-item active">Gán gợi ý vị trí nhập</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('putaway_rule.create')
        <x-ui.button variant="add" onclick="openModal()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <x-ui.inline-filter :action="route('master.putaway-rule.index')" :fields="['search', 'apply_on', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm kiếm theo vật tư hoặc danh mục" />

      <select class="form-select wms-filter-select" name="apply_on" aria-label="Quy tắc áp dụng" onchange="this.form.submit()">
        <option value="">Quy tắc áp dụng</option>
        <option value="product" @selected(request('apply_on') === 'product')>Theo vật tư</option>
        <option value="category" @selected(request('apply_on') === 'category')>Theo danh mục</option>
      </select>

      <select class="form-select wms-filter-select-sm" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
        <option value="">Trạng thái</option>
        @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
          <option value="{{ $val }}" @selected(request('status') === (string) $val)>
            {{ $label }}
          </option>
        @endforeach
      </select>
    </x-ui.inline-filter>

    <x-ui.data-table :paginator="$rules" label="quy tắc" :nowrap-head="false">
      <x-slot:head>
        <tr>
          <th class="text-center col-idx">#</th>
          <th class="col-md">Quy tắc áp dụng</th>
          <x-ui.sort-th col="applies_on" label="Áp dụng cho" />
          <x-ui.sort-th col="location" label="Vị trí gợi ý" />
          <x-ui.sort-th col="note" label="Ghi chú" class="col-lg" />
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

      @forelse ($rules as $index => $rule)
        @php
          $rulePayload = [
              'id' => $rule->id,
              'apply_on' => $rule->product_id ? 'product' : 'category',
              'product_id' => $rule->product_id,
              'category_id' => $rule->category_id,
              'location_id' => $rule->location_id,
              'status' => $rule->status->value,
              'note' => $rule->note ?? '',
              'lock_version' => (int) ($rule->lock_version ?? 1),
          ];
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($rules->currentPage() - 1) * $rules->perPage() + $index + 1 }}
          </th>
          <td class="small">
            {{ $rule->product_id ? 'Theo vật tư' : 'Theo danh mục' }}
          </td>
          <td>
            @if ($rule->product_id)
              <x-ui.entity-cell :name="$rule->product?->name" :code="$rule->product?->code" />
            @else
              <x-ui.entity-cell :name="$rule->category?->name" :code="$rule->category?->code" />
            @endif
          </td>
          <td>
            <x-ui.entity-cell :name="$rule->destinationLocation?->name" :code="$rule->destinationLocation?->code" />
          </td>
          <td class="small" title="{{ $rule->note }}">
            {{ truncate_text($rule->note) }}
          </td>
          <td class="text-center">
            <x-ui.status-badge :status="$rule->status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              @can('putaway_rule.edit')
                <x-ui.row-action type="edit" :data-edit-putaway="json_encode($rulePayload)" />
              @endcan
              @can('putaway_rule.delete')
                <x-ui.row-action type="delete" :delete-id="$rule->id" :delete-name="$rule->product->name ?? $rule->category->name ?? ''" />
              @endcan
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="7" icon="cil-storage" text="Chưa có quy tắc nào" />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.form-modal id="ruleModal" form-id="ruleForm" title="Thêm quy tắc gán vị trí">
    <input type="hidden" name="rule_id" id="rRuleId" value="{{ old('rule_id') }}">
    <input type="hidden" name="warehouse_id" value="{{ $defaultWarehouse?->id }}">
    <input type="hidden" name="lock_version" id="rLockVersion" value="{{ old('lock_version') }}">

    <div class="mb-3">
      <label class="form-label fw-medium">Quy tắc áp dụng <span class="text-danger">*</span></label>
      <div class="d-flex gap-3">
        <div class="form-check">
          <input class="form-check-input" type="radio" id="applyProduct" name="applyOnToggle"
                value="product" checked onchange="toggleApplyOn('product')">
          <label class="form-check-label" for="applyProduct">Theo vật tư</label>
        </div>
        <div class="form-check">
          <input class="form-check-input" type="radio" id="applyCategory" name="applyOnToggle"
                value="category" onchange="toggleApplyOn('category')">
          <label class="form-check-label" for="applyCategory">Theo danh mục</label>
        </div>
        <input type="hidden" id="rApplyOn" name="apply_on" value="product">
      </div>
    </div>

    <div class="mb-3" id="productField">
      <label class="form-label fw-medium">Vật tư <span class="text-danger">*</span></label>
      <input type="text" class="form-control" id="rProductText"
             placeholder="Nhập hoặc chọn"
             list="productDatalist" autocomplete="off">
      <datalist id="productDatalist">
        @foreach ($products as $p)
          <option value="{{ $p->code }} - {{ $p->name }}"></option>
        @endforeach
      </datalist>
      <input type="hidden" id="rProduct" name="product_id" value="{{ old('product_id') }}">
      <div class="invalid-feedback" id="rProductError"></div>
      @error('product_id')
        <div class="invalid-feedback d-block">{{ $message }}</div>
      @enderror
    </div>

    <div class="mb-3 d-none" id="categoryField">
      <label class="form-label fw-medium">Danh mục <span class="text-danger">*</span></label>
        <select class="form-select {{ $errors->has('category_id') ? 'is-invalid' : '' }}" id="rCategory">
          <option value="">- Chọn nhóm -</option>
          @foreach ($categories as $c)
            <option value="{{ $c->id }}" {{ old('category_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
          @endforeach

          @foreach ($allCategories as $c)
            @if ($c->status?->value !== \App\Enums\ActiveStatus::Active->value)
              <option value="{{ $c->id }}" class="d-none" data-inactive="1">
                {{ $c->name }} (Ngưng hoạt động)
              </option>
            @endif
          @endforeach
        </select>
        <input type="hidden" id="rCategoryHidden" name="category_id" value="{{ old('category_id') }}">
        <div class="invalid-feedback" id="rCategoryError"></div>
      @error('category_id')
        <div class="invalid-feedback d-block">{{ $message }}</div>
      @enderror
    </div>

    <div class="mb-3" id="locationField">
      <label class="form-label fw-medium">Vị trí gợi ý <span class="text-danger">*</span></label>
      <select class="form-select {{ $errors->has('location_id') ? 'is-invalid' : '' }}"
              id="rLocation" name="location_id">
        <option value="">- Chọn vị trí -</option>
        @foreach ($locations as $loc)
          <option value="{{ $loc->id }}" {{ old('location_id') == $loc->id ? 'selected' : '' }}>
            [{{ $loc->code }}] {{ $loc->name }}
          </option>
        @endforeach

        @foreach ($allLocations as $loc)
          @if ($loc->status?->value !== \App\Enums\ActiveStatus::Active->value)
            <option value="{{ $loc->id }}" class="d-none" data-inactive="1">
              [{{ $loc->code }}] {{ $loc->name }} (Ngưng hoạt động)
            </option>
          @endif
        @endforeach
      </select>
      <div class="invalid-feedback" id="rLocationError"></div>
      @error('location_id')
        <div class="invalid-feedback d-block">{{ $message }}</div>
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

    <x-ui.status-radio name="status" id-prefix="rStatus" />

    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
      <button type="submit" id="rSubmitBtn" class="btn btn-primary" {{ $defaultWarehouse ? '' : 'disabled' }}>
        <span id="rSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status"></span>
        <span id="rSubmitLabel">Lưu</span>
      </button>
    </x-slot:footer>
  </x-ui.form-modal>

  <x-ui.delete-modal noun="quy tắc của" :base="url('master/putaway-rule')" />

@endsection

@php
  $allProductsJs = $allProducts->map(function ($p) {
      return [
          'id'       => $p->id,
          'code'     => $p->code,
          'name'     => $p->name,
          'inactive' => $p->status?->value !== \App\Enums\ActiveStatus::Active->value,
      ];
  });
@endphp

@push('scripts')
<script>
  const routeStore = '{{ route('master.putaway-rule.store') }}';
  const routeBase  = '{{ url('master/putaway-rule') }}';

  const products = @json($products->map(fn($p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name]));

  const allProducts = @json($allProductsJs);

  const hasServerErrors = {{ $errors->any() ? 'true' : 'false' }};

  let currentInactiveProductId = null;

  function productLabel(p, inactive = false) {
    const base = `${p.code} - ${p.name}`;
    return inactive ? `${base} (Ngưng hoạt động)` : base;
  }

  function allowedProductPool() {
    if (currentInactiveProductId == null) return products;
    const extra = allProducts.find(p => p.id == currentInactiveProductId);
    return extra ? [...products, extra] : products;
  }

  function refreshProductDatalist() {
    const datalist = document.getElementById('productDatalist');
    datalist.innerHTML = allowedProductPool().map(p => {
      const inactive = p.id == currentInactiveProductId;
      const opt = document.createElement('option');
      opt.value = productLabel(p, inactive);
      return opt.outerHTML;
    }).join('');
  }

  function revealInactiveOptionIfNeeded(selectId, value) {
    const select = document.getElementById(selectId);
    if (value === null || value === undefined || value === '') return;
    const matched = select.querySelector(`option[value="${value}"]`);
    if (matched && matched.dataset.inactive === '1') {
      matched.classList.remove('d-none');
    }
  }

  function hideAllInactiveOptions(selectId) {
    document.getElementById(selectId)
      .querySelectorAll('option[data-inactive="1"]')
      .forEach(opt => opt.classList.add('d-none'));
  }

  function toggleApplyOn(type) {
    document.getElementById('productField').classList.toggle('d-none',  type !== 'product');
    document.getElementById('categoryField').classList.toggle('d-none', type !== 'category');
    document.getElementById('rApplyOn').value = type;

    if (type === 'product') {
      document.getElementById('rCategory').value = '';
      document.getElementById('rCategoryHidden').value = '';
      document.getElementById('rCategory').classList.remove('is-invalid');
      document.getElementById('rCategoryError').textContent = '';
    } else {
      document.getElementById('rProductText').value = '';
      document.getElementById('rProduct').value = '';
      document.getElementById('rProductText').classList.remove('is-invalid');
      document.getElementById('rProductError').textContent = '';
    }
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
      if (strict) { el.classList.remove('is-invalid'); err.textContent = ''; }
    } else {
      hid.value = '';
      if (strict) {
        el.classList.add('is-invalid');
        err.textContent = text ? 'Vật tư không tồn tại trong hệ thống.' : 'Vui lòng chọn vật tư.';
      }
    }
  }

  function clearValidation() {
    document.querySelectorAll('#ruleForm .is-invalid').forEach(el => el.classList.remove('is-invalid'));
    document.getElementById('rProductError').textContent  = '';
    document.getElementById('rCategoryError').textContent = '';
    document.getElementById('rLocationError').textContent = '';
  }

  document.getElementById('rProductText').addEventListener('input', function () {
    this.classList.remove('is-invalid');
    document.getElementById('rProductError').textContent = '';
    document.querySelectorAll('#productField .invalid-feedback.d-block').forEach(el => el.remove());
    resolveProduct(false);
  });

  document.getElementById('rCategory').addEventListener('change', function () {
    this.classList.remove('is-invalid');
    document.getElementById('rCategoryHidden').value = this.value;
    document.getElementById('rCategoryError').textContent = '';
    document.querySelectorAll('#categoryField .invalid-feedback.d-block').forEach(el => el.remove());
  });

  document.getElementById('rLocation').addEventListener('change', function () {
    this.classList.remove('is-invalid');
    document.getElementById('rLocationError').textContent = '';
    document.querySelectorAll('#locationField .invalid-feedback.d-block').forEach(el => el.remove());
  });

  function openModal(id = null, applyOn = 'product', productId = null, categoryId = null, locationId = null, status = 1, note = '', lockVersion = null, preserveErrors = false) {
    const modal  = coreui.Modal.getOrCreateInstance(document.getElementById('ruleModal'));
    const form   = document.getElementById('ruleForm');
    const title  = document.getElementById('ruleModalLabel');
    const method = document.getElementById('formMethod');

    if (!preserveErrors) {
      clearValidation();
      document.querySelectorAll('#ruleForm .invalid-feedback.d-block').forEach(el => el.remove());
    }

    const isProductInactive = productId != null && !products.some(p => p.id == productId);
    currentInactiveProductId = isProductInactive ? productId : null;
    refreshProductDatalist();

  if (id) {
    title.textContent = 'Chỉnh sửa quy tắc';
    form.action       = `${routeBase}/${id}`;
    method.value      = 'PUT';
    document.getElementById('rRuleId').value = id;
    document.getElementById('rLockVersion').value = lockVersion ?? '';
    document.getElementById('applyProduct').disabled  = true;
    document.getElementById('applyCategory').disabled = true;
    document.getElementById('rProductText').setAttribute('disabled', true);
    document.getElementById('rCategory').setAttribute('disabled', true);

    revealInactiveOptionIfNeeded('rCategory', categoryId);
    revealInactiveOptionIfNeeded('rLocation', locationId);
  } else {
    title.textContent = 'Thêm quy tắc';
    form.action       = routeStore;
    method.value      = 'POST';
    document.getElementById('rRuleId').value = '';
    if (!preserveErrors) form.reset();
    document.getElementById('rLockVersion').value = '';
    document.getElementById('applyProduct').disabled  = false;
    document.getElementById('applyCategory').disabled = false;
    document.getElementById('rProductText').removeAttribute('disabled');
    document.getElementById('rCategory').removeAttribute('disabled');

    hideAllInactiveOptions('rCategory');
    hideAllInactiveOptions('rLocation');
  }

    const type = applyOn || 'product';
    document.getElementById(type === 'product' ? 'applyProduct' : 'applyCategory').checked = true;
    toggleApplyOn(type);

    const prodPool = allowedProductPool();
    const prod = prodPool.find(p => p.id == productId);
    document.getElementById('rProductText').value = prod ? productLabel(prod, prod.id == currentInactiveProductId) : '';
    document.getElementById('rProduct').value     = productId ?? '';

    document.getElementById('rCategory').value = categoryId ?? '';
    document.getElementById('rCategoryHidden').value = categoryId ?? '';

    document.getElementById('rLocation').value = locationId ?? '';
    document.getElementById('rNote').value = note;
    document.getElementById(status == 1 ? 'rStatusActive' : 'rStatusInactive').checked = true;

    modal.show();
  }

  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-edit-putaway]');
    if (!btn) return;
    const item = JSON.parse(btn.dataset.editPutaway);
    openModal(item.id, item.apply_on, item.product_id, item.category_id, item.location_id, item.status, item.note, item.lock_version);
  });

  function showFieldError(field, message) {
    const elMap = {
      product_id:  { input: 'rProductText', err: 'rProductError'  },
      category_id: { input: 'rCategory',    err: 'rCategoryError' },
      location_id: { input: 'rLocation',    err: 'rLocationError' },
    };
    const mapped = elMap[field];
    if (!mapped) {

      document.getElementById('rProductError').textContent = message;
      return;
    }
    document.getElementById(mapped.input).classList.add('is-invalid');
    document.getElementById(mapped.err).textContent = message;
  }

  function resetSubmitButton() {
    const btn     = document.getElementById('rSubmitBtn');
    const spinner = document.getElementById('rSubmitSpinner');
    const label   = document.getElementById('rSubmitLabel');
    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  }

  document.getElementById('ruleForm').addEventListener('submit', function (e) {
    const type = document.getElementById('rApplyOn').value;

    if (type === 'product') {
        resolveProduct(true);
        if (!document.getElementById('rProduct').value) {
            e.preventDefault();
            document.getElementById('rProductText').focus();
            return;
        }
    }

    if (type === 'category' && !document.getElementById('rCategory').value) {
      e.preventDefault();
      document.getElementById('rCategory').classList.add('is-invalid');
      document.getElementById('rCategoryError').textContent = 'Vui lòng chọn danh mục.';
      document.getElementById('rCategory').focus();
      return;
    }

    if (!document.getElementById('rLocation').value) {
      e.preventDefault();
      document.getElementById('rLocation').classList.add('is-invalid');
      document.getElementById('rLocationError').textContent = 'Vui lòng chọn vị trí gợi ý.';
      document.getElementById('rLocation').focus();
      return;
    }

    const btn     = document.getElementById('rSubmitBtn');
    const spinner = document.getElementById('rSubmitSpinner');
    const label   = document.getElementById('rSubmitLabel');
    btn.disabled    = true;
    spinner.classList.remove('d-none');
    label.textContent = 'Đang lưu...';
  });

  @if ($errors->any())
    @php
      $reopenPayload = [
        'id' => old('rule_id') ?: null,
        'apply_on' => old('apply_on', 'product'),
        'product_id' => old('product_id') ?: null,
        'category_id' => old('category_id') ?: null,
        'location_id' => old('location_id') ?: null,
        'status' => (int) old('status', 1),
        'note' => (string) old('note', ''),
        'lock_version' => old('lock_version') ?: null,
      ];
    @endphp
    document.addEventListener('DOMContentLoaded', function () {
      const reopen = @json($reopenPayload);
      openModal(
        reopen.id,
        reopen.apply_on,
        reopen.product_id,
        reopen.category_id,
        reopen.location_id,
        reopen.status,
        reopen.note,
        reopen.lock_version,
        true
      );
    });
  @endif

  document.getElementById('ruleModal').addEventListener('shown.coreui.modal', function () {
    const productEl = document.getElementById('rProductText');
    const categoryEl = document.getElementById('rCategory');
    const locationEl = document.getElementById('rLocation');
    if (productEl && !productEl.disabled && !document.getElementById('productField').classList.contains('d-none')) {
      productEl.focus();
    } else if (categoryEl && !categoryEl.disabled && !document.getElementById('categoryField').classList.contains('d-none')) {
      categoryEl.focus();
    } else {
      locationEl?.focus();
    }
  });

  document.getElementById('ruleModal').addEventListener('hidden.coreui.modal', resetSubmitButton);
</script>
@endpush
