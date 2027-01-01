function formatSerialMeta(data) {
  const lotPart = data.lot_number ? `Lô ${data.lot_number} - ` : '';
  const namePart = data.product_name || '-';
  const codePart = data.product_code ? ` (${data.product_code})` : '';
  return `${lotPart}${namePart}${codePart}`;
}

export function initSerialDetailModals() {
  if (window.__wmsSerialModalBound) return;
  window.__wmsSerialModalBound = true;

  document.addEventListener('click', (e) => {
    const trigger = e.target.closest('[data-serial-modal-url]');
    if (!trigger) return;

    const targetSelector = trigger.dataset.serialModalTarget || '#serialDetailModal';
    const modalEl = document.querySelector(targetSelector);
    if (!modalEl) return;

    const metaEl = modalEl.querySelector('[data-serial-role="meta"]');
    const loadingEl = modalEl.querySelector('[data-serial-role="loading"]');
    const errorEl = modalEl.querySelector('[data-serial-role="error"]');
    const listEl = modalEl.querySelector('[data-serial-role="list"]');
    const tbodyEl = modalEl.querySelector('[data-serial-role="tbody"]');
    if (!metaEl || !loadingEl || !errorEl || !listEl || !tbodyEl) return;

    const url = trigger.dataset.serialModalUrl;
    const presetMeta = trigger.dataset.serialModalMeta || '';
    const showStatus = modalEl.dataset.showStatus === '1';

    metaEl.textContent = presetMeta;
    loadingEl.classList.remove('d-none');
    errorEl.classList.add('d-none');
    listEl.classList.add('d-none');
    tbodyEl.innerHTML = '';

    window.coreui?.Modal?.getOrCreateInstance(modalEl)?.show();

    fetch(url, {
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    })
      .then((res) => {
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        return res.json();
      })
      .then((data) => {
        loadingEl.classList.add('d-none');

        if (!presetMeta) {
          metaEl.textContent = formatSerialMeta(data);
        }

        const serials = Array.isArray(data.serials) ? data.serials : [];
        if (serials.length === 0) {
          errorEl.textContent = 'Không có Sê-ri nào.';
          errorEl.classList.remove('d-none');
          return;
        }

        const frag = document.createDocumentFragment();
        serials.forEach((item, idx) => {
          const tr = document.createElement('tr');

          const th = document.createElement('th');
          th.scope = 'row';
          th.className = 'text-center';
          th.textContent = String(idx + 1);
          tr.appendChild(th);

          const tdSerial = document.createElement('td');
          const code = document.createElement('code');
          code.className = 'text-primary fw-medium';
          code.textContent = item.serial_number ?? '';
          tdSerial.appendChild(code);
          tr.appendChild(tdSerial);

          if (showStatus) {
            const tdStatus = document.createElement('td');
            tdStatus.className = 'text-center';
            const badge = document.createElement('span');
            badge.className = item.status_badge ?? 'badge bg-secondary-subtle';
            badge.textContent = item.status_label ?? '';
            tdStatus.appendChild(badge);
            tr.appendChild(tdStatus);
          }

          frag.appendChild(tr);
        });

        tbodyEl.appendChild(frag);
        listEl.classList.remove('d-none');
      })
      .catch(() => {
        loadingEl.classList.add('d-none');
        errorEl.textContent = 'Có lỗi xảy ra khi tải dữ liệu Sê-ri.';
        errorEl.classList.remove('d-none');
      });
  });
}

document.addEventListener('DOMContentLoaded', () => {
  initSerialDetailModals();
});
