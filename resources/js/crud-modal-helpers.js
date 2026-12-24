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

// Dùng riêng cho ô "Mã MenT biến thể" (pVariantCode) — giống sanitizeCodeInput
// nhưng CHO PHÉP thêm dấu chấm '.', vì mã biến thể thường đặt theo quy ước
// <mã gốc>.<số thứ tự> (vd: CH0003.1). Không dùng chung với sanitizeCodeInput
// vì các mã khác (category, department, sản phẩm gốc, mã gốc biến thể...)
// không có dấu chấm trong quy ước, khớp rule 'regex:/^[A-Za-z0-9.]+$/' ở
// StoreProductVariantRequest (chỉ áp dụng cho field 'code', không áp dụng cho
// 'parent_code' — mã gốc vẫn không cho dấu chấm).
function sanitizeVariantCodeInput(el) {
    const pos = el.selectionStart;
    const cleaned = el.value.toUpperCase().replace(/[^A-Z0-9.]/g, '');
    if (cleaned !== el.value) {
        el.value = cleaned;
        el.setSelectionRange(pos, pos);
    }
}

// Dùng riêng cho ô "Mã dự án" (sCode), mã dự án
// (Sn) KHÔNG tự viết hoa như các mã khác và cho phép thêm dấu gạch dưới '_'.
// Chỉ giữ a-z, A-Z, 0-9 và '_', không ép lowercase/uppercase (giữ nguyên chữ
// hoa/thường người dùng gõ). Khớp rule 'regex:/^[A-Za-z0-9_]+$/' ở
// StoreSnRequest. Chỉ dùng lúc Tạo mới — lúc Sửa, ô Mã bị khoá readonly nên
// không cần sanitize.
function sanitizeSnCodeInput(el) {
    const pos = el.selectionStart;
    const cleaned = el.value.replace(/[^A-Za-z0-9_]/g, '');
    if (cleaned !== el.value) {
        el.value = cleaned;
        el.setSelectionRange(pos, pos);
    }
}

// Dùng cho ô "Tên đăng nhập" (tài khoản đăng nhập của nhân viên).
// Chuyển thường, chỉ giữ a-z, 0-9 và 3 ký tự @ _ . (khớp rule
// 'regex:/^[a-z0-9@_.]+$/' trong StoreAccountRequest), giữ nguyên vị trí con trỏ.
function sanitizeUsernameInput(el) {
    const pos = el.selectionStart;
    const cleaned = el.value.toLowerCase().replace(/[^a-z0-9@_.]/g, '');
    if (cleaned !== el.value) {
        el.value = cleaned;
        el.setSelectionRange(pos, pos);
    }
}

// Ghi id bản ghi đang sửa vào hidden input của form CRUD (modal).
// Dùng trong openModal() của các module category/department/sn/brand/location/
// supplier/uom/warehouse, để khi validate lỗi lúc Sửa, script reopen (dựa vào
// old('id')) biết đúng id và mở lại đúng chế độ "Chỉnh sửa" thay vì "Thêm mới".
function setModalFormId(hiddenFieldId, id) {
    const el = document.getElementById(hiddenFieldId);
    if (el) el.value = id || '';
}

// Xoá toàn bộ trạng thái lỗi validate cũ (class is-invalid) còn sót lại trong form,
// do class này được server render sẵn lúc load trang và không tự mất khi mở lại
// modal thuần JS (không reload trang). Gọi ở đầu openModal() của mỗi module.
function clearValidationErrors(formId) {
    const form = document.getElementById(formId);
    if (!form) return;
    form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
}

// Vite build các file này dưới dạng ES module (scope riêng), trong khi nhiều Blade view
// vẫn gọi các hàm này qua thuộc tính inline (vd: onclick="sanitizeCodeInput(this)",
// oninput="clearValidationErrors('categoryForm')"). Gán ra window để giữ tương thích
// ngược, tránh phải sửa lại toàn bộ các view đang dùng inline handler.
window.sanitizeCodeInput = sanitizeCodeInput;
window.sanitizeVariantCodeInput = sanitizeVariantCodeInput;
window.sanitizeSnCodeInput = sanitizeSnCodeInput;
window.sanitizeUsernameInput = sanitizeUsernameInput;
window.setModalFormId = setModalFormId;
window.clearValidationErrors = clearValidationErrors;

// A11: thay bong bóng mặc định của trình duyệt bằng thông báo tiếng Việt ngay dưới ô sai.
// Áp cho mọi ô có required / maxlength / pattern / min / max.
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
    // Chỉ focus ô sai đầu tiên của form.
    if (el.form && el.form.querySelector(':invalid') === el) el.focus();
}, true);

document.addEventListener('input', (e) => clearFieldError(e.target), true);
document.addEventListener('change', (e) => clearFieldError(e.target), true);

// Đóng modal thì bỏ thông báo lỗi cũ, lần mở sau không còn hiện lại.
['hidden.coreui.modal', 'hidden.coreui.offcanvas'].forEach((name) => {
    document.addEventListener(name, (e) => {
        e.target.querySelectorAll('[data-form-errors]').forEach((el) => el.remove());
        e.target.querySelectorAll('[data-a11-invalid]').forEach(clearFieldError);
    });
});
