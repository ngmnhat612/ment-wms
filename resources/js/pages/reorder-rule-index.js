function onReady(fn) {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fn);
  } else {
    fn();
  }
}

function readConfig() {
  const el = document.getElementById('reorder-rule-config');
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
    routeIndex,
    routeStore,
    routeBase,
    products = [],
    employees = [],
    allProducts = [],
    allEmployees = [],
    hasServerErrors = false,
    reopen = null,
    errorFields = [],
  } = config;

  let currentInactiveProductId = null;
  let currentInactiveEmployeeId = null;

  function productLabel(p, inactive = false) {
    const base = `${p.code} - ${p.name}`;
    return inactive ? `${base} (Ngưng hoạt động)` : base;
  }

  function employeeLabel(e, inactive = false) {
    const base = `${e.name} (${e.code})`;
    return inactive ? `${base} - Ngưng hoạt động` : base;
  }

  function allowedProductPool() {
    if (currentInactiveProductId == null) return products;
    const extra = allProducts.find((p) => p.id == currentInactiveProductId);
    return extra ? [...products, extra] : products;
  }

  function allowedEmployeePool() {
    if (currentInactiveEmployeeId == null) return employees;
    const extra = allEmployees.find((e) => e.id == currentInactiveEmployeeId);
    return extra ? [...employees, extra] : employees;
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

  function resolveEmployee(strict = false) {
    const el = document.getElementById('rEmployeeText');
    const hid = document.getElementById('rEmployee');
    const err = document.getElementById('rEmployeeError');
    const text = el.value.trim();
    const match = allowedEmployeePool().find((e) => employeeLabel(e, e.id == currentInactiveEmployeeId) === text);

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
    document.querySelectorAll('#ruleForm .is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    document.getElementById('rProductError').textContent = '';
    document.getElementById('rEmployeeError').textContent = '';
    document.getElementById('rMinQtyError').textContent = '';
    document.getElementById('rMaxQtyError').textContent = '';
  }

  function refreshDatalists() {
    const prodDatalist = document.getElementById('productDatalist');
    const prodFrag = document.createDocumentFragment();
    allowedProductPool().forEach((p) => {
      const opt = document.createElement('option');
      opt.value = productLabel(p, p.id == currentInactiveProductId);
      prodFrag.appendChild(opt);
    });
    prodDatalist.replaceChildren(prodFrag);

    const empDatalist = document.getElementById('employeeDatalist');
    const empFrag = document.createDocumentFragment();
    allowedEmployeePool().forEach((e) => {
      const opt = document.createElement('option');
      opt.value = employeeLabel(e, e.id == currentInactiveEmployeeId);
      empFrag.appendChild(opt);
    });
    empDatalist.replaceChildren(empFrag);
  }

  function clearMinMaxValidation() {
    document.getElementById('rMinQty').classList.remove('is-invalid');
    document.getElementById('rMaxQty').classList.remove('is-invalid');
    document.getElementById('rMinQtyError').textContent = '';
    document.getElementById('rMaxQtyError').textContent = '';
  }

  function openModal(
    id = null,
    productId = null,
    employeeId = null,
    minQty = 0,
    maxQty = 0,
    note = '',
    status = 1,
    lockVersion = null,
    preserveErrors = false
  ) {
    const modal = window.coreui.Modal.getOrCreateInstance(document.getElementById('ruleModal'));
    const form = document.getElementById('ruleForm');
    const title = document.getElementById('ruleModalLabel');
    const method = document.getElementById('formMethod');

    if (!preserveErrors) {
      clearValidation();
    }

    document.getElementById('rId').value = id ?? '';

    const isProductInactive = productId != null && !products.some((p) => p.id == productId);
    const isEmployeeInactive = employeeId != null && !employees.some((e) => e.id == employeeId);
    currentInactiveProductId = isProductInactive ? productId : null;
    currentInactiveEmployeeId = isEmployeeInactive ? employeeId : null;

    refreshDatalists();

    if (id) {
      title.textContent = 'Chỉnh sửa quy tắc';
      form.action = `${routeBase}/${id}`;
      method.value = 'PUT';
      document.getElementById('rLockVersion').value = lockVersion ?? '';
      document.getElementById('rProductText').setAttribute('disabled', true);
    } else {
      title.textContent = 'Thêm quy tắc';
      form.action = routeStore;
      method.value = 'POST';
      if (!hasServerErrors) form.reset();
      document.getElementById('rLockVersion').value = '';
      document.getElementById('rProductText').removeAttribute('disabled');
    }

    const prod = allowedProductPool().find((p) => p.id == productId);
    document.getElementById('rProductText').value = prod ? productLabel(prod, prod.id == currentInactiveProductId) : '';
    document.getElementById('rProduct').value = productId ?? '';

    const emp = allowedEmployeePool().find((e) => e.id == employeeId);
    document.getElementById('rEmployeeText').value = emp ? employeeLabel(emp, emp.id == currentInactiveEmployeeId) : '';
    document.getElementById('rEmployee').value = employeeId ?? '';

    document.getElementById('rMinQty').value = minQty;
    document.getElementById('rMaxQty').value = maxQty;
    document.getElementById('rNote').value = note;
    document.getElementById(status == 1 ? 'rStatusActive' : 'rStatusInactive').checked = true;

    modal.show();
  }

  const serverFieldMap = {
    product_id: { input: 'rProductText', error: 'rProductError' },
    employee_id: { input: 'rEmployeeText', error: 'rEmployeeError' },
    min_qty: { input: 'rMinQty', error: 'rMinQtyError' },
    max_qty: { input: 'rMaxQty', error: 'rMaxQtyError' },
  };

  function showServerErrors(errors) {
    Object.keys(errors).forEach((field) => {
      const map = serverFieldMap[field];
      if (!map) return;
      const input = document.getElementById(map.input);
      const err = document.getElementById(map.error);
      if (input) input.classList.add('is-invalid');
      if (err) err.textContent = errors[field][0];
    });

    if (errors.max_qty && !errors.min_qty) {
      document.getElementById('rMinQty').classList.add('is-invalid');
    }
  }

  window.openModal = openModal;

  onReady(() => {
    document.getElementById('rProductText')?.addEventListener('input', function () {
      this.classList.remove('is-invalid');
      document.getElementById('rProductError').textContent = '';
      resolveProduct(false);
    });

    document.getElementById('rEmployeeText')?.addEventListener('input', function () {
      this.classList.remove('is-invalid');
      document.getElementById('rEmployeeError').textContent = '';
      resolveEmployee(false);
    });

    document.getElementById('rMinQty')?.addEventListener('input', clearMinMaxValidation);
    document.getElementById('rMaxQty')?.addEventListener('input', clearMinMaxValidation);

    document.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-edit-reorder]');
      if (!btn) return;
      const item = JSON.parse(btn.dataset.editReorder);
      openModal(item.id, item.product_id, item.employee_id, item.min_qty, item.max_qty, item.note, item.status, item.lock_version);
    });

    const form = document.getElementById('ruleForm');
    form?.addEventListener('submit', (e) => {
      e.preventDefault();

      resolveProduct(true);
      resolveEmployee(true);

      if (!document.getElementById('rProduct').value || !document.getElementById('rEmployee').value) {
        return;
      }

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

      const btn = document.getElementById('rSubmitBtn');
      const spinner = document.getElementById('rSubmitSpinner');
      const label = document.getElementById('rSubmitLabel');

      btn.disabled = true;
      spinner.classList.remove('d-none');
      label.textContent = 'Đang lưu...';

      fetch(form.action, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: new FormData(form),
        redirect: 'manual',
      })
        .then(async (res) => {
          if (res.status === 422) {
            const data = await res.json();
            showServerErrors(data.errors || {});
            return;
          }
          if (res.status === 0 || (res.status >= 300 && res.status < 400)) {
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
          label.textContent = 'Lưu';
        });
    });

    const modalEl = document.getElementById('ruleModal');
    modalEl?.addEventListener('shown.coreui.modal', () => {
      document.getElementById('rProductText')?.focus();
    });

    modalEl?.addEventListener('hidden.coreui.modal', () => {
      const btn = document.getElementById('rSubmitBtn');
      const spinner = document.getElementById('rSubmitSpinner');
      const label = document.getElementById('rSubmitLabel');

      btn.disabled = false;
      spinner.classList.add('d-none');
      label.textContent = 'Lưu';
    });

    if (reopen) {
      openModal(
        reopen.id,
        reopen.product_id,
        reopen.employee_id,
        reopen.min_qty,
        reopen.max_qty,
        reopen.note,
        reopen.status,
        reopen.lock_version,
        true
      );

      errorFields.forEach((field) => {
        const mapped = serverFieldMap[field];
        if (mapped) document.getElementById(mapped.input)?.classList.add('is-invalid');
      });
    }
  });
}
