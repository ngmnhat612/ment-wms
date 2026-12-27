/**
 * WMS Data Grid (chuẩn CoreUI 5 Data Grid — Free / MIT).
 *
 * Tự động nâng cấp toàn bộ bảng dữ liệu trong <div class="table-responsive">
 * trên mọi trang (loại trừ bảng trong modal/offcanvas hoặc gắn data-wms-datagrid="false"):
 *  - Sticky Header (cố định tiêu đề khi cuộn dọc)
 *  - Column Resizing (kéo giãn độ rộng cột, nhấp đúp để đặt lại)
 *  - Column Header Action Menu (⋮): Sắp xếp tăng/giảm/bỏ sắp xếp, Ghim trái/phải/bỏ ghim, Ẩn cột
 *  - Nút icon Hiển thị & ghim cột tự gắn bên trái ngoài cùng của card-header / bộ lọc
 *  - Tự lưu cấu hình (ẩn/hiện, ghim, độ rộng cột) vào localStorage theo từng trang
 *  - Tự cập nhật dòng mới khi form thêm dòng động (MutationObserver trên tbody)
 */

const instances = new WeakMap();
let activePopover = null;
let autoGridCounter = 0;

const ICONS = {
  columns:
    '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2.5" width="12" height="11" rx="1.5"/><path d="M6 2.5v11M10 2.5v11"/></svg>',
  dots:
    '<svg viewBox="0 0 16 16" fill="currentColor"><circle cx="8" cy="3.2" r="1.25"/><circle cx="8" cy="8" r="1.25"/><circle cx="8" cy="12.8" r="1.25"/></svg>',
  sortAsc:
    '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M8 13V3M4.5 6.5L8 3l3.5 3.5"/></svg>',
  sortDesc:
    '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3v10M4.5 9.5L8 13l3.5-3.5"/></svg>',
  unsort:
    '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5.5 12.5v-9M3 6l2.5-2.5L8 6M10.5 3.5v9M8 10l2.5 2.5L13 10"/></svg>',
  pin:
    '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9.8 2.5l3.7 3.7-2.2 2.2.4 2.8-2.6-2.6-3.1 3.1-1.7-1.7 3.1-3.1-2.6-2.6 2.8.4 2.2-2.2zM2.5 13.5l2.7-2.7"/></svg>',
  unpin:
    '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M4 4l8 8M12 4l-8 8"/></svg>',
  eyeOff:
    '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2 2l12 12M6.6 6.7A2 2 0 009.3 9.4M4.1 4.4C2.7 5.4 1.8 6.8 1.5 8c1 2.7 3.5 4.5 6.5 4.5 1.2 0 2.3-.3 3.3-.8M7 3.6c.3-.1.7-.1 1-.1 3 0 5.5 1.8 6.5 4.5-.3.8-.8 1.6-1.4 2.2"/></svg>',
};

function normalizePathForKey() {
  return window.location.pathname.replace(/\/\d+(?=\/|$)/g, '/_id');
}

function parseIndexList(raw, totalCols) {
  if (!raw) return [];
  return String(raw)
    .split(',')
    .map((s) => s.trim())
    .filter((s) => s !== '')
    .map((s) => {
      const n = parseInt(s, 10);
      if (Number.isNaN(n)) return -1;
      return n < 0 ? totalCols + n : n;
    })
    .filter((n) => n >= 0 && n < totalCols);
}

function closeActivePopover() {
  if (!activePopover) return;
  activePopover.popover.remove();
  activePopover.trigger.classList.remove('is-open');
  activePopover = null;
}

document.addEventListener('mousedown', (e) => {
  if (!activePopover) return;
  if (activePopover.popover.contains(e.target) || activePopover.trigger.contains(e.target)) return;
  closeActivePopover();
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') closeActivePopover();
});

class WmsDataGridInstance {
  constructor(el) {
    this.host = el;
    this.table = el.tagName === 'TABLE' ? el : el.querySelector(':scope > table');
    if (!this.table) return;

    this.theadRow = this.table.querySelector(':scope > thead > tr');
    this.tbody = this.table.querySelector(':scope > tbody');
    if (!this.theadRow || !this.tbody) return;

    this.headers = [...this.theadRow.children];
    this.colCount = this.headers.length;
    if (this.colCount < 2) return;

    const ds = el.dataset;
    this.gridId = ds.wmsGridId || `${normalizePathForKey()}#${autoGridCounter++}`;
    this.stickyHeader = ds.wmsStickyHeader !== 'false';
    this.maxHeight = ds.wmsMaxHeight || '';
    this.enableResize = ds.wmsResize !== 'false';
    this.enableColumns = ds.wmsColumns !== 'false';

    this.defaultPinStart = parseIndexList(ds.wmsPinStart, this.colCount);
    this.defaultPinEnd = parseIndexList(ds.wmsPinEnd, this.colCount);

    this.state = this.loadState();

    this.buildShell();
    if (this.enableColumns) this.mountColumnsButton();
    this.attachColumnMenus();
    if (this.enableResize) this.attachResizers();
    this.applyAllState();
    this.bindScrollShadows();
    this.observeBodyMutations();
  }

  storageKey() {
    return this.gridId ? `wms.datagrid.v2.${this.gridId}` : '';
  }

  defaultState() {
    return {
      hiddenCols: [],
      pinStart: [...this.defaultPinStart],
      pinEnd: [...this.defaultPinEnd],
      widths: {},
    };
  }

  loadState() {
    const base = this.defaultState();
    const key = this.storageKey();
    if (!key) return base;
    try {
      const saved = JSON.parse(localStorage.getItem(key) || 'null');
      if (!saved || typeof saved !== 'object') return base;
      return {
        hiddenCols: Array.isArray(saved.hiddenCols) ? saved.hiddenCols.filter((i) => i >= 0 && i < this.colCount) : base.hiddenCols,
        pinStart: Array.isArray(saved.pinStart) ? saved.pinStart.filter((i) => i >= 0 && i < this.colCount) : base.pinStart,
        pinEnd: Array.isArray(saved.pinEnd) ? saved.pinEnd.filter((i) => i >= 0 && i < this.colCount) : base.pinEnd,
        widths: saved.widths && typeof saved.widths === 'object' ? saved.widths : {},
      };
    } catch (e) {
      return base;
    }
  }

  saveState() {
    const key = this.storageKey();
    if (!key) return;
    try {
      localStorage.setItem(key, JSON.stringify(this.state));
    } catch (e) {
      // ignore quota errors
    }
  }

  buildShell() {
    this.shell = document.createElement('div');
    this.shell.className = 'wms-dg-shell';

    this.viewport = document.createElement('div');
    this.viewport.className = 'wms-dg-viewport';
    if (this.maxHeight) {
      this.viewport.classList.add('has-max-height');
      this.viewport.style.setProperty('--wms-dg-max-height', this.maxHeight);
    }

    this.table.classList.add('wms-dg-table');
    if (this.stickyHeader) {
      this.table.classList.add('wms-dg-sticky-head');
    }

    if (this.host.tagName === 'TABLE') {
      this.host.parentNode.insertBefore(this.shell, this.host);
      this.viewport.appendChild(this.table);
    } else {
      this.host.parentNode.insertBefore(this.shell, this.host);
      this.viewport.appendChild(this.table);
      this.host.remove();
    }

    this.shell.appendChild(this.viewport);
  }

  mountColumnsButton() {
    this.colsBtn = document.createElement('button');
    this.colsBtn.type = 'button';
    this.colsBtn.className = 'btn btn-outline-secondary wms-dg-col-toggle-btn';
    this.colsBtn.title = 'Hiển thị & ghim cột';
    this.colsBtn.setAttribute('aria-label', 'Hiển thị và ghim cột');
    this.colsBtn.innerHTML = ICONS.columns;
    this.colsBtn.addEventListener('click', () => this.toggleColumnsPopover());

    const card = this.shell.closest('.card');
    // 1. Ưu tiên bên trái ngoài cùng của .wms-filter-layout trong card-header
    const headerFilterLayout = card?.querySelector(':scope > .card-header .wms-filter-layout');
    if (headerFilterLayout && !headerFilterLayout.querySelector(':scope > .wms-dg-col-toggle-btn')) {
      headerFilterLayout.prepend(this.colsBtn);
      return;
    }

    // 2. Nếu có .wms-filter-layout ngay phía trên bảng trong card-body (vd. stocktake/show)
    const bodyFilterLayout = card?.querySelector(':scope > .card-body .wms-filter-layout');
    if (bodyFilterLayout && !bodyFilterLayout.querySelector(':scope > .wms-dg-col-toggle-btn')) {
      bodyFilterLayout.prepend(this.colsBtn);
      return;
    }

    // 3. Nếu là section-card có tiêu đề trong card-header -> gắn sát trái tiêu đề
    const cardHeader = card?.querySelector(':scope > .card-header');
    if (cardHeader && !cardHeader.querySelector('.wms-dg-col-toggle-btn')) {
      this.colsBtn.classList.add('btn-sm');
      const titleSpan = cardHeader.querySelector(':scope > span');
      if (titleSpan) {
        titleSpan.prepend(this.colsBtn);
      } else {
        cardHeader.classList.add('d-flex', 'align-items-center', 'gap-2');
        cardHeader.prepend(this.colsBtn);
      }
      return;
    }

    // 4. Fallback: thanh gọn căn trái ngay trên bảng
    const bar = document.createElement('div');
    bar.className = 'wms-dg-fallback-bar';
    this.colsBtn.classList.add('btn-sm');
    bar.appendChild(this.colsBtn);
    this.shell.insertBefore(bar, this.viewport);
  }

  getDataRows() {
    return [...this.tbody.children].filter((tr) => tr.children.length === this.colCount);
  }

  getAllRows() {
    const footerRows = [...this.table.querySelectorAll(':scope > tfoot > tr')].filter(
      (tr) => tr.children.length === this.colCount
    );
    return [this.theadRow, ...this.getDataRows(), ...footerRows];
  }

  columnLabel(idx) {
    const th = this.headers[idx];
    if (!th) return `Cột ${idx + 1}`;
    const text = th.textContent.replace(/\s+/g, ' ').trim();
    if (text) return text;
    if (th.querySelector('input[type="checkbox"]')) return 'Chọn';
    return `Cột ${idx + 1}`;
  }

  // ── Column Header Action Menu (⋮) — chuẩn CoreUI Data Grid ─────────────
  attachColumnMenus() {
    this.headers.forEach((th, idx) => {
      th.classList.add('has-col-menu');

      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'wms-dg-col-menu-btn';
      btn.title = 'Tùy chọn cột';
      btn.setAttribute('aria-label', `Tùy chọn cột ${this.columnLabel(idx)}`);
      btn.innerHTML = ICONS.dots;
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        this.toggleColumnActionMenu(btn, th, idx);
      });

      th.appendChild(btn);
    });
  }

  toggleColumnActionMenu(triggerBtn, th, idx) {
    this.openPopover(triggerBtn, (pop) => {
      const hasSort = Boolean(th.dataset.sortAscUrl);
      const sortActive = th.dataset.sortActive || '';
      const isPinStart = this.state.pinStart.includes(idx);
      const isPinEnd = this.state.pinEnd.includes(idx);
      const isPinned = isPinStart || isPinEnd;
      const canHide = this.colCount - this.state.hiddenCols.length > 1;

      const addItem = ({ icon, label, href, onClick, disabled = false, active = false }) => {
        const el = document.createElement(href && !disabled ? 'a' : 'button');
        if (el.tagName === 'BUTTON') el.type = 'button';
        else el.href = href;
        el.className = 'wms-dg-menu-btn' + (disabled ? ' is-disabled' : '') + (active ? ' is-active' : '');
        el.innerHTML = `${icon}<span>${label}</span>`;
        if (!disabled && onClick) {
          el.addEventListener('click', () => {
            onClick();
            closeActivePopover();
          });
        }
        pop.appendChild(el);
      };

      const addDivider = () => {
        const div = document.createElement('div');
        div.className = 'wms-dg-menu-divider';
        pop.appendChild(div);
      };

      if (hasSort) {
        addItem({
          icon: ICONS.sortAsc,
          label: 'Sắp xếp tăng dần',
          href: th.dataset.sortAscUrl,
          disabled: sortActive === 'asc',
          active: sortActive === 'asc',
        });
        addItem({
          icon: ICONS.sortDesc,
          label: 'Sắp xếp giảm dần',
          href: th.dataset.sortDescUrl,
          disabled: sortActive === 'desc',
          active: sortActive === 'desc',
        });
        addItem({
          icon: ICONS.unsort,
          label: 'Bỏ sắp xếp',
          href: th.dataset.sortClearUrl,
          disabled: sortActive === '',
        });
        addDivider();
      }

      addItem({
        icon: ICONS.pin,
        label: 'Ghim sang trái',
        disabled: isPinStart,
        onClick: () => {
          this.state.pinEnd = this.state.pinEnd.filter((c) => c !== idx);
          if (!this.state.pinStart.includes(idx)) this.state.pinStart.push(idx);
          this.saveState();
          this.applyPinning();
        },
      });
      addItem({
        icon: ICONS.pin,
        label: 'Ghim sang phải',
        disabled: isPinEnd,
        onClick: () => {
          this.state.pinStart = this.state.pinStart.filter((c) => c !== idx);
          if (!this.state.pinEnd.includes(idx)) this.state.pinEnd.push(idx);
          this.saveState();
          this.applyPinning();
        },
      });
      addItem({
        icon: ICONS.unpin,
        label: 'Bỏ ghim',
        disabled: !isPinned,
        onClick: () => {
          this.state.pinStart = this.state.pinStart.filter((c) => c !== idx);
          this.state.pinEnd = this.state.pinEnd.filter((c) => c !== idx);
          this.saveState();
          this.applyPinning();
        },
      });

      addDivider();

      addItem({
        icon: ICONS.eyeOff,
        label: 'Ẩn cột',
        disabled: !canHide,
        onClick: () => {
          if (!this.state.hiddenCols.includes(idx)) this.state.hiddenCols.push(idx);
          this.saveState();
          this.applyVisibility();
          this.applyPinning();
        },
      });
    });
  }

  // ── Column Resizing ────────────────────────────────────────────────────
  attachResizers() {
    this.headers.forEach((th, idx) => {
      const handle = document.createElement('div');
      handle.className = 'wms-dg-resizer';
      handle.title = 'Kéo để đổi độ rộng (nhấp đúp để đặt lại)';

      handle.addEventListener('dblclick', (e) => {
        e.stopPropagation();
        delete this.state.widths[idx];
        th.style.width = '';
        th.style.minWidth = '';
        this.saveState();
        this.applyPinning();
      });

      handle.addEventListener('mousedown', (e) => {
        e.preventDefault();
        e.stopPropagation();

        const startX = e.clientX;
        const startWidth = th.getBoundingClientRect().width;
        handle.classList.add('is-resizing');
        document.body.classList.add('wms-dg-is-resizing');

        const onMove = (ev) => {
          const next = Math.max(56, Math.round(startWidth + (ev.clientX - startX)));
          th.style.width = `${next}px`;
          th.style.minWidth = `${next}px`;
          this.state.widths[idx] = next;
          this.applyPinning();
        };

        const onUp = () => {
          handle.classList.remove('is-resizing');
          document.body.classList.remove('wms-dg-is-resizing');
          window.removeEventListener('mousemove', onMove);
          window.removeEventListener('mouseup', onUp);
          this.saveState();
        };

        window.addEventListener('mousemove', onMove);
        window.addEventListener('mouseup', onUp);
      });

      th.appendChild(handle);
    });
  }

  // ── Apply State ────────────────────────────────────────────────────────
  applyAllState() {
    this.applyWidths();
    this.applyVisibility();
    this.applyPinning();
  }

  applyWidths() {
    this.headers.forEach((th, idx) => {
      const w = this.state.widths[idx];
      if (w) {
        th.style.width = `${w}px`;
        th.style.minWidth = `${w}px`;
      } else {
        th.style.width = '';
        th.style.minWidth = '';
      }
    });
  }

  applyVisibility() {
    const hiddenSet = new Set(this.state.hiddenCols);
    this.getAllRows().forEach((tr) => {
      [...tr.children].forEach((cell, idx) => {
        cell.classList.toggle('wms-dg-col-hidden', hiddenSet.has(idx));
      });
    });

    if (this.colsBtn) {
      const hiddenCount = hiddenSet.size;
      this.colsBtn.title = hiddenCount > 0
        ? `Cột (đang ẩn ${hiddenCount} cột)`
        : 'Hiển thị & ghim cột';
    }
  }

  applyPinning() {
    const hiddenSet = new Set(this.state.hiddenCols);
    const rows = this.getAllRows();

    rows.forEach((tr) => {
      [...tr.children].forEach((cell) => {
        cell.classList.remove(
          'wms-dg-pinned-start',
          'wms-dg-pinned-end',
          'wms-dg-pinned-start-edge',
          'wms-dg-pinned-end-edge'
        );
        cell.style.left = '';
        cell.style.right = '';
      });
    });

    const startCols = this.state.pinStart.filter((i) => !hiddenSet.has(i)).sort((a, b) => a - b);
    const endCols = this.state.pinEnd.filter((i) => !hiddenSet.has(i) && !startCols.includes(i)).sort((a, b) => b - a);

    let leftOffset = 0;
    startCols.forEach((colIdx, pos) => {
      const width = Math.round(this.headers[colIdx]?.getBoundingClientRect().width || 0);
      const isEdge = pos === startCols.length - 1;
      rows.forEach((tr) => {
        const cell = tr.children[colIdx];
        if (!cell) return;
        cell.classList.add('wms-dg-pinned-start');
        if (isEdge) cell.classList.add('wms-dg-pinned-start-edge');
        cell.style.left = `${leftOffset}px`;
      });
      leftOffset += width;
    });

    let rightOffset = 0;
    endCols.forEach((colIdx, pos) => {
      const width = Math.round(this.headers[colIdx]?.getBoundingClientRect().width || 0);
      const isEdge = pos === endCols.length - 1;
      rows.forEach((tr) => {
        const cell = tr.children[colIdx];
        if (!cell) return;
        cell.classList.add('wms-dg-pinned-end');
        if (isEdge) cell.classList.add('wms-dg-pinned-end-edge');
        cell.style.right = `${rightOffset}px`;
      });
      rightOffset += width;
    });

    this.updateScrollShadows();
  }

  bindScrollShadows() {
    this.viewport.addEventListener('scroll', () => this.updateScrollShadows());
    window.addEventListener('resize', () => this.applyPinning());
    this.updateScrollShadows();
  }

  observeBodyMutations() {
    this.bodyObserver = new MutationObserver(() => {
      if (this.state.hiddenCols.length > 0) this.applyVisibility();
      if (this.state.pinStart.length > 0 || this.state.pinEnd.length > 0) this.applyPinning();
    });
    this.bodyObserver.observe(this.tbody, { childList: true });
  }

  updateScrollShadows() {
    const sl = this.viewport.scrollLeft;
    const maxScroll = this.viewport.scrollWidth - this.viewport.clientWidth;
    this.viewport.classList.toggle('is-scrolled-start', sl > 1);
    this.viewport.classList.toggle('is-scrolled-end', maxScroll - sl > 1);
  }

  // ── Popovers ───────────────────────────────────────────────────────────
  openPopover(triggerBtn, contentBuilder) {
    if (activePopover && activePopover.trigger === triggerBtn) {
      closeActivePopover();
      return;
    }
    closeActivePopover();

    const pop = document.createElement('div');
    pop.className = 'wms-dg-popover';
    contentBuilder(pop);
    document.body.appendChild(pop);

    const rect = triggerBtn.getBoundingClientRect();
    const popWidth = pop.offsetWidth;
    const popHeight = pop.offsetHeight;
    const preferLeft = triggerBtn === this.colsBtn;
    const rawLeft = preferLeft ? rect.left : rect.right - popWidth;
    const left = Math.max(8, Math.min(rawLeft, window.innerWidth - popWidth - 8));
    const top = rect.bottom + 4 + popHeight > window.innerHeight
      ? Math.max(8, rect.top - popHeight - 4)
      : rect.bottom + 4;

    pop.style.left = `${left}px`;
    pop.style.top = `${top}px`;

    triggerBtn.classList.add('is-open');
    activePopover = { trigger: triggerBtn, popover: pop };
  }

  toggleColumnsPopover() {
    this.openPopover(this.colsBtn, (pop) => {
      const render = () => {
        pop.innerHTML = '';

        const head = document.createElement('div');
        head.className = 'wms-dg-pop-head';
        head.innerHTML = '<span>Hiển thị &amp; Ghim cột</span>';

        const resetBtn = document.createElement('button');
        resetBtn.type = 'button';
        resetBtn.className = 'wms-dg-pop-reset';
        resetBtn.textContent = 'Đặt lại';
        resetBtn.addEventListener('click', () => {
          this.state = this.defaultState();
          this.saveState();
          this.applyAllState();
          render();
        });
        head.appendChild(resetBtn);
        pop.appendChild(head);

        this.headers.forEach((_, idx) => {
          const isHidden = this.state.hiddenCols.includes(idx);
          const isPinStart = this.state.pinStart.includes(idx);
          const isPinEnd = this.state.pinEnd.includes(idx);

          const item = document.createElement('div');
          item.className = 'wms-dg-pop-item';

          const label = document.createElement('label');
          label.className = 'wms-dg-pop-label';

          const cb = document.createElement('input');
          cb.type = 'checkbox';
          cb.className = 'form-check-input mt-0';
          cb.checked = !isHidden;
          cb.addEventListener('change', () => {
            if (cb.checked) {
              this.state.hiddenCols = this.state.hiddenCols.filter((c) => c !== idx);
            } else if (this.colCount - this.state.hiddenCols.length > 1) {
              this.state.hiddenCols.push(idx);
            } else {
              cb.checked = true;
              return;
            }
            this.saveState();
            this.applyVisibility();
            this.applyPinning();
          });

          const text = document.createElement('span');
          text.textContent = this.columnLabel(idx);
          label.appendChild(cb);
          label.appendChild(text);

          const pinWrap = document.createElement('div');
          pinWrap.className = 'wms-dg-pin-btns';

          const btnLeft = document.createElement('button');
          btnLeft.type = 'button';
          btnLeft.className = 'wms-dg-pin-btn' + (isPinStart ? ' is-pinned' : '');
          btnLeft.title = isPinStart ? 'Bỏ ghim trái' : 'Ghim trái';
          btnLeft.textContent = '⇤';
          btnLeft.addEventListener('click', (e) => {
            e.stopPropagation();
            this.state.pinEnd = this.state.pinEnd.filter((c) => c !== idx);
            if (isPinStart) this.state.pinStart = this.state.pinStart.filter((c) => c !== idx);
            else this.state.pinStart.push(idx);
            this.saveState();
            this.applyPinning();
            render();
          });

          const btnRight = document.createElement('button');
          btnRight.type = 'button';
          btnRight.className = 'wms-dg-pin-btn' + (isPinEnd ? ' is-pinned' : '');
          btnRight.title = isPinEnd ? 'Bỏ ghim phải' : 'Ghim phải';
          btnRight.textContent = '⇥';
          btnRight.addEventListener('click', (e) => {
            e.stopPropagation();
            this.state.pinStart = this.state.pinStart.filter((c) => c !== idx);
            if (isPinEnd) this.state.pinEnd = this.state.pinEnd.filter((c) => c !== idx);
            else this.state.pinEnd.push(idx);
            this.saveState();
            this.applyPinning();
            render();
          });

          pinWrap.appendChild(btnLeft);
          pinWrap.appendChild(btnRight);

          item.appendChild(label);
          item.appendChild(pinWrap);
          pop.appendChild(item);
        });
      };

      render();
    });
  }
}

export function initDataGrids(root = document) {
  if (!root || typeof root.querySelectorAll !== 'function') return;
  const targets = root.querySelectorAll('[data-wms-datagrid], .table-responsive');

  targets.forEach((el) => {
    if (el.dataset.wmsDatagrid === 'false') return;
    if (el.closest('.modal, .offcanvas, .wms-dg-shell')) return;
    if (instances.has(el)) return;
    instances.set(el, new WmsDataGridInstance(el));
  });
}

window.WmsDataGrid = {
  init: initDataGrids,
};

document.addEventListener('DOMContentLoaded', () => {
  initDataGrids();
});
