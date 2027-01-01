

function getCellControl(td) {
  if (!td || td.tagName !== 'TD') return null;
  if (td.querySelector('.wms-ms, [data-wms-multi-select]')) return null;

  const nativeSelect = td.querySelector('select.wms-ac-native');
  if (nativeSelect) {
    return nativeSelect.disabled ? null : { type: 'select', el: nativeSelect };
  }

  const select = td.querySelector('select');
  if (select) {
    return select.disabled ? null : { type: 'select', el: select };
  }

  const input = td.querySelector(
    'input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):not(.wms-ac-input)'
  );
  if (input && !input.disabled && !input.readOnly) {
    return { type: 'input', el: input };
  }

  return null;
}

function applyValueToCell(td, sourceControl) {
  const target = getCellControl(td);
  if (!target || target.type !== sourceControl.type) return false;

  if (target.type === 'select') {
    const val = sourceControl.el.value;
    if (![...target.el.options].some((o) => o.value === val)) return false;
    if (target.el.value !== val) {
      target.el.value = val;
      target.el.dispatchEvent(new Event('change', { bubbles: true }));
    }
  } else {
    if (target.el.type !== sourceControl.el.type) return false;
    if (target.el.value === sourceControl.el.value) return false;
    target.el.value = sourceControl.el.value;
    target.el.dispatchEvent(new Event('input', { bubbles: true }));
    target.el.dispatchEvent(new Event('change', { bubbles: true }));
  }

  td.classList.remove('wms-af-filled');

  void td.offsetWidth;
  td.classList.add('wms-af-filled');
  return true;
}

function initTableAutofill() {
  const tables = document.querySelectorAll('#detailTable, table[data-wms-autofill]');
  if (!tables.length) return;

  const handle = document.createElement('div');
  handle.className = 'wms-af-handle';
  handle.title = 'Kéo xuống để tự động điền (nháy đúp để điền hết cột)';
  document.body.appendChild(handle);

  let activeTd = null;
  let dragging = false;
  let sourceTd = null;
  let sourceControl = null;
  let sourceRowIndex = -1;
  let sourceColIndex = -1;
  let targetTds = [];

  function positionHandle(td) {
    if (!td || !document.body.contains(td)) {
      hideHandle();
      return;
    }

    const rect = td.getBoundingClientRect();

    const container = td.closest('.wms-dg-viewport, .table-responsive');
    if (container) {
      const cRect = container.getBoundingClientRect();
      if (
        rect.right < cRect.left + 8 ||
        rect.left > cRect.right - 8 ||
        rect.bottom < cRect.top + 8 ||
        rect.top > cRect.bottom - 8
      ) {
        hideHandle();
        return;
      }
    }

    const stickyHeader = document.querySelector('.header-sticky');
    if (stickyHeader && rect.bottom <= stickyHeader.getBoundingClientRect().bottom + 4) {
      hideHandle();
      return;
    }

    handle.style.left = `${rect.right - 6}px`;
    handle.style.top = `${rect.bottom - 6}px`;
    handle.style.display = 'block';
  }

  function hideHandle() {
    if (dragging) return;
    handle.style.display = 'none';
    activeTd = null;
  }

  function clearSelectionStyles() {
    sourceTd?.classList.remove('wms-af-source');
    targetTds.forEach((cell) => {
      cell.classList.remove('wms-af-target', 'wms-af-target-first', 'wms-af-target-last');
    });
    targetTds = [];
  }

  function getColumnRows(td) {
    const tbody = td.closest('tbody');
    return tbody ? [...tbody.querySelectorAll(':scope > tr')] : [];
  }

  function updateDragSelection(endRowIndex) {
    clearSelectionStyles();
    if (!sourceTd) return;

    sourceTd.classList.add('wms-af-source');

    const rows = getColumnRows(sourceTd);
    if (endRowIndex === sourceRowIndex) return;

    const from = Math.min(sourceRowIndex, endRowIndex);
    const to = Math.max(sourceRowIndex, endRowIndex);

    for (let r = from; r <= to; r++) {
      if (r === sourceRowIndex) continue;
      const cell = rows[r]?.cells[sourceColIndex];
      if (!cell || cell.colSpan > 1 || cell.classList.contains('wms-dg-col-hidden') || !getCellControl(cell)) continue;
      targetTds.push(cell);
    }

    targetTds.forEach((cell, idx) => {
      cell.classList.add('wms-af-target');
      if (idx === 0) cell.classList.add('wms-af-target-first');
      if (idx === targetTds.length - 1) cell.classList.add('wms-af-target-last');
    });
  }

  function findRowIndexAtY(rows, clientY) {
    for (let i = 0; i < rows.length; i++) {
      const rect = rows[i].getBoundingClientRect();
      if (clientY >= rect.top && clientY <= rect.bottom) return i;
    }
    if (!rows.length) return sourceRowIndex;
    if (clientY < rows[0].getBoundingClientRect().top) return 0;
    return rows.length - 1;
  }

  function activateCell(td) {
    if (dragging) return;
    const ctrl = getCellControl(td);
    if (!ctrl) {
      hideHandle();
      return;
    }
    activeTd = td;
    positionHandle(td);
  }

  tables.forEach((table) => {
    table.addEventListener('mouseover', (e) => {
      if (dragging) return;
      const td = e.target.closest('tbody td');
      if (td && table.contains(td)) {
        activateCell(td);
      }
    });

    table.addEventListener('focusin', (e) => {
      if (dragging) return;
      const td = e.target.closest('tbody td');
      if (td && table.contains(td)) {
        activateCell(td);
      }
    });

    table.addEventListener('mouseleave', (e) => {
      if (dragging) return;
      if (e.relatedTarget === handle) return;
      hideHandle();
    });
  });

  handle.addEventListener('mouseleave', (e) => {
    if (dragging) return;
    if (activeTd && activeTd.contains(e.relatedTarget)) return;
    const td = e.relatedTarget?.closest?.('#detailTable tbody td, table[data-wms-autofill] tbody td');
    if (td) {
      activateCell(td);
    } else {
      hideHandle();
    }
  });

  handle.addEventListener('mousedown', (e) => {
    if (e.button !== 0 || !activeTd) return;
    const ctrl = getCellControl(activeTd);
    if (!ctrl) return;

    e.preventDefault();
    dragging = true;
    sourceTd = activeTd;
    sourceControl = ctrl;
    sourceColIndex = sourceTd.cellIndex;

    const rows = getColumnRows(sourceTd);
    sourceRowIndex = rows.indexOf(sourceTd.closest('tr'));

    document.body.classList.add('wms-af-dragging');
    handle.classList.add('is-dragging');
    sourceTd.classList.add('wms-af-source');
  });

  document.addEventListener('mousemove', (e) => {
    if (!dragging || !sourceTd) return;
    const rows = getColumnRows(sourceTd);
    const targetRow = findRowIndexAtY(rows, e.clientY);
    updateDragSelection(targetRow);
  });

  document.addEventListener('mouseup', () => {
    if (!dragging) return;

    const cellsToFill = [...targetTds];
    const ctrl = sourceControl;

    dragging = false;
    document.body.classList.remove('wms-af-dragging');
    handle.classList.remove('is-dragging');
    clearSelectionStyles();

    if (ctrl && cellsToFill.length) {
      cellsToFill.forEach((cell) => applyValueToCell(cell, ctrl));
    }

    if (activeTd) positionHandle(activeTd);
    sourceTd = null;
    sourceControl = null;
  });

  handle.addEventListener('dblclick', (e) => {
    if (!activeTd) return;
    const ctrl = getCellControl(activeTd);
    if (!ctrl) return;

    e.preventDefault();
    const rows = getColumnRows(activeTd);
    const startIdx = rows.indexOf(activeTd.closest('tr'));
    const colIdx = activeTd.cellIndex;

    for (let r = startIdx + 1; r < rows.length; r++) {
      const cell = rows[r]?.cells[colIdx];
      if (cell) applyValueToCell(cell, ctrl);
    }
  });

  let repositionRaf = null;
  const reposition = () => {
    if (!activeTd || dragging || repositionRaf !== null) return;
    repositionRaf = requestAnimationFrame(() => {
      repositionRaf = null;
      if (activeTd && !dragging) positionHandle(activeTd);
    });
  };
  window.addEventListener('scroll', reposition, true);
  window.addEventListener('resize', reposition);
  ['show.coreui.modal', 'show.coreui.offcanvas'].forEach((evt) => {
    document.addEventListener(evt, hideHandle);
  });
}

document.addEventListener('DOMContentLoaded', initTableAutofill);
