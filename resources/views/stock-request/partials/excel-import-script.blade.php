<script>
(function () {
    const fileInput = document.getElementById('excelImportFile');
    const button = document.getElementById('excelImportBtn');
    const body = document.getElementById('detailBody');
    const employeeInputs = {
        qc_employee_id: '.qc-employee-input',
        requester_id: '.requester-input',
        receiver_id: '.receiver-input',
    };

    function showReport(type, title, lines) {
        const box = document.getElementById('excelImportReport');
        box.className = `alert alert-${type} m-3`;
        box.replaceChildren(Object.assign(document.createElement('strong'), { textContent: title }));
        const list = document.createElement('ul');
        list.className = 'mb-0 mt-1';
        lines.forEach(text => list.appendChild(Object.assign(document.createElement('li'), { textContent: text })));
        if (lines.length) box.appendChild(list);
    }

    function markError(el, message) {
        if (!el) return;
        el.classList.add('is-invalid');
        const acWrap = el.closest('.wms-ac, .wms-ms');
        if (acWrap) acWrap.classList.add('is-invalid');
        el.title = message;
        el.addEventListener('input', () => {

            if (!el.matches('.qc-employee-input, .requester-input, .receiver-input')) {
                el.classList.remove('is-invalid');
                if (acWrap) acWrap.classList.remove('is-invalid');
            }
            el.removeAttribute('title');
        });
    }

    function fillRows(rows) {
        body.replaceChildren();

        rows.forEach(({ values, errors }) => {
            addRow();
            const tr = body.lastElementChild;
            const field = key => {
                if (employeeInputs[key]) return tr.querySelector(employeeInputs[key]);
                if (key === 'product_code' && tr.querySelector('.product-input')) return tr.querySelector('.product-input');
                if (key === 'serial_number' && tr.querySelector('.serial-multi-select')) return tr.querySelector('.serial-multi-select');
                return tr.querySelector(`[name$="[${key}]"]`);
            };

            Object.entries(values).forEach(([key, value]) => {
                if (key.endsWith('_label')) return;
                if (employeeInputs[key]) {
                    tr.querySelector(`[name$="[${key}]"]`).value = value;
                    field(key).value = values[`${key}_label`] ?? '';
                } else if (tr.querySelector(`[name$="[${key}]"]`)) {
                    tr.querySelector(`[name$="[${key}]"]`).value = value;
                }
            });

            const product = findProductByCode(values.product_code);
            if (product) {
                setProductFieldsFromProduct(tr, product);
                tr.querySelector('.new-product-code-input')?.setAttribute('readonly', 'readonly');
            } else if (tr.querySelector('.product-input') && values.product_code) {
                tr.querySelector('.product-input').value = values.product_code;
            }

            Object.entries(errors).forEach(([key, message]) => markError(field(key), message));
        });

        syncRowNumbers();
        toggleEmptyState();
    }

    fileInput.addEventListener('change', async () => {
        const file = fileInput.files[0];
        if (!file) return;

        const data = new FormData();
        data.append('file', file);
        button.disabled = true;

        try {
            const response = await fetch(@json($importUrl), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' },
                body: data,
            });
            const json = await response.json();
            if (!response.ok) throw new Error(json.message);

            fillRows(json.rows);

            const problems = json.rows.flatMap((row, i) =>
                Object.values(row.errors).map(message => `Dòng ${i + 1}: ${message}`));
            showReport(problems.length ? 'warning' : 'success',
                `Đã nạp ${json.rows.length} dòng` + (problems.length ? `, ${problems.length} ô cần kiểm tra:` : '. Kiểm tra rồi bấm Lưu.'),
                problems);
        } catch (error) {
            showReport('danger', error.message || 'Không nhập được file.', []);
        } finally {
            button.disabled = false;
            fileInput.value = '';
        }
    });
})();
</script>
