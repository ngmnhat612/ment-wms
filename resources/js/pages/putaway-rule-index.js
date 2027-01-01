function onReady(fn) {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fn);
  } else {
    fn();
  }
}

function readConfig() {
  const el = document.getElementById('putaway-rule-config');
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
    routeBase,
    products = [],
    allProducts = [],
    reopen = null,
  } = config;

  let currentInactiveProductId = null;

  function productLabel(p, inactive = false) {
    const base = `${p.code} - ${p.name}`;
    return inactive ? `${base} (Ngưng hoạt động)` : base;
  }

  function allowedProductPool() {
    if (currentInactiveProductId == null) return products;
    const extra = allProducts.find((p) => p.id == currentInactiveProductId);
    return extra ? [...products, extra] : products;
  }

  function refreshProductDatalist() {
    const datalist = document.getElementById('productDatalist');
    const frag = document.createDocumentFragment();
    allowedProductPool().forEach((p) => {
      const opt = document.createElement('option');
      opt.value = productLabel(p, p.id == currentInactiveProductId);
      frag.appendChild(opt);
    });
    datalist.replaceChildren(frag);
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
      .forEach((opt) => opt.classList.add('d-none'));
  }

  function toggleApplyOn(type) {
    document.getElementById('productField').classList.toggle('d-none', type !== 'product');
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
    const el = document.getElementById('rProductText');
    const hid = document.getElementById('rProduct');
    const err = document.getElementById('rProductError');
    const text = el.value.trim();
    const match = allowedProductPool().find((p) => productLabel(p, p.id == currentInactiveProductId) === text);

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

  function clearValidation() {
    document.querySelectorAll('#ruleForm .is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    document.getElementById('rProductError').textContent = '';
    document.getElementById('rCategoryError').textContent = '';
    document.getElementById('rLocationError').textContent = '';
  }

  function openModal(
    id = null,
    applyOn = 'product',
    productId = null,
    categoryId = null,
    locationId = null,
    status = 1,
    note = '',
    lockVersion = null,
    preserveErrors = false
  ) {
    const modal = window.coreui.Modal.getOrCreateInstance(document.getElementById('ruleModal'));
    const form = document.getElementById('ruleForm');
    const title = document.getElementById('ruleModalLabel');
    const method = document.getElementById('formMethod');

    if (!preserveErrors) {
      clearValidation();
      document.querySelectorAll('#ruleForm .invalid-feedback.d-block').forEach((el) => el.remove());
    }

    const isProductInactive = productId != null && !products.some((p) => p.id == productId);
    currentInactiveProductId = isProductInactive ? productId : null;
    refreshProductDatalist();

    if (id) {
      title.textContent = 'Chỉnh sửa quy tắc';
      form.action = `${routeBase}/${id}`;
      method.value = 'PUT';
      document.getElementById('rRuleId').value = id;
      document.getElementById('rLockVersion').value = lockVersion ?? '';
      document.getElementById('applyProduct').disabled = true;
      document.getElementById('applyCategory').disabled = true;
      document.getElementById('rProductText').setAttribute('disabled', true);
      document.getElementById('rCategory').setAttribute('disabled', true);

      revealInactiveOptionIfNeeded('rCategory', categoryId);
      revealInactiveOptionIfNeeded('rLocation', locationId);
    } else {
      title.textContent = 'Thêm quy tắc';
      form.action = routeStore;
      method.value = 'POST';
      document.getElementById('rRuleId').value = '';
      if (!preserveErrors) form.reset();
      document.getElementById('rLockVersion').value = '';
      document.getElementById('applyProduct').disabled = false;
      document.getElementById('applyCategory').disabled = false;
      document.getElementById('rProductText').removeAttribute('disabled');
      document.getElementById('rCategory').removeAttribute('disabled');

      hideAllInactiveOptions('rCategory');
      hideAllInactiveOptions('rLocation');
    }

    const type = applyOn || 'product';
    document.getElementById(type === 'product' ? 'applyProduct' : 'applyCategory').checked = true;
    toggleApplyOn(type);

    const prod = allowedProductPool().find((p) => p.id == productId);
    document.getElementById('rProductText').value = prod ? productLabel(prod, prod.id == currentInactiveProductId) : '';
    document.getElementById('rProduct').value = productId ?? '';

    document.getElementById('rCategory').value = categoryId ?? '';
    document.getElementById('rCategoryHidden').value = categoryId ?? '';

    document.getElementById('rLocation').value = locationId ?? '';
    document.getElementById('rNote').value = note;
    document.getElementById(status == 1 ? 'rStatusActive' : 'rStatusInactive').checked = true;

    modal.show();
  }

  function resetSubmitButton() {
    const btn = document.getElementById('rSubmitBtn');
    const spinner = document.getElementById('rSubmitSpinner');
    const label = document.getElementById('rSubmitLabel');
    btn.disabled = false;
    spinner.classList.add('d-none');
    label.textContent = 'Lưu';
  }

  Object.assign(window, { openModal, toggleApplyOn });

  onReady(() => {
    document.getElementById('rProductText')?.addEventListener('input', function () {
      this.classList.remove('is-invalid');
      document.getElementById('rProductError').textContent = '';
      document.querySelectorAll('#productField .invalid-feedback.d-block').forEach((el) => el.remove());
      resolveProduct(false);
    });

    document.getElementById('rCategory')?.addEventListener('change', function () {
      this.classList.remove('is-invalid');
      document.getElementById('rCategoryHidden').value = this.value;
      document.getElementById('rCategoryError').textContent = '';
      document.querySelectorAll('#categoryField .invalid-feedback.d-block').forEach((el) => el.remove());
    });

    document.getElementById('rLocation')?.addEventListener('change', function () {
      this.classList.remove('is-invalid');
      document.getElementById('rLocationError').textContent = '';
      document.querySelectorAll('#locationField .invalid-feedback.d-block').forEach((el) => el.remove());
    });

    document.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-edit-putaway]');
      if (!btn) return;
      const item = JSON.parse(btn.dataset.editPutaway);
      openModal(item.id, item.apply_on, item.product_id, item.category_id, item.location_id, item.status, item.note, item.lock_version);
    });

    document.getElementById('ruleForm')?.addEventListener('submit', (e) => {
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

      const btn = document.getElementById('rSubmitBtn');
      const spinner = document.getElementById('rSubmitSpinner');
      const label = document.getElementById('rSubmitLabel');
      btn.disabled = true;
      spinner.classList.remove('d-none');
      label.textContent = 'Đang lưu...';
    });

    const modalEl = document.getElementById('ruleModal');
    modalEl?.addEventListener('shown.coreui.modal', () => {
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

    modalEl?.addEventListener('hidden.coreui.modal', resetSubmitButton);

    if (reopen) {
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
    }
  });
}
