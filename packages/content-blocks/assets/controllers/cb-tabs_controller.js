import { Controller } from '@hotwired/stimulus';

/**
 * Sidebar field groups: tabs from `cb_group`, collapsible panels from
 * `cb_panel`. Purely DOM — every field stays rendered for autosave.
 *
 * @see docs/internals/forms.md#sidebar-tabs-and-panels
 */
export default class extends Controller {
    static targets = ['tab', 'panel', 'fold'];
    static values = {
        active: { type: String, default: '0' },
        storageKey: { type: String, default: '' },
    };

    connect() {
        const saved = this._read();
        if (saved.tab !== undefined && this.tabTargets.some((tab) => tab.dataset.cbTab === saved.tab)) {
            this.activeValue = saved.tab;
        }
        this._show(this.activeValue);
        this._restoreFolds(saved.panels ?? {});

        this._onToggle = this._onToggle.bind(this);
        this._onField = this._onField.bind(this);
        // `toggle` does not bubble: only a capturing listener sees it here.
        this.element.addEventListener('toggle', this._onToggle, true);
        // `toggle` comes a task late: unplaced until then, so kept unseen.
        this._onBeforeToggle = (event) => {
            if (event.newState === 'open' && event.target.matches?.('.cb-fold-pop__panel')) {
                event.target.style.visibility = 'hidden';
            }
        };
        this.element.addEventListener('beforetoggle', this._onBeforeToggle, true);
        this.element.addEventListener('input', this._onField);
        this.element.addEventListener('change', this._onField);
        this._onKeydown = this._onKeydown.bind(this);
        this._replace = () => this._openPopover && this._placePopover(this._openPopover);
        this._onBlur = this._onBlur.bind(this);
        this.element.addEventListener('keydown', this._onKeydown);
        window.addEventListener('resize', this._replace);
        document.addEventListener('scroll', this._replace, true);
        window.addEventListener('blur', this._onBlur);
        this._summarizeSoon();
    }

    disconnect() {
        clearTimeout(this._summaryTimer);
        this.element.removeEventListener('toggle', this._onToggle, true);
        this.element.removeEventListener('beforetoggle', this._onBeforeToggle, true);
        this.element.removeEventListener('input', this._onField);
        this.element.removeEventListener('change', this._onField);
        this.element.removeEventListener('keydown', this._onKeydown);
        window.removeEventListener('resize', this._replace);
        document.removeEventListener('scroll', this._replace, true);
        window.removeEventListener('blur', this._onBlur);
    }

    foldTargetConnected(fold) {
        this._summarize(fold);
        // The server cannot open a popover: an invalid field must be seen.
        if (fold.classList.contains('cb-fold-pop--has-error')) {
            try {
                fold.querySelector(':scope > .cb-fold-pop__panel')?.showPopover?.();
            } catch (_) {
                // Not connected yet, or open already.
            }
        }
    }

    select(event) {
        event.preventDefault();
        const index = event.currentTarget.dataset.cbTab;
        if (index === undefined || index === this.activeValue) return;
        this.activeValue = index;
        this._show(index);
        this._write({ tab: index });
    }

    _show(index) {
        this.tabTargets.forEach((tab) => {
            const isActive = tab.dataset.cbTab === index;
            tab.classList.toggle('cb-sidebar-tabs__tab--active', isActive);
            tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
        this.panelTargets.forEach((panel) => {
            panel.hidden = panel.dataset.cbTab !== index;
        });
    }

    // ---------- Panels ----------

    /** A group holding an invalid field keeps the server's pick open. */
    _restoreFolds(saved) {
        const groups = new Map();
        for (const fold of this.foldTargets) {
            // A popover group has no state to remember.
            if (fold.tagName !== 'DETAILS') continue;
            const group = fold.dataset.cbPanelGroup ?? '';
            if (!groups.has(group)) groups.set(group, []);
            groups.get(group).push(fold);
        }
        for (const [group, folds] of groups) {
            if (!(group in saved)) continue;
            if (folds.some((fold) => fold.classList.contains('cb-panel--has-error'))) continue;
            const wanted = saved[group];
            if (wanted !== '' && !folds.some((fold) => fold.dataset.cbPanel === wanted)) continue;
            folds.forEach((fold) => { fold.open = fold.dataset.cbPanel === wanted; });
        }
    }

    _onToggle(event) {
        const fold = event.target;
        if (fold.matches?.('.cb-fold-pop__panel')) {
            this._onPopoverToggle(fold, event.newState === 'open');
            return;
        }
        if (!this.foldTargets.includes(fold)) return;
        const group = fold.dataset.cbPanelGroup ?? '';
        const panels = { ...(this._read().panels ?? {}) };
        if (fold.open) {
            panels[group] = fold.dataset.cbPanel;
        } else if (panels[group] === fold.dataset.cbPanel || !(group in panels)) {
            panels[group] = '';
        } else {
            return;
        }
        this._write({ panels });
    }

    _onField(event) {
        // A fold inside a panel: both headers read this field.
        let fold = event.target?.closest?.('[data-cb-panel]');
        for (; fold; fold = fold.parentElement?.closest('[data-cb-panel]')) {
            if (this.foldTargets.includes(fold)) this._summarize(fold);
        }
        this._summarizeSoon();
    }

    /** Once cb-condition has shown or hidden rows, in any fold. */
    _summarizeSoon() {
        clearTimeout(this._summaryTimer);
        this._summaryTimer = setTimeout(() => {
            this.foldTargets.forEach((fold) => this._summarize(fold));
        }, 0);
    }

    /**
     * What a closed panel holds, read off its fields: the header then says
     * "40 · 12 · 0 · 12" instead of hiding it behind a click.
     */
    _summarize(fold) {
        const out = fold.querySelector(
            ':scope > summary .cb-panel__summary, :scope > .cb-fold-pop__trigger .cb-panel__summary',
        );
        if (!out || out.hasAttribute('data-cb-summary-fixed')) return;
        const body = fold.querySelector(
            ':scope > .cb-panel__body, :scope > .cb-fold-pop__panel > .cb-panel__body',
        );
        const parts = [];
        for (const row of body?.children ?? []) {
            // A fold of its own has its own header to say what it holds.
            if (row.hidden || row.matches('[data-cb-panel]')) continue;
            const part = this._rowSummary(row);
            if (part !== '') parts.push(part);
        }
        const text = parts.join(' · ');
        if (text === '') {
            out.removeAttribute('data-cb-summary');
        } else {
            out.setAttribute('data-cb-summary', text);
        }
        fold.toggleAttribute('data-cb-filled', text !== '');
    }

    _rowSummary(row) {
        const parts = [];
        const numbers = [];
        const seen = new Set();
        const fields = row.querySelectorAll('input[name], select[name], textarea[name]');
        for (const field of fields) {
            if (!this._countsTowardSummary(field) || seen.has(field.name)) continue;
            if (field.type === 'radio') {
                seen.add(field.name);
                const checked = Array.from(fields).find((f) => f.name === field.name && f.checked);
                // A palette's "Custom…" reads as the colour it picked.
                const picker = checked?.value === 'custom' && row.querySelector('input[type="color"]');
                if (picker) {
                    parts.push(picker.value);
                } else if (checked && checked.value !== '') {
                    parts.push(this._choiceText(checked));
                }
            } else if (field.type === 'checkbox') {
                if (field.checked) parts.push(this._choiceText(field));
            } else if (field.tagName === 'SELECT') {
                const text = this._selectText(field);
                if (text !== '') parts.push(text);
            } else if (field.type === 'hidden') {
                // Only an upload's stored path gets this far.
                if (field.value !== '') parts.push(field.value.split('/').pop());
            } else if (this._isRangeFloor(field)) {
                continue;
            } else {
                numbers.push(field.value.trim());
            }
        }
        if (numbers.some((value) => value !== '')) {
            const values = numbers.length > 1 ? numbers.map((v) => (v === '' ? '0' : v)) : numbers;
            const unit = row.querySelector('.cb-length__unit');
            const unitText = unit?.tagName === 'SELECT' ? unit.selectedOptions[0]?.text : unit?.textContent;
            parts.unshift(values.join(' · ') + (unitText ? ` ${unitText.trim()}` : ''));
        }

        return parts.join(' · ');
    }

    _countsTowardSummary(field) {
        if (field.disabled || field.type === 'file' || field.type === 'color') return false;
        if (field.name.endsWith('[linked]') || field.name.endsWith('[_token]')) return false;
        if (field.classList.contains('cb-length__unit')) return false;
        if (field.type === 'hidden' && !field.closest('.cb-image-upload')) return false;
        // Responsive fields: the desktop value speaks for the row.
        const viewport = field.closest('[data-viewport]');

        return !viewport || viewport.dataset.viewport === 'desktop';
    }

    /** A slider always holds a number; resting on its minimum means unset. */
    _isRangeFloor(field) {
        if (!field.closest('.cb-form-range-wrap')) return false;
        const min = field.getAttribute('min') ?? '0';

        return field.value.trim() === '' || Number(field.value) === Number(min);
    }

    _choiceText(input) {
        const label = input.closest('label') ?? input.labels?.[0];

        return (label?.getAttribute('title') || label?.textContent || input.value).trim();
    }

    _selectText(select) {
        if (select.value === '') return '';

        return (select.selectedOptions[0]?.text ?? select.value).trim();
    }

    // ---------- Popover groups (`cb_fold_display: popover`) ----------

    _onPopoverToggle(panel, open) {
        if (open) {
            this._openPopover = panel;
            this._placePopover(panel);
            panel.style.visibility = '';
        } else if (this._openPopover === panel) {
            this._openPopover = null;
        }
    }

    /** Under its link, the sidebar's width; above when there is more room. */
    _placePopover(panel) {
        const trigger = panel.closest('.cb-fold-pop')?.querySelector(':scope > .cb-fold-pop__trigger');
        if (!trigger) return;
        const margin = 8;
        const gap = 10;
        const link = trigger.getBoundingClientRect();
        const host = this.element.getBoundingClientRect();
        const width = Math.max(240, Math.min(host.width, window.innerWidth - 2 * margin));
        const left = Math.max(margin, Math.min(host.left, window.innerWidth - width - margin));
        panel.style.width = `${width}px`;
        panel.style.maxHeight = 'none';
        const height = panel.offsetHeight;
        const below = window.innerHeight - link.bottom - gap - margin;
        const above = link.top - gap - margin;
        const under = height <= below || below >= above;
        const room = Math.max(120, under ? below : above);
        panel.style.maxHeight = `${room}px`;
        panel.style.left = `${left}px`;
        panel.style.top = `${under ? link.bottom + gap : Math.max(margin, link.top - gap - Math.min(height, room))}px`;
        panel.dataset.cbPlacement = under ? 'below' : 'above';
        panel.style.setProperty('--cb-fold-pop-arrow', `${link.left - left + 14}px`);
    }

    /** Escape closes the popover only: the builder's own handler stays out. */
    _onKeydown(event) {
        if (event.key === 'Escape' && this._openPopover) event.stopPropagation();
    }

    /** A click in the preview never reaches this document: close on it. */
    _onBlur() {
        setTimeout(() => {
            const active = document.activeElement;
            if (!this._openPopover || active?.tagName !== 'IFRAME') return;
            if (this._openPopover.contains(active)) return;
            try {
                this._openPopover.hidePopover();
            } catch (_) {
                // Closed in the meantime.
            }
        }, 0);
    }

    // ---------- Memory ----------

    /** Per sidebar kind, for the session: a tab or panel left open stays so. */
    _read() {
        if (this.storageKeyValue === '') return {};
        try {
            return JSON.parse(window.sessionStorage.getItem(this._key()) ?? '{}') ?? {};
        } catch (_) {
            return {};
        }
    }

    _write(patch) {
        if (this.storageKeyValue === '') return;
        try {
            window.sessionStorage.setItem(this._key(), JSON.stringify({ ...this._read(), ...patch }));
        } catch (_) {
            // Private mode or a full quota: the sidebar simply forgets.
        }
    }

    _key() {
        return `cb-sidebar:${this.storageKeyValue}`;
    }
}
