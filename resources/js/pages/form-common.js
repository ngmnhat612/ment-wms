export const TRACKING_LOT = 1;
export const TRACKING_LOT_AND_SERIAL = 2;

export function readPageConfig(id) {
    const el = document.getElementById(id);
    if (!el) return null;
    try {
        return JSON.parse(el.textContent || '{}');
    } catch {
        return null;
    }
}

export function onReady(callback) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', callback, { once: true });
    } else {
        callback();
    }
}

export function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

export function formatShortDate(ymd) {
    if (!ymd || typeof ymd !== 'string') return '';
    const [y, m, d] = ymd.split('-');
    return (y && m && d) ? `${d}/${m}/${y.slice(-2)}` : '';
}

export function getSerialMs(tr) {
    const el = tr?.querySelector('.serial-multi-select');
    return el ? window.WmsMultiSelect?.getOrCreateInstance(el) : null;
}

export function getSerialValues(tr) {
    const ms = getSerialMs(tr);
    return ms ? ms.getValues() : [];
}

export function setupSerialMs(tr, { disabled, placeholder }) {
    const ms = getSerialMs(tr);
    if (!ms) return null;
    return ms.setDisabled(disabled, placeholder);
}

export function syncRowNumbers(cellSelector = null) {
    document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
        const cell = cellSelector ? tr.querySelector(cellSelector) : tr.cells[0];
        if (cell) cell.textContent = i + 1;
    });
}

export function toggleEmptyState() {
    const rows = document.querySelectorAll('#detailBody tr').length;
    document.getElementById('emptyDetail')?.classList.toggle('d-none', rows > 0);
    const countEl = document.getElementById('rowCount');
    if (countEl) countEl.textContent = rows;
}

export function updateExpectedTotals() {
    const el = document.getElementById('totalExpected');
    if (!el) return;
    let total = 0;
    document.querySelectorAll('input[name$="[expected_qty]"]').forEach(inp => {
        total += parseFloat(inp.value) || 0;
    });
    el.textContent = total.toLocaleString('vi-VN', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 3,
    });
}

export function lockSubmitButtons(form) {
    form.querySelectorAll('button[type="submit"]').forEach(btn => {
        btn.disabled = true;
        const spinner = btn.querySelector('.spinner-border');
        const icon = btn.querySelector('.submit-icon');
        const label = btn.querySelector('.submit-label');
        if (spinner) spinner.classList.remove('d-none');
        if (icon) icon.classList.add('d-none');
        if (label) label.textContent = 'Đang lưu...';
    });
}

export function bindRequestCodeSync(inputId, hiddenId, listId) {
    const input = document.getElementById(inputId);
    const hidden = document.getElementById(hiddenId);
    const list = document.getElementById(listId);
    if (!input || !hidden || !list) return;

    function syncHiddenId() {
        const val = input.value.trim();
        const match = [...list.options].find(o => o.value === val);
        hidden.value = match ? match.dataset.id : '';
    }

    input.addEventListener('input', syncHiddenId);
    syncHiddenId();
}
