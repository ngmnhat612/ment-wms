@extends('layouts.app')

@section('title', 'Danh sách vật tư')

@section('breadcrumb')
  <li class="breadcrumb-item">Danh mục</li>
  <li class="breadcrumb-item">Vật tư</li>
  <li class="breadcrumb-item active">Danh sách vật tư</li>
@endsection

@section('content')

  <x-ui.page-header>
    <x-slot:actions>
      @can('product.create')
      <button type="button" class="btn btn-primary" onclick="openForm()">
        <svg class="icon me-1"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-plus') }}"></use></svg>
        Thêm mới
      </button>
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar :action="route('master.product.index')" :reset-url="route('master.product.index')">
        <div class="col-md-6 col-xl-3">
          <div class="input-group">
            <span class="input-group-text">
              <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
            </span>
            <input type="text" class="form-control" name="search" maxlength="500"
                   value="{{ request('search') }}"
                   placeholder="Tìm kiếm theo mã hoặc tên vật tư"
                   aria-label="Tìm kiếm theo mã hoặc tên vật tư">
          </div>
        </div>
        <div class="col-md-6 col-xl-3">
          <div class="input-group">
            <span class="input-group-text">
              <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-search') }}"></use></svg>
            </span>
            <input type="text" class="form-control" name="search_spec" maxlength="500"
                   value="{{ request('search_spec') }}"
                   placeholder="Tìm kiếm theo thông số kỹ thuật"
                   aria-label="Tìm kiếm theo thông số kỹ thuật">
          </div>
        </div>
        <div class="col-md-4 col-xl-2">
          <select class="form-select" name="category_id"
                  data-wms-autocomplete data-wms-cleaner="true" data-wms-placeholder="Danh mục"
                  aria-label="Danh mục" onchange="this.form.submit()">
            <option value="">Danh mục</option>
            @foreach ($categories as $cat)
              <option value="{{ $cat->id }}" @selected(request('category_id') == $cat->id)>{{ $cat->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-4 col-xl-2">
          <select class="form-select" name="tracking_type" aria-label="Theo dõi" onchange="this.form.submit()">
            <option value="">Theo dõi</option>
            @foreach (\App\Enums\TrackingType::options() as $val => $label)
              <option value="{{ $val }}" @selected(request('tracking_type') === (string) $val)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-4 col-xl-2">
          <select class="form-select" name="status" aria-label="Trạng thái" onchange="this.form.submit()">
            <option value="">Trạng thái</option>
            @foreach (\App\Enums\ActiveStatus::options() as $val => $label)
              <option value="{{ $val }}" @selected(request('status') === (string) $val)>{{ $label }}</option>
            @endforeach
          </select>
        </div>
      </x-ui.filter-bar>
    </div>

    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th class="text-center col-idx">#</th>
              <th class="col-xs">Ảnh</th>
              <x-ui.sort-th col="code" label="Mã MenT" class="col-md" />
              <x-ui.sort-th col="name" label="Tên" />
              <x-ui.sort-th col="specification" label="TSKT" class="col-lg" />
              <th class="col-sm">Danh mục</th>
              <x-ui.sort-th col="uom" label="ĐVT" class="col-sm" />
              <th class="col-md">Theo dõi</th>
              <th class="text-center col-status">Trạng thái</th>
              <th class="text-center col-actions">Thao tác</th>
            </tr>
          </thead>
          <tbody>
            @forelse ($products as $index => $product)
              <tr>
                <th scope="row" class="text-center">
                  {{ ($products->currentPage() - 1) * $products->perPage() + $index + 1 }}
                </th>
                <td>
                  @if ($product->image_path)
                    <img src="{{ Storage::url($product->image_path) }}"
                        class="img-zoomable product-thumb"
                        alt=""
                        data-preview="{{ Storage::url($product->image_path) }}">
                  @else
                    <div class="product-thumb-placeholder bg-body-secondary d-flex align-items-center justify-content-center">
                      <svg class="icon icon-sm text-body-tertiary">
                        <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-image') }}"></use>
                      </svg>
                    </div>
                  @endif
                </td>
                <td><x-ui.code :value="$product->code" /></td>
                <td class="fw-medium">{{ $product->name ?? '-' }}</td>
                <td class="small" title="{{ $product->specification }}">
                  {{ truncate_text($product->specification) }}
                </td>
                <td class="small" title="{{ $product->category?->name ?? '' }}">{{ $product->category?->code ?? '-' }}</td>
                <td class="small">{{ $product->uom?->name ?? '-' }}</td>
                <td class="small">{{ $product->tracking_type?->label() ?? '-' }}</td>
                <td class="text-center">
                  <x-ui.status-badge :status="$product->status" />
                </td>
                <td class="text-center">
                  <x-ui.row-actions>
                    @can('product.edit')
                    <button type="button" class="btn btn-outline-primary"
                            onclick="openForm({{ $product->id }})"
                            title="Chỉnh sửa" aria-label="Chỉnh sửa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-pencil') }}"></use></svg>
                    </button>
                    @endcan
                    @can('product.delete')
                    <button type="button" class="btn btn-outline-danger"
                            data-delete-trigger
                            data-delete-id="{{ $product->id }}"
                            data-delete-name="{{ $product->name }}"
                            title="Xóa" aria-label="Xóa">
                      <svg class="icon"><use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-trash') }}"></use></svg>
                    </button>
                    @endcan
                  </x-ui.row-actions>
                </td>
              </tr>
            @empty
              <x-ui.empty-state :colspan="10" icon="cil-storage" text="Chưa có vật tư nào" />
            @endforelse
          </tbody>
        </table>
      </div>
    </div>

    <x-ui.pagination :paginator="$products" label="vật tư" />

  </div>

  <div class="offcanvas offcanvas-end wms-offcanvas-wide" tabindex="-1" id="productOffcanvas">
    <div class="offcanvas-header border-bottom">
      <div class="d-flex align-items-center gap-3">
        <h5 class="offcanvas-title mb-0" id="productOffcanvasTitle">Thêm vật tư</h5>
        <div class="form-check form-switch mb-0" id="variantToggleWrap">
          <input class="form-check-input" type="checkbox"
                id="pIsVariant" name="is_variant" value="1"
                onchange="toggleVariantMode(this.checked)">
          <label class="form-check-label small text-body-secondary" for="pIsVariant">
            Biến thể
          </label>
        </div>
      </div>
      <button type="button" class="btn-close" data-coreui-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body">
      <form id="productForm" method="POST" enctype="multipart/form-data" novalidate>
        @csrf
        <input type="hidden" name="_method" id="formMethod" value="POST">

        <div class="mb-3 fw-semibold text-primary border-bottom pb-1">Thông tin cơ bản</div>

        <div class="mb-3 d-block" id="codeWrap">
          <label class="form-label">Mã MenT</label>
          <input type="text" class="form-control text-uppercase"
                id="pCode" name="code"
                placeholder="Tự động"
                maxlength="20"
                oninput="sanitizeCodeInput(this); this.classList.remove('is-invalid')"
                onblur="checkProductCodeUnique(this, 'pCodeError')">
          <div class="invalid-feedback" id="pCodeError"></div>
        </div>

        <div class="mb-3 d-none" id="variantCodeRow">
          <div class="row g-3">
            <div class="col-6" id="parentCodeWrap">
              <label class="form-label">Mã MenT gốc <span class="text-danger">*</span></label>
              <input type="text" class="form-control text-uppercase"
                    id="pParentCode" name="parent_code"
                    placeholder="Nhập hoặc chọn"
                    list="parentCodeList"
                    maxlength="20"
                    oninput="sanitizeCodeInput(this); fetchParentProduct()"
                    onblur="fetchParentProduct()">
              <div class="invalid-feedback" id="pParentCodeError"></div>
              <datalist id="parentCodeList">
                @foreach ($allProducts as $p)
                  <option value="{{ $p->code }}">{{ $p->name }}</option>
                @endforeach
              </datalist>
            </div>
            <div class="col-6" id="variantCodeWrap">
              <label class="form-label">Mã MenT biến thể</label>
              <input type="text" class="form-control text-uppercase"
                    id="pVariantCode" name="code"
                    placeholder="TỰ ĐỘNG"
                    maxlength="20"
                    oninput="sanitizeVariantCodeInput(this); this.classList.remove('is-invalid')"
                    onblur="checkProductCodeUnique(this, 'pVariantCodeError')">
              <div class="invalid-feedback" id="pVariantCodeError"></div>
            </div>
          </div>
        </div>

        <div class="mb-3 d-block" id="nameNormalWrap">
          <label class="form-label">Tên <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="pName" name="name"
                placeholder="Nhập tên" maxlength="200"
                oninput="this.classList.remove('is-invalid')">
          <div class="invalid-feedback" id="pNameError"></div>
        </div>

        <div class="mb-3 d-none" id="nameVariantWrap">
          <label class="form-label">Tên <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="pNameVariant" name="name"
                placeholder="Nhập tên" maxlength="200"
                oninput="this.classList.remove('is-invalid'); document.getElementById('pNameVariantError').textContent = ''">
          <div class="invalid-feedback" id="pNameVariantError"></div>
        </div>

        <div class="mb-3">
          <label class="form-label">Danh mục <span class="text-danger" id="categoryRequired">*</span></label>
          <select class="form-select" id="pCategory" name="category_id"
                  onchange="this.classList.remove('is-invalid')">
            <option value="">- Chọn danh mục -</option>
            @foreach ($categories as $cat)
              <option value="{{ $cat->id }}">{{ $cat->name }}</option>
            @endforeach

            @foreach ($categoriesAllIds as $cat)
              @if ($cat->status?->value !== \App\Enums\ActiveStatus::Active->value)
                <option value="{{ $cat->id }}" class="d-none" data-inactive="1">
                  {{ $cat->name }} (Ngưng hoạt động)
                </option>
              @endif
            @endforeach
          </select>
          <div class="invalid-feedback" id="pCategoryError"></div>
          <input type="hidden" id="pCategoryHidden">
        </div>
        <div class="mb-3">
          <label class="form-label">ĐVT <span class="text-danger" id="uomRequired">*</span></label>
          <input type="text" class="form-control" id="pUomText"
                placeholder="Nhập hoặc chọn ĐVT"
                list="uomDatalist" autocomplete="off"
                maxlength="50"
                oninput="this.classList.remove('is-invalid'); resolveUom()"
                onblur="resolveUom()">
          <datalist id="uomDatalist">
            @foreach ($uomsAllIds as $uom)
              <option value="{{ $uom->name }}"></option>
            @endforeach
          </datalist>
          <input type="hidden" id="pUom" name="uom_name" value="">
          <div class="invalid-feedback" id="pUomError"></div>
          <div class="form-text">Gõ tên ĐVT đã có để chọn nhanh, hoặc nhập tên mới để tự động tạo.</div>
        </div>

        <div class="mb-3">
          <label class="form-label">Ảnh</label>
          <div class="d-flex gap-3 align-items-start">
            <div id="imagePreviewWrap"
                class="rounded border bg-body-secondary d-flex align-items-center justify-content-center overflow-hidden flex-shrink-0 product-avatar-box">
              <img id="imagePreview" src="" alt="" class="d-none product-avatar-img">
              <svg id="imageIcon" class="icon icon-2xl text-body-tertiary">
                <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#cil-image') }}"></use>
              </svg>
            </div>
            <div class="flex-grow-1 min-w-0">
              <div class="d-flex align-items-center gap-2">
                <input type="file" id="pImage" name="image" class="d-none"
                      accept="image/jpeg,image/png,image/webp,image/gif"
                      onchange="previewImage(this)">

                <label for="pImage" class="input-group input-group-sm mb-0 wms-file-input">
                  <span class="input-group-text">Chọn tệp</span>
                  <span class="form-control text-truncate" id="fileNameDisplay" title="Không tệp nào được chọn">Không tệp nào được chọn</span>
                </label>

                <button type="button" id="clearImageBtn" class="btn-close btn-close-xs d-none flex-shrink-0"
                        title="Xóa ảnh" aria-label="Xóa ảnh"
                        onclick="clearImage()"></button>
              </div>
              @error('image')
                <div class="invalid-feedback d-block">{{ $message }}</div>
              @enderror
              <div class="form-text" id="imageHint">JPEG, PNG, WebP - tối đa 2 MB</div>
              <input type="hidden" name="remove_image" id="removeImage" value="0">
            </div>
          </div>
        </div>

        <div class="mb-3 fw-semibold text-primary border-bottom pb-1 mt-4">Thông số kỹ thuật</div>

        <div class="mb-3">
          <label class="form-label">Thông số kỹ thuật</label>
          <textarea class="form-control" id="pSpec" name="specification" rows="3"
                    placeholder="Mô tả thông số kỹ thuật của vật tư..." maxlength="500"></textarea>
          <div class="form-text">Tối đa 500 ký tự</div>
        </div>

        <div class="mb-3 fw-semibold text-primary border-bottom pb-1 mt-4">Quản lý tồn kho</div>

        <div class="row g-3 mb-3">
          <div class="col-6">
            <label class="form-label">Kiểu theo dõi</label>
            <select class="form-select" id="pTracking" name="tracking_type" required>
              @foreach (\App\Enums\TrackingType::options() as $val => $label)
                <option value="{{ $val }}">{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-6">
            <label class="form-label">Quy tắc xuất kho</label>
            <select class="form-select" id="pRotation" name="stock_rotation">
              @foreach (\App\Enums\StockRotation::options() as $val => $label)
                <option value="{{ $val }}">{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="mb-3 d-none" id="alertExpiryWrap">
            <label class="form-label">
              Cảnh báo trước hết hạn (ngày) <span class="text-danger">*</span>
            </label>
            <input type="number" class="form-control" id="pAlertExpiry"
                  name="alert_before_expiry" min="1" placeholder="Ví dụ: 30"
                  oninput="this.classList.remove('is-invalid')">
            <div class="invalid-feedback" id="pAlertExpiryError"></div>
          </div>

          <div class="col-6">
            <label class="form-label">Ngưỡng tồn tối thiểu (Min)</label>
            <input type="text" inputmode="numeric" pattern="[0-9]*"
                    class="form-control" id="pMinQty" name="min_qty"
                    value="0"
                    onkeydown="blockInvalidNumberKeys(event)"
                    onpaste="blockInvalidNumberPaste(event)"
                    oninput="sanitizeNumberInput(this); validateMinMaxQty()"
                    onblur="validateMinMaxQty()"
                    data-max="99999999">
            <div class="invalid-feedback" id="pMinQtyError"></div>
            </div>
            <div class="col-6">
            <label class="form-label">Ngưỡng tồn tối đa (Max)</label>
            <input type="text" inputmode="numeric" pattern="[0-9]*"
                    class="form-control" id="pMaxQty" name="max_qty"
                    value="0"
                    onkeydown="blockInvalidNumberKeys(event)"
                    onpaste="blockInvalidNumberPaste(event)"
                    oninput="sanitizeNumberInput(this); validateMinMaxQty()"
                    onblur="validateMinMaxQty()"
                    data-max="99999999">
            <div class="invalid-feedback" id="pMaxQtyError"></div>
            </div>

          <div class="col-12">
            <label class="form-label">Gợi ý vị trí nhập</label>
            <input type="text" class="form-control" id="pLocationText"
                  placeholder="Nhập hoặc chọn"
                  list="locationDatalist" autocomplete="off"
                  oninput="resolveLocation()" onblur="resolveLocation()">
            <datalist id="locationDatalist">
              @foreach ($locations as $loc)
                <option value="[{{ $loc->code }}] {{ $loc->name }}"></option>
              @endforeach
            </datalist>
            <input type="hidden" id="pLocation" name="location_id" value="">
            <div class="invalid-feedback" id="pLocationError"></div>
            <div class="form-text d-none" id="pLocationInheritedHint">
              Đang theo vị trí gợi ý của danh mục. Chỉnh sửa sẽ gán vị trí riêng cho vật tư này.
            </div>
          </div>
        </div>

        <div class="mb-3 fw-semibold text-primary border-bottom pb-1 mt-4">Thông tin thêm</div>

        <div class="mb-4">
          <label class="form-label">Trạng thái</label>
          <div class="d-flex gap-3">
            <div class="form-check">
              <input class="form-check-input" type="radio" name="status"
                     id="pStatusActive" value="1" checked>
              <label class="form-check-label text-success" for="pStatusActive">Hoạt động</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="radio" name="status"
                     id="pStatusInactive" value="0">
              <label class="form-check-label text-secondary" for="pStatusInactive">Ngưng hoạt động</label>
            </div>
          </div>
        </div>

        <div class="d-flex gap-2">
          <button type="submit" id="productSubmitBtn" class="btn btn-primary flex-grow-1">
            <span id="productSubmitSpinner" class="spinner-border spinner-border-sm me-1 d-none" role="status" aria-hidden="true"></span>
            <span id="productSubmitLabel">Lưu</span>
          </button>
          <button type="button" class="btn btn-outline-secondary" data-coreui-dismiss="offcanvas">Hủy</button>
        </div>

      </form>
    </div>
  </div>

  <x-ui.delete-modal noun="vật tư" :base="url('master/product')" />

  <div id="imgPreviewPopup" class="wms-img-preview-popup">
    <img id="imgPreviewPopupImg" src="" alt="">
  </div>

@include('master.product.partials.image-zoom-modal')

@endsection

@push('scripts')
<script>
  const routeStore        = '{{ route('master.product.store') }}';
  const routeStoreVariant = '{{ route('master.product.storeVariant') }}';
  const routeBase         = '{{ url('master/product') }}';

  @php
      $productsMapData = $products->mapWithKeys(function ($p) {
          $ownRule           = $p->putawayRule;
          $catRule           = $p->category?->putawayRule;
          $effectiveLocation = $ownRule?->destinationLocation ?? $catRule?->destinationLocation;
          $isInherited       = !$ownRule && $catRule && $catRule->location_id;

          return [$p->id => [
              'id'                 => $p->id,
              'code'               => $p->code,
              'name'               => $p->name,
              'category_id'        => $p->category_id,
              'uom_id'             => $p->uom_id,
              'uom_name'           => $p->uom?->name ?? '',
              'specification'      => $p->specification ?? '',
              'tracking_type'      => $p->tracking_type?->value ?? 1,
              'stock_rotation'     => $p->stock_rotation?->value ?? 1,
              'status'             => $p->status?->value ?? 1,
              'image_path'         => $p->image_path ?? '',
              'image_url'          => $p->image_path ? Storage::url($p->image_path) : '',
              'image_name'         => $p->image_path ? basename($p->image_path) : '',
              'min_qty'            => (int) ($p->reorderRule->min_qty ?? 0),
              'max_qty'            => (int) ($p->reorderRule->max_qty ?? 0),
              'location_id'        => $effectiveLocation->id ?? null,
              'location_text'      => $effectiveLocation
                                          ? '[' . $effectiveLocation->code . '] ' . $effectiveLocation->name
                                          : '',
              'location_inherited' => $isInherited,
          ]];
      });
@endphp

  const productsMap = @json($productsMapData);

  const locations = @json($locations->map(fn($l) => ['id' => $l->id, 'code' => $l->code, 'name' => $l->name]));
  const uoms      = @json($uomsAllIds->map(fn($u) => ['id' => $u->id, 'name' => $u->name]));

  function lockCategoryForEdit(categoryId) {
    const catSelect = document.getElementById('pCategory');
    const catHidden = document.getElementById('pCategoryHidden');

    const matched = catSelect.querySelector(`option[value="${categoryId}"]`);
    if (matched && matched.dataset.inactive === '1') {
      matched.classList.remove('d-none');
    }

    catSelect.value    = categoryId ?? '';
    catSelect.disabled = true;
    catSelect.classList.add('bg-body-secondary');
    catHidden.name  = 'category_id';
    catHidden.value = categoryId ?? '';
  }

  function unlockCategoryForCreate() {
    const catSelect = document.getElementById('pCategory');
    const catHidden = document.getElementById('pCategoryHidden');

    catSelect.querySelectorAll('option[data-inactive="1"]').forEach(opt => {
      opt.classList.add('d-none');
    });

    catSelect.disabled = false;
    catSelect.classList.remove('bg-body-secondary');
    catHidden.name  = '';
    catHidden.value = '';
  }

  function setSelectValueSafe(selectId, value) {
    const select  = document.getElementById(selectId);
    const matched = value !== '' ? select.querySelector(`option[value="${value}"]`) : null;

    if (matched && matched.dataset.inactive === '1') {
      matched.classList.remove('d-none');
    }

    select.value = matched ? value : '';
  }

  function setUomText(name) {
    document.getElementById('pUomText').value = name ?? '';
    document.getElementById('pUom').value      = name ?? '';
  }

  function toggleLocationInheritedHint(isInherited) {
    const hint = document.getElementById('pLocationInheritedHint');
    if (hint) hint.classList.toggle('d-none', !isInherited);
  }

  function openForm(id = null) {
    const offcanvasEl = document.getElementById('productOffcanvas');
    const offcanvas   = new coreui.OffCanvas(offcanvasEl);
    const form        = document.getElementById('productForm');
    const title       = document.getElementById('productOffcanvasTitle');
    const method      = document.getElementById('formMethod');
    const codeInput   = document.getElementById('pCode');

    form.reset();
    document.getElementById('pStatusActive').checked = true;
    resetImagePreview();
    offcanvasEl.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
    offcanvasEl.querySelectorAll('.invalid-feedback').forEach(el => el.textContent = '');

    const oldAlert = form.querySelector('.alert-danger');
    if (oldAlert) oldAlert.remove();

    document.getElementById('pIsVariant').checked = false;
    toggleVariantMode(false);

    document.getElementById('variantToggleWrap').classList.toggle('d-none', !!id);

    codeInput.removeAttribute('readonly');
    codeInput.classList.remove('bg-body-secondary');

    if (id && productsMap[id]) {
      const p = productsMap[id];
      title.textContent  = 'Chỉnh sửa vật tư';
      form.action        = `${routeBase}/${id}`;
      method.value       = 'PUT';

      codeInput.value                             = p.code;
      document.getElementById('pName').value     = p.name;
      setUomText(p.uom_name ?? '');
      document.getElementById('pSpec').value      = p.specification;
      document.getElementById('pTracking').value  = p.tracking_type;
      document.getElementById('pRotation').value  = p.stock_rotation;
      document.getElementById(p.status == 1 ? 'pStatusActive' : 'pStatusInactive').checked = true;
      document.getElementById('pMinQty').value = p.min_qty ?? 0;
      document.getElementById('pMaxQty').value = p.max_qty ?? 0;
      document.getElementById('pLocationText').value = p.location_text ?? '';
      document.getElementById('pLocation').value     = p.location_id ?? '';
      toggleLocationInheritedHint(p.location_inherited);

      if (p.image_url) {
        showImagePreview(p.image_url, p.image_name);
      }

      codeInput.setAttribute('readonly', true);
      codeInput.classList.add('bg-body-secondary');

      lockCategoryForEdit(p.category_id);

    } else {
      title.textContent = 'Thêm vật tư';
      form.action       = routeStore;
      method.value      = 'POST';

      unlockCategoryForCreate();
      document.getElementById('pMinQty').value = 0;
      document.getElementById('pMaxQty').value = 0;
      document.getElementById('pLocationText').value = '';
      document.getElementById('pLocation').value     = '';
      toggleLocationInheritedHint(false);
    }

    offcanvas.show();
    setTimeout(() => document.getElementById('pName').focus(), 400);
  }

  function showImagePreview(src, fileName = '') {
      const img     = document.getElementById('imagePreview');
      const icon    = document.getElementById('imageIcon');
      const btn     = document.getElementById('clearImageBtn');
      const nameDsp = document.getElementById('fileNameDisplay');

      if (img)  { img.src = src; img.classList.remove('d-none'); }
      if (icon) { icon.classList.add('d-none'); }
      if (btn)  { btn.classList.remove('d-none'); }
      if (nameDsp) {
          const fallback = src && !src.startsWith('data:') ? decodeURIComponent(src.split('/').pop()) : '';
          const text = fileName || fallback || 'Không tệp nào được chọn';
          nameDsp.textContent = text;
          nameDsp.title = text;
      }
  }

  function resetImagePreview() {
      const img     = document.getElementById('imagePreview');
      const icon    = document.getElementById('imageIcon');
      const btn     = document.getElementById('clearImageBtn');
      const nameDsp = document.getElementById('fileNameDisplay');

      if (img)  { img.src = ''; img.classList.add('d-none'); }
      if (icon) { icon.classList.remove('d-none'); }
      if (btn)  { btn.classList.add('d-none'); }
      if (nameDsp) {
          nameDsp.textContent = 'Không tệp nào được chọn';
          nameDsp.title = 'Không tệp nào được chọn';
      }
  }

  function clearImage() {
    resetImagePreview();
    document.getElementById('pImage').value = '';
    document.getElementById('removeImage').value = '1';
  }

  function previewImage(input) {
      if (input.files && input.files[0]) {
          const reader = new FileReader();
          reader.onload = e => showImagePreview(e.target.result, input.files[0].name);
          reader.readAsDataURL(input.files[0]);
          document.getElementById('removeImage').value = '0';
      }
  }

  document.getElementById('pCode').addEventListener('input', function () {
    const pos = this.selectionStart;
    this.value = this.value.toUpperCase();
    this.setSelectionRange(pos, pos);
  });

  document.getElementById('pRotation').addEventListener('change', function () {
    const wrap = document.getElementById('alertExpiryWrap');
    const input = document.getElementById('pAlertExpiry');
    const isFEFO = this.value == '2'; 
    wrap.classList.toggle('d-none', !isFEFO);
    input.required = isFEFO;
    if (!isFEFO) input.value = '';
  });

  document.addEventListener('DOMContentLoaded', function () {
    const pfa = (document.body.dataset.pfa || '').trim();
    if (!pfa) return;

    const alertHtml = `
      <div class="alert alert-danger alert-dismissible mb-3" role="alert">
        <strong>Kiểm tra lại:</strong>
        <ul class="mb-0 mt-1 ps-3">
          @foreach ($errors->all() as $error)
            <li>{{ $error }}</li>
          @endforeach
        </ul>
        <button type="button" class="btn-close" data-coreui-dismiss="alert"></button>
      </div>`;
    document.getElementById('productForm').insertAdjacentHTML('afterbegin', alertHtml);

    if (pfa === 'variant') {

      document.getElementById('productOffcanvasTitle').textContent = 'Thêm biến thể';
      document.getElementById('productForm').action = routeStoreVariant;
      document.getElementById('formMethod').value   = 'POST';

      document.getElementById('pIsVariant').checked = true;
      toggleVariantMode(true);

      document.getElementById('pParentCode').value  = @json(old('parent_code', ''));
      document.getElementById('pVariantCode').value = @json(old('code', '')).toUpperCase().replace(/[^A-Z0-9]/g, '');
      document.getElementById('pNameVariant').value = @json(old('name', ''));
      document.getElementById('pSpec').value        = @json(old('specification', ''));
      document.getElementById(
        @json(old('status', '1')) == '1' ? 'pStatusActive' : 'pStatusInactive'
      ).checked = true;
      document.getElementById('pMinQty').value = @json(old('min_qty', 0));
      document.getElementById('pMaxQty').value = @json(old('max_qty', 0));
      document.getElementById('pLocation').value = @json(old('location_id', ''));
      const oldLoc1 = locations.find(l => l.id == @json(old('location_id', 'null')));
      document.getElementById('pLocationText').value = oldLoc1 ? `[${oldLoc1.code}] ${oldLoc1.name}` : '';

    } else if (pfa.startsWith('update:')) {
      const id = pfa.split(':')[1];
      const p  = productsMap[id] ?? null;

      document.getElementById('productOffcanvasTitle').textContent = 'Chỉnh sửa vật tư';

      toggleVariantMode(false);
      document.getElementById('variantToggleWrap').classList.add('d-none');

      document.getElementById('productForm').action = `${routeBase}/${id}`;
      document.getElementById('formMethod').value   = 'PUT';

      const codeInput = document.getElementById('pCode');
      codeInput.setAttribute('readonly', true);
      codeInput.classList.add('bg-body-secondary');

      document.getElementById('pCode').value     = @json(old('code', '')).toUpperCase().replace(/[^A-Z0-9]/g, '');
      document.getElementById('pName').value     = @json(old('name', ''));
      document.getElementById('pSpec').value     = @json(old('specification', ''));
      document.getElementById('pTracking').value = @json(old('tracking_type', 1));
      document.getElementById('pRotation').value = @json(old('stock_rotation', 1));
      document.getElementById(
        @json(old('status', '1')) == '1' ? 'pStatusActive' : 'pStatusInactive'
      ).checked = true;
      document.getElementById('pMinQty').value = @json(old('min_qty', 0));
      document.getElementById('pMaxQty').value = @json(old('max_qty', 0));
      document.getElementById('pLocation').value = @json(old('location_id', ''));
      const oldLoc2 = locations.find(l => l.id == @json(old('location_id', 'null')));
      document.getElementById('pLocationText').value = oldLoc2 ? `[${oldLoc2.code}] ${oldLoc2.name}` : '';

      setUomText(@json(old('uom_name', '')));

      const categoryId = p ? (p.category_id ?? '') : @json(old('category_id', ''));
      lockCategoryForEdit(categoryId);

      if (p && p.image_url) {
        showImagePreview(p.image_url, p.image_name);
      }

    } else {

      document.getElementById('productOffcanvasTitle').textContent = 'Thêm vật tư';
      document.getElementById('productForm').action = routeStore;
      document.getElementById('formMethod').value   = 'POST';

      toggleVariantMode(false);
      unlockCategoryForCreate();

      document.getElementById('pCode').value      = @json(old('code', '')).toUpperCase().replace(/[^A-Z0-9]/g, '');
      document.getElementById('pName').value      = @json(old('name', ''));
      setSelectValueSafe('pCategory', @json(old('category_id', '')));
      setUomText(@json(old('uom_name', '')));
      document.getElementById('pSpec').value      = @json(old('specification', ''));
      document.getElementById('pTracking').value  = @json(old('tracking_type', 1));
      document.getElementById('pRotation').value  = @json(old('stock_rotation', 1));
      document.getElementById(
        @json(old('status', '1')) == '1' ? 'pStatusActive' : 'pStatusInactive'
      ).checked = true;
      document.getElementById('pMinQty').value = @json(old('min_qty', 0));
      document.getElementById('pMaxQty').value = @json(old('max_qty', 0));

      document.getElementById('pLocation').value = @json(old('location_id', ''));
      const oldLoc3 = locations.find(l => l.id == @json(old('location_id', 'null')));
      document.getElementById('pLocationText').value = oldLoc3 ? `[${oldLoc3.code}] ${oldLoc3.name}` : '';
    }

    document.body.dataset.pfa = '';
    new coreui.OffCanvas(document.getElementById('productOffcanvas')).show();
  });

  function toggleVariantMode(isVariant) {
    const form = document.getElementById('productForm');
    form.action = isVariant ? routeStoreVariant : routeStore;

    document.getElementById('codeWrap').classList.toggle('d-none', isVariant);
    document.getElementById('variantCodeRow').classList.toggle('d-none', !isVariant);

    document.getElementById('nameNormalWrap').classList.toggle('d-none', isVariant);
    document.getElementById('nameVariantWrap').classList.toggle('d-none', !isVariant);

    document.getElementById('pCode').disabled        =  isVariant;
    document.getElementById('pName').disabled        =  isVariant;
    document.getElementById('pVariantCode').disabled = !isVariant;
    document.getElementById('pNameVariant').disabled = !isVariant;
    document.getElementById('pParentCode').disabled  = !isVariant;

    const lock = ['pCategory', 'pUomText', 'pTracking', 'pRotation'];
    lock.forEach(id => {
      const el = document.getElementById(id);
      if (el) el.disabled = isVariant;
    });

    if (!isVariant) {
      document.getElementById('pParentCode').value  = '';
      document.getElementById('pVariantCode').value = '';
    }
  }

  async function fetchParentProduct() {
    const parentCodeEl = document.getElementById('pParentCode');
    const parentCode    = parentCodeEl.value.trim();

    parentCodeEl.classList.remove('is-invalid');
    document.getElementById('pParentCodeError').textContent = '';
    if (!parentCode) return;

    try {
      const res  = await fetch(`{{ route('master.product.find') }}?code=${parentCode}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      });
      const data = await res.json();

      if (!res.ok) {

        parentCodeEl.classList.add('is-invalid');
        document.getElementById('pParentCodeError').textContent =
          data.error || 'Mã MenT gốc không tồn tại trong hệ thống.';
        return;
      }

      setSelectValueSafe('pCategory', data.category_id ?? '');
      setUomText(data.uom_name ?? '');
      document.getElementById('pTracking').value      = data.tracking_type;
      document.getElementById('pRotation').value      = data.stock_rotation;

      const nameVariantEl = document.getElementById('pNameVariant');
      nameVariantEl.value = nameVariantEl.value || data.name;

      if (nameVariantEl.value.trim()) {
        nameVariantEl.classList.remove('is-invalid');
        document.getElementById('pNameVariantError').textContent = '';
      }

      document.getElementById('pSpec').value           = data.specification;

      if (data.image_url) {
        showImagePreview(data.image_url);
      } else {
        resetImagePreview();
      }

    } catch {}
  }

  async function checkProductCodeUnique(inputEl, errorId) {
    const code = inputEl.value.trim();

    inputEl.classList.remove('is-invalid');
    document.getElementById(errorId).textContent = '';
    if (!code || inputEl.readOnly) return;

    try {
      const res = await fetch(
        `{{ route('master.product.checkCode') }}?code=${encodeURIComponent(code)}`,
        { headers: { 'X-Requested-With': 'XMLHttpRequest' } }
      );
      if (!res.ok) return; 
      const data = await res.json();

      if (data.exists) {
        inputEl.classList.add('is-invalid');
        document.getElementById(errorId).textContent = 'Mã MenT đã tồn tại.';
      }
    } catch {}
  }

  function validateMinMaxQty() {
    const minEl = document.getElementById('pMinQty');
    const maxEl = document.getElementById('pMaxQty');
    const min   = parseInt(minEl.value || '0', 10);
    const max   = parseInt(maxEl.value || '0', 10);

    minEl.classList.remove('is-invalid');
    maxEl.classList.remove('is-invalid');
    document.getElementById('pMinQtyError').textContent = '';
    document.getElementById('pMaxQtyError').textContent = '';

    if (min > max) {
      maxEl.classList.add('is-invalid');
      document.getElementById('pMaxQtyError').textContent =
        'Ngưỡng tối thiểu không được vượt quá ngưỡng tối đa.';
      return false;
    }
    return true;
  }

  document.getElementById('productForm').addEventListener('submit', function (e) {
    resolveLocation();
    resolveUom();

    const isVariant = document.getElementById('pIsVariant').checked;
    let firstInvalid = null;

    const markInvalid = function (el, errorId, msg) {
      el.classList.add('is-invalid');
      document.getElementById(errorId).textContent = msg;
      firstInvalid = firstInvalid || el;
    };
    const clearInvalid = function (el, errorId) {
      el.classList.remove('is-invalid');
      document.getElementById(errorId).textContent = '';
    };

    if (isVariant) {
      const parentCodeEl = document.getElementById('pParentCode');
      const nameEl        = document.getElementById('pNameVariant');

      clearInvalid(parentCodeEl, 'pParentCodeError');
      clearInvalid(nameEl, 'pNameVariantError');

      if (!parentCodeEl.value.trim()) {
        markInvalid(parentCodeEl, 'pParentCodeError', 'Vui lòng nhập mã MenT gốc.');
      }
      if (!nameEl.value.trim()) {
        markInvalid(nameEl, 'pNameVariantError', 'Vui lòng nhập tên biến thể.');
      }
    } else {
      const nameEl    = document.getElementById('pName');
      const catEl     = document.getElementById('pCategory');
      const uomTextEl = document.getElementById('pUomText');

      clearInvalid(nameEl, 'pNameError');
      clearInvalid(catEl, 'pCategoryError');
      clearInvalid(uomTextEl, 'pUomError');

      if (!nameEl.value.trim()) {
        markInvalid(nameEl, 'pNameError', 'Vui lòng nhập tên vật tư.');
      }
      if (!catEl.disabled && !catEl.value) {
        markInvalid(catEl, 'pCategoryError', 'Vui lòng chọn danh mục vật tư.');
      }
      if (!uomTextEl.disabled && !uomTextEl.value.trim()) {
        markInvalid(uomTextEl, 'pUomError', 'Vui lòng nhập đơn vị tính.');
      }

      const alertEl = document.getElementById('pAlertExpiry');
      clearInvalid(alertEl, 'pAlertExpiryError');
      if (alertEl.required && !alertEl.value) {
        markInvalid(alertEl, 'pAlertExpiryError', 'Vui lòng nhập số ngày cảnh báo trước hết hạn khi dùng FEFO.');
      }
    }

    if (firstInvalid) {
      e.preventDefault();
      firstInvalid.focus();
      return;
    }

    if (!validateMinMaxQty()) {
      e.preventDefault();
      document.getElementById('pMaxQty').focus();
      return;
    }

    const codeEl        = isVariant ? document.getElementById('pVariantCode') : document.getElementById('pCode');
    const parentCodeEl2 = document.getElementById('pParentCode');
    if (codeEl.classList.contains('is-invalid') || (isVariant && parentCodeEl2.classList.contains('is-invalid'))) {
      e.preventDefault();
      (codeEl.classList.contains('is-invalid') ? codeEl : parentCodeEl2).focus();
      return;
    }

    const locationText = document.getElementById('pLocationText').value.trim();
    const locationId    = document.getElementById('pLocation').value;
    if (locationText && !locationId) {
      document.getElementById('pLocationText').classList.add('is-invalid');
      document.getElementById('pLocationError').textContent = 'Vị trí không tồn tại trong hệ thống.';
      document.getElementById('pLocationText').focus();
      e.preventDefault();
      return;
    }

    const btn     = document.getElementById('productSubmitBtn');
    const spinner = document.getElementById('productSubmitSpinner');
    const label   = document.getElementById('productSubmitLabel');

    btn.disabled = true;
    spinner.classList.remove('d-none');
    label.textContent = 'Đang lưu...';
  });

  document.getElementById('productOffcanvas').addEventListener('hidden.coreui.offcanvas', function () {
    const btn     = document.getElementById('productSubmitBtn');
    const spinner = document.getElementById('productSubmitSpinner');
    const label   = document.getElementById('productSubmitLabel');

    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  });

  document.querySelectorAll('[data-preview]').forEach(function(thumb) {
    thumb.addEventListener('mouseenter', function(e) {
      const popup = document.getElementById('imgPreviewPopup');
      document.getElementById('imgPreviewPopupImg').src = this.dataset.preview;
      popup.style.display = 'block';
    });
    thumb.addEventListener('mousemove', function(e) {
      const popup = document.getElementById('imgPreviewPopup');
      popup.style.left = (e.clientX + 16) + 'px';
      popup.style.top  = (e.clientY - 110) + 'px';
    });
    thumb.addEventListener('mouseleave', function() {
      document.getElementById('imgPreviewPopup').style.display = 'none';
    });
  });

  function resolveUom() {
    const text = document.getElementById('pUomText').value.trim();
    document.getElementById('pUom').value = text;
  }

  function resolveLocation() {
    const text  = document.getElementById('pLocationText').value.trim();
    const el    = document.getElementById('pLocationText');
    const hid   = document.getElementById('pLocation');
    const err   = document.getElementById('pLocationError');
    const match = locations.find(l => `[${l.code}] ${l.name}` === text);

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
</script>

  @vite('resources/js/product/product-index.js')
@endpush
