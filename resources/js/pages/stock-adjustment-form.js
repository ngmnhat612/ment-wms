function onReady(fn) {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fn);
  } else {
    fn();
  }
}

function readConfig() {
  const el = document.getElementById('stock-adjustment-form-config');
  if (!el) return {};
  try {
    return JSON.parse(el.textContent || '{}');
  } catch {
    return {};
  }
}

const config = readConfig();
const checkIconHref = config.checkIconHref || '';
const uncheckIconHref = config.uncheckIconHref || '';

function toggleAllDetails() {
  const checkboxes = document.querySelectorAll('.detail-cb');
  const btn = document.getElementById('toggleDetailsBtn');
  const useEl = document.querySelector('#toggleDetailsIcon use');
  const isSelectAll = btn.dataset.state !== 'selected';

  checkboxes.forEach((cb) => {
    cb.checked = isSelectAll;
    cb.dispatchEvent(new Event('change'));
  });

  if (isSelectAll) {
    if (useEl && uncheckIconHref) useEl.setAttribute('xlink:href', uncheckIconHref);
    btn.title = 'Bỏ chọn';
    btn.dataset.state = 'selected';
  } else {
    if (useEl && checkIconHref) useEl.setAttribute('xlink:href', checkIconHref);
    btn.title = 'Chọn tất cả';
    btn.dataset.state = '';
  }
}

function getSerialMs(el) {
  return el ? window.WmsMultiSelect?.getOrCreateInstance(el) : null;
}

function getMsValues(el) {
  const ms = getSerialMs(el);
  return ms ? ms.getValues() : [];
}

function getActiveMs(detailId) {
  const existing = document.getElementById(`serialMsExisting_${detailId}`);
  const newEl = document.getElementById(`serialMsNew_${detailId}`);
  if (existing && !existing.closest('.serial-mode-existing')?.classList.contains('d-none')) return existing;
  if (newEl && !newEl.closest('.serial-mode-new')?.classList.contains('d-none')) return newEl;
  return null;
}

function updateSerialCountHint(detailId) {
  const msEl = getActiveMs(detailId);
  const checkbox = document.querySelector(`.detail-cb[value="${detailId}"]`);
  const hint = document.querySelector(`.serial-count-hint[data-detail-id="${detailId}"]`);
  if (!msEl || !checkbox) {
    if (hint) hint.textContent = '';
    return;
  }

  const required = parseInt(msEl.dataset.requiredCount || '0', 10);
  const selected = getMsValues(msEl).length;

  if (hint) {
    const label = msEl.dataset.mode === 'existing' ? 'sê-ri cần loại bỏ' : 'sê-ri mới cần thêm';
    hint.textContent = checkbox.checked ? `Đã chọn ${selected}/${required} ${label}.` : '';
    hint.classList.toggle('text-danger', checkbox.checked && selected !== required);
    hint.classList.toggle('text-success', checkbox.checked && selected === required);
  }
}

function setupSerialMs(el, disabled) {
  const ms = getSerialMs(el);
  if (!ms) return null;
  const placeholder = disabled
    ? '-'
    : (el.dataset.mode === 'existing' ? 'Chọn sê-ri' : 'Nhập mã, nhấn Enter/Space');
  ms.setDisabled(disabled, placeholder);
  updateSerialCountHint(el.dataset.detailId);
  return ms;
}

function recalcRowState(detailId) {
  const qtyInput = document.getElementById(`actualQty_${detailId}`);
  if (!qtyInput) return;

  const systemQty = parseFloat(qtyInput.dataset.systemQty || '0');
  const actualQty = parseFloat(qtyInput.value);
  const validQty = Number.isNaN(actualQty) ? systemQty : actualQty;
  const diff = validQty - systemQty;
  const hasQtyDiff = Math.abs(diff) > 0.0001;

  const locSelect = document.querySelector(`.actual-location-input[data-detail-id="${detailId}"]`);
  const systemLocId = locSelect?.dataset.systemLocation || '';
  const hasLocationDiff = Boolean(
    locSelect && systemLocId !== '' && locSelect.value !== '' && String(locSelect.value) !== String(systemLocId)
  );

  const diffCell = document.querySelector(`.diff-qty-cell[data-detail-id="${detailId}"]`);
  const row = qtyInput.closest('tr');
  if (diffCell) {
    const qtyEl = diffCell.querySelector('.diff-qty-value');
    const locEl = diffCell.querySelector('.diff-location-flag');
    const zeroEl = diffCell.querySelector('.diff-zero-flag');

    if (qtyEl) {
      qtyEl.classList.remove('text-success', 'text-danger', 'd-none');
      if (hasQtyDiff) {
        qtyEl.classList.add(diff > 0 ? 'text-success' : 'text-danger');
        const formatted = Number(diff.toFixed(3)).toLocaleString('vi-VN');
        qtyEl.textContent = (diff > 0 ? '+' : '') + formatted;
      } else {
        qtyEl.classList.add('d-none');
        qtyEl.textContent = '';
      }
    }
    if (locEl) locEl.classList.toggle('d-none', !hasLocationDiff);
    if (zeroEl) zeroEl.classList.toggle('d-none', hasQtyDiff || hasLocationDiff);
  }

  if (row) {
    row.classList.remove('table-success', 'table-danger', 'table-warning');
    if (hasQtyDiff) {
      row.classList.add(diff > 0 ? 'table-success' : 'table-danger');
    } else if (hasLocationDiff) {
      row.classList.add('table-warning');
    }
  }

  const existingBlock = document.querySelector(`.serial-mode-existing[data-detail-id="${detailId}"]`);
  const newBlock = document.querySelector(`.serial-mode-new[data-detail-id="${detailId}"]`);
  if (existingBlock && newBlock) {
    const showExisting = diff < 0;
    existingBlock.classList.toggle('d-none', !showExisting);
    newBlock.classList.toggle('d-none', showExisting);

    const requiredCount = String(Math.round(Math.abs(diff)));
    const existingMs = document.getElementById(`serialMsExisting_${detailId}`);
    const newMs = document.getElementById(`serialMsNew_${detailId}`);
    if (existingMs) existingMs.dataset.requiredCount = requiredCount;
    if (newMs) newMs.dataset.requiredCount = requiredCount;

    const checkbox = document.querySelector(`.detail-cb[value="${detailId}"]`);
    const activeMs = showExisting ? existingMs : newMs;
    const inactiveMs = showExisting ? newMs : existingMs;

    if (inactiveMs) setupSerialMs(inactiveMs, true);
    if (activeMs) setupSerialMs(activeMs, !checkbox?.checked);

    updateSerialCountHint(detailId);
  }
}

window.toggleAllDetails = toggleAllDetails;

onReady(() => {
  document.querySelectorAll('.serial-multi-select').forEach((msEl) => {
    const detailId = msEl.dataset.detailId;
    const checkbox = document.querySelector(`.detail-cb[value="${detailId}"]`);
    const isActive = getActiveMs(detailId) === msEl;
    setupSerialMs(msEl, !checkbox?.checked || !isActive);

    msEl.addEventListener('change.wms.multi-select', () => {
      updateSerialCountHint(detailId);
      msEl.classList.remove('is-invalid');
    });
  });

  document.querySelectorAll('.detail-cb').forEach((cb) => {
    cb.addEventListener('change', function () {
      const detailId = this.value;

      if (this.dataset.needsSerial === '1') {
        recalcRowState(detailId);
      }

      const qtyInput = document.getElementById(`actualQty_${detailId}`);
      const locSelect = document.querySelector(`.actual-location-input[data-detail-id="${detailId}"]`);
      if (qtyInput) qtyInput.disabled = !this.checked || qtyInput.dataset.locked === '1';
      if (locSelect) locSelect.disabled = !this.checked || locSelect.dataset.locked === '1';
    });
  });

  document.querySelectorAll('.actual-qty-input').forEach((input) => {
    input.addEventListener('input', function () {
      recalcRowState(this.dataset.detailId);
    });
  });

  document.querySelectorAll('.actual-location-input').forEach((select) => {
    select.addEventListener('change', function () {
      recalcRowState(this.dataset.detailId);
    });
  });

  document.getElementById('adjustmentForm')?.addEventListener('submit', (e) => {
    let hasError = false;

    document.querySelectorAll('.detail-cb[data-needs-serial="1"]:checked').forEach((cb) => {
      const msEl = getActiveMs(cb.value);
      if (!msEl) return;
      const required = parseInt(msEl.dataset.requiredCount || '0', 10);
      const selected = getMsValues(msEl).length;

      if (selected !== required) {
        hasError = true;
        msEl.classList.add('is-invalid');
      }
    });

    if (hasError) {
      e.preventDefault();
      const container = document.getElementById('adjustmentAlertContainer');
      if (typeof window.renderAlertList === 'function') {
        window.renderAlertList(container, 'Vui lòng kiểm tra lại thông tin:', [
          'Vui lòng nhập/chọn đúng số lượng sê-ri cho các dòng theo dõi Lô + Sê-ri trước khi lưu.',
        ]);
      }
      container?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  });
});
