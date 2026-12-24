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
        el.classList.add('is-invalid');
        el.title = message;
        el.addEventListener('input', () => {
            // Ô nhân viên tự kiểm tra lại trong handler riêng của form.
            if (!el.matches('.qc-employee-input, .requester-input, .receiver-input')) el.classList.remove('is-invalid');
            el.removeAttribute('title');
        });
    }

    function fillRows(rows) {
        body.replaceChildren();

        rows.forEach(({ values, errors }) => {
            addRow();
            const tr = body.lastElementChild;
            const field = key => employeeInputs[key]
                ? tr.querySelector(employeeInputs[key])
                : tr.querySelector(`[name$="[${key}]"]`);

            Object.entries(values).forEach(([key, value]) => {
                if (key.endsWith('_label')) return;
                if (employeeInputs[key]) {
                    tr.querySelector(`[name$="[${key}]"]`).value = value;
                    field(key).value = values[`${key}_label`] ?? '';
                } else if (field(key)) {
                    field(key).value = value;
                }
            });

            const product = findProductByCode(values.product_code);
            if (product) {
                setProductFieldsFromProduct(tr, product);
                tr.querySelector('.new-product-code-input')?.setAttribute('readonly', 'readonly');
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
