/**
 * Translation workbench — a self-contained ES module, since the host's Stimulus
 * application is never loaded on this page.
 *
 * @see docs/internals/i18n.md#why-no-stimulus-controller
 */

const SAVE_DEBOUNCE_MS = 600;
const PREVIEW_RATIO_KEY = 'cb-i18n.preview-ratio';
const PREVIEW_RATIO_DEFAULT = 0.5;
const PREVIEW_RATIO_STEP = 0.02;
/** Mirrors the panes' CSS `min-width`. */
const PANE_MIN_WIDTH = 320;
const LINK_TOKEN = 'cb-link:';
const LINK_SEARCH_DEBOUNCE_MS = 200;
// What reads as a URL already: no point searching pages for it.
const URL_LIKE = /^(\/|#|\?|[a-z][a-z0-9+.-]*:)/i;

class Workbench {
    constructor(root) {
        this.root = root;
        this.areaId = root.dataset.cbI18nWorkbenchAreaIdValue;
        this.locale = root.dataset.cbI18nWorkbenchLocaleValue;
        this.csrf = root.dataset.cbCsrfToken;

        this.list = root.querySelector('[data-target="list"]');
        this.previewPane = root.querySelector('[data-target="previewPane"]');
        this.previewResize = root.querySelector('[data-target="previewResize"]');
        this.main = this.previewPane?.parentElement ?? null;
        this.preview = root.querySelector('[data-target="preview"]');
        this.toast = root.querySelector('[data-target="toast"]');
        this.providerInput = root.querySelector('[data-target="provider"]');

        /** @type {Map<string, {values: Object, timer: number}>} by block id */
        this.pending = new Map();
        this.filter = 'all';

        this._bind();
        this._restorePreferences();
    }

    // ---- wiring -----------------------------------------------------------

    _bind() {
        this.root.addEventListener('click', (event) => {
            const button = event.target.closest('[data-act]');
            if (!button || !this.root.contains(button)) return;

            const act = button.dataset.act;
            if (act === 'filter') this._applyFilter(button);
            else if (act === 'togglePreview') this.togglePreview();
            else if (act === 'translateAll') this.translateAll();
            else if (act === 'translateField') this.translateField(this._rowOf(button));
            else if (act === 'approve') this.approve(this._rowOf(button));
            else if (act === 'reset') this.reset(this._rowOf(button));
            else if (act === 'copySource') this.copySource(this._rowOf(button));
            else if (act === 'browse') this.browseMedia(this._rowOf(button), button.dataset.kind);
            else if (act === 'publishLocale') this.publishLocale(button);
            else if (act === 'discardLocale') this.discardLocale(button);
        });

        this.root.addEventListener('input', (event) => {
            const input = event.target.closest('[data-target="input"]');
            if (!input) return;
            const row = this._rowOf(input);
            this.edit(row, input.value);
            if (this._isLinkRow(row)) this.searchLink(row);
        });

        this._bindLinks();

        // `focusin` rather than `focus`: focus does not bubble, and delegating
        // is what keeps this working for rows added after first paint.
        this.root.addEventListener('focusin', (event) => {
            const row = this._rowOf(event.target);
            if (row && (event.target.matches('[data-target="input"]') || row.dataset.media)) {
                this.focusField(row);
            }
        });

        this.root.addEventListener('change', (event) => {
            const picker = event.target.closest('[data-target="mediaFile"]');
            if (!picker?.files?.length) return;

            this.uploadMedia(this._rowOf(picker), picker.files[0]);
            picker.value = '';
        });

        this._bindMediaDrop();

        const localeSelect = this.root.querySelector('[data-act="switchLocale"]');
        if (localeSelect) {
            localeSelect.addEventListener('change', (event) => {
                window.location.href = window.location.pathname.replace(
                    /\/[^/]+$/,
                    '/' + encodeURIComponent(event.target.value),
                );
            });
        }

        // A pending debounce must not be lost to a navigation — the edit is
        // already on screen, and an editor who typed it considers it saved.
        window.addEventListener('beforeunload', () => this._flushAll(true));

        this.preview?.addEventListener('load', () => this._dressPreview());

        this._bindPreviewResize();
    }

    // ---- preview width ----------------------------------------------------

    _bindPreviewResize() {
        const handle = this.previewResize;
        if (!handle || !this.main) return;

        handle.addEventListener('pointerdown', (event) => {
            event.preventDefault();
            handle.setPointerCapture?.(event.pointerId);
            this.root.classList.add('cb-wb--resizing');
        });

        handle.addEventListener('pointermove', (event) => {
            if (!this.root.classList.contains('cb-wb--resizing')) return;
            const rect = this.main.getBoundingClientRect();
            if (rect.width > 0) this.setPreviewRatio((rect.right - event.clientX) / rect.width);
        });

        const end = (event) => {
            if (!this.root.classList.contains('cb-wb--resizing')) return;
            this.root.classList.remove('cb-wb--resizing');
            handle.releasePointerCapture?.(event.pointerId);
            this._storePreviewRatio();
        };
        handle.addEventListener('pointerup', end);
        handle.addEventListener('pointercancel', end);

        // The handle sits on the preview's left edge: left grows the preview.
        handle.addEventListener('keydown', (event) => {
            const step = { ArrowLeft: PREVIEW_RATIO_STEP, ArrowRight: -PREVIEW_RATIO_STEP }[event.key];
            if (step === undefined) return;
            event.preventDefault();
            this.setPreviewRatio(this.previewRatio + step);
            this._storePreviewRatio();
        });

        handle.addEventListener('dblclick', () => {
            this.setPreviewRatio(PREVIEW_RATIO_DEFAULT);
            this._storePreviewRatio();
        });
    }

    /** Share of the main area given to the preview, clamped to both minimums. */
    setPreviewRatio(ratio) {
        const width = this.main?.getBoundingClientRect().width ?? 0;
        const floor = width > 0 ? Math.min(PANE_MIN_WIDTH / width, 0.5) : 0;
        const next = Math.min(1 - floor, Math.max(floor, Number(ratio) || PREVIEW_RATIO_DEFAULT));

        this.previewRatio = next;
        if (this.previewPane) this.previewPane.style.flexBasis = `${(next * 100).toFixed(2)}%`;
        this.previewResize?.setAttribute('aria-valuenow', String(Math.round(next * 100)));
    }

    _storePreviewRatio() {
        try {
            window.localStorage.setItem(PREVIEW_RATIO_KEY, String(this.previewRatio));
        } catch {
            // Private browsing: the width simply does not persist.
        }
    }

    _rowOf(element) {
        return element.closest('[data-target="row"]');
    }

    /**
     * From the DOM, never concatenated here: where the routes are mounted is
     * the host's call, and Twig already generated each one.
     *
     * @see docs/internals/i18n.md#config-and-mounting
     */
    /** Where an entry sits in the preview: its block, or a tab's section. */
    _previewSelector(key) {
        return this._url(key, 'cbPreviewSelector') ?? `[data-cb-block-id="${key}"]`;
    }

    _url(blockId, name) {
        return this.root.querySelector(`[data-cb-block="${blockId}"]`)?.dataset[name] ?? null;
    }

    // ---- editing ----------------------------------------------------------

    /**
     * Batched per block, not per field: tabbing through a card's four fields
     * produces one request rather than four.
     */
    edit(row, value) {
        if (!row) return;

        const blockId = row.dataset.block;
        const entry = this.pending.get(blockId) ?? { values: {}, timer: 0 };

        entry.values[row.dataset.path] = value;
        window.clearTimeout(entry.timer);
        entry.timer = window.setTimeout(() => this._flush(blockId), SAVE_DEBOUNCE_MS);

        this.pending.set(blockId, entry);
        this._markDirty(row);
    }

    /**
     * The source as a starting point: names, figures and URLs often stay, and
     * a long text is easier to edit than to retype. Saved like typing.
     */
    copySource(row) {
        if (!row) return;

        const input = row.querySelector('[data-target="input"]');
        const source = row.querySelector('.cb-wb__source-text');
        if (!input || !source) return;

        input.value = source.textContent;
        this.edit(row, input.value);
        input.focus();
    }

    /**
     * Sends `null`, not `""` — a different thing.
     *
     * @see docs/internals/i18n.md#null-clears-empty-string-stores
     */
    reset(row) {
        if (!row) return;

        const input = row.querySelector('[data-target="input"]');
        if (input) input.value = '';
        if (this._isLinkRow(row)) {
            this._paintLink(row, null);
            input?.focus();
        }

        const blockId = row.dataset.block;
        const entry = this.pending.get(blockId) ?? { values: {}, timer: 0 };
        entry.values[row.dataset.path] = null;
        this.pending.set(blockId, entry);

        window.clearTimeout(entry.timer);
        this._flush(blockId);
    }

    async approve(row) {
        if (!row) return;

        const response = await this._post(
            this._url(row.dataset.block, 'cbApproveUrl'),
            { paths: [row.dataset.path] },
        );

        if (response) {
            this._applyBlockState(response.block);
            this._applyLocalePending(response);
            this._toast(this._message('saved'));
        }
    }

    async _flush(blockId) {
        const entry = this.pending.get(blockId);
        if (!entry) return;

        this.pending.delete(blockId);
        window.clearTimeout(entry.timer);

        const response = await this._post(
            this._url(blockId, 'cbSaveUrl'),
            { values: entry.values },
        );

        if (!response) return;

        this._applyBlockState(response.block);
        this._applyLocalePending(response);
        this._refreshBlockPreview(blockId);
    }

    /** Best-effort on unload; `keepalive` outlives the page. */
    _flushAll(sync = false) {
        for (const [blockId, entry] of this.pending) {
            window.clearTimeout(entry.timer);

            if (!sync) {
                this._flush(blockId);
                continue;
            }

            const url = this._url(blockId, 'cbSaveUrl');
            if (!url) continue;

            fetch(url, {
                method: 'POST',
                keepalive: true,
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrf },
                body: JSON.stringify({ values: entry.values }),
            }).catch(() => {});
        }

        this.pending.clear();
    }

    // ---- localized media --------------------------------------------------

    /**
     * Through the core's upload endpoint, then saved at once: there is no
     * typing to debounce, and the file is already on the server.
     */
    async uploadMedia(row, file) {
        if (!row || !file) return;

        const url = await this._busy(
            row.querySelector('.cb-wb__media-choose'),
            () => this._upload(file),
            'uploading',
        );
        if (!url) return;

        await this._useMedia(row, url);
    }

    /**
     * Asks a media library (a builder fragment that stands alone) for a file
     * already uploaded. Its alt is not used: it is not in this language.
     * @see docs/internals/i18n.md#localized-media
     */
    browseMedia(row, kind = 'image') {
        if (!row) return;
        const input = row.querySelector('[data-target="input"]');
        const event = new CustomEvent('cb:media:browse', {
            bubbles: true,
            cancelable: true,
            detail: {
                kind,
                accept: row.querySelector('[data-target="mediaFile"]')?.getAttribute('accept') ?? '',
                value: input?.value ?? '',
                pick: ({ path } = {}) => {
                    if (typeof path === 'string' && path.trim() !== '') this._useMedia(row, path.trim());
                },
            },
        });
        row.dispatchEvent(event);

        if (!event.defaultPrevented) this._toast(this._message('media_no_library'), true);
    }

    /** Saved at once: there is no typing to debounce. */
    async _useMedia(row, url) {
        const input = row.querySelector('[data-target="input"]');
        if (input) input.value = url;
        this._paintMedia(row, url);

        this.edit(row, url);
        await this._flush(row.dataset.block);
    }

    async _upload(file) {
        const body = new FormData();
        body.append('file', file);
        // The endpoint checks edit rights on the area the file is for.
        body.append('area', this.areaId ?? '');

        try {
            const response = await fetch(this.root.dataset.cbUploadUrl, {
                method: 'POST',
                headers: { 'X-CSRF-Token': this.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                body,
            });
            const data = await response.json().catch(() => ({}));

            if (!response.ok || typeof data.url !== 'string') {
                const reason = typeof data.error === 'string' ? ` — ${data.error}` : '';
                this._toast(this._message('upload_failed') + reason, true);
                return null;
            }

            return data.url;
        } catch {
            this._toast(this._message('upload_failed'), true);
            return null;
        }
    }

    /** Only file drags are taken: a dragged link or text keeps its default. */
    _bindMediaDrop() {
        const zoneOf = (event) => event.target.closest?.('[data-target="mediaDrop"]');
        const carriesFiles = (event) => [...(event.dataTransfer?.types ?? [])].includes('Files');

        this.root.addEventListener('dragover', (event) => {
            const zone = zoneOf(event);
            if (!zone || !carriesFiles(event)) return;
            event.preventDefault();
            zone.classList.add('is-over');
        });

        this.root.addEventListener('dragleave', (event) => {
            const zone = zoneOf(event);
            if (zone && !zone.contains(event.relatedTarget)) zone.classList.remove('is-over');
        });

        this.root.addEventListener('drop', (event) => {
            const zone = zoneOf(event);
            if (!zone || !carriesFiles(event)) return;
            event.preventDefault();
            zone.classList.remove('is-over');

            const file = event.dataTransfer.files?.[0];
            if (file) this.uploadMedia(this._rowOf(zone), file);
        });
    }

    /** No value is the source's file: the target shows "shared" instead. */
    _paintMedia(row, value) {
        const preview = row.querySelector('[data-target="mediaPreview"]');
        if (!preview) return;

        if (value) preview.setAttribute('src', value);
        else preview.removeAttribute('src');
        preview.hidden = !value;
    }

    // ---- link fields ------------------------------------------------------

    /**
     * The builder's link field, for one language: typing searches the host's
     * pages, a pick saves a reference at once, a blank is the source's link.
     *
     * @see docs/internals/i18n.md#link-fields
     */
    _bindLinks() {
        this.root.addEventListener('focusin', (event) => {
            if (!event.target.matches('[data-target="input"]')) return;
            const row = this._rowOf(event.target);
            if (this._isLinkRow(row) && event.target.value.trim() === '') this._fetchLinks(row, '');
        });
        this.root.addEventListener('focusout', (event) => {
            if (!event.target.matches('[data-target="input"]')) return;
            const row = this._rowOf(event.target);
            if (this._isLinkRow(row)) this._closeLinks(row);
        });
        this.root.addEventListener('keydown', (event) => {
            if (!event.target.matches('[data-target="input"]')) return;
            const row = this._rowOf(event.target);
            if (this._isLinkRow(row)) this._linkKeydown(row, event);
        });
        // On mousedown, so the input never blurs and the list stays.
        this.root.addEventListener('mousedown', (event) => {
            const option = event.target.closest('.cb-wb__link-option');
            if (!option) return;
            event.preventDefault();
            const row = this._rowOf(option);
            this.pickLink(row, this._linkState(row).items[Number(option.dataset.index)]);
        });
    }

    _isLinkRow(row) {
        return Boolean(row) && 'link' in row.dataset;
    }

    _linkState(row) {
        row._cbLink ??= { items: [], active: -1, request: 0, timer: 0, abort: null };
        return row._cbLink;
    }

    searchLink(row) {
        const state = this._linkState(row);
        window.clearTimeout(state.timer);
        if (!this.root.dataset.cbLinkUrl) return;
        const query = row.querySelector('[data-target="input"]').value.trim();
        if (query.startsWith(LINK_TOKEN) || URL_LIKE.test(query)) {
            this._closeLinks(row);
            return;
        }
        state.timer = window.setTimeout(() => this._fetchLinks(row, query), LINK_SEARCH_DEBOUNCE_MS);
    }

    async _fetchLinks(row, query) {
        const base = this.root.dataset.cbLinkUrl;
        if (!base) return;
        const state = this._linkState(row);
        state.abort?.abort();
        state.abort = new AbortController();
        const request = ++state.request;
        let groups;
        try {
            const response = await fetch(`${base}?q=${encodeURIComponent(query)}`, {
                headers: { Accept: 'application/json' },
                signal: state.abort.signal,
            });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            groups = (await response.json()).groups ?? [];
        } catch (error) {
            if (error?.name === 'AbortError') return;
            groups = null;
        }
        // A slower answer to an older query must not paint over a newer one.
        if (request !== state.request) return;
        if (document.activeElement !== row.querySelector('[data-target="input"]')) return;

        this._renderLinks(row, groups);
    }

    _renderLinks(row, groups) {
        const list = row.querySelector('[data-target="linkList"]');
        const input = row.querySelector('[data-target="input"]');
        if (!list || !input) return;
        const state = this._linkState(row);
        list.replaceChildren();
        state.items = [];
        state.active = -1;
        input.removeAttribute('aria-activedescendant');

        if (groups === null || groups.length === 0) {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            this._sayLink(row, this._message(groups === null ? 'link_failed' : 'link_empty'), true);
            return;
        }

        groups.forEach((group, g) => {
            let parent = list;
            if (groups.length > 1) {
                const wrapper = document.createElement('li');
                wrapper.setAttribute('role', 'group');
                const heading = document.createElement('div');
                heading.className = 'cb-wb__link-group';
                heading.id = `${list.id}-g${g}`;
                heading.textContent = group.label ?? '';
                wrapper.setAttribute('aria-labelledby', heading.id);
                parent = document.createElement('ul');
                parent.setAttribute('role', 'none');
                parent.className = 'cb-wb__link-group-list';
                wrapper.append(heading, parent);
                list.append(wrapper);
            }
            for (const item of group.items ?? []) {
                const option = document.createElement('li');
                option.className = 'cb-wb__link-option';
                option.id = `${list.id}-o${state.items.length}`;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.dataset.index = String(state.items.length);
                const label = document.createElement('span');
                label.className = 'cb-wb__link-label';
                label.textContent = item.label ?? '';
                const hint = document.createElement('span');
                hint.className = 'cb-wb__link-url';
                hint.textContent = item.hint ?? '';
                option.append(label, hint);
                parent.append(option);
                state.items.push(item);
            }
        });
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        const count = state.items.length;
        this._sayLink(row, count === 1
            ? this._message('link_count_one')
            : this._message('link_count').replace('%count%', String(count)), false);
    }

    _linkKeydown(row, event) {
        const list = row.querySelector('[data-target="linkList"]');
        if (!list) return;
        const state = this._linkState(row);
        const input = event.target;

        if (list.hidden) {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                this._fetchLinks(row, input.value.trim());
            }
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const count = state.items.length;
            if (count === 0) return;
            const step = event.key === 'ArrowDown' ? 1 : -1;
            state.active = (state.active + step + count) % count;
            list.querySelectorAll('[role="option"]').forEach((option, index) => {
                const on = index === state.active;
                option.setAttribute('aria-selected', String(on));
                option.classList.toggle('is-active', on);
                if (on) {
                    input.setAttribute('aria-activedescendant', option.id);
                    option.scrollIntoView?.({ block: 'nearest' });
                }
            });
        } else if (event.key === 'Enter' && state.active >= 0) {
            event.preventDefault();
            this.pickLink(row, state.items[state.active]);
        } else if (event.key === 'Escape') {
            event.preventDefault();
            this._closeLinks(row);
        }
    }

    /** Saved at once, like a file: there is no typing to wait for. */
    async pickLink(row, item) {
        if (!row || typeof item?.token !== 'string') return;
        const input = row.querySelector('[data-target="input"]');
        window.clearTimeout(this._linkState(row).timer);
        this._closeLinks(row);
        input.value = '';
        this._paintLink(row, item.token, { label: item.label ?? '', url: item.hint ?? '' });
        // The input it had is hidden now: focus would fall to the page.
        row.querySelector('[data-target="linkClear"]')?.focus();

        this.edit(row, item.token);
        await this._flush(row.dataset.block);
    }

    _closeLinks(row) {
        const state = this._linkState(row);
        window.clearTimeout(state.timer);
        state.abort?.abort();
        state.items = [];
        state.active = -1;
        const list = row.querySelector('[data-target="linkList"]');
        const input = row.querySelector('[data-target="input"]');
        if (list) {
            list.hidden = true;
            list.replaceChildren();
        }
        input?.setAttribute('aria-expanded', 'false');
        input?.removeAttribute('aria-activedescendant');
        this._sayLink(row, '', false);
    }

    /** The live region: read out always, shown only for "nothing found". */
    _sayLink(row, message, visible) {
        const status = row.querySelector('[data-target="linkStatus"]');
        if (!status) return;
        status.textContent = message;
        status.classList.toggle('is-visible', visible && message !== '');
    }

    /** A reference shows as its page; anything else is the text box. */
    _paintLink(row, token, link = null) {
        const chip = row.querySelector('[data-target="linkChip"]');
        const input = row.querySelector('[data-target="input"]');
        const clear = row.querySelector('[data-target="linkClear"]');
        const picked = typeof token === 'string' && token.startsWith(LINK_TOKEN);
        if (chip) chip.hidden = !picked;
        if (input) {
            input.hidden = picked;
            if (picked) input.dataset.linkToken = token;
            else delete input.dataset.linkToken;
        }
        if (!picked || !link) return;

        row.querySelector('[data-target="linkLabel"]').textContent = link.label;
        row.querySelector('[data-target="linkUrl"]').textContent = link.url;
        chip?.classList.remove('cb-wb__link--broken');
        const named = this._message('link_clear_named').replace('%label%', link.label);
        clear?.setAttribute('aria-label', named);
        if (clear) clear.title = named;
    }

    /** After a save: a chip painted by the pick stays as it is. */
    _syncLink(row, value) {
        const input = row.querySelector('[data-target="input"]');
        if (value.startsWith(LINK_TOKEN)) {
            if (input?.dataset.linkToken !== value) this._paintLink(row, value);
            return;
        }
        this._paintLink(row, null);
        if (input && document.activeElement !== input) input.value = value;
    }

    // ---- publishing one language ----------------------------------------

    /**
     * This language live, the page untouched: refused server-side while the
     * page has a draft, which would go live with it.
     *
     * @see docs/internals/i18n.md#publishing-one-language
     */
    async publishLocale(button) {
        // Off, but hoverable so its title says why: the click is ignored here.
        if (button.getAttribute('aria-disabled') === 'true') return;

        // What is typed and not yet saved is part of what the editor sees.
        await Promise.all([...this.pending.keys()].map((blockId) => this._flush(blockId)));

        const result = await this._busy(button, () => this._publishCall(this.root.dataset.cbPublishUrl), null);
        if (!result?.ok) return;

        this._setPublishState({ localePending: Boolean(result.data.pending) });
        this._toast(this._message('published'));
    }

    async discardLocale(button) {
        if (!window.confirm(this._message('discard_confirm'))) return;

        // Saved after the discard, an edit still waiting would undo it.
        for (const entry of this.pending.values()) window.clearTimeout(entry.timer);
        this.pending.clear();

        const result = await this._busy(button, () => this._publishCall(this.root.dataset.cbDiscardUrl), null);
        if (!result?.ok) return;

        // Every row may have changed back; the list is rebuilt, as after a run.
        window.location.reload();
    }

    /** @returns {Promise<{ok: boolean, data: object}|null>} */
    async _publishCall(url) {
        let response;
        let data = {};
        try {
            response = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrf },
            });
            data = await response.json().catch(() => ({}));
        } catch {
            this._toast(this._message('publish_failed'), true);
            return null;
        }

        if (response.ok) return { ok: true, data };

        if (data.error === 'source_unpublished') {
            this._setPublishState({ sourcePending: true });
            this._toast(this._message('source_unpublished'), true);
        } else if (data.error === 'refused' && typeof data.message === 'string') {
            this._toast(data.message, true);
        } else {
            this._toast(this._message('publish_failed'), true);
        }

        return { ok: false, data };
    }

    _applyLocalePending(response) {
        if (typeof response?.localePending === 'boolean') {
            this._setPublishState({ localePending: response.localePending });
        }
    }

    _setPublishState({ sourcePending, localePending } = {}) {
        const group = this.root.querySelector('[data-target="publish"]');
        if (!group) return;

        if (sourcePending !== undefined) group.dataset.sourcePending = sourcePending ? '1' : '0';
        if (localePending !== undefined) group.dataset.localePending = localePending ? '1' : '0';

        const blocked = group.dataset.sourcePending === '1';
        const actionable = group.dataset.localePending === '1' && !blocked;
        group.classList.toggle('is-blocked', blocked);

        const publish = group.querySelector('[data-act="publishLocale"]');
        if (publish) {
            publish.setAttribute('aria-disabled', String(!actionable));
            if (actionable) publish.removeAttribute('title');
            else publish.title = this._message(blocked ? 'source_unpublished' : 'nothing_to_publish');
        }

        const discard = group.querySelector('[data-act="discardLocale"]');
        if (discard) discard.hidden = !actionable;
    }

    // ---- machine translation ---------------------------------------------

    async translateField(row) {
        if (!row) return;

        const response = await this._busy(
            row.querySelector('[data-act="translateField"]'),
            () => this._post(
                this._url(row.dataset.block, 'cbTranslateUrl'),
                { paths: [row.dataset.path], provider: this._provider() },
                'translate_failed',
            ),
        );

        if (!response) return;

        this._applyBlockState(response.block);
        this._applyLocalePending(response);
        this._refreshBlockPreview(row.dataset.block);
        this._reportFailures(response.result);
    }

    async translateAll() {
        if (!window.confirm(this._message('translate_all_confirm'))) return;

        const button = this.root.querySelector('[data-act="translateAll"]');
        const response = await this._busy(button, () => this._post(
            this.root.dataset.cbTranslateAllUrl,
            { provider: this._provider() },
            'translate_failed',
        ));

        if (!response) return;

        // Still busy until the page is gone: a second run would pay twice.
        this._setBusy(button, true);

        // A whole-page run touches most rows, so reloading the list is both
        // simpler and less work than reconciling every row by hand.
        window.location.reload();
    }

    /**
     * A provider call takes seconds to minutes, far longer than a toast lasts,
     * so the button that started it says it is still running.
     */
    async _busy(button, run, message = 'translating') {
        if (button?.getAttribute('aria-busy') === 'true') return null;

        this._setBusy(button, true);
        if (message) this._toast(this._message(message));

        try {
            return await run();
        } finally {
            this._setBusy(button, false);
            // Whether it has work left is the state's call, not the call's.
            if (button?.closest('[data-target="publish"]')) this._setPublishState();
        }
    }

    _setBusy(button, busy) {
        if (!button) return;

        button.disabled = busy;
        button.classList.toggle('is-busy', busy);
        button.setAttribute('aria-busy', String(busy));
    }

    _provider() {
        return this.providerInput ? this.providerInput.value : null;
    }

    _reportFailures(result) {
        const failures = Object.values(result?.failed ?? {});

        if (failures.length > 0) {
            this._toast(`${this._message('translate_failed')} — ${failures[0]}`, true);
        }
    }

    // ---- preview ----------------------------------------------------------

    /**
     * One-way: the preview follows the list, never the reverse. Linking both
     * sounds symmetrical and is not — the panes have unrelated heights.
     */
    focusField(row) {
        if (!row || this._previewHidden()) return;

        const doc = this._previewDocument();
        if (!doc) return;

        const target = doc.querySelector(this._previewSelector(row.dataset.block));
        if (!target) return;

        doc.querySelectorAll('.cb-wb-focus').forEach((el) => el.classList.remove('cb-wb-focus'));
        target.classList.add('cb-wb-focus');
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    /**
     * One block, no iframe reload — so scroll and JS state survive an edit.
     *
     * @see docs/internals/blocks.md#preview-hot-reload-is-opt-in
     */
    async _refreshBlockPreview(blockId) {
        if (this._previewHidden()) return;

        const doc = this._previewDocument();
        if (!doc) return;

        // A tab title has no render route: only a reload shows the tab bar.
        const url = this._url(blockId, 'cbRenderUrl');
        if (!url) {
            this.preview.contentWindow?.location.reload();
            return;
        }

        let payload;
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            payload = await response.json();
        } catch {
            return;
        }

        if (!payload?.hotReload || !payload.html) {
            this.preview.contentWindow.location.reload();
            return;
        }

        const current = doc.querySelector(`[data-cb-block-id="${blockId}"]`);
        if (!current) return;

        const template = doc.createElement('template');
        template.innerHTML = payload.html.trim();
        const replacement = template.content.firstElementChild;

        if (replacement) {
            replacement.classList.add('cb-wb-focus');
            current.replaceWith(replacement);
        }
    }

    togglePreview() {
        const hidden = this.root.classList.toggle('cb-wb--no-preview');

        const toggle = this.root.querySelector('[data-target="previewToggle"]');
        toggle?.setAttribute('aria-pressed', String(!hidden));

        const label = this.root.querySelector('[data-target="previewToggleLabel"]');
        if (label) label.textContent = hidden ? label.dataset.show : label.dataset.hide;

        try {
            window.localStorage.setItem('cb-i18n.preview-hidden', hidden ? '1' : '0');
        } catch {
            // Private browsing: the preference simply does not persist.
        }
    }

    _previewHidden() {
        return this.root.classList.contains('cb-wb--no-preview');
    }

    _previewDocument() {
        try {
            return this.preview?.contentDocument ?? null;
        } catch {
            // Cross-origin: the host resolved the area to another host, so
            // scroll-sync and inline swap are simply unavailable.
            return null;
        }
    }

    /**
     * Only the ring marking the edited block. Chrome is not hidden here —
     * `cb_chrome=0` means the core never renders it in the first place.
     *
     * @see docs/internals/i18n.md#the-preview-pane
     */
    _dressPreview() {
        const doc = this._previewDocument();
        if (!doc) return;

        const style = doc.createElement('style');
        style.textContent = `
            .cb-wb-focus {
                outline: 2px solid #0e7490 !important;
                outline-offset: 3px;
                border-radius: 3px;
                transition: outline-color .2s ease;
            }
        `;
        doc.head?.appendChild(style);
    }

    // ---- list state -------------------------------------------------------

    _applyFilter(button) {
        this.filter = button.dataset.filterValue;

        this.root.querySelectorAll('[data-act="filter"]').forEach((el) => {
            el.classList.toggle('is-active', el === button);
        });

        this.root.querySelectorAll('[data-target="row"]').forEach((row) => {
            const show = this.filter === 'all' || row.dataset.status === this.filter;
            row.hidden = !show;

            // Hiding must remove the row from the tab order too, or "translate
            // the 19 missing fields" still tabs through the other 38.
            row.querySelectorAll('input, textarea, button').forEach((el) => {
                if (show) el.removeAttribute('tabindex');
                else el.setAttribute('tabindex', '-1');
            });
        });

        this.root.querySelectorAll('[data-cb-block]').forEach((block) => {
            block.hidden = !block.querySelector('[data-target="row"]:not([hidden])');
        });
    }

    /** Repaints a block's rows and the page counters from a server response. */
    _applyBlockState(block) {
        if (!block) return;

        for (const field of block.fields ?? []) {
            const row = this.root.querySelector(
                `[data-target="row"][data-block="${block.key ?? block.blockId}"][data-path="${CSS.escape(field.path)}"]`,
            );
            if (!row) continue;

            // A file or link left as the source's is shared, not missing work.
            const sharable = row.dataset.media || this._isLinkRow(row);
            const status = sharable && field.status === 'missing' ? 'shared' : field.status;

            row.classList.remove(
                'cb-wb__row--missing', 'cb-wb__row--translated', 'cb-wb__row--outdated',
                'cb-wb__row--shared', 'is-dirty',
            );
            row.classList.add(`cb-wb__row--${status}`);
            row.dataset.status = status;

            const input = row.querySelector('[data-target="input"]');
            if (this._isLinkRow(row)) this._syncLink(row, field.value ?? '');
            else if (input && document.activeElement !== input) input.value = field.value ?? '';
            if (row.dataset.media) this._paintMedia(row, field.value ?? '');

            const stale = row.querySelector('.cb-wb__stale');
            if (stale) stale.hidden = field.status !== 'outdated';
        }

        this._recount();
        this._toast(this._message('saved'));
    }

    /**
     * From the rows, not a server total, so the bar and the list are the same
     * number by construction.
     */
    _recount() {
        const rows = [...this.root.querySelectorAll('[data-target="row"]')];
        const count = (status) => rows.filter((r) => r.dataset.status === status).length;

        const translated = count('translated');
        const outdated = count('outdated');
        const missing = count('missing');
        // Shared files are rows, not work: the server leaves them out too.
        const total = translated + outdated + missing;
        const percent = total === 0 ? 100 : Math.round((translated / total) * 100);

        this._set('countTranslated', translated);
        this._set('countOutdated', outdated);
        this._set('countMissing', missing);
        this._set('percent', `${percent}%`);

        const fill = this.root.querySelector('[data-target="meterFill"]');
        if (fill) fill.style.width = `${percent}%`;
    }

    _set(target, value) {
        const el = this.root.querySelector(`[data-target="${target}"]`);
        if (el) el.textContent = String(value);
    }

    _markDirty(row) {
        row.classList.add('is-dirty');
    }

    // ---- plumbing ---------------------------------------------------------

    async _post(url, body, failureKey = 'save_failed') {
        // The row's block left the list. Report it like any failed save
        // rather than throwing into an unwatched handler.
        if (!url) {
            this._toast(this._message(failureKey), true);
            return null;
        }

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': this.csrf },
                body: JSON.stringify(body),
            });

            if (!response.ok) {
                this._toast(this._message(failureKey), true);
                return null;
            }

            return await response.json();
        } catch {
            this._toast(this._message(failureKey), true);
            return null;
        }
    }

    _message(key) {
        return this.root.dataset[`i18n${key.replace(/(^|_)([a-z])/g, (_, __, c) => c.toUpperCase())}`] ?? key;
    }

    _toast(text, isError = false) {
        if (!this.toast) return;

        this.toast.textContent = text;
        this.toast.classList.toggle('cb-wb__toast--error', isError);
        this.toast.hidden = false;

        window.clearTimeout(this._toastTimer);
        this._toastTimer = window.setTimeout(() => {
            this.toast.hidden = true;
        }, isError ? 6000 : 1800);
    }

    _restorePreferences() {
        let ratio = PREVIEW_RATIO_DEFAULT;
        try {
            ratio = Number.parseFloat(window.localStorage.getItem(PREVIEW_RATIO_KEY) ?? '') || ratio;
        } catch {
            // Unreadable storage: keep the even split.
        }
        this.setPreviewRatio(ratio);

        let hidden = false;
        try {
            hidden = window.localStorage.getItem('cb-i18n.preview-hidden') === '1';
        } catch {
            hidden = false;
        }

        if (hidden) this.togglePreview();
    }
}

export function start(root = document.querySelector('[data-cb-i18n-workbench]')) {
    return root ? new Workbench(root) : null;
}

if (typeof document !== 'undefined') {
    const boot = () => start();

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
}

export { Workbench };
