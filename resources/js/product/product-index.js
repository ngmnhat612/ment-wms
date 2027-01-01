import { initImageZoomModal } from './image-zoom-modal';

function onReady(fn) {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fn);
  } else {
    fn();
  }
}

function readConfig() {
  const el = document.getElementById('product-index-config');
  if (!el) return null;
  try {
    return JSON.parse(el.textContent || '{}');
  } catch {
    return null;
  }
}

const config = readConfig();

if (config) {
  const {
    routeStore,
    routeStoreVariant,
    routeBase,
    routeFind,
    routeCheckCode,
    productsMap = {},
    locations = [],
    serverErrors = [],
    old = {},
  } = config;

  function lockCategoryForEdit(categoryId) {
    const catSelect = document.getElementById('pCategory');
    const catHidden = document.getElementById('pCategoryHidden');

    const matched = catSelect.querySelector(`option[value="${categoryId}"]`);
    if (matched && matched.dataset.inactive === '1') {
      matched.classList.remove('d-none');
    }

    catSelect.value = categoryId ?? '';
    catSelect.disabled = true;
    catSelect.classList.add('bg-body-secondary');
    catHidden.name = 'category_id';
    catHidden.value = categoryId ?? '';
  }

  function unlockCategoryForCreate() {
    const catSelect = document.getElementById('pCategory');
    const catHidden = document.getElementById('pCategoryHidden');

    catSelect.querySelectorAll('option[data-inactive="1"]').forEach((opt) => {
      opt.classList.add('d-none');
    });

    catSelect.disabled = false;
    catSelect.classList.remove('bg-body-secondary');
    catHidden.name = '';
    catHidden.value = '';
  }

  function setSelectValueSafe(selectId, value) {
    const select = document.getElementById(selectId);
    const matched = value !== '' && value !== null ? select.querySelector(`option[value="${value}"]`) : null;

    if (matched && matched.dataset.inactive === '1') {
      matched.classList.remove('d-none');
    }

    select.value = matched ? value : '';
  }

  function setUomText(name) {
    document.getElementById('pUomText').value = name ?? '';
    document.getElementById('pUom').value = name ?? '';
  }

  function toggleLocationInheritedHint(isInherited) {
    const hint = document.getElementById('pLocationInheritedHint');
    if (hint) hint.classList.toggle('d-none', !isInherited);
  }

  function syncRotationExpiry(rotation, value = '') {
    const wrap = document.getElementById('alertExpiryWrap');
    const input = document.getElementById('pAlertExpiry');
    const isFEFO = String(rotation) === '2';
    wrap?.classList.toggle('d-none', !isFEFO);
    if (input) {
      input.required = isFEFO;
      input.value = isFEFO ? (value ?? '') : '';
    }
  }

  function showImagePreview(src, fileName = '') {
    const img = document.getElementById('imagePreview');
    const icon = document.getElementById('imageIcon');
    const btn = document.getElementById('clearImageBtn');
    const nameDsp = document.getElementById('fileNameDisplay');

    if (img) {
      img.src = src;
      img.classList.remove('d-none');
    }
    if (icon) icon.classList.add('d-none');
    if (btn) btn.classList.remove('d-none');
    if (nameDsp) {
      const fallback = src && !src.startsWith('data:') ? decodeURIComponent(src.split('/').pop()) : '';
      const text = fileName || fallback || 'Không tệp nào được chọn';
      nameDsp.textContent = text;
      nameDsp.title = text;
    }
  }

  function resetImagePreview() {
    const img = document.getElementById('imagePreview');
    const icon = document.getElementById('imageIcon');
    const btn = document.getElementById('clearImageBtn');
    const nameDsp = document.getElementById('fileNameDisplay');

    if (img) {
      img.src = '';
      img.classList.add('d-none');
    }
    if (icon) icon.classList.remove('d-none');
    if (btn) btn.classList.add('d-none');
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
      reader.onload = (e) => showImagePreview(e.target.result, input.files[0].name);
      reader.readAsDataURL(input.files[0]);
      document.getElementById('removeImage').value = '0';
    }
  }

  function toggleVariantMode(isVariant) {
    const form = document.getElementById('productForm');
    form.action = isVariant ? routeStoreVariant : routeStore;

    document.getElementById('codeWrap').classList.toggle('d-none', isVariant);
    document.getElementById('variantCodeRow').classList.toggle('d-none', !isVariant);

    document.getElementById('nameNormalWrap').classList.toggle('d-none', isVariant);
    document.getElementById('nameVariantWrap').classList.toggle('d-none', !isVariant);

    document.getElementById('pCode').disabled = isVariant;
    document.getElementById('pName').disabled = isVariant;
    document.getElementById('pVariantCode').disabled = !isVariant;
    document.getElementById('pNameVariant').disabled = !isVariant;
    document.getElementById('pParentCode').disabled = !isVariant;

    ['pCategory', 'pUomText', 'pTracking', 'pRotation'].forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.disabled = isVariant;
    });

    if (!isVariant) {
      document.getElementById('pParentCode').value = '';
      document.getElementById('pVariantCode').value = '';
    }
  }

  function openForm(id = null) {
    const offcanvasEl = document.getElementById('productOffcanvas');
    const offcanvas = new window.coreui.OffCanvas(offcanvasEl);
    const form = document.getElementById('productForm');
    const title = document.getElementById('productOffcanvasTitle');
    const method = document.getElementById('formMethod');
    const codeInput = document.getElementById('pCode');

    form.reset();
    document.getElementById('pStatusActive').checked = true;
    resetImagePreview();
    offcanvasEl.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    offcanvasEl.querySelectorAll('.invalid-feedback').forEach((el) => {
      el.textContent = '';
    });

    const oldAlert = form.querySelector('.alert-danger');
    if (oldAlert) oldAlert.remove();

    document.getElementById('pIsVariant').checked = false;
    toggleVariantMode(false);
    document.getElementById('variantToggleWrap').classList.toggle('d-none', Boolean(id));

    codeInput.removeAttribute('readonly');
    codeInput.classList.remove('bg-body-secondary');

    if (id && productsMap[id]) {
      const p = productsMap[id];
      title.textContent = 'Chỉnh sửa vật tư';
      form.action = `${routeBase}/${id}`;
      method.value = 'PUT';
      document.getElementById('pLockVersion').value = p.lock_version ?? 1;

      codeInput.value = p.code;
      document.getElementById('pName').value = p.name;
      setUomText(p.uom_name ?? '');
      document.getElementById('pSpec').value = p.specification;
      document.getElementById('pTracking').value = p.tracking_type;
      document.getElementById('pRotation').value = p.stock_rotation;
      syncRotationExpiry(p.stock_rotation, p.alert_before_expiry ?? '');
      document.getElementById(p.status == 1 ? 'pStatusActive' : 'pStatusInactive').checked = true;
      document.getElementById('pMinQty').value = p.min_qty ?? 0;
      document.getElementById('pMaxQty').value = p.max_qty ?? 0;
      document.getElementById('pLocationText').value = p.location_text ?? '';
      document.getElementById('pLocation').value = p.location_id ?? '';
      toggleLocationInheritedHint(p.location_inherited);

      if (p.image_url) {
        showImagePreview(p.image_url, p.image_name);
      }

      codeInput.setAttribute('readonly', true);
      codeInput.classList.add('bg-body-secondary');

      lockCategoryForEdit(p.category_id);
    } else {
      title.textContent = 'Thêm vật tư';
      form.action = routeStore;
      method.value = 'POST';
      document.getElementById('pLockVersion').value = '';

      unlockCategoryForCreate();
      syncRotationExpiry('1', '');
      document.getElementById('pMinQty').value = 0;
      document.getElementById('pMaxQty').value = 0;
      document.getElementById('pLocationText').value = '';
      document.getElementById('pLocation').value = '';
      toggleLocationInheritedHint(false);
    }

    offcanvas.show();
    setTimeout(() => document.getElementById('pName').focus(), 400);
  }

  async function fetchParentProduct() {
    const parentCodeEl = document.getElementById('pParentCode');
    const parentCode = parentCodeEl.value.trim();

    parentCodeEl.classList.remove('is-invalid');
    document.getElementById('pParentCodeError').textContent = '';
    if (!parentCode) return;

    try {
      const res = await fetch(`${routeFind}?code=${encodeURIComponent(parentCode)}`, {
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
      document.getElementById('pTracking').value = data.tracking_type;
      document.getElementById('pRotation').value = data.stock_rotation;

      const nameVariantEl = document.getElementById('pNameVariant');
      nameVariantEl.value = nameVariantEl.value || data.name;

      if (nameVariantEl.value.trim()) {
        nameVariantEl.classList.remove('is-invalid');
        document.getElementById('pNameVariantError').textContent = '';
      }

      document.getElementById('pSpec').value = data.specification;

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
      const res = await fetch(`${routeCheckCode}?code=${encodeURIComponent(code)}`, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
      });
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
    const min = parseInt(minEl.value || '0', 10);
    const max = parseInt(maxEl.value || '0', 10);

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

  function resolveUom() {
    const text = document.getElementById('pUomText').value.trim();
    document.getElementById('pUom').value = text;
  }

  function resolveLocation() {
    const text = document.getElementById('pLocationText').value.trim();
    const el = document.getElementById('pLocationText');
    const hid = document.getElementById('pLocation');
    const err = document.getElementById('pLocationError');
    const match = locations.find((l) => `[${l.code}] ${l.name}` === text);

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

  Object.assign(window, {
    openForm,
    toggleVariantMode,
    fetchParentProduct,
    checkProductCodeUnique,
    validateMinMaxQty,
    previewImage,
    clearImage,
    resolveUom,
    resolveLocation,
  });

  onReady(() => {
    initImageZoomModal();

    const pCodeEl = document.getElementById('pCode');
    pCodeEl?.addEventListener('input', function () {
      const pos = this.selectionStart;
      this.value = this.value.toUpperCase();
      this.setSelectionRange(pos, pos);
    });

    const pRotationEl = document.getElementById('pRotation');
    pRotationEl?.addEventListener('change', function () {
      syncRotationExpiry(this.value, document.getElementById('pAlertExpiry').value);
    });

    const productForm = document.getElementById('productForm');
    productForm?.addEventListener('submit', (e) => {
      resolveLocation();
      resolveUom();

      const isVariant = document.getElementById('pIsVariant').checked;
      let firstInvalid = null;

      const markInvalid = (el, errorId, msg) => {
        el.classList.add('is-invalid');
        document.getElementById(errorId).textContent = msg;
        firstInvalid = firstInvalid || el;
      };
      const clearInvalid = (el, errorId) => {
        el.classList.remove('is-invalid');
        document.getElementById(errorId).textContent = '';
      };

      if (isVariant) {
        const parentCodeEl = document.getElementById('pParentCode');
        const nameEl = document.getElementById('pNameVariant');

        clearInvalid(parentCodeEl, 'pParentCodeError');
        clearInvalid(nameEl, 'pNameVariantError');

        if (!parentCodeEl.value.trim()) {
          markInvalid(parentCodeEl, 'pParentCodeError', 'Vui lòng nhập mã MenT gốc.');
        }
        if (!nameEl.value.trim()) {
          markInvalid(nameEl, 'pNameVariantError', 'Vui lòng nhập tên biến thể.');
        }
      } else {
        const nameEl = document.getElementById('pName');
        const catEl = document.getElementById('pCategory');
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

      const codeEl = isVariant ? document.getElementById('pVariantCode') : document.getElementById('pCode');
      const parentCodeEl2 = document.getElementById('pParentCode');
      if (codeEl.classList.contains('is-invalid') || (isVariant && parentCodeEl2.classList.contains('is-invalid'))) {
        e.preventDefault();
        (codeEl.classList.contains('is-invalid') ? codeEl : parentCodeEl2).focus();
        return;
      }

      const locationText = document.getElementById('pLocationText').value.trim();
      const locationId = document.getElementById('pLocation').value;
      if (locationText && !locationId) {
        document.getElementById('pLocationText').classList.add('is-invalid');
        document.getElementById('pLocationError').textContent = 'Vị trí không tồn tại trong hệ thống.';
        document.getElementById('pLocationText').focus();
        e.preventDefault();
        return;
      }

      const btn = document.getElementById('productSubmitBtn');
      const spinner = document.getElementById('productSubmitSpinner');
      const label = document.getElementById('productSubmitLabel');

      btn.disabled = true;
      spinner.classList.remove('d-none');
      label.textContent = 'Đang lưu...';
    });

    const offcanvasEl = document.getElementById('productOffcanvas');
    offcanvasEl?.addEventListener('hidden.coreui.offcanvas', () => {
      const btn = document.getElementById('productSubmitBtn');
      const spinner = document.getElementById('productSubmitSpinner');
      const label = document.getElementById('productSubmitLabel');

      btn.disabled = false;
      spinner.classList.add('d-none');
      label.textContent = 'Lưu';
    });

    document.querySelectorAll('[data-preview]').forEach((thumb) => {
      thumb.addEventListener('mouseenter', function () {
        const popup = document.getElementById('imgPreviewPopup');
        document.getElementById('imgPreviewPopupImg').src = this.dataset.preview;
        popup.style.display = 'block';
      });
      thumb.addEventListener('mousemove', (e) => {
        const popup = document.getElementById('imgPreviewPopup');
        popup.style.left = `${e.clientX + 16}px`;
        popup.style.top = `${e.clientY - 110}px`;
      });
      thumb.addEventListener('mouseleave', () => {
        document.getElementById('imgPreviewPopup').style.display = 'none';
      });
    });

    const pfa = (document.body.dataset.pfa || '').trim();
    if (!pfa) return;

    if (serverErrors.length > 0 && productForm) {
      const alertBox = document.createElement('div');
      alertBox.className = 'alert alert-danger alert-dismissible mb-3';
      alertBox.setAttribute('role', 'alert');

      const titleEl = document.createElement('strong');
      titleEl.textContent = 'Kiểm tra lại:';
      alertBox.appendChild(titleEl);

      const listEl = document.createElement('ul');
      listEl.className = 'mb-0 mt-1 ps-3';
      serverErrors.forEach((msg) => {
        const li = document.createElement('li');
        li.textContent = msg;
        listEl.appendChild(li);
      });
      alertBox.appendChild(listEl);

      const closeBtn = document.createElement('button');
      closeBtn.type = 'button';
      closeBtn.className = 'btn-close';
      closeBtn.setAttribute('data-coreui-dismiss', 'alert');
      alertBox.appendChild(closeBtn);

      productForm.prepend(alertBox);
    }

    const findOldLocation = () => locations.find((l) => l.id == old.location_id);

    if (pfa === 'variant') {
      document.getElementById('productOffcanvasTitle').textContent = 'Thêm biến thể';
      productForm.action = routeStoreVariant;
      document.getElementById('formMethod').value = 'POST';

      document.getElementById('pIsVariant').checked = true;
      toggleVariantMode(true);

      document.getElementById('pParentCode').value = String(old.parent_code ?? '');
      document.getElementById('pVariantCode').value = String(old.code ?? '').toUpperCase().replace(/[^A-Z0-9.]/g, '');
      document.getElementById('pNameVariant').value = String(old.name ?? '');
      document.getElementById('pSpec').value = String(old.specification ?? '');
      document.getElementById(String(old.status ?? '1') === '1' ? 'pStatusActive' : 'pStatusInactive').checked = true;
      document.getElementById('pMinQty').value = old.min_qty ?? 0;
      document.getElementById('pMaxQty').value = old.max_qty ?? 0;
      document.getElementById('pLocation').value = old.location_id ?? '';
      const oldLoc1 = findOldLocation();
      document.getElementById('pLocationText').value = oldLoc1 ? `[${oldLoc1.code}] ${oldLoc1.name}` : '';
    } else if (pfa.startsWith('update:')) {
      const id = pfa.split(':')[1];
      const p = productsMap[id] ?? null;

      document.getElementById('productOffcanvasTitle').textContent = 'Chỉnh sửa vật tư';

      toggleVariantMode(false);
      document.getElementById('variantToggleWrap').classList.add('d-none');

      productForm.action = `${routeBase}/${id}`;
      document.getElementById('formMethod').value = 'PUT';
      document.getElementById('pLockVersion').value = old.lock_version ?? (p ? (p.lock_version ?? 1) : '');

      const codeInput = document.getElementById('pCode');
      codeInput.setAttribute('readonly', true);
      codeInput.classList.add('bg-body-secondary');

      codeInput.value = (old.code !== null && old.code !== undefined ? String(old.code) : (p?.code ?? ''))
        .toUpperCase()
        .replace(/[^A-Z0-9.]/g, '');
      document.getElementById('pName').value = old.name ?? (p?.name ?? '');
      document.getElementById('pSpec').value = old.specification ?? (p?.specification ?? '');
      document.getElementById('pTracking').value = old.tracking_type ?? (p?.tracking_type ?? 1);
      const rotUpdate = old.stock_rotation ?? (p?.stock_rotation ?? 1);
      document.getElementById('pRotation').value = rotUpdate;
      syncRotationExpiry(rotUpdate, old.alert_before_expiry ?? (p?.alert_before_expiry ?? ''));
      document.getElementById(String(old.status ?? '1') === '1' ? 'pStatusActive' : 'pStatusInactive').checked = true;
      document.getElementById('pMinQty').value = old.min_qty ?? 0;
      document.getElementById('pMaxQty').value = old.max_qty ?? 0;
      document.getElementById('pLocation').value = old.location_id ?? '';
      const oldLoc2 = findOldLocation();
      document.getElementById('pLocationText').value = oldLoc2 ? `[${oldLoc2.code}] ${oldLoc2.name}` : '';

      setUomText(old.uom_name ?? '');

      const categoryId = p ? (p.category_id ?? '') : (old.category_id ?? '');
      lockCategoryForEdit(categoryId);

      if (p && p.image_url) {
        showImagePreview(p.image_url, p.image_name);
      }
    } else {
      document.getElementById('productOffcanvasTitle').textContent = 'Thêm vật tư';
      productForm.action = routeStore;
      document.getElementById('formMethod').value = 'POST';

      toggleVariantMode(false);
      unlockCategoryForCreate();

      document.getElementById('pCode').value = String(old.code ?? '').toUpperCase().replace(/[^A-Z0-9]/g, '');
      document.getElementById('pName').value = String(old.name ?? '');
      setSelectValueSafe('pCategory', old.category_id ?? '');
      setUomText(old.uom_name ?? '');
      document.getElementById('pSpec').value = String(old.specification ?? '');
      document.getElementById('pTracking').value = old.tracking_type ?? 1;
      const rotCreate = old.stock_rotation ?? 1;
      document.getElementById('pRotation').value = rotCreate;
      syncRotationExpiry(rotCreate, old.alert_before_expiry ?? '');
      document.getElementById(String(old.status ?? '1') === '1' ? 'pStatusActive' : 'pStatusInactive').checked = true;
      document.getElementById('pMinQty').value = old.min_qty ?? 0;
      document.getElementById('pMaxQty').value = old.max_qty ?? 0;

      document.getElementById('pLocation').value = old.location_id ?? '';
      const oldLoc3 = findOldLocation();
      document.getElementById('pLocationText').value = oldLoc3 ? `[${oldLoc3.code}] ${oldLoc3.name}` : '';
    }

    document.body.dataset.pfa = '';
    new window.coreui.OffCanvas(offcanvasEl).show();
  });
} else {
  onReady(() => initImageZoomModal());
}
