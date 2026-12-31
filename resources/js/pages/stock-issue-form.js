import {
    TRACKING_LOT,
    TRACKING_LOT_AND_SERIAL,
    bindRequestCodeSync,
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
    updateExpectedTotals,
} from './form-common';

const config = readPageConfig('stockIssueFormConfig');

if (config) {
    const PRODUCTS = config.products || [];
    const EMPLOYEES = config.employees || [];
    const SNS = config.sns || [];
    const STOCK_LOCATIONS_URL_BASE = config.stockLocationsUrlBase || '';
    const TRASH_ICON_HREF = config.trashIconHref || '';

    let rowIndex = Number(config.initialRowCount) || 0;
    let submitting = false;
    const rawStockCache = {};

    function syncActualQtyFromSerial(tr) {
        const actualInput = tr.querySelector('.actual-qty-input');
        const productInput = tr.querySelector('.product-input');
        const tracking = parseInt(productInput?.dataset?.tracking, 10) || TRACKING_LOT;
        if (tracking === TRACKING_LOT_AND_SERIAL && actualInput) {
            actualInput.value = getSerialValues(tr).length;
        }
    }

    function clearFieldError(el) {
        el.classList.remove('is-invalid');
        if (!document.querySelector('.lot-input.is-invalid, .serial-multi-select.is-invalid')) {
            const box = document.getElementById('lotSerialAlertContainer');
            if (box) box.innerHTML = '';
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

        const hasLocation = !!tr.querySelector('.location-id-hidden')?.value;
        const hasLot = !!tr.querySelector('.lot-id-hidden')?.value;

        switch (tracking) {
            case TRACKING_LOT:
                setupSerialMs(tr, { disabled: true, placeholder: '-' })?.clear();
                lotInput.placeholder = hasLocation ? 'Nhập hoặc chọn' : 'Chọn vị trí trước';
                if (actualInput) {
                    actualInput.readOnly = false;
                    actualInput.classList.remove('bg-body-secondary');
                }
                break;

            case TRACKING_LOT_AND_SERIAL:
                lotInput.placeholder = hasLocation ? 'Nhập hoặc chọn' : 'Chọn vị trí trước';
                setupSerialMs(tr, {
                    disabled: !hasLot,
                    placeholder: hasLot ? 'Chọn sê-ri' : '-',
                });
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

    function findEmployeeByLabel(label) {
        return EMPLOYEES.find(e => `${e.code} - ${e.name}` === label);
    }

    async function fetchStockRows(productId) {
        if (!productId) return [];
        if (rawStockCache[productId]) return rawStockCache[productId];

        const url = STOCK_LOCATIONS_URL_BASE.replace('__PRODUCT_ID__', productId);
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

    function checkAvailableQtyForRow(tr) {
        const expectedInput = tr.querySelector('input[name$="[expected_qty]"]');
        const locationHidden = tr.querySelector('.location-id-hidden');
        const lotHidden = tr.querySelector('.lot-id-hidden');
        const warningEl = tr.querySelector('.available-qty-warning');

        if (!expectedInput || !locationHidden) return true;

        const expectedQty = parseFloat(expectedInput.value) || 0;
        const locationId = locationHidden.value;
        const lotId = lotHidden?.value;

        if (!locationId || !lotId || expectedQty <= 0) {
            warningEl?.classList.add('d-none');
            expectedInput.classList.remove('is-invalid');
            return true;
        }

        let availableByLot = {};
        try {
            availableByLot = JSON.parse(tr.dataset.availableByLot || '{}');
        } catch {}

        const rawAvailable = availableByLot[lotId];
        if (rawAvailable === undefined) {
            warningEl?.classList.add('d-none');
            expectedInput.classList.remove('is-invalid');
            return true;
        }

        let usedByOtherRows = 0;
        document.querySelectorAll('#detailBody tr').forEach(otherTr => {
            if (otherTr === tr) return;
            const otherLocationId = otherTr.querySelector('.location-id-hidden')?.value;
            const otherLotId = otherTr.querySelector('.lot-id-hidden')?.value;
            if (otherLocationId !== locationId || otherLotId !== lotId) return;
            const otherQty = parseFloat(otherTr.querySelector('input[name$="[expected_qty]"]')?.value) || 0;
            usedByOtherRows += otherQty;
        });

        const available = rawAvailable - usedByOtherRows;
        const insufficient = expectedQty > available;
        expectedInput.classList.toggle('is-invalid', insufficient);

        if (warningEl) {
            warningEl.classList.toggle('d-none', !insufficient);
            if (insufficient) {
                warningEl.textContent = `Lô đã chọn chỉ còn ${available.toLocaleString('vi-VN', { maximumFractionDigits: 3 })} khả dụng (đã trừ các dòng khác cùng Lô).`;
            }
        }

        return !insufficient;
    }

    function checkAvailableQtyForAllRows() {
        document.querySelectorAll('#detailBody tr').forEach(tr => checkAvailableQtyForRow(tr));
    }

    function bindAvailableQtyWatchers(tr) {
        const expectedInput = tr.querySelector('input[name$="[expected_qty]"]');
        const locInput = tr.querySelector('.location-input');
        const lotInput = tr.querySelector('.lot-input');

        expectedInput?.addEventListener('input', checkAvailableQtyForAllRows);
        locInput?.addEventListener('input', checkAvailableQtyForAllRows);
        locInput?.addEventListener('change', checkAvailableQtyForAllRows);
        lotInput?.addEventListener('input', checkAvailableQtyForAllRows);
        lotInput?.addEventListener('change', checkAvailableQtyForAllRows);
    }

    async function loadLocationsForRow(tr, productId) {
        const dl = tr.querySelector('.location-datalist');
        const locInput = tr.querySelector('.location-input');
        if (!dl || !locInput) return;

        const previousLabel = locInput.value.trim();
        dl.innerHTML = '';

        if (!productId) {
            locInput.classList.toggle('is-invalid', previousLabel !== '');
            checkAvailableQtyForRow(tr);
            return;
        }

        const rows = await fetchStockRows(productId);
        const availableByLocation = {};
        const seenLotKeys = new Set();
        rows.forEach(row => {
            if (!row.location_id) return;
            const dedupeKey = `${row.location_id}:${row.lot_id ?? 'null'}`;
            if (seenLotKeys.has(dedupeKey)) return;
            seenLotKeys.add(dedupeKey);

            const qty = Number(row.available_qty) || 0;
            availableByLocation[row.location_id] = (availableByLocation[row.location_id] || 0) + qty;
        });

        const seen = new Set();
        const uniqueLocations = rows.filter(row => {
            if (!row.location_id || seen.has(row.location_id)) return false;
            seen.add(row.location_id);
            return true;
        });

        uniqueLocations.forEach(row => {
            const avail = availableByLocation[row.location_id] || 0;
            const label = `${row.location_code}${row.location_name ? ' - ' + row.location_name : ''}`;
            const opt = document.createElement('option');
            opt.value = `${label} (còn ${avail.toLocaleString('vi-VN', { maximumFractionDigits: 3 })})`;
            opt.dataset.id = row.location_id;
            opt.dataset.label = label;
            opt.dataset.available = avail;
            dl.appendChild(opt);
        });

        tr.dataset.availableByLocation = JSON.stringify(availableByLocation);

        if (previousLabel) {
            const stillValid = uniqueLocations.some(
                row => `${row.location_code}${row.location_name ? ' - ' + row.location_name : ''}` === previousLabel
            );
            locInput.classList.toggle('is-invalid', !stillValid);
            if (!stillValid) {
                tr.querySelector('.location-id-hidden').value = '';
            }
        }

        checkAvailableQtyForRow(tr);
    }

    async function loadLotsForRow(tr, productId, locationId) {
        const dl = tr.querySelector('.lot-datalist');
        const lotInput = tr.querySelector('.lot-input');
        if (!dl || !lotInput) return;

        const previousLabel = lotInput.value.trim();
        dl.innerHTML = '';

        if (!productId || !locationId) {
            lotInput.disabled = true;
            lotInput.placeholder = 'Chọn vị trí trước';
            return;
        }

        lotInput.disabled = false;
        lotInput.placeholder = 'Nhập hoặc chọn';

        const rows = await fetchStockRows(productId);
        const availableByLot = {};
        const seenSerialRows = new Set();
        rows.forEach(row => {
            if (String(row.location_id) !== String(locationId) || !row.lot_id) return;
            if (seenSerialRows.has(row.lot_id)) return;
            seenSerialRows.add(row.lot_id);

            const qty = Number(row.available_qty) || 0;
            availableByLot[row.lot_id] = (availableByLot[row.lot_id] || 0) + qty;
        });

        const seen = new Set();
        const lotsInLocation = rows.filter(row => {
            if (String(row.location_id) !== String(locationId) || !row.lot_id || seen.has(row.lot_id)) return false;
            seen.add(row.lot_id);
            return true;
        });

        lotsInLocation.forEach(row => {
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
            opt.dataset.available = avail;
            dl.appendChild(opt);
        });

        tr.dataset.availableByLot = JSON.stringify(availableByLot);

        if (previousLabel) {
            const stillValid = lotsInLocation.some(row => String(row.lot_number) === previousLabel);
            lotInput.classList.toggle('is-invalid', !stillValid);
            if (!stillValid) {
                tr.querySelector('.lot-id-hidden').value = '';
            }
        }
    }

    async function loadSerialsForRow(tr, productId, locationId, lotId) {
        const ms = getSerialMs(tr);
        if (!ms) return;

        const tracking = parseInt(tr.querySelector('.product-input')?.dataset?.tracking, 10) || TRACKING_LOT;
        if (tracking !== TRACKING_LOT_AND_SERIAL) return;

        if (!productId || !locationId || !lotId) {
            ms.setOptions([]);
            return;
        }

        const rows = await fetchStockRows(productId);
        const validSerials = rows
            .filter(row => String(row.location_id) === String(locationId)
                && String(row.lot_id) === String(lotId)
                && row.serial_number)
            .map(row => row.serial_number);

        const merged = [...new Set([...ms.getValues(), ...validSerials])];
        ms.setOptions(merged);
    }

    function clearLotSelection(tr) {
        const lotInput = tr.querySelector('.lot-input');
        const lotHidden = tr.querySelector('.lot-id-hidden');
        if (lotInput) {
            lotInput.value = '';
            lotInput.classList.remove('is-invalid');
            lotInput.disabled = true;
            lotInput.placeholder = 'Chọn vị trí trước';
        }
        if (lotHidden) lotHidden.value = '';

        const tracking = parseInt(tr.querySelector('.product-input')?.dataset?.tracking, 10) || TRACKING_LOT;
        if (tracking === TRACKING_LOT_AND_SERIAL) {
            setupSerialMs(tr, { disabled: true, placeholder: '-' })?.clear();
            bindSerialMsEvents(tr);
        }
    }

    function clearLocationSelection(tr) {
        const locInput = tr.querySelector('.location-input');
        const locHidden = tr.querySelector('.location-id-hidden');
        if (locInput) {
            locInput.value = '';
            locInput.classList.remove('is-invalid');
        }
        if (locHidden) locHidden.value = '';
        clearLotSelection(tr);
    }

    async function onProductInput(input, preserveSelection = false) {
        const tr = input.closest('tr');
        const hidden = tr.querySelector('.product-id-hidden');
        const p = findProductByLabel(input.value.trim());
        const reqSeq = (tr._prodReqSeq = (tr._prodReqSeq || 0) + 1);

        if (p) {
            hidden.value = p.id;
            input.classList.remove('is-invalid');
            input.dataset.tracking = p.tracking_type;

            tr.querySelector('.uom-label').textContent = p.uom || '-';
            tr.querySelector('.uom-hidden').value = p.uom_id || '';
            tr.querySelector('.tskt-hidden').value = p.specification ?? '';
            tr.querySelector('.tskt-label').textContent = p.specification || '-';

            applyTracking(tr, parseInt(p.tracking_type, 10) || TRACKING_LOT);
            await loadLocationsForRow(tr, p.id);
        } else {
            hidden.value = '';
            delete input.dataset.tracking;
            input.classList.toggle('is-invalid', input.value.trim() !== '');
            tr.querySelector('.uom-label').textContent = '-';
            tr.querySelector('.uom-hidden').value = '';
            tr.querySelector('.tskt-hidden').value = '';
            tr.querySelector('.tskt-label').textContent = '-';
            await loadLocationsForRow(tr, null);
        }

        if (tr._prodReqSeq !== reqSeq) return;

        if (!preserveSelection) {
            clearLocationSelection(tr);
        }
    }

    function onLocationInput(input) {
        const tr = input.closest('tr');
        const hidden = tr.querySelector('.location-id-hidden');
        const dl = tr.querySelector('.location-datalist');
        const label = input.value.trim();
        const opt = dl
            ? [...dl.options].find(o => o.value === label || o.dataset.label === label)
            : null;
        const productId = tr.querySelector('.product-id-hidden')?.value;

        if (opt) {
            hidden.value = opt.dataset.id;
            input.classList.remove('is-invalid');
            input.value = opt.dataset.label;
        } else {
            hidden.value = '';
            input.classList.toggle('is-invalid', label !== '');
        }

        clearLotSelection(tr);
        loadLotsForRow(tr, productId, hidden.value || null);
    }

    function onLotInput(input) {
        clearFieldError(input);
        const tr = input.closest('tr');
        const hidden = tr.querySelector('.lot-id-hidden');
        const dl = tr.querySelector('.lot-datalist');
        const label = input.value.trim();
        const opt = dl
            ? [...dl.options].find(o => o.value === label || o.dataset.label === label)
            : null;
        const productId = tr.querySelector('.product-id-hidden')?.value;
        const locationId = tr.querySelector('.location-id-hidden')?.value;

        if (opt) {
            hidden.value = opt.dataset.id;
            input.classList.remove('is-invalid');
            input.value = opt.dataset.label;
        } else {
            hidden.value = '';
            input.classList.toggle('is-invalid', label !== '');
        }

        const tracking = parseInt(tr.querySelector('.product-input')?.dataset?.tracking, 10) || TRACKING_LOT;
        if (tracking === TRACKING_LOT_AND_SERIAL) {
            setupSerialMs(tr, {
                disabled: !hidden.value,
                placeholder: hidden.value ? 'Chọn sê-ri' : '-',
            })?.clear();
            bindSerialMsEvents(tr);
        }

        loadSerialsForRow(tr, productId, locationId, hidden.value || null);
        checkAvailableQtyForRow(tr);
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
  <th scope="row" class="text-center">${i + 1}</th>
  <td>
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
    <div class="available-qty-warning text-danger small d-none mt-1"></div>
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
    <input type="hidden" name="lines[${i}][lot_id]" class="lot-id-hidden" value="">
    <input type="text" class="form-control form-control-sm lot-input" name="lines[${i}][lot_number]"
        list="lotDatalist-${i}" placeholder="Chọn vị trí trước" autocomplete="off"
        oninput="onLotInput(this)" required>
    <datalist id="lotDatalist-${i}" class="lot-datalist"></datalist>
  </td>
  <td>
    <div class="serial-multi-select" id="serialMs-${i}"
         data-wms-multi-select
         data-wms-sm="true"
         data-wms-allow-create="false"
         data-wms-name="lines[${i}][serial_numbers]"
         data-wms-separator=" "
         data-wms-placeholder="-"
         data-wms-disabled="true"></div>
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="lines[${i}][sub_warehouse]" maxlength="50" placeholder="Nhập">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="lines[${i}][note]" placeholder="Ghi chú" maxlength="500">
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
            bindAvailableQtyWatchers(newRow);
            setupSerialMs(newRow, { disabled: true, placeholder: '-' });
            bindSerialMsEvents(newRow);
        }
        syncRowNumbers();
        toggleEmptyState();
        updateExpectedTotals();
    }

    function removeRow(btn) {
        const tr = btn.closest('tr');
        getSerialMs(tr)?.dispose();
        tr.remove();
        syncRowNumbers();
        toggleEmptyState();
        updateExpectedTotals();
        checkAvailableQtyForAllRows();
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
                errors.push(`Dòng ${i + 1}: Hàng theo Lô+Sê-ri - chưa chọn Mã Serial.`);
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

        document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
            const lotHidden = tr.querySelector('.lot-id-hidden');
            const lotInput = tr.querySelector('.lot-input');
            const productInput = tr.querySelector('.product-input');
            if (!productInput?.value.trim()) return;
            if (!lotHidden?.value) {
                lotInput?.classList.add('is-invalid');
                errors.push(`Dòng ${i + 1}: Vui lòng chọn Lô để giữ chỗ.`);
            }
        });

        document.querySelectorAll('#detailBody tr').forEach((tr, i) => {
            if (!checkAvailableQtyForRow(tr)) {
                errors.push(`Dòng ${i + 1}: Số lượng Xuất vượt quá tồn khả dụng của Lô đã chọn.`);
            }
        });

        return errors;
    }

    Object.assign(window, {
        onProductInput,
        onLocationInput,
        onLotInput,
        onReceiverInput,
        addRow,
        removeRow,
        updateTotals: updateExpectedTotals,
        clearFieldError,
    });

    onReady(() => {
        const form = document.getElementById('issueForm');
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

        document.querySelectorAll('#detailBody tr').forEach(async tr => {
            bindAvailableQtyWatchers(tr);
            bindSerialMsEvents(tr);

            const productInput = tr.querySelector('.product-input');
            const productId = tr.querySelector('.product-id-hidden')?.value;
            const locationId = tr.querySelector('.location-id-hidden')?.value;
            const lotId = tr.querySelector('.lot-id-hidden')?.value;

            if (productInput?.value) {
                await onProductInput(productInput, true);
            }

            if (productId && locationId) {
                await loadLotsForRow(tr, productId, locationId);
                const lotInput = tr.querySelector('.lot-input');
                if (lotInput) lotInput.disabled = false;

                checkAvailableQtyForRow(tr);

                if (lotId) {
                    await loadSerialsForRow(tr, productId, locationId, lotId);
                    const tracking = parseInt(productInput?.dataset?.tracking, 10) || TRACKING_LOT;
                    if (tracking === TRACKING_LOT_AND_SERIAL) {
                        setupSerialMs(tr, { disabled: false, placeholder: 'Chọn sê-ri' });
                        bindSerialMsEvents(tr);
                    }
                }
            }
        });

        toggleEmptyState();
        updateExpectedTotals();

        if (Number(config.initialRowCount) === 0) {
            addRow();
        }

        bindRequestCodeSync('stock_out_request_code', 'stock_out_request_id', 'stockOutRequestList');
    });
}
