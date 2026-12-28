// Dùng cho các ô "Mã..." (Mã danh mục, Mã phòng ban, Mã MenT, v.v.)
// Chuyển hoa, chỉ giữ A-Z và 0-9, giữ nguyên vị trí con trỏ.
function sanitizeCodeInput(el) {
    const pos = el.selectionStart;
    const cleaned = el.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    if (cleaned !== el.value) {
        el.value = cleaned;
        el.setSelectionRange(pos, pos);
    }
}

// Dùng riêng cho ô "Mã MenT biến thể" (pVariantCode) — cho phép thêm dấu chấm '.'.
function sanitizeVariantCodeInput(el) {
    const pos = el.selectionStart;
    const cleaned = el.value.toUpperCase().replace(/[^A-Z0-9.]/g, '');
    if (cleaned !== el.value) {
        el.value = cleaned;
        el.setSelectionRange(pos, pos);
    }
}

// Dùng riêng cho ô "Mã dự án" (sCode) — giữ hoa/thường và cho phép '_'.
function sanitizeSnCodeInput(el) {
    const pos = el.selectionStart;
    const cleaned = el.value.replace(/[^A-Za-z0-9_]/g, '');
    if (cleaned !== el.value) {
        el.value = cleaned;
        el.setSelectionRange(pos, pos);
    }
}

// Dùng cho ô "Tên đăng nhập" (tài khoản đăng nhập của nhân viên).
function sanitizeUsernameInput(el) {
    const pos = el.selectionStart;
    const cleaned = el.value.toLowerCase().replace(/[^a-z0-9@_.]/g, '');
    if (cleaned !== el.value) {
        el.value = cleaned;
        el.setSelectionRange(pos, pos);
    }
}

// Ghi id bản ghi đang sửa vào hidden input của form CRUD (modal).
function setModalFormId(hiddenFieldId, id) {
    const el = document.getElementById(hiddenFieldId);
    if (el) el.value = id || '';
}

// Xoá toàn bộ trạng thái lỗi validate cũ (class is-invalid) còn sót lại trong form.
function clearValidationErrors(formId) {
    const form = document.getElementById(formId);
    if (!form) return;
    form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
}

// Focus phần tử ngay khi modal hiển thị xong (thay setTimeout dễ trượt).
function focusOnShown(modalEl, targetEl) {
    if (!modalEl || !targetEl) return;
    modalEl.addEventListener('shown.coreui.modal', () => targetEl.focus(), { once: true });
}

// Khóa nút submit + hiện spinner cho form; tự khôi phục khi modal chứa form đóng lại.
function setButtonLoading(btn, loading, loadingText = 'Đang lưu...') {
    if (!btn) return;
    if (loading) {
        if (!btn.dataset.originalHtml) {
            btn.dataset.originalHtml = btn.innerHTML;
        }
        btn.disabled = true;
        btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>${loadingText}`;
    } else if (btn.dataset.originalHtml) {
        btn.disabled = false;
        btn.innerHTML = btn.dataset.originalHtml;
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

// Mở modal xác nhận chuẩn <x-ui.confirm-modal> bằng JS hoặc data-confirm-trigger.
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

// A11: thay bong bóng mặc định của trình duyệt bằng thông báo tiếng Việt ngay dưới ô sai.
function fieldMessage(el) {
    const v = el.validity;
    if (v.valueMissing) return 'Vui lòng nhập hoặc chọn trường này.';
    if (v.patternMismatch) return el.title || 'Giá trị không đúng định dạng.';
    if (v.tooLong) return `Không được vượt quá ${el.maxLength} ký tự.`;
    if (v.rangeUnderflow) return `Giá trị nhỏ nhất là ${el.min}.`;
    if (v.rangeOverflow) return `Giá trị lớn nhất là ${el.max}.`;
    return 'Giá trị không hợp lệ.';
}

function clearFieldError(el) {
    if (!el.dataset || !el.dataset.a11Invalid) return;
    delete el.dataset.a11Invalid;
    el.classList.remove('is-invalid');
    el.parentElement.querySelector(':scope > [data-a11-feedback]')?.remove();
}

document.addEventListener('invalid', function (e) {
    const el = e.target;
    e.preventDefault();
    clearFieldError(el);
    el.dataset.a11Invalid = '1';
    el.classList.add('is-invalid');
    const box = document.createElement('div');
    box.className = 'invalid-feedback d-block';
    box.dataset.a11Feedback = '1';
    box.textContent = fieldMessage(el);
    el.parentElement.appendChild(box);
    if (el.form && el.form.querySelector(':invalid') === el) el.focus();
}, true);

document.addEventListener('input', (e) => clearFieldError(e.target), true);
document.addEventListener('change', (e) => clearFieldError(e.target), true);

// Event delegation chuẩn cho nút Xóa ([data-delete-trigger]) và nút Xác nhận ([data-confirm-trigger])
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
                if (targetForm) targetForm.submit();
            },
        });
    }
});

// Tự động gắn loading spinner + chống gửi đúp cho mọi form có [data-submit-loading]
// và các form POST/PUT/PATCH/DELETE (trừ form có [data-allow-resubmit])
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-submit-loading]').forEach((form) => {
        bindSubmitLoading(form, form.dataset.submitLoading || 'Đang lưu...');
    });

    document.addEventListener('submit', (e) => {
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
                form.appendChild(hidden);
            }
            btn.disabled = true;
        });
    });
});

// Đóng modal / offcanvas thì bỏ thông báo lỗi cũ & reset nút loading.
['hidden.coreui.modal', 'hidden.coreui.offcanvas'].forEach((name) => {
    document.addEventListener(name, (e) => {
        e.target.querySelectorAll('[data-form-errors]').forEach((el) => el.remove());
        e.target.querySelectorAll('[data-a11-invalid]').forEach(clearFieldError);
        e.target.querySelectorAll('button[data-original-html]').forEach((btn) => setButtonLoading(btn, false));
    });
});
