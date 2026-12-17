import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';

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
    static targets = ['input', 'chip', 'chipLabel', 'chipHint', 'list', 'clear', 'status'];

    static values = {
        debounce: { type: Number, default: 200 },
    };

    connect() {
        this._items = [];
        this._active = -1;
        this._request = 0;
        this._connected = true;
        this._onRenderStarted = () => this._snapshot();
        this._onRenderFinished = () => this._restore();
        this._component()?.then((component) => {
            if (!this._connected || typeof component?.on !== 'function') return;
            this._live = component;
            component.on('render:started', this._onRenderStarted);
            component.on('render:finished', this._onRenderFinished);
        }).catch(() => {});
    }

    disconnect() {
        this._connected = false;
        this._live?.off?.('render:started', this._onRenderStarted);
        this._live?.off?.('render:finished', this._onRenderFinished);
        this._live = null;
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
        const named = this._t('clearNamed', 'Remove the link to %label%').replace('%label%', item.label ?? '');
        this.clearTarget.setAttribute('aria-label', named);
        this.clearTarget.title = named;
        this._showChip(true);
        this._hide();
        // The input it had is hidden now: focus would fall to the page.
        this.clearTarget.focus();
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
            list.hidden = true;
            this.inputTarget.setAttribute('aria-expanded', 'false');
            this._say(groups === null
                ? this._t('failed', 'Suggestions unavailable')
                : this._t('empty', 'No page found'), true);
            return;
        }

        groups.forEach((group, g) => {
            let parent = list;
            if (groups.length > 1) {
                const wrapper = document.createElement('li');
                wrapper.setAttribute('role', 'group');
                const heading = document.createElement('div');
                heading.className = 'cb-link__group';
                heading.id = `${list.id}-g${g}`;
                heading.textContent = group.label ?? '';
                wrapper.setAttribute('aria-labelledby', heading.id);
                parent = document.createElement('ul');
                parent.className = 'cb-link__group-list';
                parent.setAttribute('role', 'none');
                wrapper.append(heading, parent);
                list.append(wrapper);
            }
            for (const item of group.items ?? []) {
                parent.append(this._option(item, this._items.length));
                this._items.push(item);
            }
        });
        this._show();
        const count = this._items.length;
        this._say(count === 1
            ? this._t('countOne', '1 suggestion')
            : this._t('count', '%count% suggestions').replace('%count%', String(count)), false);
    }

    /** The live region: read out always, shown only for "nothing found". */
    _say(message, visible) {
        if (!this.hasStatusTarget) return;
        this.statusTarget.textContent = message;
        this.statusTarget.classList.toggle('cb-link__status--visible', visible && message !== '');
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
        this._say('', false);
        this._active = -1;
        this.inputTarget.setAttribute('aria-expanded', 'false');
        this.inputTarget.removeAttribute('aria-activedescendant');
    }

    /** The Live component owning this field, resolved on its *root*. */
    _component() {
        const root = this.element.closest('[data-controller~="live"]');
        return root ? getComponent(root) : null;
    }

    /**
     * While the editor is in the field, what they did wins over a re-render:
     * a save answered late would put back the chip, or a value, they changed.
     */
    _snapshot() {
        const focused = document.activeElement;
        if (!(focused instanceof HTMLElement) || !this.element.contains(focused)) {
            this._before = null;
            return;
        }
        const input = this.inputTarget;
        this._before = {
            focus: focused === input ? 'input' : (focused === this.clearTarget ? 'clear' : null),
            value: input.value,
            selection: [input.selectionStart, input.selectionEnd],
            picked: !this.chipTarget.hidden,
            label: this.chipLabelTarget.textContent,
            hint: this.chipHintTarget.textContent,
            broken: this.chipTarget.classList.contains('cb-link__chip--broken'),
            clearLabel: this.clearTarget.getAttribute('aria-label'),
        };
    }

    _restore() {
        const before = this._before;
        this._before = null;
        if (!before) return;

        const input = this.inputTarget;
        this.chipLabelTarget.textContent = before.label;
        this.chipHintTarget.textContent = before.hint;
        this.chipTarget.classList.toggle('cb-link__chip--broken', before.broken);
        if (before.clearLabel !== null) {
            this.clearTarget.setAttribute('aria-label', before.clearLabel);
            this.clearTarget.title = before.clearLabel;
        }
        this._showChip(before.picked);
        const target = before.focus === 'input' ? input
            : (before.focus === 'clear' ? this.clearTarget : null);
        if (target && document.activeElement !== target) target.focus();
        if (input.value !== before.value) {
            input.value = before.value;
            // Live and autosave learn it like typing: the next save sends it.
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (before.focus === 'input' && before.selection[0] !== null) {
            input.setSelectionRange(before.selection[0], before.selection[1]);
        }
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
