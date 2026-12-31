

function sanitizeCodeInput(el) {
    const pos = el.selectionStart;
    const cleaned = el.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (cleaned !== el.value) {
        el.value = cleaned;
        el.setSelectionRange(pos, pos);
    }
}

function sanitizeVariantCodeInput(el) {
    const pos = el.selectionStart;
    const cleaned = el.value.toUpperCase().replace(/[^A-Z0-9.]/g, '');
    if (cleaned !== el.value) {
        el.value = cleaned;
        el.setSelectionRange(pos, pos);
    }
}

function sanitizeSnCodeInput(el) {
    const pos = el.selectionStart;
    const cleaned = el.value.replace(/[^A-Za-z0-9_]/g, '');
    if (cleaned !== el.value) {
        el.value = cleaned;
        el.setSelectionRange(pos, pos);
    }
}

function sanitizeUsernameInput(el) {
    const pos = el.selectionStart;
    const cleaned = el.value.toLowerCase().replace(/[^a-z0-9@_.]/g, '');
    if (cleaned !== el.value) {
        el.value = cleaned;
        el.setSelectionRange(pos, pos);
    }
}

function setModalFormId(hiddenFieldId, id) {
    const el = document.getElementById(hiddenFieldId);
    if (el) el.value = id || '';
}

function clearValidationErrors(formId) {
    const form = document.getElementById(formId);
    if (!form) return;
    form.querySelectorAll('.is-invalid').forEach(el => {
        el.classList.remove('is-invalid');
        delete el.dataset.a11Invalid;
    });
    form.querySelectorAll('[data-a11-feedback]').forEach(el => el.remove());
}

function focusOnShown(modalEl, targetEl) {
    if (!modalEl || !targetEl) return;
    modalEl.addEventListener('shown.coreui.modal', () => targetEl.focus(), { once: true });
}

const originalButtonNodes = new WeakMap();

function setButtonLoading(btn, loading, loadingText = 'Đang lưu...') {
    if (!btn) return;
    if (loading) {
        if (!originalButtonNodes.has(btn)) {
            originalButtonNodes.set(btn, Array.from(btn.childNodes).map((n) => n.cloneNode(true)));
        }
        btn.disabled = true;
        btn.dataset.loading = '1';

        const spinner = document.createElement('span');
        spinner.className = 'spinner-border spinner-border-sm me-1';
        spinner.setAttribute('role', 'status');
        spinner.setAttribute('aria-hidden', 'true');
        btn.replaceChildren(spinner, document.createTextNode(String(loadingText)));
    } else if (originalButtonNodes.has(btn)) {
        btn.disabled = false;
        delete btn.dataset.loading;
        btn.replaceChildren(...originalButtonNodes.get(btn));
        originalButtonNodes.delete(btn);
    }
}

function bindSubmitLoading(formOrSelector, loadingText = 'Đang lưu...') {
    const form = typeof formOrSelector === 'string'
        ? document.getElementById(formOrSelector) || document.querySelector(formOrSelector)
        : formOrSelector;
    if (!form || form.dataset.loadingBound) return;
    form.dataset.loadingBound = '1';

    form.addEventListener('submit', (e) => {
        if (e.defaultPrevented) return;
        const btn = form.querySelector('button[type="submit"], button:not([type])');
        setButtonLoading(btn, true, form.dataset.submitLoading || loadingText);
    });

    const modal = form.closest('.modal');
    if (modal) {
        modal.addEventListener('hidden.coreui.modal', () => {
            const btn = form.querySelector('button[type="submit"], button:not([type])');
            setButtonLoading(btn, false);
        });
    }
}

function openConfirmModal(options = {}) {
    const {
        modalId = 'confirmModal',
        title = null,
        message = null,
        confirmLabel = null,
        variant = null,
        onConfirm = null,
    } = options;

    const modalEl = document.getElementById(modalId);
    if (!modalEl) return;

    const titleEl = modalEl.querySelector('[data-confirm-title]');
    const msgEl = modalEl.querySelector('[data-confirm-message]');
    const submitBtn = modalEl.querySelector('[data-confirm-submit]');

    if (title !== null && titleEl) titleEl.textContent = title;
    if (message !== null && msgEl) {
        msgEl.textContent = message;
        msgEl.classList.toggle('d-none', !message);
    }
    if (confirmLabel !== null && submitBtn) submitBtn.textContent = confirmLabel;
    if (variant !== null && submitBtn) {
        submitBtn.className = `btn btn-${variant} btn-sm`;
    }

    if (typeof onConfirm === 'function' && submitBtn) {
        const cloned = submitBtn.cloneNode(true);
        submitBtn.replaceWith(cloned);
        cloned.addEventListener('click', () => {
            setButtonLoading(cloned, true, 'Đang xử lý...');
            onConfirm();
        });
    }

    coreui.Modal.getOrCreateInstance(modalEl).show();
}

window.sanitizeCodeInput = sanitizeCodeInput;
window.sanitizeVariantCodeInput = sanitizeVariantCodeInput;
window.sanitizeSnCodeInput = sanitizeSnCodeInput;
window.sanitizeUsernameInput = sanitizeUsernameInput;
window.setModalFormId = setModalFormId;
window.clearValidationErrors = clearValidationErrors;
window.focusOnShown = focusOnShown;
window.setButtonLoading = setButtonLoading;
window.bindSubmitLoading = bindSubmitLoading;
window.openConfirmModal = openConfirmModal;
window.renderAlertList = renderAlertList;

function fieldMessage(el) {
    const v = el.validity;
    if (v.valueMissing) return 'Vui lòng nhập hoặc chọn trường này.';
    if (v.patternMismatch) return el.title || 'Giá trị không đúng định dạng.';
    if (v.tooLong) return `Không được vượt quá ${el.maxLength} ký tự.`;
    if (v.rangeUnderflow) return `Giá trị nhỏ nhất là ${el.min}.`;
    if (v.rangeOverflow) return `Giá trị lớn nhất là ${el.max}.`;
    return 'Giá trị không hợp lệ.';
}

function feedbackAnchor(el) {
    if (el.classList?.contains('wms-ac-native') && el.nextElementSibling?.classList.contains('wms-ac')) {
        return el.nextElementSibling;
    }
    if (el.classList?.contains('wms-ms-native') && el.nextElementSibling?.classList.contains('wms-ms')) {
        return el.nextElementSibling;
    }
    return el.closest('.wms-ac, .wms-ms, .input-group') || el;
}

function clearFieldError(el) {
    if (!el || !el.dataset) return;

    if (el.classList?.contains('wms-ac-input')) {
        const prev = el.closest('.wms-ac')?.previousElementSibling;
        if (prev?.classList?.contains('wms-ac-native')) {
            clearFieldError(prev);
        }
    }
    if (!el.dataset.a11Invalid) return;
    delete el.dataset.a11Invalid;
    el.classList.remove('is-invalid');
    const anchor = feedbackAnchor(el);
    if (anchor !== el) anchor.classList.remove('is-invalid');
    const next = anchor.nextElementSibling;
    if (next && next.matches('[data-a11-feedback]')) {
        next.remove();
    } else if (next && next.classList.contains('invalid-feedback') && next.dataset.a11Reused === '1') {
        delete next.dataset.a11Reused;
        next.classList.remove('d-block');
        next.textContent = '';
    }
}

document.addEventListener('invalid', function (e) {
    const el = e.target;
    e.preventDefault();
    clearFieldError(el);
    el.dataset.a11Invalid = '1';
    el.classList.add('is-invalid');

    const anchor = feedbackAnchor(el);
    if (anchor !== el) anchor.classList.add('is-invalid');

    const next = anchor.nextElementSibling;
    if (next && next.classList.contains('invalid-feedback') && !next.dataset.a11Feedback) {
        next.textContent = fieldMessage(el);
        next.classList.add('d-block');
        next.dataset.a11Reused = '1';
    } else {
        const box = document.createElement('div');
        box.className = 'invalid-feedback d-block';
        box.dataset.a11Feedback = '1';
        box.textContent = fieldMessage(el);
        anchor.insertAdjacentElement('afterend', box);
    }

    if (el.form && el.form.querySelector(':invalid') === el) {
        const focusTarget = anchor !== el
            ? anchor.querySelector('.wms-ac-input, .wms-ms-search, input, select, textarea') || el
            : el;
        focusTarget.focus();
    }
}, true);

document.addEventListener('input', (e) => clearFieldError(e.target), true);
document.addEventListener('change', (e) => clearFieldError(e.target), true);

document.addEventListener('click', (e) => {
    const delBtn = e.target.closest('[data-delete-trigger]');
    if (delBtn) {
        const modalId = delBtn.dataset.deleteModal || 'deleteModal';
        const modalEl = document.getElementById(modalId);
        if (!modalEl) return;
        modalEl.querySelector('[data-delete-name]').textContent = delBtn.dataset.deleteName || '';
        modalEl.querySelector('form').action = `${modalEl.dataset.deleteBase}/${delBtn.dataset.deleteId}`;
        coreui.Modal.getOrCreateInstance(modalEl).show();
        return;
    }

    const confirmBtn = e.target.closest('[data-confirm-trigger]');
    if (confirmBtn) {
        const formSelector = confirmBtn.dataset.confirmForm;
        const targetForm = formSelector ? document.querySelector(formSelector) : confirmBtn.closest('form');
        if (targetForm && !targetForm.reportValidity()) return;

        openConfirmModal({
            modalId: confirmBtn.dataset.confirmModal || 'confirmModal',
            title: confirmBtn.dataset.confirmTitle || null,
            message: confirmBtn.dataset.confirmMessage || null,
            confirmLabel: confirmBtn.dataset.confirmLabel || null,
            variant: confirmBtn.dataset.confirmVariant || null,
            onConfirm: () => {
                if (!targetForm) return;
                if (typeof targetForm.requestSubmit === 'function') {
                    targetForm.requestSubmit();
                } else {
                    targetForm.submit();
                }
            },
        });
    }
});

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-submit-loading]').forEach((form) => {
        bindSubmitLoading(form, form.dataset.submitLoading || 'Đang lưu...');
    });

    document.addEventListener('submit', (e) => {
        if (e.defaultPrevented) return;
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method === 'GET' || form.hasAttribute('data-allow-resubmit')) return;

        if (form.dataset.submitting === '1') {
            e.preventDefault();
            return;
        }
        form.dataset.submitting = '1';

        const submitters = form.querySelectorAll('button[type="submit"], input[type="submit"]');
        submitters.forEach((btn) => {
            if (e.submitter && btn === e.submitter && btn.name) {
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = btn.name;
                hidden.value = btn.value;
                hidden.dataset.submitterProxy = '1';
                form.appendChild(hidden);
            }
            if (!btn.disabled) {
                btn.dataset.submitDisabled = '1';
                btn.disabled = true;
            }
        });
    });
});

function resetSubmittingState(root) {
    if (!root) return;
    root.querySelectorAll('form[data-submitting]').forEach((form) => {
        delete form.dataset.submitting;
        form.querySelectorAll('input[data-submitter-proxy="1"]').forEach((el) => el.remove());
        form.querySelectorAll('[data-submit-disabled="1"]').forEach((btn) => {
            btn.disabled = false;
            delete btn.dataset.submitDisabled;
        });
    });
    root.querySelectorAll('button[data-loading="1"]').forEach((btn) => setButtonLoading(btn, false));
}

function renderAlertList(container, title, messages) {
    if (!container) return;
    container.textContent = '';

    const alertBox = document.createElement('div');
    alertBox.className = 'alert alert-danger alert-dismissible mx-3 mt-3 mb-3';
    alertBox.setAttribute('role', 'alert');

    const titleEl = document.createElement('strong');
    titleEl.textContent = title;
    alertBox.appendChild(titleEl);

    const list = document.createElement('ul');
    list.className = 'mb-0 mt-1';
    messages.forEach((msg) => {
        const li = document.createElement('li');
        li.textContent = msg;
        list.appendChild(li);
    });
    alertBox.appendChild(list);

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn-close';
    closeBtn.setAttribute('data-coreui-dismiss', 'alert');
    closeBtn.setAttribute('aria-label', 'Đóng');
    alertBox.appendChild(closeBtn);

    container.appendChild(alertBox);
}

['hidden.coreui.modal', 'hidden.coreui.offcanvas'].forEach((name) => {
    document.addEventListener(name, (e) => {
        e.target.querySelectorAll('[data-form-errors]').forEach((el) => el.remove());
        e.target.querySelectorAll('[data-a11-invalid]').forEach(clearFieldError);
        resetSubmittingState(e.target);
    });
});

window.addEventListener('pageshow', (e) => {
    if (e.persisted) {
        resetSubmittingState(document);
    }
});
