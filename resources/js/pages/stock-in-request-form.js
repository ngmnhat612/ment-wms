import {
    escapeHtml,
    lockSubmitButtons,
    onReady,
    readPageConfig,
    syncRowNumbers,
    toggleEmptyState,
} from './form-common';

const config = readPageConfig('stockInRequestFormConfig');

if (config) {
    const EMPLOYEES = config.employees || [];
    const PRODUCTS = config.products || [];
    const TRASH_ICON_HREF = config.trashIconHref || '';

    let rowIndex = Number(config.initialRowCount) || 0;
    let submitting = false;

    function findEmployeeByLabel(label) {
        return EMPLOYEES.find(e => `${e.code} - ${e.name}` === label);
    }

    function onRequesterInput(input) {
        const tr = input.closest('tr');
        const hidden = tr.querySelector('.requester-id-hidden');
        const e = findEmployeeByLabel(input.value.trim());

        if (e) {
            hidden.value = e.id;
            input.classList.remove('is-invalid');
        } else {
            hidden.value = '';
            input.classList.toggle('is-invalid', input.value.trim() !== '');
        }
    }

    function onQcEmployeeInput(input) {
        const tr = input.closest('tr');
        const hidden = tr.querySelector('.qc-employee-id-hidden');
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

    function setProductFieldsFromProduct(tr, product) {
        const nameInput = tr.querySelector('.product-name-input');
        const specInput = tr.querySelector('.product-spec-input');
        const uomInput = tr.querySelector('.uom-name-input');

        nameInput.value = product ? product.name : '';
        specInput.value = product ? product.specification : '';
        uomInput.value = product ? product.uom_name : '';

        [nameInput, specInput, uomInput].forEach(el => el.setAttribute('readonly', 'readonly'));
    }

    function unlockProductFields(tr) {
        const nameInput = tr.querySelector('.product-name-input');
        const specInput = tr.querySelector('.product-spec-input');
        const uomInput = tr.querySelector('.uom-name-input');

        [nameInput, specInput, uomInput].forEach(el => el.removeAttribute('readonly'));
    }

    function clearProductFields(tr) {
        const nameInput = tr.querySelector('.product-name-input');
        const specInput = tr.querySelector('.product-spec-input');
        const uomInput = tr.querySelector('.uom-name-input');

        nameInput.value = '';
        specInput.value = '';
        uomInput.value = '';

        unlockProductFields(tr);
    }

    function onProductCodeInput(input) {
        const tr = input.closest('tr');
        const newCodeInput = tr.querySelector('.new-product-code-input');
        const code = input.value.trim();

        if (code !== '') {
            newCodeInput.value = '';
            newCodeInput.setAttribute('readonly', 'readonly');
            setProductFieldsFromProduct(tr, findProductByCode(code));
        } else {
            newCodeInput.removeAttribute('readonly');
            clearProductFields(tr);
        }
    }

    function initProductRow(input) {
        const tr = input.closest('tr');
        const newCodeInput = tr.querySelector('.new-product-code-input');
        const code = input.value.trim();

        if (code !== '') {
            newCodeInput?.setAttribute('readonly', 'readonly');
            setProductFieldsFromProduct(tr, findProductByCode(code));
        } else {
            newCodeInput?.removeAttribute('readonly');
            unlockProductFields(tr);
        }
    }

    function onNewProductCodeInput(input) {
        if (typeof window.sanitizeCodeInput === 'function') {
            window.sanitizeCodeInput(input);
        } else {
            input.value = input.value.toUpperCase();
        }

        const tr = input.closest('tr');
        const productCodeInput = tr.querySelector('.product-code-input');
        if (productCodeInput.value.trim() !== '') return;

        const wasEmpty = input.dataset.wasEmpty !== 'false';
        const isEmptyNow = input.value.trim() === '';

        if (wasEmpty && !isEmptyNow) {
            clearProductFields(tr);
        }

        input.dataset.wasEmpty = isEmptyNow ? 'true' : 'false';
    }

    function rowTemplate(i) {
        return `
<tr>
  <th scope="row" class="text-center">${i + 1}</th>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][reference_no]" maxlength="100" placeholder="Nhập">
  </td>
  <td>
    <input type="date" class="form-control form-control-sm" name="details[${i}][received_date]" required>
  </td>
  <td>
    <input type="text" class="form-control form-control-sm product-code-input" list="productDatalist" name="details[${i}][product_code]" maxlength="50" placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onProductCodeInput(this)">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm input-code new-product-code-input" name="details[${i}][new_product_code]" maxlength="50" placeholder="Nhập" oninput="onNewProductCodeInput(this)">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm product-name-input" name="details[${i}][product_name]" maxlength="200" placeholder="Nhập" required>
  </td>
  <td>
    <input type="text" class="form-control form-control-sm product-spec-input" name="details[${i}][product_specification]" maxlength="500" placeholder="Nhập">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm uom-name-input" list="uomDatalist" name="details[${i}][uom_name]" maxlength="50" placeholder="Nhập hoặc chọn" autocomplete="off" required>
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][brand_name]" maxlength="200" placeholder="Nhập">
  </td>
  <td>
    <input type="number" class="form-control form-control-sm text-end" name="details[${i}][quantity]" min="0" step="1" required placeholder="0">
  </td>
  <td>
    <input type="number" class="form-control form-control-sm" name="details[${i}][lot_number]" min="1" step="1" placeholder="Nhập">
  </td>
  <td>
    <input type="date" class="form-control form-control-sm" name="details[${i}][qc_date]">
  </td>
  <td>
    <input type="hidden" name="details[${i}][qc_employee_id]" class="qc-employee-id-hidden" value="">
    <input type="text" class="form-control form-control-sm qc-employee-input" list="employeeDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onQcEmployeeInput(this)">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][qc_result]" maxlength="100" placeholder="Nhập">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][solution]" maxlength="500" placeholder="Nhập">
  </td>
  <td>
    <input type="text" class="form-control form-control-sm" name="details[${i}][note]" placeholder="Nhập" maxlength="500">
  </td>
  <td>
    <input type="hidden" name="details[${i}][requester_id]" class="requester-id-hidden" value="">
    <input type="text" class="form-control form-control-sm requester-input" list="employeeDatalist"
           placeholder="Nhập hoặc chọn" autocomplete="off" oninput="onRequesterInput(this)">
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
        syncRowNumbers();
        toggleEmptyState();
    }

    function removeRow(btn) {
        btn.closest('tr').remove();
        syncRowNumbers();
        toggleEmptyState();
    }

    Object.assign(window, {
        onProductCodeInput,
        onNewProductCodeInput,
        onRequesterInput,
        onQcEmployeeInput,
        findProductByCode,
        setProductFieldsFromProduct,
        addRow,
        removeRow,
        syncRowNumbers,
        toggleEmptyState,
    });

    onReady(() => {
        const form = document.getElementById('stockInRequestForm');
        form?.addEventListener('submit', function (e) {
            if (submitting) {
                e.preventDefault();
                return;
            }
            submitting = true;
            lockSubmitButtons(this);
        });

        toggleEmptyState();
        document.querySelectorAll('.product-code-input').forEach(initProductRow);

        if (Number(config.initialRowCount) === 0) {
            addRow();
        }
    });
}
