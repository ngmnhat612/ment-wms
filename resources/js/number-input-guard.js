function blockInvalidNumberKeys(event) {
    const invalidKeys = ['e', 'E', '+', '-', '.', ','];
    if (invalidKeys.includes(event.key)) event.preventDefault();
}

function blockInvalidNumberPaste(event) {
    const pasted = (event.clipboardData || window.clipboardData).getData('text');
    if (!/^\d+$/.test(pasted)) event.preventDefault();
}

function sanitizeNumberInput(el) {
    let cleaned = el.value.replace(/[^\d]/g, '');

    cleaned = cleaned.replace(/^0+(?=\d)/, '');

    const maxAttr = el.max !== '' ? el.max : el.dataset.max;
    if (maxAttr && cleaned !== '') {
        const maxVal = Number(maxAttr);
        if (Number(cleaned) > maxVal) {
            cleaned = String(maxVal);
        }
    }

    if (cleaned !== el.value) el.value = cleaned;
}

function sanitizeDigitsOnly(el) {
    const cleaned = el.value.replace(/[^\d]/g, '');
    if (cleaned !== el.value) el.value = cleaned;
}

function sanitizePhone(el) {
    const cleaned = el.value.replace(/[^0-9+\- ]/g, '');
    if (cleaned !== el.value) el.value = cleaned;
}

window.blockInvalidNumberKeys = blockInvalidNumberKeys;
window.blockInvalidNumberPaste = blockInvalidNumberPaste;
window.sanitizeNumberInput = sanitizeNumberInput;
window.sanitizeDigitsOnly = sanitizeDigitsOnly;
window.sanitizePhone = sanitizePhone;
