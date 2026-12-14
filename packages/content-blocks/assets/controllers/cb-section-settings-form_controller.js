import { Controller } from '@hotwired/stimulus';

/**
 * Posts the section form by fetch rather than navigating away, firing
 * `cb:section:saved` on success and swapping in the errors on a 422.
 */
export default class extends Controller {
    static targets = ['form', 'maxWidthRow', 'widthsField', 'widthInput', 'widthsTotal', 'customRow', 'customToggle', 'columnLabel',
        'anchorInput', 'anchorLink', 'anchorUrl', 'anchorCopy'];
    static values = { sectionId: Number };

    /** Mirrors SectionDisplay::COMPACTER. */
    static COMPACTER = {
        grid: ['grid', 'slider', 'accordion'],
        slider: ['grid', 'slider', 'accordion'],
        tabs: ['tabs', 'accordion'],
        accordion: ['accordion'],
    };

    /** Mirrors SectionDisplay::IN_TAB_GROUP_MOBILE: no nesting on a phone. */
    static IN_TAB_GROUP_MOBILE = {
        grid: ['grid', 'slider'],
        slider: ['grid', 'slider'],
        tabs: ['grid'],
        accordion: ['grid'],
    };

    /** Mirrors SectionAnchor::PATTERN. */
    static ANCHOR = /^[A-Za-z][A-Za-z0-9_-]{0,63}$/;

    /** How long the Copy button says the link was copied. */
    static COPIED_MS = 2000;

    /** A label is typed; this is how long it waits for the next keystroke. */
    static COLUMN_LABEL_DEBOUNCE_MS = 500;

    connect() {
        this._onSubmit = this._onSubmit.bind(this);
        this._onChange = this._onChange.bind(this);
        if (this.hasFormTarget) {
            this.formTarget.addEventListener('submit', this._onSubmit);
            this.formTarget.addEventListener('change', this._onChange);
            // Only matters after a 422 swap, where the user had toggled
            // widthMode before saving.
            this._syncMaxWidthVisibility();
            this._syncDisplayChoices();
        }
        // Seed the column-width inputs from the stored CSV (or an equal split
        // for display when none is set yet) and paint the running total.
        this._initWidths();
        this.syncAnchorLink();
    }

    disconnect() {
        // The sidebar is remounted after every column gesture: save what was
        // typed rather than drop it.
        for (const input of this.columnLabelTargets) {
            if (this._labelTimers?.has(input)) this._saveColumnLabel(input);
        }
        clearTimeout(this._copiedTimer);
        if (this.hasFormTarget) {
            this.formTarget.removeEventListener('submit', this._onSubmit);
            this.formTarget.removeEventListener('change', this._onChange);
        }
    }

    /**
     * The maxWidth row is only meaningful when the section is centered — the
     * decorator ignores it in "full" mode.
     */
    _onChange(event) {
        const name = event.target?.name;
        if (typeof name === 'string' && name.endsWith('[widthMode]')) {
            this._syncMaxWidthVisibility();
        }
        if (typeof name === 'string' && /\[(display(Tablet|Mobile)?|tab)\]$/.test(name)) {
            this._syncDisplayChoices();
        }
    }

    /**
     * A narrower viewport may only get more compact, so the choices below
     * follow the one above. The server applies the same rule.
     *
     * @see docs/internals/rendering.md#display-per-viewport
     */
    _syncDisplayChoices() {
        const radios = (field) => Array.from(
            this.formTarget.querySelectorAll(`input[type="radio"][name$="[${field}]"]`),
        );
        const desktop = radios('display').find((r) => r.checked)?.value ?? 'grid';
        const tablet = this._clampDisplay(radios('displayTablet'), desktop);
        const inTabGroup = this.formTarget
            .querySelector('input[type="checkbox"][name$="[tab]"]')?.checked === true;
        this._clampDisplay(radios('displayMobile'), tablet, inTabGroup);
    }

    /** Returns what the viewport resolves to once clamped. */
    _clampDisplay(inputs, above, inTabGroup = false) {
        const table = inTabGroup
            ? this.constructor.IN_TAB_GROUP_MOBILE
            : this.constructor.COMPACTER;
        const allowed = table[above] ?? table.grid;
        // Inherited, a tab falls back to stacked columns.
        let resolved = allowed.includes(above) ? above : 'grid';
        for (const input of inputs) {
            const ok = input.value === 'inherit' || allowed.includes(input.value);
            input.disabled = !ok;
            if (!ok && input.checked) {
                input.checked = false;
                inputs.find((i) => i.value === 'inherit')?.click();
            }
        }
        const checked = inputs.find((i) => i.checked);
        if (checked && checked.value !== 'inherit') resolved = checked.value;

        return resolved;
    }

    _syncMaxWidthVisibility() {
        if (!this.hasMaxWidthRowTarget) return;
        const checked = this.formTarget.querySelector('input[name$="[widthMode]"]:checked');
        this.maxWidthRowTarget.hidden = checked?.value !== 'centered';
    }

    // ---------- Anchor: the page link it makes ----------

    /** The page URL + `#anchor`, cleaned as SectionAnchor::clean() does. */
    anchorLinkUrl() {
        if (!this.hasAnchorInputTarget) return null;
        const anchor = this.anchorInputTarget.value.trim().replace(/^#+/, '').replace(/\s+/g, '-');
        const page = this.element.closest('[data-cb-public-url]')?.getAttribute('data-cb-public-url');
        if (!page || !this.constructor.ANCHOR.test(anchor)) return null;
        try {
            const url = new URL(page, window.location.href);
            url.hash = anchor;

            return url.href;
        } catch (_) {
            return null;
        }
    }

    syncAnchorLink() {
        if (!this.hasAnchorLinkTarget) return;
        const url = this.anchorLinkUrl();
        this.anchorLinkTarget.hidden = url === null;
        if (this.hasAnchorUrlTarget) this.anchorUrlTarget.textContent = url ?? '';
    }

    async copyAnchorLink() {
        const url = this.anchorLinkUrl();
        if (url === null) return;
        try {
            await navigator.clipboard.writeText(url);
        } catch (_) {
            // No clipboard (plain http): select the link for Ctrl-C instead.
            if (this.hasAnchorUrlTarget) window.getSelection()?.selectAllChildren(this.anchorUrlTarget);

            return;
        }
        if (!this.hasAnchorCopyTarget) return;
        const button = this.anchorCopyTarget;
        this._copyLabel ??= button.textContent;
        button.textContent = button.dataset.labelCopied || this._copyLabel;
        clearTimeout(this._copiedTimer);
        this._copiedTimer = setTimeout(() => {
            button.textContent = this._copyLabel;
        }, this.constructor.COPIED_MS);
    }

    // ---------- Columns: add, remove, label ----------

    // Add and remove are structural, so cb-builder runs them through its
    // mutation queue; the label is a value, saved from here.
    columnLabelTargetConnected(input) {
        input.dataset.cbSavedLabel = input.value;
    }

    addColumn() {
        this._requestColumnOp('cb:column:add-requested', {});
    }

    removeColumn(event) {
        const columnId = parseInt(event.currentTarget.dataset.cbColumnId, 10);
        if (!Number.isFinite(columnId)) return;
        this._requestColumnOp('cb:column:delete-requested', { columnId });
    }

    _requestColumnOp(name, detail) {
        const editor = this.element.querySelector('.cb-columns-editor');
        this.element.dispatchEvent(new CustomEvent(name, {
            bubbles: true,
            detail: {
                sectionId: this.sectionIdValue,
                ...detail,
                // Refusal reasons, already translated by the sidebar.
                messages: {
                    last_column: editor?.dataset.i18nCbColumnsLast,
                    too_many_columns: editor?.dataset.i18nCbColumnsTooMany,
                },
            },
        }));
    }

    onColumnLabelInput(event) {
        const input = event.currentTarget;
        this._labelTimers ??= new Map();
        clearTimeout(this._labelTimers.get(input));
        this._labelTimers.set(input, setTimeout(
            () => this._saveColumnLabel(input),
            this.constructor.COLUMN_LABEL_DEBOUNCE_MS,
        ));
    }

    commitColumnLabel(event) {
        this._saveColumnLabel(event.currentTarget);
    }

    async _saveColumnLabel(input) {
        clearTimeout(this._labelTimers?.get(input));
        this._labelTimers?.delete(input);

        const label = input.value;
        if (input.dataset.cbSavedLabel === label) return;
        const columnId = input.dataset.cbColumnId;
        const base = this.element.closest('[data-cb-api-base]')?.dataset.cbApiBase ?? '/_content-blocks';
        const csrfToken = this.element.closest('[data-cb-csrf-token]')?.dataset.cbCsrfToken || '';
        // Claimed before the request, so a change event right behind the
        // debounced save does not post the same value twice.
        const previous = input.dataset.cbSavedLabel;
        input.dataset.cbSavedLabel = label;

        let response;
        try {
            response = await fetch(`${base}/column/${columnId}/settings`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
                body: JSON.stringify({ label }),
            });
        } catch (e) {
            console.error('[cb-section-settings-form] column label save failed', e);
            response = null;
        }

        if (!response?.ok || response.redirected) {
            input.dataset.cbSavedLabel = previous ?? '';
            this._dispatchSaveError(this._sessionLoss(response));
            return;
        }

        // Same event as the form: the builder patches the tab bar in place.
        this.element.dispatchEvent(new CustomEvent('cb:section:saved', {
            bubbles: true,
            detail: { sectionId: this.sectionIdValue },
        }));
    }

    // ---------- Column widths ----------

    _initWidths() {
        if (!this.hasWidthsFieldTarget || this.widthInputTargets.length === 0) return;
        const value = this.widthsFieldTarget.value;
        const stored = this._parseCsv(value);
        const count = this.widthInputTargets.length;
        // Stored value wins; otherwise show an equal split as a starting point
        // WITHOUT committing it (the field stays empty → equal layout).
        const widths = stored.length === count ? stored : this._equalSplit(count);
        this._setInputs(widths);
        this._paintTotal(this._sum(widths));
        // Reflect the current value in the UI: highlight the matching preset,
        // or reveal + flag the free inputs when it's a custom (non-preset) one.
        this._syncActive(value);
    }

    /** Preset button: apply a fixed split. */
    applyWidthPreset(event) {
        const raw = event.currentTarget.dataset.cbWidths || '';
        const widths = this._parseCsv(raw);
        this._setInputs(widths);
        this._paintTotal(this._sum(widths));
        this._commitWidths(raw);
        this._syncActive(raw);
    }

    /** "Custom" button: reveal the free inputs and focus the first one. */
    showCustomWidths() {
        this._showCustom();
        this.widthInputTargets[0]?.focus();
    }

    /**
     * Highlights the matching preset, or reveals the free inputs. An empty
     * value highlights the equal preset, which is what the columns render as.
     */
    _syncActive(value) {
        this._clearActive();
        const buttons = this._presetButtons();
        const match = buttons.find((b) => b.dataset.cbWidths === value);
        if (match) {
            match.classList.add('cb-col-widths__preset--active');
            this._hideCustom();
            return;
        }
        if (value !== '') {
            this._showCustom(); // custom value → flag the Custom button
            return;
        }
        // Default (no width set): the equal/first preset reflects the render.
        buttons[0]?.classList.add('cb-col-widths__preset--active');
        this._hideCustom();
    }

    _clearActive() {
        this.element.querySelectorAll('.cb-col-widths__preset--active')
            .forEach((b) => b.classList.remove('cb-col-widths__preset--active'));
    }

    /** The numeric preset buttons (excludes the "Custom" toggle). */
    _presetButtons() {
        return Array.from(this.element.querySelectorAll('.cb-col-widths__preset[data-cb-widths]'));
    }

    _showCustom() {
        if (this.hasCustomRowTarget) this.customRowTarget.hidden = false;
        if (this.hasCustomToggleTarget) {
            this._clearActive();
            this.customToggleTarget.classList.add('cb-col-widths__preset--active');
        }
    }

    _hideCustom() {
        if (this.hasCustomRowTarget) this.customRowTarget.hidden = true;
        if (this.hasCustomToggleTarget) {
            this.customToggleTarget.classList.remove('cb-col-widths__preset--active');
        }
    }

    /** Live edit: for 2 columns the sibling auto-completes to keep sum 100. */
    onWidthInput(event) {
        const inputs = this.widthInputTargets;
        if (inputs.length === 2) {
            const idx = inputs.indexOf(event.currentTarget);
            const v = this._clamp(parseInt(event.currentTarget.value, 10));
            if (v !== null) inputs[1 - idx].value = String(100 - v);
        }
        const widths = this._currentWidths();
        this._paintTotal(this._sum(widths));
        if (this._isValid(widths)) this._commitWidths(widths.join(','));
    }

    /** On blur/change: snap to a valid set (fix the last input) then commit. */
    onWidthCommit() {
        let widths = this._currentWidths().map((n) => this._clamp(n) ?? 0);
        const head = widths.slice(0, -1);
        const last = 100 - this._sum(head);
        if (last >= 1 && last <= 99) {
            widths = [...head, last];
            this._setInputs(widths);
        }
        this._paintTotal(this._sum(widths));
        if (this._isValid(widths)) this._commitWidths(widths.join(','));
    }

    /** Writes the canonical value; cb-autosave does the rest. */
    _commitWidths(csv) {
        if (!this.hasWidthsFieldTarget) return;
        if (this.widthsFieldTarget.value === csv) return; // no-op
        this.widthsFieldTarget.value = csv;
        // Bubbles to the form root where cb-autosave listens; its serialized
        // diff turns this into a single save (and one debounced iframe reload).
        this.widthsFieldTarget.dispatchEvent(new Event('change', { bubbles: true }));
    }

    _currentWidths() {
        return this.widthInputTargets.map((el) => parseInt(el.value, 10) || 0);
    }

    _setInputs(widths) {
        this.widthInputTargets.forEach((el, i) => {
            if (widths[i] !== undefined) el.value = String(widths[i]);
        });
    }

    _paintTotal(sum) {
        if (!this.hasWidthsTotalTarget) return;
        const ok = sum === 100;
        this.widthsTotalTarget.textContent = ok ? '100% ✓' : `${sum}%`;
        this.widthsTotalTarget.classList.toggle('cb-col-widths__total--invalid', !ok);
    }

    _isValid(widths) {
        return widths.length >= 2
            && widths.every((n) => Number.isInteger(n) && n >= 1 && n <= 99)
            && this._sum(widths) === 100;
    }

    _parseCsv(value) {
        if (typeof value !== 'string' || value === '') return [];
        return value.split(',').map((p) => parseInt(p.trim(), 10)).filter((n) => Number.isFinite(n));
    }

    _equalSplit(count) {
        if (count <= 0) return [];
        const base = Math.floor(100 / count);
        const widths = new Array(count).fill(base);
        widths[0] += 100 - base * count; // absorb the remainder in the first
        return widths;
    }

    _clamp(n) {
        if (!Number.isFinite(n)) return null;
        return Math.max(1, Math.min(99, n));
    }

    _sum(widths) {
        return widths.reduce((a, b) => a + (Number.isFinite(b) ? b : 0), 0);
    }

    /**
     * One save in flight; one asked for meanwhile goes out after it.
     *
     * @see docs/internals/frontend.md#sidebar-saves-are-serialized-too
     */
    async _onSubmit(event) {
        event.preventDefault();
        if (!this.hasFormTarget) return;
        if (this._inFlight) {
            this._queued = true;
            return;
        }

        this._inFlight = true;
        try {
            await this._post();
        } finally {
            this._inFlight = false;
        }
        if (this._queued && this.element.isConnected && this.hasFormTarget) {
            this._queued = false;
            // A real submit event, so the host's CSRF script stamps it too.
            this.formTarget.requestSubmit();
        }
    }

    async _post() {
        const csrfToken = this.element.closest('[data-cb-csrf-token]')?.dataset.cbCsrfToken || '';
        const formData = new FormData(this.formTarget);

        let response;
        try {
            response = await fetch(this.formTarget.action, {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                headers: { 'X-CSRF-Token': csrfToken },
            });
        } catch (e) {
            // Network failure — surface it instead of dying silently.
            console.error('[cb-section-settings-form] save failed', e);
            this._dispatchSaveError();
            return;
        }

        const sessionLoss = this._sessionLoss(response);
        if (sessionLoss) {
            this._dispatchSaveError(sessionLoss);
            return;
        }

        if (response.ok) {
            // The save may carry the section's preview markup: the builder
            // then patches it without fetching it again.
            const result = response.status === 200
                ? await response.json().catch(() => null)
                : null;
            if (typeof result?.html === 'string') {
                this.element.dispatchEvent(new CustomEvent('cb:section:preview', {
                    bubbles: true,
                    detail: { sectionId: this.sectionIdValue, html: result.html },
                }));
            }
            this.element.dispatchEvent(new CustomEvent('cb:section:saved', {
                bubbles: true,
                detail: { sectionId: this.sectionIdValue },
            }));
            return;
        }

        if (response.status === 409) {
            // A listener refused the save: the builder says why.
            const result = await response.json().catch(() => null);
            this.element.dispatchEvent(new CustomEvent('cb:section:refused', {
                bubbles: true,
                detail: { sectionId: this.sectionIdValue },
            }));
            this.element.dispatchEvent(new CustomEvent('cb:notify', {
                bubbles: true,
                detail: { message: result?.message || '' },
            }));
            return;
        }

        if (response.status === 422) {
            // Validation errors — swap the sidebar HTML with the new form.
            const html = await response.text();
            this.element.outerHTML = html;
            return;
        }

        console.error('[cb-section-settings-form] save failed', response.status);
        this._dispatchSaveError();
    }

    /**
     * cb-autosave resets its dirty baseline and cb-builder raises the banner.
     *
     * @see docs/internals/frontend.md#live-component-failures-need-two-hooks
     */
    _dispatchSaveError(detail = null) {
        this.element.dispatchEvent(new CustomEvent('cb:save:error', {
            bubbles: true,
            detail: detail ?? {},
        }));
    }

    /**
     * A login redirect `fetch()` followed, or the 401 the package turns it
     * into: the save never happened, whatever the status says.
     *
     * @see docs/internals/frontend.md#an-expired-session-is-said-not-followed
     */
    _sessionLoss(response) {
        if (!response || (response.status !== 401 && !response.redirected)) {
            return null;
        }

        return { sessionExpired: true };
    }
}
