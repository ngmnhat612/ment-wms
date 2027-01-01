@extends('layouts.app')

@section('title', 'Gán Min - Max')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item">Vật tư</li>
  <li class="breadcrumb-item active">Gán Min - Max</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('reorder_rule.create')
        <x-ui.button variant="add" onclick="openModal()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <x-ui.inline-filter :action="route('master.reorder-rule.index')" :fields="['search', 'status']">
      <x-ui.search-input name="search" class="wms-filter-search" placeholder="Tìm kiếm theo mã hoặc tên vật tư" />

      <select class="form-select wms-filter-select" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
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
          <x-ui.sort-th col="code" label="Mã MenT" class="col-md" />
          <x-ui.sort-th col="product_name" label="Tên vật tư" />
          <x-ui.sort-th col="min_qty" label="Min" class="text-end col-sm" />
          <x-ui.sort-th col="max_qty" label="Max" class="text-end col-sm" />
          <x-ui.sort-th col="employee" label="Người phụ trách" class="col-lg" />
          <x-ui.sort-th col="note" label="Ghi chú" class="col-lg" />
          <th class="text-center col-status">Trạng thái</th>
          <th class="text-center col-actions">Thao tác</th>
        </tr>
      </x-slot:head>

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
              'lock_version' => (int) ($rule->lock_version ?? 1),
          ];
        @endphp
        <tr>
          <th scope="row" class="text-center">
            {{ ($rules->currentPage() - 1) * $rules->perPage() + $index + 1 }}
          </th>
          <td><x-ui.code :value="$rule->product->code ?? null" /></td>
          <td class="fw-medium">{{ $rule->product->name ?? '-' }}</td>
          <td class="text-end">{{ format_qty($rule->min_qty) }}</td>
          <td class="text-end">{{ format_qty($rule->max_qty) }}</td>
          <td><x-ui.entity-cell :name="$rule->employee?->name" :code="$rule->employee?->code" /></td>
          <td class="small" title="{{ $rule->note }}">
            {{ truncate_text($rule->note) }}
          </td>
          <td class="text-center">
            <x-ui.status-badge :status="$rule->status" />
          </td>
          <td class="text-center">
            <x-ui.row-actions>
              @can('reorder_rule.edit')
                <x-ui.row-action type="edit" :data-edit-reorder="json_encode($rulePayload)" />
              @endcan
              @can('reorder_rule.delete')
                <x-ui.row-action type="delete" :delete-id="$rule->id" :delete-name="$rule->product->name ?? ''" />
              @endcan
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="9" icon="cil-storage" text="Chưa có quy tắc nào" />
      @endforelse
    </x-ui.data-table>
  </div>

  <x-ui.form-modal id="ruleModal" form-id="ruleForm" title="Thêm quy tắc tái đặt hàng" record-id-field="rId">
    <input type="hidden" name="warehouse_id" value="{{ $defaultWarehouse?->id }}">
    <input type="hidden" name="lock_version" id="rLockVersion" value="{{ old('lock_version') }}">

    <div class="mb-3">
      <label class="form-label fw-medium">Vật tư <span class="text-danger">*</span></label>
      <input type="text" class="form-control" id="rProductText"
          placeholder="Nhập hoặc chọn"
          list="productDatalist" autocomplete="off">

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

    <x-ui.status-radio name="status" id-prefix="rStatus" />

    <x-slot:footer>
      <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="modal">Hủy</button>
      <button type="submit" id="rSubmitBtn" class="btn btn-primary" {{ $defaultWarehouse ? '' : 'disabled' }}>
        <span id="rSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status"></span>
        <span id="rSubmitLabel">Lưu</span>
      </button>
    </x-slot:footer>
  </x-ui.form-modal>

  <x-ui.delete-modal noun="quy tắc của" :base="url('master/reorder-rule')" />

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
  @php
    $reorderRuleConfig = [
      'routeIndex' => route('master.reorder-rule.index'),
      'routeStore' => route('master.reorder-rule.store'),
      'routeBase' => url('master/reorder-rule'),
      'products' => $products->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name])->values(),
      'employees' => $employees->map(fn ($e) => ['id' => $e->id, 'code' => $e->code, 'name' => $e->name])->values(),
      'allProducts' => $allProductsJs->values(),
      'allEmployees' => $allEmployeesJs->values(),
      'hasServerErrors' => $errors->any(),
      'reopen' => $errors->any() ? [
        'id' => old('id') ?: null,
        'product_id' => old('product_id') ?: null,
        'employee_id' => old('employee_id') ?: null,
        'min_qty' => old('min_qty', 0),
        'max_qty' => old('max_qty', 0),
        'note' => (string) old('note', ''),
        'status' => (int) old('status', 1),
        'lock_version' => old('lock_version') ?: null,
      ] : null,
      'errorFields' => $errors->keys(),
    ];
  @endphp

  <script type="application/json" id="reorder-rule-config">@json($reorderRuleConfig)</script>
  @vite('resources/js/pages/reorder-rule-index.js')
@endpush
