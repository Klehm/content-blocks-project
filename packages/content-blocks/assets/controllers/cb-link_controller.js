import { Controller } from '@hotwired/stimulus';

const TOKEN_PREFIX = 'cb-link:';
// What reads as a URL already: no point searching pages for it.
const URL_LIKE = /^(\/|#|\?|[a-z][a-z0-9+.-]*:)/i;

/**
 * A link field: what the editor types is a URL, unless they pick a page from
 * the suggestions, which stores a `cb-link:` reference shown as a chip.
 *
 * @see docs/internals/links.md#the-field
 */
export default class extends Controller {
    static targets = ['input', 'chip', 'chipLabel', 'chipHint', 'list'];

    static values = {
        debounce: { type: Number, default: 200 },
    };

    connect() {
        this._items = [];
        this._active = -1;
        this._request = 0;
    }

    disconnect() {
        clearTimeout(this._timer);
        this._abort?.abort();
    }

    search() {
        clearTimeout(this._timer);
        const query = this.inputTarget.value.trim();
        if (query.startsWith(TOKEN_PREFIX) || URL_LIKE.test(query)) {
            this._hide();
            return;
        }
        this._timer = setTimeout(() => this._fetch(query), this.debounceValue);
    }

    /** On focus, an empty field lists what the providers offer first. */
    open() {
        if (this.inputTarget.value.trim() === '') {
            this._fetch('');
        }
    }

    close() {
        clearTimeout(this._timer);
        this._hide();
    }

    keydown(event) {
        if (this.listTarget.hidden) {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                this._fetch(this.inputTarget.value.trim());
            }
            return;
        }

        switch (event.key) {
            case 'ArrowDown':
            case 'ArrowUp': {
                event.preventDefault();
                if (this._items.length === 0) return;
                const step = event.key === 'ArrowDown' ? 1 : -1;
                const count = this._items.length;
                this._highlight((this._active + step + count) % count);
                break;
            }
            case 'Enter':
                if (this._active < 0) return;
                // Autosave saves on Enter: picking must not save the query.
                event.preventDefault();
                event.stopPropagation();
                this.pick(this._items[this._active]);
                break;
            case 'Escape':
                // The builder closes panels on Escape: this one first.
                event.preventDefault();
                event.stopPropagation();
                this._hide();
                break;
            default:
        }
    }

    /** `{token, label, hint}`, as the suggestions endpoint returns it. */
    pick(item) {
        if (!item || typeof item.token !== 'string') return;

        this._setValue(item.token);
        this.chipLabelTarget.textContent = item.label ?? '';
        this.chipHintTarget.textContent = item.hint ?? '';
        this.chipTarget.classList.remove('cb-link__chip--broken');
        this._showChip(true);
        this._hide();
    }

    clear() {
        this._setValue('');
        this._showChip(false);
        this.inputTarget.focus();
    }

    async _fetch(query) {
        const url = this._url(query);
        if (url === null) return;

        this._abort?.abort();
        this._abort = new AbortController();
        const request = ++this._request;
        let groups;
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: this._abort.signal,
            });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            groups = (await response.json()).groups ?? [];
        } catch (error) {
            if (error?.name === 'AbortError') return;
            groups = null;
        }
        // A slower answer to an older query must not paint over a newer one.
        if (request !== this._request) return;
        if (document.activeElement !== this.inputTarget) return;

        this._render(groups);
    }

    _url(query) {
        const shell = this.element.closest('[data-cb-area-id]');
        const area = shell?.dataset.cbAreaId;
        if (!area) return null;
        const base = this.element.closest('[data-cb-api-base]')?.dataset.cbApiBase
            ?? '/_content-blocks';

        return `${base}/area/${encodeURIComponent(area)}/links?q=${encodeURIComponent(query)}`;
    }

    _render(groups) {
        const list = this.listTarget;
        list.replaceChildren();
        this._items = [];
        this._active = -1;

        if (groups === null || groups.length === 0) {
            const note = document.createElement('li');
            note.className = 'cb-link__note';
            note.setAttribute('role', 'presentation');
            note.textContent = groups === null
                ? this._t('failed', 'Suggestions unavailable')
                : this._t('empty', 'No page found');
            list.append(note);
            this._show();
            return;
        }

        for (const group of groups) {
            if (groups.length > 1) {
                const heading = document.createElement('li');
                heading.className = 'cb-link__group';
                heading.setAttribute('role', 'presentation');
                heading.textContent = group.label ?? '';
                list.append(heading);
            }
            for (const item of group.items ?? []) {
                list.append(this._option(item, this._items.length));
                this._items.push(item);
            }
        }
        this._show();
    }

    _option(item, index) {
        const option = document.createElement('li');
        option.className = 'cb-link__option';
        option.id = `${this.listTarget.id}-${index}`;
        option.setAttribute('role', 'option');
        option.setAttribute('aria-selected', 'false');

        const label = document.createElement('span');
        label.className = 'cb-link__option-label';
        label.textContent = item.label ?? '';
        option.append(label);
        if (item.hint) {
            const hint = document.createElement('span');
            hint.className = 'cb-link__option-hint';
            hint.textContent = item.hint;
            option.append(hint);
        }

        // On mousedown, before the input's blur closes the list.
        option.addEventListener('mousedown', (event) => {
            event.preventDefault();
            this.pick(item);
        });
        option.addEventListener('mousemove', () => this._highlight(index));

        return option;
    }

    _highlight(index) {
        const options = this.listTarget.querySelectorAll('.cb-link__option');
        options.forEach((option, i) => {
            const active = i === index;
            option.classList.toggle('cb-link__option--active', active);
            option.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        this._active = index;
        const active = options[index];
        if (active) {
            this.inputTarget.setAttribute('aria-activedescendant', active.id);
            active.scrollIntoView?.({ block: 'nearest' });
        }
    }

    _show() {
        this.listTarget.hidden = false;
        this.inputTarget.setAttribute('aria-expanded', 'true');
    }

    _hide() {
        this.listTarget.hidden = true;
        this._active = -1;
        this.inputTarget.setAttribute('aria-expanded', 'false');
        this.inputTarget.removeAttribute('aria-activedescendant');
    }

    _showChip(picked) {
        this.chipTarget.hidden = !picked;
        this.inputTarget.hidden = picked;
        this.element.classList.toggle('cb-link--picked', picked);
    }

    /** Live reads a field on `change`: a value set from JS fires neither. */
    _setValue(value) {
        this.inputTarget.value = value;
        this.inputTarget.dispatchEvent(new Event('input', { bubbles: true }));
        this.inputTarget.dispatchEvent(new Event('change', { bubbles: true }));
    }

    _t(key, fallback) {
        const name = `i18nCbLink${key.charAt(0).toUpperCase()}${key.slice(1)}`;

        return this.element.dataset[name] || fallback;
    }
}
