import {
    TRACKING_LOT,
    TRACKING_LOT_AND_SERIAL,
    escapeHtml,
    formatShortDate,
    getSerialMs,
    getSerialValues,
    lockSubmitButtons,
    onReady,
    readPageConfig,
    setupSerialMs,
    syncRowNumbers,
    toggleEmptyState,
} from './form-common';

const config = readPageConfig('stockOutRequestFormConfig');

if (config) {
    const EMPLOYEES = config.employees || [];
    const PRODUCTS = config.products || [];
    const STOCK_LOTS_URL_BASE = config.stockLotsUrlBase || '';
    const TRASH_ICON_HREF = config.trashIconHref || '';

    let rowIndex = Number(config.initialRowCount) || 0;
    let submitting = false;
    const rawStockCache = {};

    async function fetchStockRows(productId) {
        if (!productId) return [];
        if (rawStockCache[productId]) return rawStockCache[productId];

        const url = STOCK_LOTS_URL_BASE.replace('__PRODUCT_ID__', productId);
        const promise = fetch(url, { headers: { Accept: 'application/json' } })
            .then((res) => {
                if (!res.ok) throw new Error(`HTTP ${res.status}`);
                return res.json();
            })
            .catch(() => {
                delete rawStockCache[productId];
                return [];
            });

        rawStockCache[productId] = promise;
        return promise;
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
        });
    }

    function findEmployeeByLabel(label) {
        return EMPLOYEES.find(e => `${e.code} - ${e.name}` === label);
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

    function findProductByCode(code) {
        return PRODUCTS.find(p => p.code === code);
    }

    function findProductByLabel(label) {
        return PRODUCTS.find(p => `${p.code} - ${p.name}` === label || p.code === label);
    }

    async function loadLotsForRow(tr, productId) {
        const dl = tr.querySelector('.lot-datalist');
        const lotInput = tr.querySelector('.lot-input');
        const lotHidden = tr.querySelector('.lot-id-hidden');
        if (!dl || !lotInput) return null;

        const previousLabel = lotInput.value.trim();
        dl.innerHTML = '';

        if (!productId) {
            lotInput.placeholder = 'Nhập';
            if (lotHidden) lotHidden.value = '';
            return null;
        }

        lotInput.placeholder = 'Nhập hoặc chọn';

        const rows = await fetchStockRows(productId);
        const availableByLot = {};
        const seenLocLot = new Set();
        rows.forEach(row => {
            if (!row.lot_id) return;
            const key = `${row.location_id ?? 'null'}:${row.lot_id}`;
            if (seenLocLot.has(key)) return;
            seenLocLot.add(key);

            availableByLot[row.lot_id] = (availableByLot[row.lot_id] || 0) + (Number(row.available_qty) || 0);
        });

        const seenLots = new Set();
        const uniqueLots = rows.filter(row => {
            if (!row.lot_id || seenLots.has(row.lot_id)) return false;
            seenLots.add(row.lot_id);
            return true;
        });

        uniqueLots.forEach(row => {
            const avail = availableByLot[row.lot_id] || 0;
            const opt = document.createElement('option');
            const rotation = Number(row.stock_rotation) || 1;
            let display = String(row.lot_number);

            if (rotation === 1 && row.received_date) {
                display = `${row.lot_number} (Nhập ${formatShortDate(row.received_date)})`;
            } else if (rotation === 2 && row.expiry_date) {
                display = `${row.lot_number} (Hạn ${formatShortDate(row.expiry_date)})`;
            }

            opt.value = display;
            opt.textContent = `Còn ${avail.toLocaleString('vi-VN', { maximumFractionDigits: 3 })}`;
            opt.dataset.id = row.lot_id;
            opt.dataset.label = row.lot_number;
            dl.appendChild(opt);
        });

        if (previousLabel) {
            const matched = uniqueLots.find(row => String(row.lot_number) === previousLabel);
            if (lotHidden) lotHidden.value = matched ? matched.lot_id : '';
            return matched ? matched.lot_id : null;
        }

        if (lotHidden) lotHidden.value = '';
        return null;
    }

    async function loadSerialsForRow(tr, productId, lotId) {
        const ms = getSerialMs(tr);
        if (!ms) return;

        const tracking = parseInt(tr.querySelector('.product-input')?.dataset?.tracking, 10) || TRACKING_LOT;
        if (tracking !== TRACKING_LOT_AND_SERIAL) return;

        if (!productId || !lotId) {
            ms.setOptions([]);
            return;
        }

        const rows = await fetchStockRows(productId);
        const validSerials = rows
            .filter(row => String(row.lot_id) === String(lotId) && row.serial_number)
            .map(row => row.serial_number);

        const merged = [...new Set([...ms.getValues(), ...validSerials])];
        ms.setOptions(merged);
    }

    async function onLotInput(input) {
        const tr = input.closest('tr');
        const lotHidden = tr.querySelector('.lot-id-hidden');
        const dl = tr.querySelector('.lot-datalist');
        const label = input.value.trim();
        const opt = dl
            ? [...dl.options].find(o => o.value === label || o.dataset.label === label)
            : null;

        const productCode = tr.querySelector('.product-code-hidden')?.value.trim() || '';
        const product = findProductByCode(productCode);

        if (opt) {
            if (lotHidden) lotHidden.value = opt.dataset.id;
            input.classList.remove('is-invalid');
            input.value = opt.dataset.label;
        } else if (lotHidden) {
            lotHidden.value = '';
        }

        const tracking = parseInt(tr.querySelector('.product-input')?.dataset?.tracking, 10) || TRACKING_LOT;
        if (tracking === TRACKING_LOT_AND_SERIAL) {
            const hasLot = !!(lotHidden?.value);
            setupSerialMs(tr, {
                disabled: !hasLot,
                placeholder: hasLot ? 'Chọn sê-ri' : '-',
            })?.clear();
            bindSerialMsEvents(tr);
            await loadSerialsForRow(tr, product?.id || null, lotHidden?.value || null);
        }
    }

    function applyTracking(tr, product, preserveSerials = false) {
        const productInput = tr.querySelector('.product-input');
        const actualInput = tr.querySelector('.actual-qty-input');
        const tracking = product ? (parseInt(product.tracking_type, 10) || TRACKING_LOT) : TRACKING_LOT;

        if (productInput) productInput.dataset.tracking = tracking;

        const hasLot = !!tr.querySelector('.lot-id-hidden')?.value;

        if (tracking === TRACKING_LOT_AND_SERIAL) {
            setupSerialMs(tr, {
                disabled: !hasLot,
                placeholder: hasLot ? 'Chọn sê-ri' : '-',
            });
            if (!preserveSerials && !hasLot) {
                getSerialMs(tr)?.clear();
            }
            bindSerialMsEvents(tr);
            if (actualInput) {
                actualInput.readOnly = true;
                actualInput.classList.add('bg-body-secondary');
                actualInput.value = getSerialValues(tr).length;
            }
        } else {
            setupSerialMs(tr, { disabled: true, placeholder: '-' })?.clear();
            if (actualInput) {
                actualInput.readOnly = false;
                actualInput.classList.remove('bg-body-secondary');
            }
        }
    }

    async function setProductFieldsFromProduct(tr, product, preserveSelection = false) {
        const reqSeq = (tr._prodReqSeq = (tr._prodReqSeq || 0) + 1);
        const codeHidden = tr.querySelector('.product-code-hidden');
        const nameHidden = tr.querySelector('.product-name-hidden');
        const uomHidden = tr.querySelector('.uom-name-hidden');
        const productInput = tr.querySelector('.product-input');
        const tsmtLabel = tr.querySelector('.tskt-label');
        const uomLabel = tr.querySelector('.uom-label');

        if (codeHidden) codeHidden.value = product ? product.code : '';
        if (nameHidden) nameHidden.value = product ? product.name : '';
        if (uomHidden) uomHidden.value = product ? (product.uom_name || '') : '';
        if (productInput && product) {
            productInput.value = `${product.code} - ${product.name}`;
            productInput.classList.remove('is-invalid');
        }
        if (tsmtLabel) tsmtLabel.textContent = product?.specification || '-';
        if (uomLabel) uomLabel.textContent = product?.uom_name || '-';

        const hiddenSerial = tr.querySelector('input[type="hidden"][name$="[serial_number]"]');
        const ms = getSerialMs(tr);
        if (hiddenSerial && hiddenSerial.value.trim() !== '' && ms && ms.getValues().length === 0) {
            const parsed = hiddenSerial.value.trim().split(/\s+/).filter(Boolean);
            ms.setOptions(parsed);
            ms.setValues(parsed);
            preserveSelection = true;
        }

        if (!preserveSelection) {
            const lotInput = tr.querySelector('.lot-input');
            const lotHidden = tr.querySelector('.lot-id-hidden');
            if (lotInput) lotInput.value = '';
            if (lotHidden) lotHidden.value = '';
            getSerialMs(tr)?.clear();
        }

        const matchedLotId = await loadLotsForRow(tr, product?.id || null);
        if (tr._prodReqSeq !== reqSeq) return;

        applyTracking(tr, product, preserveSelection);

        if (matchedLotId && product && parseInt(product.tracking_type, 10) === TRACKING_LOT_AND_SERIAL) {
            await loadSerialsForRow(tr, product.id, matchedLotId);
            if (tr._prodReqSeq !== reqSeq) return;
            setupSerialMs(tr, { disabled: false, placeholder: 'Chọn sê-ri' });
            bindSerialMsEvents(tr);
            syncActualQtyFromSerial(tr);
        }
    }

    function clearProductFields(tr, input) {
        tr.querySelector('.product-code-hidden').value = '';
        tr.querySelector('.product-name-hidden').value = '';
        tr.querySelector('.uom-name-hidden').value = '';
        tr.querySelector('.tskt-label').textContent = '-';
        tr.querySelector('.uom-label').textContent = '-';

        if (input) {
            delete input.dataset.tracking;
            input.classList.toggle('is-invalid', input.value.trim() !== '');
        }

        loadLotsForRow(tr, null);
        applyTracking(tr, null, false);
    }

    function onProductInput(input) {
        const tr = input.closest('tr');
        const product = findProductByLabel(input.value.trim());

        if (product) {
            setProductFieldsFromProduct(tr, product, false);
        } else {
            clearProductFields(tr, input);
        }
    }

    async function initProductRow(input) {
        const tr = input.closest('tr');
        const product = findProductByLabel(input.value.trim())
            || findProductByCode(tr.querySelector('.product-code-hidden')?.value.trim() || '');

        if (product) {
            await setProductFieldsFromProduct(tr, product, true);
        } else {
            applyTracking(tr, null, false);
        }
    }

    function rowTemplate(i) {
        return `
<tr>
  <th scope="row" class="text-center">${i + 1}</th>
  <td>
    <input type="date" class="form-control form-control-sm" name="details[${i}][issue_date]">
  </td>
  <td>
    <input type="hidden" name="details[${i}][product_code]" class="product-code-hidden" value="">
    <input type="hidden" name="details[${i}][product_name]" class="product-name-hidden" value="">
    <input type="text" class="form-control form-control-sm product-input" list="productDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onProductInput(this)" required>
  </td>
  <td>
    <span class="tskt-label text-body-secondary small">-</span>
  </td>
  <td>
    <input type="hidden" name="details[${i}][uom_name]" class="uom-name-hidden" value="">
    <span class="uom-label text-body-secondary small">-</span>
  </td>
  <td>
    <input type="number" class="form-control form-control-sm text-end" name="details[${i}][quantity]" min="0" step="1" required placeholder="0">
  </td>
  <td>
    <input type="number" class="form-control form-control-sm text-end actual-qty-input" name="details[${i}][actual_qty]" min="0" step="1" placeholder="0">
  </td>
  <td>
    <input type="hidden" name="details[${i}][receiver_id]" class="receiver-id-hidden" value="">
    <input type="text" class="form-control form-control-sm receiver-input" list="employeeDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onReceiverInput(this)">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm sn-code-input" list="snDatalist" name="details[${i}][sn_code]" maxlength="50" placeholder="Nhập hoặc chọn" autocomplete="off">
  </td>
  <td>
    <input type="hidden" class="lot-id-hidden" value="">
    <input type="text" class="form-control form-control-sm lot-input" name="details[${i}][lot_number]"
           list="lotDatalist-${i}" placeholder="Nhập" autocomplete="off" oninput="onLotInput(this)" required>
    <datalist id="lotDatalist-${i}" class="lot-datalist"></datalist>
  </td>
  <td>
    <div class="serial-multi-select" id="serialMs-${i}"
         data-wms-multi-select
         data-wms-sm="true"
         data-wms-allow-create="false"
         data-wms-name="details[${i}][serial_number]"
         data-wms-separator=" "
         data-wms-placeholder="-"
         data-wms-disabled="true"></div>
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][note]" placeholder="Nhập" maxlength="500">
  </td>
  <td class="text-center">
    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)" title="Xóa dòng" aria-label="Xóa dòng">
      <svg class="icon"><use xlink:href="${escapeHtml(TRASH_ICON_HREF)}"></use></svg>
    </button>
  </td>
</tr>`;
    }

    function addRow() {
        document.getElementById('detailBody')?.insertAdjacentHTML('beforeend', rowTemplate(rowIndex++));
        const newRow = document.getElementById('detailBody')?.lastElementChild;
        if (newRow) {
            setupSerialMs(newRow, { disabled: true, placeholder: '-' });
            bindSerialMsEvents(newRow);
        }
        syncRowNumbers();
        toggleEmptyState();
    }

    function removeRow(btn) {
        const tr = btn.closest('tr');
        getSerialMs(tr)?.dispose();
        tr.remove();
        syncRowNumbers();
        toggleEmptyState();
    }

    Object.assign(window, {
        onProductInput,
        onLotInput,
        onReceiverInput,
        findProductByCode,
        setProductFieldsFromProduct,
        addRow,
        removeRow,
        syncRowNumbers,
        toggleEmptyState,
    });

    onReady(() => {
        const form = document.getElementById('stockOutRequestForm');
        form?.addEventListener('submit', function (e) {
            if (submitting) {
                e.preventDefault();
                return;
            }
            submitting = true;
            lockSubmitButtons(this);
        });

        toggleEmptyState();
        document.querySelectorAll('.product-input').forEach(input => {
            initProductRow(input);
        });

        if (Number(config.initialRowCount) === 0) {
            addRow();
        }
    });
}
