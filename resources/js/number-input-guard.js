function blockInvalidNumberKeys(event) {
    if (event.ctrlKey || event.metaKey || event.altKey) return;
    const invalidKeys = ['e', 'E', '+', '-', '.', ','];
    if (invalidKeys.includes(event.key)) event.preventDefault();
}

function blockInvalidNumberPaste(event) {
    const clipboard = event.clipboardData || window.clipboardData;
    if (!clipboard) return;
    const pasted = (clipboard.getData('text') || '').trim();
    if (!/^\d+$/.test(pasted)) event.preventDefault();
}

function sanitizeNumberInput(el) {
    let cleaned = el.value.replace(/[^\d]/g, '');

    cleaned = cleaned.replace(/^0+(?=\d)/, '');

    const maxAttr = el.max !== '' ? el.max : el.dataset.max;
    if (maxAttr && cleaned !== '') {
        const maxVal = Number(maxAttr);
        if (Number.isFinite(maxVal) && Number(cleaned) > maxVal) {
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
