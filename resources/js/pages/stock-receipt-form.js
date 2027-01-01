import {
    TRACKING_LOT,
    TRACKING_LOT_AND_SERIAL,
    bindRequestCodeSync,
    escapeHtml,
    getSerialMs,
    getSerialValues,
    lockSubmitButtons,
    onReady,
    readPageConfig,
    setupSerialMs,
    syncRowNumbers,
    toggleEmptyState,
    updateExpectedTotals,
} from './form-common';

const config = readPageConfig('stockReceiptFormConfig');

if (config) {
    const PRODUCTS = config.products || [];
    const LOCATIONS = config.locations || [];
    const EMPLOYEES = config.employees || [];
    const SNS = config.sns || [];
    const TRASH_ICON_HREF = config.trashIconHref || '';

    let rowIndex = Number(config.initialRowCount) || 0;
    let submitting = false;

    function clearFieldError(input) {
        input.classList.remove('is-invalid');
        if (!document.querySelector('.lot-input.is-invalid, .serial-multi-select.is-invalid')) {
            const box = document.getElementById('lotSerialAlertContainer');
            if (box) box.innerHTML = '';
        }
    }

    function syncActualQtyFromSerial(tr) {
        const actualInput = tr.querySelector('.actual-qty-input');
        const productInput = tr.querySelector('.product-input');
        const tracking = parseInt(productInput?.dataset?.tracking, 10) || TRACKING_LOT;
        if (tracking === TRACKING_LOT_AND_SERIAL && actualInput) {
            actualInput.value = getSerialValues(tr).length;
        }
    }

    function bindSerialMsEvents(tr) {
        const el = tr.querySelector('.serial-multi-select');
        if (!el || el.dataset.msBound === '1') return;
        el.dataset.msBound = '1';

        el.addEventListener('change.wms.multi-select', () => {
            syncActualQtyFromSerial(tr);
            clearFieldError(el);
        });
    }

    function applyTracking(tr, tracking) {
        const lotInput = tr.querySelector('.lot-input');
        const msEl = tr.querySelector('.serial-multi-select');
        const actualInput = tr.querySelector('.actual-qty-input');
        if (!lotInput || !msEl) return;

        lotInput.classList.remove('is-invalid');
        msEl.classList.remove('is-invalid');
        lotInput.placeholder = 'Tự động';

        switch (tracking) {
            case TRACKING_LOT:
                setupSerialMs(tr, { disabled: true, placeholder: '-' })?.clear();
                if (actualInput) {
                    actualInput.readOnly = false;
                    actualInput.classList.remove('bg-body-secondary');
                }
                break;

            case TRACKING_LOT_AND_SERIAL:
                setupSerialMs(tr, { disabled: false, placeholder: 'Nhập mã, nhấn Enter/Space' });
                bindSerialMsEvents(tr);
                if (actualInput) {
                    actualInput.readOnly = true;
                    actualInput.classList.add('bg-body-secondary');
                    actualInput.value = getSerialValues(tr).length;
                }
                break;
        }
    }

    function findProductByLabel(label) {
        return PRODUCTS.find(p => `${p.code} - ${p.name}` === label);
    }

    function findLocationByLabel(label) {
        return LOCATIONS.find(l => l.code === label || `${l.code}${l.name ? ' - ' + l.name : ''}` === label);
    }

    function findEmployeeByLabel(label) {
        return EMPLOYEES.find(e => `${e.code} - ${e.name}` === label);
    }

    function formatLocationLabel(l) {
        return `${l.code}${l.name ? ' - ' + l.name : ''}`;
    }

    function renderLocationsForRow(tr, suggestedLocationId = null) {
        const dl = tr.querySelector('.location-datalist');
        if (!dl) return;
        dl.innerHTML = '';

        const suggestedId = suggestedLocationId ? String(suggestedLocationId) : null;
        const ordered = suggestedId
            ? [
                ...LOCATIONS.filter(l => String(l.id) === suggestedId),
                ...LOCATIONS.filter(l => String(l.id) !== suggestedId),
            ]
            : LOCATIONS;

        ordered.forEach(l => {
            const label = formatLocationLabel(l);
            const isSuggested = suggestedId && String(l.id) === suggestedId;
            const opt = document.createElement('option');
            opt.value = isSuggested ? `${label} (Gợi ý)` : label;
            opt.dataset.id = l.id;
            opt.dataset.label = label;
            dl.appendChild(opt);
        });
    }

    function onProductInput(input) {
        const tr = input.closest('tr');
        const hidden = tr.querySelector('.product-id-hidden');
        const p = findProductByLabel(input.value.trim());

        if (p) {
            hidden.value = p.id;
            input.classList.remove('is-invalid');
            input.dataset.tracking = p.tracking;

            tr.querySelector('.uom-label').textContent = p.uom || '-';
            tr.querySelector('.uom-hidden').value = p.uom_id || '';
            tr.querySelector('.tskt-hidden').value = p.specification ?? '';
            tr.querySelector('.tskt-label').textContent = p.specification || '-';

            applyTracking(tr, parseInt(p.tracking, 10) || TRACKING_LOT);
            renderLocationsForRow(tr, p.suggested_location_id || null);
        } else {
            hidden.value = '';
            delete input.dataset.tracking;
            input.classList.toggle('is-invalid', input.value.trim() !== '');
            tr.querySelector('.uom-label').textContent = '-';
            tr.querySelector('.uom-hidden').value = '';
            tr.querySelector('.tskt-hidden').value = '';
            tr.querySelector('.tskt-label').textContent = '-';
            renderLocationsForRow(tr, null);
        }
    }

    function onLocationInput(input) {
        const tr = input.closest('tr');
        const hidden = tr.querySelector('.location-id-hidden');
        const label = input.value.trim();
        const dl = tr.querySelector('.location-datalist');
        const opt = dl
            ? [...dl.options].find(o => o.value === label || o.dataset.label === label)
            : null;
        const l = opt
            ? LOCATIONS.find(item => String(item.id) === String(opt.dataset.id))
            : findLocationByLabel(label);

        if (l) {
            hidden.value = l.id;
            input.classList.remove('is-invalid');
            if (opt && opt.dataset.label && input.value !== opt.dataset.label) {
                input.value = opt.dataset.label;
            }
        } else {
            hidden.value = '';
            input.classList.toggle('is-invalid', label !== '');
        }
    }

    function onReceiverInput(input) {
        const tr = input.closest('tr');
        const hidden = tr.querySelector('.receiver-id-hidden');
        const e = findEmployeeByLabel(input.value.trim());

        if (e) {
            hidden.value = e.id;
            input.classList.remove('is-invalid');
        } else {
            hidden.value = '';
            input.classList.toggle('is-invalid', input.value.trim() !== '');
        }
    }

    function rowTemplate(i) {
        const snOptions = SNS.map(s => {
            const label = s.name ? `${s.code} - ${s.name}` : s.code;
            return `<option value="${s.id}">${escapeHtml(label)}</option>`;
        }).join('');

        return `
<tr>
  <th scope="row" class="row-number text-center">${i + 1}</th>
  <td>
    <input type="hidden" name="lines[${i}][expiry_date]" class="expiry-date-hidden" value="">
    <input type="hidden" name="lines[${i}][product_id]" class="product-id-hidden" value="">
    <input type="text" class="form-control form-control-sm product-input" list="productDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onProductInput(this)" required>
  </td>
  <td>
    <input type="hidden" name="lines[${i}][tskt]" class="tskt-hidden" value="">
    <span class="tskt-label text-body-secondary small">-</span>
  </td>
  <td>
    <input type="hidden" name="lines[${i}][uom_id]" class="uom-hidden" value="">
    <span class="uom-label text-body-secondary small">-</span>
  </td>
  <td>
    <input type="number" class="form-control form-control-sm text-end" name="lines[${i}][expected_qty]"
           min="0" step="1" required placeholder="0" oninput="updateTotals()">
  </td>
  <td>
    <input type="number" class="form-control form-control-sm text-end actual-qty-input" name="lines[${i}][actual_qty]"
           min="0" step="1" placeholder="0">
  </td>
  <td>
    <input type="hidden" name="lines[${i}][location_id]" class="location-id-hidden" value="">
    <input type="text" class="form-control form-control-sm location-input" list="locationDatalist-${i}"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onLocationInput(this)" required>
    <datalist id="locationDatalist-${i}" class="location-datalist"></datalist>
  </td>
  <td>
    <input type="hidden" name="lines[${i}][receiver_id]" class="receiver-id-hidden" value="">
    <input type="text" class="form-control form-control-sm receiver-input" list="employeeDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onReceiverInput(this)" required>
  </td>
  <td>
    <select class="form-select form-select-sm" name="lines[${i}][sn_id]"
            data-wms-autocomplete
            data-wms-cleaner="true"
            data-wms-placeholder="Nhập hoặc chọn">
      <option value="">- Chọn -</option>
      ${snOptions}
    </select>
  </td>
  <td>
    <input type="hidden" name="lines[${i}][old_lot_id]" class="old-lot-id-hidden" value="">
    <input type="number" class="form-control form-control-sm lot-input"
        name="lines[${i}][lot_number]" placeholder="Tự động" min="1" step="1"
        oninput="clearFieldError(this)">
  </td>
  <td>
    <div class="serial-multi-select" id="serialMs-${i}"
        data-wms-multi-select
        data-wms-sm="true"
        data-wms-allow-create="true"
        data-wms-name="lines[${i}][serial_numbers]"
        data-wms-separator=" "
        data-wms-placeholder="-"
        data-wms-disabled="true">
    </div>
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="lines[${i}][sub_warehouse]" maxlength="50" placeholder="Nhập">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="lines[${i}][note]" placeholder="Nhập" maxlength="500">
  </td>
  <td class="text-end pe-3">
    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)" title="Xóa dòng">
      <svg class="icon"><use xlink:href="${escapeHtml(TRASH_ICON_HREF)}"></use></svg>
    </button>
  </td>
</tr>`;
    }

    function addRow() {
        document.getElementById('detailBody')?.insertAdjacentHTML('beforeend', rowTemplate(rowIndex++));
        const newRow = document.getElementById('detailBody')?.lastElementChild;
        if (newRow) {
            renderLocationsForRow(newRow, null);
            setupSerialMs(newRow, { disabled: true, placeholder: '-' });
            bindSerialMsEvents(newRow);
        }
        syncRowNumbers('.row-number');
        toggleEmptyState();
        updateExpectedTotals();
    }

    function removeRow(btn) {
        const tr = btn.closest('tr');
        getSerialMs(tr)?.dispose();
        tr.remove();
        syncRowNumbers('.row-number');
        toggleEmptyState();
        updateExpectedTotals();
    }

    function validateLotSerial() {
        const errors = [];

        document.querySelectorAll('#detailBody tr').forEach(tr => {
            const lotInput = tr.querySelector('.lot-input');
            const msEl = tr.querySelector('.serial-multi-select');
            [lotInput, msEl].forEach(el => el?.classList.remove('is-invalid'));
        });

        document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
            const productInput = tr.querySelector('.product-input');
            const tracking = parseInt(productInput?.dataset?.tracking, 10) || TRACKING_LOT;
            if (tracking !== TRACKING_LOT_AND_SERIAL) return;

            const msEl = tr.querySelector('.serial-multi-select');
            const serials = getSerialValues(tr);

            if (serials.length === 0) {
                msEl?.classList.add('is-invalid');
                errors.push(`Dòng ${i + 1}: Hàng theo Lô+Sê-ri - chưa nhập Mã Serial.`);
                return;
            }

            const seenInRow = new Set();
            for (const s of serials) {
                if (seenInRow.has(s)) {
                    msEl?.classList.add('is-invalid');
                    errors.push(`Dòng ${i + 1}: Mã Serial "${s}" bị lặp lại trong cùng dòng.`);
                    break;
                }
                seenInRow.add(s);
            }
        });

        const serialMap = {};
        document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
            const productId = tr.querySelector('.product-id-hidden')?.value;
            const msEl = tr.querySelector('.serial-multi-select');
            const serials = getSerialValues(tr);
            if (!productId) return;

            serials.forEach(serialVal => {
                if (!serialMap[productId]) serialMap[productId] = {};
                if (serialMap[productId][serialVal] !== undefined) {
                    msEl?.classList.add('is-invalid');
                    const firstRow = serialMap[productId][serialVal] + 1;
                    errors.push(
                        `Dòng ${i + 1}: Số Serial "${serialVal}" đã nhập ở dòng ${firstRow} (cùng sản phẩm).`
                    );
                } else {
                    serialMap[productId][serialVal] = i;
                }
            });
        });

        const lotNumberMap = {};
        document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
            const lotInput = tr.querySelector('.lot-input');
            const lotVal = lotInput?.value.trim();
            const productId = tr.querySelector('.product-id-hidden')?.value;
            if (!lotVal || !productId) return;

            if (!lotNumberMap[productId]) lotNumberMap[productId] = {};

            if (lotNumberMap[productId][lotVal] !== undefined) {
                lotInput.classList.add('is-invalid');
                const firstRow = lotNumberMap[productId][lotVal] + 1;
                errors.push(`Dòng ${i + 1}: Số Lô "${lotVal}" đã dùng ở dòng ${firstRow} (cùng vật tư).`);
            } else {
                lotNumberMap[productId][lotVal] = i;
            }
        });

        return errors;
    }

    Object.assign(window, {
        onProductInput,
        onLocationInput,
        onReceiverInput,
        addRow,
        removeRow,
        updateTotals: updateExpectedTotals,
        clearFieldError,
    });

    onReady(() => {
        const form = document.getElementById('receiptForm');
        form?.addEventListener('submit', function (e) {
            const errors = validateLotSerial();
            if (errors.length) {
                e.preventDefault();
                const container = document.getElementById('lotSerialAlertContainer');
                if (typeof window.renderAlertList === 'function') {
                    window.renderAlertList(container, 'Vui lòng kiểm tra lại thông tin:', errors);
                }
                container?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                document.querySelector('.lot-input.is-invalid, .serial-multi-select.is-invalid .wms-ms-search')?.focus();
                return;
            }

            if (submitting) {
                e.preventDefault();
                return;
            }
            submitting = true;
            lockSubmitButtons(this);
        });

        document.querySelectorAll('#detailBody tr').forEach(tr => {
            const productInput = tr.querySelector('.product-input');
            if (productInput?.value) {
                onProductInput(productInput);
            } else {
                renderLocationsForRow(tr, null);
            }

            const msEl = tr.querySelector('.serial-multi-select');
            if (msEl) {
                const tracking = parseInt(productInput?.dataset?.tracking, 10) || TRACKING_LOT;
                setupSerialMs(tr, {
                    disabled: tracking === TRACKING_LOT,
                    placeholder: tracking === TRACKING_LOT ? '-' : 'Nhập mã, nhấn Enter/Space',
                });
                bindSerialMsEvents(tr);
            }
        });

        toggleEmptyState();
        updateExpectedTotals();

        if (Number(config.initialRowCount) === 0) {
            addRow();
        }

        bindRequestCodeSync('stock_in_request_code', 'stock_in_request_id', 'stockInRequestList');
    });
}
