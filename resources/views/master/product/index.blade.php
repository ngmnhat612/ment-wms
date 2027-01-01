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
        <x-ui.button variant="add" onclick="openForm()" />
      @endcan
    </x-slot:actions>
  </x-ui.page-header>

  <div class="card">
    <div class="card-header">
      <x-ui.filter-bar :action="route('master.product.index')" :reset-url="route('master.product.index')">
        <div class="col-md-6 col-xl-3">
          <x-ui.search-input name="search" :maxlength="500" placeholder="Tìm kiếm theo mã hoặc tên vật tư" />
        </div>
        <div class="col-md-6 col-xl-3">
          <x-ui.search-input name="search_spec" :maxlength="500" placeholder="Tìm kiếm theo thông số kỹ thuật" />
        </div>
        <div class="col-md-4 col-xl-2">
          <x-ui.autocomplete name="category_id" :options="$categories" :value="request('category_id')" placeholder="Danh mục" autosubmit />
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

    <x-ui.data-table :paginator="$products" label="vật tư" :nowrap-head="false">
      <x-slot:head>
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
      </x-slot:head>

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
                <x-ui.icon name="cil-image" size="sm" class="text-body-tertiary" />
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
                <x-ui.row-action type="edit" onclick="openForm({{ $product->id }})" />
              @endcan
              @can('product.delete')
                <x-ui.row-action type="delete" :delete-id="$product->id" :delete-name="$product->name" />
              @endcan
            </x-ui.row-actions>
          </td>
        </tr>
      @empty
        <x-ui.empty-state :colspan="10" icon="cil-storage" text="Chưa có vật tư nào" />
      @endforelse
    </x-ui.data-table>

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
        <input type="hidden" name="lock_version" id="pLockVersion" value="">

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
              <x-ui.icon id="imageIcon" name="cil-image" size="2xl" class="text-body-tertiary" />
            </div>
            <div class="flex-grow-1 min-w-0">
              <div class="d-flex align-items-center gap-2">
                <input type="file" id="pImage" name="image" class="d-none"
                      accept="image/jpeg,image/png,image/webp"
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
          <div class="col-12 mb-3 d-none" id="alertExpiryWrap">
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

        <x-ui.status-radio name="status" id-prefix="pStatus" class="mb-4" />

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
  @php
    $productsMapData = $products->mapWithKeys(function ($p) {
        $ownRule           = $p->putawayRule;
        $catRule           = $p->category?->putawayRule;
        $effectiveLocation = $ownRule?->destinationLocation ?? $catRule?->destinationLocation;
        $isInherited       = ! $ownRule && $catRule && $catRule->location_id;

        return [$p->id => [
            'id'                  => $p->id,
            'code'                => $p->code,
            'name'                => $p->name,
            'category_id'         => $p->category_id,
            'uom_id'              => $p->uom_id,
            'uom_name'            => $p->uom?->name ?? '',
            'specification'       => $p->specification ?? '',
            'tracking_type'       => $p->tracking_type?->value ?? 1,
            'stock_rotation'      => $p->stock_rotation?->value ?? 1,
            'alert_before_expiry' => $p->alert_before_expiry,
            'status'              => $p->status?->value ?? 1,
            'image_path'          => $p->image_path ?? '',
            'image_url'           => $p->image_path ? Storage::url($p->image_path) : '',
            'image_name'          => $p->image_path ? basename($p->image_path) : '',
            'min_qty'             => (int) ($p->reorderRule->min_qty ?? 0),
            'max_qty'             => (int) ($p->reorderRule->max_qty ?? 0),
            'location_id'         => $effectiveLocation->id ?? null,
            'location_text'       => $effectiveLocation
                                        ? '[' . $effectiveLocation->code . '] ' . $effectiveLocation->name
                                        : '',
            'location_inherited'  => $isInherited,
            'lock_version'        => (int) ($p->lock_version ?? 1),
        ]];
    });

    $productIndexConfig = [
        'routeStore'        => route('master.product.store'),
        'routeStoreVariant' => route('master.product.storeVariant'),
        'routeBase'         => url('master/product'),
        'routeFind'         => route('master.product.find'),
        'routeCheckCode'    => route('master.product.checkCode'),
        'productsMap'       => $productsMapData,
        'locations'         => $locations->map(fn ($l) => ['id' => $l->id, 'code' => $l->code, 'name' => $l->name])->values(),
        'serverErrors'      => $errors->all(),
        'old'               => [
            'parent_code'         => old('parent_code', ''),
            'code'                => old('code'),
            'name'                => old('name'),
            'category_id'         => old('category_id', ''),
            'uom_name'            => old('uom_name', ''),
            'specification'       => old('specification'),
            'tracking_type'       => old('tracking_type'),
            'stock_rotation'      => old('stock_rotation'),
            'alert_before_expiry' => old('alert_before_expiry'),
            'status'              => old('status', '1'),
            'min_qty'             => old('min_qty', 0),
            'max_qty'             => old('max_qty', 0),
            'location_id'         => old('location_id'),
            'lock_version'        => old('lock_version'),
        ],
    ];
  @endphp

  <script type="application/json" id="product-index-config">@json($productIndexConfig)</script>
  @vite('resources/js/product/product-index.js')
@endpush
