

const instances = new WeakMap();
let openInstance = null;

const CLEANER_SVG =
  '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M4 4l8 8M12 4l-8 8"/></svg>';
const INDICATOR_SVG =
  '<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6l4 4 4-4"/></svg>';

function stripDiacritics(str) {
  return String(str || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase();
}

function escapeHtml(str) {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function highlightMatch(label, query) {
  const q = query.trim();
  if (!q) return escapeHtml(label);

  const normLabel = stripDiacritics(label);
  const normQuery = stripDiacritics(q);
  const idx = normLabel.indexOf(normQuery);

  if (idx === -1) return escapeHtml(label);

  const before = label.slice(0, idx);
  const match = label.slice(idx, idx + normQuery.length);
  const after = label.slice(idx + normQuery.length);

  return `${escapeHtml(before)}<mark>${escapeHtml(match)}</mark>${escapeHtml(after)}`;
}

function positionPortalMenu(anchorEl, menuEl) {
  const rect = anchorEl.getBoundingClientRect();
  const gap = 4;
  const menuMaxHeight = 240;
  const spaceBelow = window.innerHeight - rect.bottom - gap;
  const spaceAbove = rect.top - gap;

  menuEl.style.minWidth = `${rect.width}px`;
  menuEl.style.maxWidth = `${Math.max(rect.width, 340)}px`;
  menuEl.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - rect.width - 8))}px`;

  if (spaceBelow < 160 && spaceAbove > spaceBelow) {
    const height = Math.min(menuEl.scrollHeight || menuMaxHeight, menuMaxHeight, spaceAbove - 8);
    menuEl.style.top = `${Math.max(8, rect.top - height - gap)}px`;
  } else {
    menuEl.style.top = `${rect.bottom + gap}px`;
  }
}

function readDatalistOptions(datalistId) {
  if (!datalistId) return [];
  const dl = document.getElementById(datalistId);
  if (!dl) return [];

  return [...dl.options]
    .filter((o) => !o.disabled && !o.hidden && o.value !== '')
    .map((o) => {
      const value = o.value;
      const text = (o.textContent || o.label || '').trim();
      const sub = text && text !== value ? text : '';
      return { value, label: value, sub };
    });
}

class WmsSelectAutocomplete {
  constructor(select) {
    this.select = select;
    this.isSmall = select.classList.contains('form-select-sm');
    this.isOpen = false;
    this.activeIndex = -1;
    this.filtered = [];

    const emptyOpt = [...select.options].find((o) => o.value === '');
    this.hasEmptyOption = Boolean(emptyOpt);
    this.cleanerEnabled = select.dataset.wmsCleaner !== undefined
      ? select.dataset.wmsCleaner === 'true'
      : this.hasEmptyOption;
    this.placeholder = select.dataset.wmsPlaceholder
      || (emptyOpt ? emptyOpt.textContent.trim().replace(/^-\s*|\s*-$/g, '') : 'Chọn hoặc tìm kiếm...');
    this.emptyText = select.dataset.wmsEmptyText || 'Không tìm thấy kết quả';

    this.buildDom();
    this.syncFromSelect();
    this.bindEvents();
    this.observeSelect();
  }

  buildDom() {
    this.select.classList.add('wms-ac-native');
    this.select.tabIndex = -1;

    this.wrapper = document.createElement('div');
    this.wrapper.className = 'wms-ac' + (this.isSmall ? ' wms-ac-sm' : '');
    if (this.select.classList.contains('is-invalid')) {
      this.wrapper.classList.add('is-invalid');
    }

    this.input = document.createElement('input');
    this.input.type = 'text';
    this.input.className = 'wms-ac-input';
    this.input.autocomplete = 'off';
    this.input.placeholder = this.placeholder;
    this.input.setAttribute('role', 'combobox');
    this.input.setAttribute('aria-autocomplete', 'list');
    this.input.setAttribute('aria-expanded', 'false');

    const actions = document.createElement('div');
    actions.className = 'wms-ac-actions';

    this.cleanerBtn = document.createElement('button');
    this.cleanerBtn.type = 'button';
    this.cleanerBtn.className = 'wms-ac-btn wms-ac-cleaner d-none';
    this.cleanerBtn.tabIndex = -1;
    this.cleanerBtn.title = 'Xóa chọn';
    this.cleanerBtn.setAttribute('aria-label', 'Xóa chọn');
    this.cleanerBtn.innerHTML = CLEANER_SVG;

    this.indicatorBtn = document.createElement('button');
    this.indicatorBtn.type = 'button';
    this.indicatorBtn.className = 'wms-ac-btn wms-ac-indicator';
    this.indicatorBtn.tabIndex = -1;
    this.indicatorBtn.title = 'Mở danh sách';
    this.indicatorBtn.setAttribute('aria-label', 'Mở danh sách');
    this.indicatorBtn.innerHTML = INDICATOR_SVG;

    actions.appendChild(this.cleanerBtn);
    actions.appendChild(this.indicatorBtn);

    this.wrapper.appendChild(this.input);
    this.wrapper.appendChild(actions);

    this.select.parentNode.insertBefore(this.wrapper, this.select.nextSibling);

    this.menu = document.createElement('ul');
    this.menu.className = 'wms-ac-menu d-none' + (this.isSmall ? ' is-sm' : '');
    this.menu.setAttribute('role', 'listbox');
    document.body.appendChild(this.menu);
  }

  getOptions() {
    return [...this.select.options]
      .filter((o) => o.value !== '' && !o.disabled && !o.hidden)
      .map((o) => ({ value: o.value, label: o.textContent.trim() }));
  }

  getSelectedOption() {
    const opt = this.select.selectedOptions[0];
    if (!opt || opt.value === '') return null;
    return { value: opt.value, label: opt.textContent.trim() };
  }

  syncFromSelect() {
    const disabled = this.select.disabled;
    this.wrapper.classList.toggle('is-disabled', disabled);
    this.wrapper.classList.toggle('is-invalid', this.select.classList.contains('is-invalid'));
    this.input.disabled = disabled;

    const selected = this.getSelectedOption();
    this.input.value = selected ? selected.label : '';
    this.updateCleanerVisibility();

    if (disabled && this.isOpen) this.close(false);
  }

  updateCleanerVisibility() {
    const show = this.cleanerEnabled && !this.select.disabled && this.input.value.trim() !== '';
    this.cleanerBtn.classList.toggle('d-none', !show);
  }

  renderMenu(query = '') {
    const normQuery = stripDiacritics(query.trim());
    const all = this.getOptions();
    this.filtered = normQuery
      ? all.filter((o) => stripDiacritics(o.label).includes(normQuery))
      : all;

    this.menu.innerHTML = '';
    const currentValue = this.select.value;

    if (this.filtered.length === 0) {
      const li = document.createElement('li');
      li.className = 'wms-ac-empty';
      li.textContent = this.emptyText;
      this.menu.appendChild(li);
      this.activeIndex = -1;
      return;
    }

    this.activeIndex = this.filtered.findIndex((o) => o.value === currentValue);
    const frag = document.createDocumentFragment();

    this.filtered.forEach((opt, idx) => {
      const li = document.createElement('li');
      li.className = 'wms-ac-option';
      li.setAttribute('role', 'option');
      li.dataset.value = opt.value;
      li.title = opt.label;
      li.innerHTML = highlightMatch(opt.label, query);

      if (opt.value === currentValue) {
        li.classList.add('is-selected');
        li.setAttribute('aria-selected', 'true');
      }
      if (idx === this.activeIndex) li.classList.add('is-active');

      li.addEventListener('mousedown', (e) => {
        e.preventDefault();
        this.choose(opt);
      });

      frag.appendChild(li);
    });

    this.menu.appendChild(frag);
  }

  open(query = '') {
    if (this.select.disabled) return;
    if (openInstance && openInstance !== this) openInstance.close(true);

    this.renderMenu(query);
    this.menu.classList.remove('d-none');
    this.isOpen = true;
    openInstance = this;
    this.wrapper.classList.add('is-open');
    this.input.setAttribute('aria-expanded', 'true');
    positionPortalMenu(this.wrapper, this.menu);

    const activeEl = this.menu.querySelector('.wms-ac-option.is-active, .wms-ac-option.is-selected');
    if (activeEl) activeEl.scrollIntoView({ block: 'nearest' });
  }

  close(restoreInput = true) {
    if (!this.isOpen) return;
    this.menu.classList.add('d-none');
    this.isOpen = false;
    if (openInstance === this) openInstance = null;
    this.wrapper.classList.remove('is-open');
    this.input.setAttribute('aria-expanded', 'false');

    if (restoreInput) {
      const selected = this.getSelectedOption();
      this.input.value = selected ? selected.label : '';
      this.updateCleanerVisibility();
    }
  }

  choose(opt) {
    const changed = this.select.value !== opt.value;
    this.select.value = opt.value;
    this.input.value = opt.label;
    this.updateCleanerVisibility();
    this.close(false);

    if (changed) this.select.dispatchEvent(new Event('change', { bubbles: true }));
  }

  clear() {
    if (this.select.disabled) return;
    const changed = this.select.value !== '';
    this.select.value = '';
    this.input.value = '';
    this.updateCleanerVisibility();

    if (changed) this.select.dispatchEvent(new Event('change', { bubbles: true }));
    this.input.focus();
    this.open('');
  }

  moveActive(delta) {
    if (!this.isOpen) {
      this.open('');
      return;
    }
    if (this.filtered.length === 0) return;

    this.activeIndex = (this.activeIndex + delta + this.filtered.length) % this.filtered.length;
    const items = this.menu.querySelectorAll('.wms-ac-option');
    items.forEach((el, idx) => el.classList.toggle('is-active', idx === this.activeIndex));
    items[this.activeIndex]?.scrollIntoView({ block: 'nearest' });
  }

  bindEvents() {
    this.input.addEventListener('focus', () => {
      this.wrapper.classList.add('is-focused');
      this.input.select();
      this.open('');
    });

    this.input.addEventListener('blur', () => {
      this.wrapper.classList.remove('is-focused');
      this.close(true);
    });

    this.input.addEventListener('input', () => {
      this.updateCleanerVisibility();
      if (!this.isOpen) {
        this.open(this.input.value);
      } else {
        this.renderMenu(this.input.value);
        positionPortalMenu(this.wrapper, this.menu);
      }
    });

    this.input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        this.moveActive(1);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        this.moveActive(-1);
      } else if (e.key === 'Enter') {
        if (this.isOpen) {
          e.preventDefault();
          const idx = this.activeIndex >= 0 ? this.activeIndex : (this.filtered.length === 1 ? 0 : -1);
          if (idx >= 0 && this.filtered[idx]) this.choose(this.filtered[idx]);
        }
      } else if (e.key === 'Escape' && this.isOpen) {
        e.preventDefault();
        this.close(true);
      }
    });

    this.indicatorBtn.addEventListener('mousedown', (e) => {
      e.preventDefault();
      if (this.select.disabled) return;
      if (this.isOpen) this.close(true);
      else {
        this.input.focus();
        this.open('');
      }
    });

    this.cleanerBtn.addEventListener('mousedown', (e) => {
      e.preventDefault();
      this.clear();
    });

    this.select.addEventListener('change', () => this.syncFromSelect());

    this._onReposition = () => {
      if (this.isOpen) positionPortalMenu(this.wrapper, this.menu);
    };
    window.addEventListener('scroll', this._onReposition, true);
    window.addEventListener('resize', this._onReposition);
  }

  observeSelect() {
    this.observer = new MutationObserver(() => this.syncFromSelect());
    this.observer.observe(this.select, { attributes: true, attributeFilter: ['disabled', 'class'] });
  }

  dispose() {
    this.close(false);
    this.observer?.disconnect();
    window.removeEventListener('scroll', this._onReposition, true);
    window.removeEventListener('resize', this._onReposition);
    this.menu?.remove();
    instances.delete(this.select);
  }
}

class WmsDatalistAutocomplete {
  constructor(input) {
    this.input = input;
    this.isChipField = input.classList.contains('chip-input-field');
    this.isSmall = input.classList.contains('form-control-sm') || Boolean(input.closest('.chip-input-sm'));
    this.datalistId = input.getAttribute('list') || input.dataset.wmsList || '';
    this.isOpen = false;
    this.activeIndex = -1;
    this.filtered = [];
    this.emptyText = input.dataset.wmsEmptyText || 'Không tìm thấy kết quả';

    input.dataset.wmsList = this.datalistId;
    input.removeAttribute('list');
    input.setAttribute('autocomplete', 'off');
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');

    this.buildDom();
    this.syncState();
    this.bindEvents();
    this.observeInput();
  }

  isLocked() {
    return this.input.disabled || this.input.readOnly;
  }

  buildDom() {
    if (this.isChipField) {
      this.anchor = this.input.closest('.chip-input') || this.input;
    } else {
      this.wrapper = document.createElement('div');
      this.wrapper.className = 'wms-ac' + (this.isSmall ? ' wms-ac-sm' : '');

      const parent = this.input.parentNode;
      parent.insertBefore(this.wrapper, this.input);
      this.wrapper.appendChild(this.input);

      const actions = document.createElement('div');
      actions.className = 'wms-ac-actions';

      this.cleanerBtn = document.createElement('button');
      this.cleanerBtn.type = 'button';
      this.cleanerBtn.className = 'wms-ac-btn wms-ac-cleaner d-none';
      this.cleanerBtn.tabIndex = -1;
      this.cleanerBtn.title = 'Xóa';
      this.cleanerBtn.setAttribute('aria-label', 'Xóa');
      this.cleanerBtn.innerHTML = CLEANER_SVG;

      this.indicatorBtn = document.createElement('button');
      this.indicatorBtn.type = 'button';
      this.indicatorBtn.className = 'wms-ac-btn wms-ac-indicator';
      this.indicatorBtn.tabIndex = -1;
      this.indicatorBtn.title = 'Mở danh sách';
      this.indicatorBtn.setAttribute('aria-label', 'Mở danh sách');
      this.indicatorBtn.innerHTML = INDICATOR_SVG;

      actions.appendChild(this.cleanerBtn);
      actions.appendChild(this.indicatorBtn);
      this.wrapper.appendChild(actions);

      this.anchor = this.wrapper;
    }

    this.menu = document.createElement('ul');
    this.menu.className = 'wms-ac-menu d-none' + (this.isSmall ? ' is-sm' : '');
    this.menu.setAttribute('role', 'listbox');
    document.body.appendChild(this.menu);
  }

  syncState() {
    if (this.input.hasAttribute('list')) {
      this.datalistId = this.input.getAttribute('list') || this.datalistId;
      this.input.dataset.wmsList = this.datalistId;
      this.input.removeAttribute('list');
    }

    if (this.wrapper) {
      const locked = this.isLocked();
      this.wrapper.classList.toggle('is-disabled', locked);
      this.wrapper.classList.toggle('is-invalid', this.input.classList.contains('is-invalid'));
      this.updateCleanerVisibility();
      if (locked && this.isOpen) this.close();
    }
  }

  updateCleanerVisibility() {
    if (!this.cleanerBtn) return;
    const show = !this.isLocked() && this.input.value.trim() !== '';
    this.cleanerBtn.classList.toggle('d-none', !show);
  }

  renderMenu(query = '') {
    const normQuery = stripDiacritics(query.trim());
    const all = readDatalistOptions(this.datalistId);

    this.filtered = normQuery
      ? all.filter((o) =>
        stripDiacritics(o.label).includes(normQuery)
        || (o.sub && stripDiacritics(o.sub).includes(normQuery))
      )
      : all;

    this.menu.innerHTML = '';
    const currentValue = this.input.value.trim();

    if (this.filtered.length === 0) {
      const li = document.createElement('li');
      li.className = 'wms-ac-empty';
      li.textContent = this.emptyText;
      this.menu.appendChild(li);
      this.activeIndex = -1;
      return;
    }

    this.activeIndex = this.filtered.findIndex((o) => o.value === currentValue);
    const frag = document.createDocumentFragment();

    this.filtered.forEach((opt, idx) => {
      const li = document.createElement('li');
      li.className = 'wms-ac-option';
      li.setAttribute('role', 'option');
      li.dataset.value = opt.value;
      li.title = opt.sub ? `${opt.label} - ${opt.sub}` : opt.label;

      if (opt.sub) {
        li.innerHTML =
          `<div class="wms-ac-option-title">${highlightMatch(opt.label, query)}</div>`
          + `<div class="wms-ac-option-sub">${highlightMatch(opt.sub, query)}</div>`;
      } else {
        li.innerHTML = highlightMatch(opt.label, query);
      }

      if (opt.value === currentValue) {
        li.classList.add('is-selected');
        li.setAttribute('aria-selected', 'true');
      }
      if (idx === this.activeIndex) li.classList.add('is-active');

      li.addEventListener('mousedown', (e) => {
        e.preventDefault();
        this.choose(opt);
      });

      frag.appendChild(li);
    });

    this.menu.appendChild(frag);
  }

  open(query = '') {
    if (this.isLocked()) return;
    if (this.isChipField && this.anchor.classList.contains('disabled')) return;
    if (openInstance && openInstance !== this) openInstance.close(true);

    this.renderMenu(query);
    this.menu.classList.remove('d-none');
    this.isOpen = true;
    openInstance = this;
    if (this.wrapper) this.wrapper.classList.add('is-open');
    this.input.setAttribute('aria-expanded', 'true');
    positionPortalMenu(this.anchor, this.menu);

    const activeEl = this.menu.querySelector('.wms-ac-option.is-active, .wms-ac-option.is-selected');
    if (activeEl) activeEl.scrollIntoView({ block: 'nearest' });
  }

  close() {
    if (!this.isOpen) return;
    this.menu.classList.add('d-none');
    this.isOpen = false;
    if (openInstance === this) openInstance = null;
    if (this.wrapper) this.wrapper.classList.remove('is-open');
    this.input.setAttribute('aria-expanded', 'false');
  }

  choose(opt) {
    if (this.isChipField) {
      this.input.value = opt.value;
      this.close();

      this.input.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', code: 'Enter', bubbles: true, cancelable: true }));
      return;
    }

    this.input.value = opt.value;
    this.updateCleanerVisibility();
    this.close();
    this._suppressInputOpen = true;
    try {
      this.input.dispatchEvent(new Event('input', { bubbles: true }));
      this.input.dispatchEvent(new Event('change', { bubbles: true }));
    } finally {
      this._suppressInputOpen = false;
    }
  }

  clear() {
    if (this.isLocked()) return;
    this.input.value = '';
    this.updateCleanerVisibility();
    this.input.dispatchEvent(new Event('input', { bubbles: true }));
    this.input.dispatchEvent(new Event('change', { bubbles: true }));
    this.input.focus();
    this.open('');
  }

  moveActive(delta) {
    if (!this.isOpen) {
      this.open(this.input.value);
      return;
    }
    if (this.filtered.length === 0) return;

    this.activeIndex = (this.activeIndex + delta + this.filtered.length) % this.filtered.length;
    const items = this.menu.querySelectorAll('.wms-ac-option');
    items.forEach((el, idx) => el.classList.toggle('is-active', idx === this.activeIndex));
    items[this.activeIndex]?.scrollIntoView({ block: 'nearest' });
  }

  bindEvents() {
    this.input.addEventListener('focus', () => {
      if (this.wrapper) this.wrapper.classList.add('is-focused');
      this.updateCleanerVisibility();
      this.open('');
    });

    this.input.addEventListener('blur', () => {
      if (this.wrapper) this.wrapper.classList.remove('is-focused');
      this.close();
    });

    this.input.addEventListener('input', (e) => {
      this.updateCleanerVisibility();
      if (this._suppressInputOpen || !e.isTrusted) return;
      if (!this.isOpen) {
        this.open(this.input.value);
      } else {
        this.renderMenu(this.input.value);
        positionPortalMenu(this.anchor, this.menu);
      }
    });

    this.input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        this.moveActive(1);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        this.moveActive(-1);
      } else if (e.key === 'Enter' && this.isOpen && this.activeIndex >= 0 && this.filtered[this.activeIndex]) {
        e.preventDefault();
        this.choose(this.filtered[this.activeIndex]);
      } else if (e.key === 'Escape' && this.isOpen) {
        e.preventDefault();
        this.close();
      }
    });

    if (this.indicatorBtn) {
      this.indicatorBtn.addEventListener('mousedown', (e) => {
        e.preventDefault();
        if (this.isLocked()) return;
        if (this.isOpen) this.close();
        else {
          this.input.focus();
          this.open('');
        }
      });
    }

    if (this.cleanerBtn) {
      this.cleanerBtn.addEventListener('mousedown', (e) => {
        e.preventDefault();
        this.clear();
      });
    }

    this._onReposition = () => {
      if (this.isOpen) positionPortalMenu(this.anchor, this.menu);
    };
    window.addEventListener('scroll', this._onReposition, true);
    window.addEventListener('resize', this._onReposition);
  }

  observeInput() {
    this.observer = new MutationObserver(() => this.syncState());
    this.observer.observe(this.input, {
      attributes: true,
      attributeFilter: ['disabled', 'readonly', 'class', 'list'],
    });
  }

  dispose() {
    this.close();
    this.observer?.disconnect();
    window.removeEventListener('scroll', this._onReposition, true);
    window.removeEventListener('resize', this._onReposition);
    this.menu?.remove();
    instances.delete(this.input);
  }
}

const IGNORED_MUTATION_SELECTOR = '.wms-ac-menu, .wms-ms-menu, .wms-dg-popover, .toast-container, .wms-ac-actions, .wms-ms-actions';

function isIgnoredElement(el) {
  if (!(el instanceof Element)) return true;
  return Boolean(el.matches(IGNORED_MUTATION_SELECTOR) || el.closest(IGNORED_MUTATION_SELECTOR));
}

export function initAutocompletes(root = document) {
  if (!root || typeof root.querySelectorAll !== 'function') return;

  root.querySelectorAll('select[data-wms-autocomplete]').forEach((select) => {
    if (!instances.has(select)) {
      instances.set(select, new WmsSelectAutocomplete(select));
    }
  });

  root.querySelectorAll('input[list]').forEach((input) => {
    if (!instances.has(input)) {
      instances.set(input, new WmsDatalistAutocomplete(input));
    }
  });
}

export function disposeAutocompletes(root) {
  if (!(root instanceof Element)) return;

  if (instances.has(root) && !root.isConnected) {
    instances.get(root).dispose();
  }

  if (root.childElementCount === 0) return;

  root.querySelectorAll('select[data-wms-autocomplete], input[data-wms-list], input[list]').forEach((el) => {
    if (instances.has(el) && !el.isConnected) {
      instances.get(el).dispose();
    }
  });
}

function watchDynamicElements() {
  if (!document.body) return;

  const observer = new MutationObserver((mutations) => {
    for (const m of mutations) {
      if (m.type === 'attributes' && m.attributeName === 'list' && m.target instanceof HTMLInputElement) {
        if (m.target.hasAttribute('list') && !instances.has(m.target)) {
          instances.set(m.target, new WmsDatalistAutocomplete(m.target));
        }
        continue;
      }

      if (m.type !== 'childList') continue;
      if (isIgnoredElement(m.target)) continue;

      m.removedNodes.forEach((node) => {
        if (!(node instanceof Element) || node.isConnected || isIgnoredElement(node)) return;
        disposeAutocompletes(node);
      });

      m.addedNodes.forEach((node) => {
        if (!(node instanceof Element) || isIgnoredElement(node)) return;
        if (node.matches('select[data-wms-autocomplete]') && !instances.has(node)) {
          instances.set(node, new WmsSelectAutocomplete(node));
        } else if (node.matches('input[list]') && !instances.has(node)) {
          instances.set(node, new WmsDatalistAutocomplete(node));
        } else if (node.childElementCount > 0) {
          initAutocompletes(node);
        }
      });
    }
  });

  observer.observe(document.body, {
    childList: true,
    subtree: true,
    attributes: true,
    attributeFilter: ['list'],
  });
}

window.WmsAutocomplete = {
  init: initAutocompletes,
  dispose: disposeAutocompletes,
};

document.addEventListener('DOMContentLoaded', () => {
  initAutocompletes();
  watchDynamicElements();
});
