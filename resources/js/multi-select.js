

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

  return (
    escapeHtml(label.slice(0, idx))
    + '<mark>' + escapeHtml(label.slice(idx, idx + normQuery.length)) + '</mark>'
    + escapeHtml(label.slice(idx + normQuery.length))
  );
}

function normalizeOptions(raw) {
  if (!Array.isArray(raw)) return [];
  const seen = new Set();
  const out = [];
  raw.forEach((item) => {
    const obj = typeof item === 'object' && item !== null
      ? { value: String(item.value ?? ''), label: String(item.label ?? item.value ?? '') }
      : { value: String(item ?? ''), label: String(item ?? '') };
    if (!obj.value || seen.has(obj.value)) return;
    seen.add(obj.value);
    out.push(obj);
  });
  return out;
}

function positionPortalMenu(anchorEl, menuEl) {
  const rect = anchorEl.getBoundingClientRect();
  const gap = 4;
  const menuMaxHeight = 256;
  const spaceBelow = window.innerHeight - rect.bottom - gap;
  const spaceAbove = rect.top - gap;

  menuEl.style.minWidth = `${rect.width}px`;
  menuEl.style.maxWidth = `${Math.max(rect.width, 320)}px`;
  menuEl.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - rect.width - 8))}px`;

  if (spaceBelow < 150 && spaceAbove > spaceBelow) {
    const height = Math.min(menuEl.scrollHeight || menuMaxHeight, menuMaxHeight, spaceAbove - 8);
    menuEl.style.top = `${Math.max(8, rect.top - height - gap)}px`;
  } else {
    menuEl.style.top = `${rect.bottom + gap}px`;
  }
}

class WmsMultiSelectInstance {
  constructor(el, config = {}) {
    this.el = el;
    this.isSelect = el.tagName === 'SELECT';
    this.isSmall = config.sm ?? (el.classList.contains('form-select-sm') || el.dataset.wmsSm === 'true');
    this.allowCreate = config.allowCreate ?? (el.dataset.wmsAllowCreate === 'true');
    this.cleanerEnabled = config.cleaner ?? (el.dataset.wmsCleaner !== 'false');
    this.name = config.name ?? el.dataset.wmsName ?? '';
    this.separator = config.separator ?? el.dataset.wmsSeparator ?? ' ';
    this.arrayInput = config.arrayInput ?? (el.dataset.wmsArrayInput === 'true');
    this.placeholder = config.placeholder ?? el.dataset.wmsPlaceholder ?? (this.allowCreate ? 'Nhập mã, nhấn Enter/Space' : 'Chọn...');
    this.emptyText = config.emptyText ?? el.dataset.wmsEmptyText ?? 'Không có tùy chọn';
    this.disabled = config.disabled ?? (this.isSelect ? el.disabled : el.dataset.wmsDisabled === 'true');

    this.options = [];
    this.selectedValues = [];
    this.isOpen = false;
    this.activeIndex = -1;
    this.filtered = [];

    this.loadInitialData(config);
    this.buildDom();
    this.renderTags();
    this.syncHiddenInputs();
    this.applyDisabledUi();
    this.bindEvents();
    this.observeHost();
  }

  loadInitialData(config) {
    if (this.isSelect) {
      this.options = [...this.el.options]
        .filter((o) => !o.disabled && o.value !== '')
        .map((o) => ({ value: o.value, label: o.textContent.trim() }));
      this.selectedValues = [...this.el.selectedOptions]
        .map((o) => o.value)
        .filter((v) => v !== '');
      return;
    }

    let initialOpts = config.options;
    if (!initialOpts && this.el.dataset.wmsOptions) {
      try { initialOpts = JSON.parse(this.el.dataset.wmsOptions); } catch (e) { initialOpts = []; }
    }
    this.options = normalizeOptions(initialOpts || []);

    let initialVals = config.values;
    if (!initialVals && this.el.dataset.wmsValues) {
      try { initialVals = JSON.parse(this.el.dataset.wmsValues); } catch (e) { initialVals = []; }
    }
    this.selectedValues = [...new Set((initialVals || []).map((v) => String(v).trim()).filter(Boolean))];

    if (this.allowCreate) {
      this.selectedValues.forEach((v) => {
        if (!this.options.some((o) => o.value === v)) {
          this.options.push({ value: v, label: v });
        }
      });
    }
  }

  buildDom() {
    this.wrapper = document.createElement('div');
    this.wrapper.className = 'wms-ms' + (this.isSmall ? ' wms-ms-sm' : '');
    if (this.el.classList.contains('is-invalid')) {
      this.wrapper.classList.add('is-invalid');
    }

    this.selectionEl = document.createElement('div');
    this.selectionEl.className = 'wms-ms-selection';

    this.searchInput = document.createElement('input');
    this.searchInput.type = 'text';
    this.searchInput.className = 'wms-ms-search';
    this.searchInput.autocomplete = 'off';
    this.searchInput.setAttribute('role', 'combobox');
    this.searchInput.setAttribute('aria-expanded', 'false');
    this.selectionEl.appendChild(this.searchInput);

    const actions = document.createElement('div');
    actions.className = 'wms-ms-actions';

    this.cleanerBtn = document.createElement('button');
    this.cleanerBtn.type = 'button';
    this.cleanerBtn.className = 'wms-ms-btn wms-ms-cleaner d-none';
    this.cleanerBtn.tabIndex = -1;
    this.cleanerBtn.title = 'Xóa tất cả';
    this.cleanerBtn.setAttribute('aria-label', 'Xóa tất cả');
    this.cleanerBtn.innerHTML = CLEANER_SVG;

    this.indicatorBtn = document.createElement('button');
    this.indicatorBtn.type = 'button';
    this.indicatorBtn.className = 'wms-ms-btn wms-ms-indicator';
    this.indicatorBtn.tabIndex = -1;
    this.indicatorBtn.title = 'Mở danh sách';
    this.indicatorBtn.setAttribute('aria-label', 'Mở danh sách');
    this.indicatorBtn.innerHTML = INDICATOR_SVG;

    actions.appendChild(this.cleanerBtn);
    if (!this.allowCreate) {
      actions.appendChild(this.indicatorBtn);
    }

    this.wrapper.appendChild(this.selectionEl);
    this.wrapper.appendChild(actions);

    this.hiddenContainer = document.createElement('div');
    this.hiddenContainer.className = 'd-none';

    if (this.isSelect) {
      this.el.classList.add('wms-ms-native');
      this.el.tabIndex = -1;
      this.el.parentNode.insertBefore(this.wrapper, this.el.nextSibling);
    } else {
      this.el.innerHTML = '';
      this.el.appendChild(this.wrapper);
      this.el.appendChild(this.hiddenContainer);
    }

    this.menu = document.createElement('ul');
    this.menu.className = 'wms-ms-menu d-none' + (this.isSmall ? ' is-sm' : '');
    this.menu.setAttribute('role', 'listbox');
    this.menu.setAttribute('aria-multiselectable', 'true');
    document.body.appendChild(this.menu);
  }

  labelFor(value) {
    const found = this.options.find((o) => o.value === value);
    return found ? found.label : value;
  }

  renderTags() {
    this.selectionEl.querySelectorAll('.wms-ms-tag').forEach((n) => n.remove());

    this.selectedValues.forEach((val) => {
      const label = this.labelFor(val);
      const tag = document.createElement('span');
      tag.className = 'wms-ms-tag';
      tag.dataset.value = val;

      const text = document.createElement('span');
      text.className = 'wms-ms-tag-label';
      text.textContent = label;
      text.title = label;

      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'wms-ms-tag-remove';
      btn.tabIndex = -1;
      btn.setAttribute('aria-label', `Xóa ${label}`);
      btn.innerHTML = CLEANER_SVG;
      btn.addEventListener('mousedown', (e) => {
        e.preventDefault();
        e.stopPropagation();
        this.removeValue(val);
      });

      tag.appendChild(text);
      tag.appendChild(btn);
      this.selectionEl.insertBefore(tag, this.searchInput);
    });

    this.updatePlaceholderAndCleaner();
  }

  updatePlaceholderAndCleaner() {
    if (this.disabled) {
      this.searchInput.placeholder = this.selectedValues.length === 0 ? this.placeholder : '';
      this.cleanerBtn.classList.add('d-none');
      return;
    }

    this.searchInput.placeholder = this.selectedValues.length === 0 ? this.placeholder : '';
    const showCleaner = this.cleanerEnabled && this.selectedValues.length > 0;
    this.cleanerBtn.classList.toggle('d-none', !showCleaner);
  }

  syncHiddenInputs() {
    if (this.isSelect) {
      const selectedSet = new Set(this.selectedValues);
      [...this.el.options].forEach((o) => {
        o.selected = selectedSet.has(o.value);
      });
      return;
    }

    this.hiddenContainer.innerHTML = '';
    if (!this.name) return;

    if (this.arrayInput) {
      if (this.disabled) return;
      this.selectedValues.forEach((v) => {
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = this.name;
        inp.value = v;
        this.hiddenContainer.appendChild(inp);
      });
    } else {
      const inp = document.createElement('input');
      inp.type = 'hidden';
      inp.name = this.name;
      inp.value = this.selectedValues.join(this.separator);
      this.hiddenContainer.appendChild(inp);
    }
  }

  applyDisabledUi() {
    this.wrapper.classList.toggle('is-disabled', this.disabled);
    this.searchInput.disabled = this.disabled;
    this.updatePlaceholderAndCleaner();
    if (this.disabled && this.isOpen) this.close();
  }

  emitChange() {
    this.syncHiddenInputs();
    this.el.dispatchEvent(new CustomEvent('change.wms.multi-select', {
      bubbles: true,
      detail: { values: this.getValues() },
    }));
    if (this.isSelect) {
      this.el.dispatchEvent(new Event('change', { bubbles: true }));
    }
  }

  getValues() {
    return [...this.selectedValues];
  }

  setValues(values, silent = false) {
    const clean = [...new Set((values || []).map((v) => String(v).trim()).filter(Boolean))];
    if (this.allowCreate) {
      clean.forEach((v) => {
        if (!this.options.some((o) => o.value === v)) {
          this.options.push({ value: v, label: v });
        }
      });
    }
    this.selectedValues = clean;
    this.renderTags();
    if (this.isOpen) this.renderMenu(this.searchInput.value);
    if (silent) this.syncHiddenInputs();
    else this.emitChange();
  }

  setOptions(rawOptions) {
    this.options = normalizeOptions(rawOptions);
    if (!this.allowCreate) {
      const validSet = new Set(this.options.map((o) => o.value));
      const kept = this.selectedValues.filter((v) => validSet.has(v));
      if (kept.length !== this.selectedValues.length) {
        this.selectedValues = kept;
        this.renderTags();
        this.syncHiddenInputs();
      }
    }
    if (this.isOpen) {
      this.renderMenu(this.searchInput.value);
      positionPortalMenu(this.wrapper, this.menu);
    }
  }

  setDisabled(disabled, placeholder = null) {
    this.disabled = Boolean(disabled);
    if (placeholder !== null) this.placeholder = placeholder;
    if (this.isSelect) this.el.disabled = this.disabled;
    else this.el.dataset.wmsDisabled = this.disabled ? 'true' : 'false';
    this.applyDisabledUi();
    this.syncHiddenInputs();
    return this;
  }

  clear(silent = false) {
    if (this.selectedValues.length === 0) return this;
    this.selectedValues = [];
    this.renderTags();
    if (this.isOpen) this.renderMenu(this.searchInput.value);
    if (silent) this.syncHiddenInputs();
    else this.emitChange();
    return this;
  }

  addValue(val) {
    const clean = String(val || '').trim();
    if (!clean) return false;

    if (this.selectedValues.includes(clean)) {
      this.wrapper.classList.add('is-invalid');
      return false;
    }

    if (!this.allowCreate && !this.options.some((o) => o.value === clean)) {
      this.wrapper.classList.add('is-invalid');
      return false;
    }

    if (this.allowCreate && !this.options.some((o) => o.value === clean)) {
      this.options.push({ value: clean, label: clean });
      if (this.isSelect) {
        const opt = document.createElement('option');
        opt.value = clean;
        opt.textContent = clean;
        opt.selected = true;
        this.el.appendChild(opt);
      }
    }

    this.wrapper.classList.remove('is-invalid');
    this.el.classList.remove('is-invalid');
    this.selectedValues.push(clean);
    this.renderTags();
    this.emitChange();
    if (this.isOpen) {
      this.renderMenu(this.searchInput.value);
      positionPortalMenu(this.wrapper, this.menu);
    }
    return true;
  }

  removeValue(val) {
    if (this.disabled) return;
    const idx = this.selectedValues.indexOf(val);
    if (idx === -1) return;
    this.selectedValues.splice(idx, 1);
    this.renderTags();
    this.emitChange();
    if (this.isOpen) {
      this.renderMenu(this.searchInput.value);
      positionPortalMenu(this.wrapper, this.menu);
    }
  }

  toggleValue(val) {
    if (this.disabled) return;
    if (this.selectedValues.includes(val)) this.removeValue(val);
    else this.addValue(val);
  }

  renderMenu(query = '') {
    const q = query.trim();
    const normQ = stripDiacritics(q);
    this.menu.innerHTML = '';
    this.activeIndex = -1;

    if (this.allowCreate) {
      this.filtered = [];
      if (!q) {
        this.close();
        return;
      }

      const exists = this.selectedValues.includes(q);
      const li = document.createElement('li');
      li.className = 'wms-ms-option is-create is-active';
      li.innerHTML = exists
        ? `<span class="text-danger">Mã "${escapeHtml(q)}" đã tồn tại</span>`
        : `<span>+ Thêm <strong>"${escapeHtml(q)}"</strong></span>`;
      if (!exists) {
        li.addEventListener('mousedown', (e) => {
          e.preventDefault();
          if (this.addValue(q)) {
            this.searchInput.value = '';
            this.close();
          }
        });
      }
      this.menu.appendChild(li);
      return;
    }

    this.filtered = normQ
      ? this.options.filter((o) => stripDiacritics(o.label).includes(normQ) || stripDiacritics(o.value).includes(normQ))
      : [...this.options];

    if (this.filtered.length === 0) {
      const li = document.createElement('li');
      li.className = 'wms-ms-empty';
      li.textContent = this.options.length === 0 ? this.emptyText : 'Không tìm thấy kết quả';
      this.menu.appendChild(li);
      return;
    }

    const frag = document.createDocumentFragment();

    if (!normQ && this.filtered.length > 1) {
      const allSelected = this.filtered.every((o) => this.selectedValues.includes(o.value));
      const allLi = document.createElement('li');
      allLi.className = 'wms-ms-option is-select-all';
      allLi.innerHTML =
        `<input type="checkbox" class="form-check-input" ${allSelected ? 'checked' : ''} tabindex="-1">`
        + `<span class="wms-ms-option-text">Chọn tất cả (${this.filtered.length})</span>`;
      allLi.addEventListener('mousedown', (e) => {
        e.preventDefault();
        if (allSelected) {
          this.clear();
        } else {
          this.setValues(this.filtered.map((o) => o.value));
        }
      });
      frag.appendChild(allLi);
    }

    this.filtered.forEach((opt, idx) => {
      const isSelected = this.selectedValues.includes(opt.value);
      const li = document.createElement('li');
      li.className = 'wms-ms-option' + (isSelected ? ' is-selected' : '');
      li.setAttribute('role', 'option');
      li.setAttribute('aria-selected', isSelected ? 'true' : 'false');
      li.dataset.index = String(idx);
      li.innerHTML =
        `<input type="checkbox" class="form-check-input" ${isSelected ? 'checked' : ''} tabindex="-1">`
        + `<span class="wms-ms-option-text">${highlightMatch(opt.label, q)}</span>`;
      li.addEventListener('mousedown', (e) => {
        e.preventDefault();
        this.toggleValue(opt.value);
        this.searchInput.value = '';
        this.searchInput.focus();
      });
      frag.appendChild(li);
    });

    this.menu.appendChild(frag);
  }

  open(query = '') {
    if (this.disabled) return;
    if (this.allowCreate && !query.trim()) return;
    if (openInstance && openInstance !== this) openInstance.close();

    this.renderMenu(query);
    if (this.menu.children.length === 0) return;

    this.menu.classList.remove('d-none');
    this.isOpen = true;
    openInstance = this;
    this.wrapper.classList.add('is-open');
    this.searchInput.setAttribute('aria-expanded', 'true');
    positionPortalMenu(this.wrapper, this.menu);
  }

  close() {
    if (!this.isOpen) return;
    this.menu.classList.add('d-none');
    this.isOpen = false;
    if (openInstance === this) openInstance = null;
    this.wrapper.classList.remove('is-open');
    this.searchInput.setAttribute('aria-expanded', 'false');
  }

  moveActive(delta) {
    if (this.allowCreate || this.filtered.length === 0) return;
    if (!this.isOpen) {
      this.open(this.searchInput.value);
      return;
    }
    this.activeIndex = (this.activeIndex + delta + this.filtered.length) % this.filtered.length;
    const items = this.menu.querySelectorAll('.wms-ms-option[data-index]');
    items.forEach((el, idx) => el.classList.toggle('is-active', idx === this.activeIndex));
    items[this.activeIndex]?.scrollIntoView({ block: 'nearest' });
  }

  commitFreeText(raw) {
    const tokens = String(raw || '').split(/\s+/).map((t) => t.trim()).filter(Boolean);
    let addedAny = false;
    tokens.forEach((t) => {
      if (this.addValue(t)) addedAny = true;
    });
    if (addedAny) {
      this.searchInput.value = '';
      this.close();
    }
  }

  bindEvents() {
    this.wrapper.addEventListener('mousedown', (e) => {
      if (this.disabled) return;
      if (e.target.closest('.wms-ms-btn') || e.target.closest('.wms-ms-tag-remove')) return;
      e.preventDefault();
      this.searchInput.focus();
      if (!this.allowCreate && !this.isOpen) this.open(this.searchInput.value);
    });

    this.searchInput.addEventListener('focus', () => {
      if (this.disabled) return;
      this.wrapper.classList.add('is-focused');
      if (!this.allowCreate) this.open(this.searchInput.value);
    });

    this.searchInput.addEventListener('blur', () => {
      this.wrapper.classList.remove('is-focused');
      if (this.allowCreate && this.searchInput.value.trim() !== '') {
        this.commitFreeText(this.searchInput.value);
      } else {
        this.searchInput.value = '';
      }
      this.close();
    });

    this.searchInput.addEventListener('input', () => {
      this.wrapper.classList.remove('is-invalid');
      const val = this.searchInput.value;

      if (this.allowCreate) {
        if (/\s$/.test(val) && val.trim() !== '') {
          this.commitFreeText(val);
        } else if (val.trim() !== '') {
          this.open(val);
        } else {
          this.close();
        }
        return;
      }

      if (!this.isOpen) this.open(val);
      else {
        this.renderMenu(val);
        positionPortalMenu(this.wrapper, this.menu);
      }
    });

    this.searchInput.addEventListener('keydown', (e) => {
      if (e.key === 'Backspace' && this.searchInput.value === '' && this.selectedValues.length > 0) {
        this.removeValue(this.selectedValues[this.selectedValues.length - 1]);
        return;
      }

      if (this.allowCreate) {
        if (e.key === 'Enter' || e.key === ' ') {
          if (this.searchInput.value.trim() !== '') {
            e.preventDefault();
            this.commitFreeText(this.searchInput.value);
          }
        } else if (e.key === 'Escape') {
          this.close();
        }
        return;
      }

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
          if (idx >= 0 && this.filtered[idx]) {
            this.toggleValue(this.filtered[idx].value);
            this.searchInput.value = '';
          }
        }
      } else if (e.key === 'Escape' && this.isOpen) {
        e.preventDefault();
        this.close();
      }
    });

    this.indicatorBtn.addEventListener('mousedown', (e) => {
      e.preventDefault();
      if (this.disabled) return;
      if (this.isOpen) this.close();
      else {
        this.searchInput.focus();
        this.open(this.searchInput.value);
      }
    });

    this.cleanerBtn.addEventListener('mousedown', (e) => {
      e.preventDefault();
      if (this.disabled) return;
      this.clear();
      this.searchInput.focus();
    });

    this._onReposition = () => {
      if (this.isOpen) positionPortalMenu(this.wrapper, this.menu);
    };
    window.addEventListener('scroll', this._onReposition, true);
    window.addEventListener('resize', this._onReposition);
  }

  observeHost() {
    this.observer = new MutationObserver(() => {
      this.wrapper.classList.toggle('is-invalid', this.el.classList.contains('is-invalid'));
      if (this.isSelect && this.el.disabled !== this.disabled) {
        this.setDisabled(this.el.disabled);
      }
    });
    this.observer.observe(this.el, {
      attributes: true,
      attributeFilter: ['class', 'disabled'],
    });
  }

  dispose() {
    this.close();
    this.observer?.disconnect();
    window.removeEventListener('scroll', this._onReposition, true);
    window.removeEventListener('resize', this._onReposition);
    this.menu?.remove();
    instances.delete(this.el);
  }
}

export function getOrCreateMultiSelect(el, config = {}) {
  if (!el) return null;
  if (instances.has(el)) return instances.get(el);
  const inst = new WmsMultiSelectInstance(el, config);
  instances.set(el, inst);
  return inst;
}

export function getMultiSelect(el) {
  return el ? instances.get(el) || null : null;
}

export function initMultiSelects(root = document) {
  if (!root || typeof root.querySelectorAll !== 'function') return;
  root.querySelectorAll('[data-wms-multi-select]').forEach((el) => {
    getOrCreateMultiSelect(el);
  });
}

export function disposeMultiSelects(root) {
  if (!(root instanceof Element)) return;
  if (instances.has(root) && !root.isConnected) {
    instances.get(root).dispose();
  }
  if (root.childElementCount === 0) return;
  root.querySelectorAll('[data-wms-multi-select]').forEach((el) => {
    if (instances.has(el) && !el.isConnected) {
      instances.get(el).dispose();
    }
  });
}

const IGNORED_MS_SELECTOR = '.wms-ac-menu, .wms-ms-menu, .wms-dg-popover, .toast-container';

function watchRemovedMultiSelects() {
  if (!document.body) return;
  const observer = new MutationObserver((mutations) => {
    for (const m of mutations) {
      if (m.type !== 'childList' || m.removedNodes.length === 0) continue;
      if (m.target instanceof Element && (m.target.matches(IGNORED_MS_SELECTOR) || m.target.closest(IGNORED_MS_SELECTOR))) {
        continue;
      }
      m.removedNodes.forEach((node) => {
        if (!(node instanceof Element) || node.isConnected) return;
        if (node.matches(IGNORED_MS_SELECTOR) || node.closest(IGNORED_MS_SELECTOR)) return;
        disposeMultiSelects(node);
      });
    }
  });
  observer.observe(document.body, { childList: true, subtree: true });
}

window.WmsMultiSelect = {
  init: initMultiSelects,
  dispose: disposeMultiSelects,
  getInstance: getMultiSelect,
  getOrCreateInstance: getOrCreateMultiSelect,
};

document.addEventListener('DOMContentLoaded', () => {
  initMultiSelects();
  watchRemovedMultiSelects();
});
