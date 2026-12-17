import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { Workbench, start } from '../workbench.js';

/**
 * Unit tests for the translation workbench module.
 *
 * The workbench is deliberately not a Stimulus controller (see AssetController
 * for why), so it is driven the plain way: build the markup the Twig template
 * emits, hand the root to `new Workbench(...)`, and assert on what it sends
 * and what it repaints. `fetch` is stubbed — the endpoints have their own PHP
 * tests; what matters here is the payload shape, which is where the design's
 * load- bearing distinctions live (`null` vs `""` above all).
 */

const SAVE_DEBOUNCE_MS = 600;

/** One row of the list, matching workbench.html.twig. */
function row({ block = '1', path = 'heading', status = 'missing', value = '', widget = 'input', source = 'Bienvenue' } = {}) {
    const field = widget === 'textarea'
        ? `<textarea data-target="input">${value}</textarea>`
        : `<input type="text" data-target="input" value="${value}">`;

    return `
        <div class="cb-wb__row cb-wb__row--${status}" data-target="row"
             data-status="${status}" data-block="${block}" data-path="${path}">
            <p class="cb-wb__source-text">${source}</p>
            <p class="cb-wb__stale" ${status === 'outdated' ? '' : 'hidden'}></p>
            ${field}
            <button type="button" data-act="translateField"></button>
            <button type="button" data-act="approve"></button>
            <button type="button" data-act="reset"></button>
            <button type="button" data-act="copySource"></button>
        </div>`;
}

/** An image row, matching the template's media_row macro. */
function mediaRow({ block = '2', path = 'src', status = 'shared', value = '', kind = 'image' } = {}) {
    return `
        <div class="cb-wb__row cb-wb__row--${status} cb-wb__row--media" data-target="row"
             data-status="${status}" data-block="${block}" data-path="${path}" data-media="${kind}">
            <div data-target="mediaDrop">
                <img data-target="mediaPreview" ${value ? `src="${value}"` : 'hidden'}>
                <label class="cb-wb__btn cb-wb__media-choose"><span aria-hidden="true">⇪</span>
                    <input type="file" data-target="mediaFile"></label>
            </div>
            <input type="hidden" data-target="input" value="${value}">
            <button type="button" data-act="browse" data-kind="${kind}"></button>
            <button type="button" data-act="reset"></button>
        </div>`;
}

/** A link row, matching the template's link_row macro. */
function linkRow({ block = '3', path = 'url', status = 'shared', value = '', picked = null } = {}) {
    return `
        <div class="cb-wb__row cb-wb__row--${status} cb-wb__row--link" data-target="row"
             data-status="${status}" data-block="${block}" data-path="${path}" data-link>
            <p data-target="linkChip" ${picked ? '' : 'hidden'}>
                <span data-target="linkLabel">${picked?.label ?? ''}</span>
                <span data-target="linkUrl">${picked?.url ?? ''}</span>
                <button type="button" data-act="reset" data-target="linkClear" aria-label="Revenir">×</button>
            </p>
            <input type="text" data-target="input" value="${picked ? '' : value}"
                   ${picked ? `data-link-token="${value}" hidden` : ''}
                   role="combobox" aria-expanded="false" aria-controls="links-${path}">
            <ul id="links-${path}" role="listbox" data-target="linkList" hidden></ul>
            <div role="status" data-target="linkStatus"></div>
            <button type="button" data-act="approve"></button>
        </div>`;
}

/**
 * The endpoint URLs Twig generates per block. They carry a mount prefix here on
 * purpose: the package's routes can be mounted anywhere, and a test that used
 * the default paths would pass just as well against a script that rebuilt them
 * from a hardcoded string — which is the bug these attributes exist to prevent.
 */
const MOUNT = '/admin/translations';

function blockUrls(id) {
    return `data-cb-save-url="${MOUNT}/block/${id}/de"
            data-cb-approve-url="${MOUNT}/block/${id}/de/approve"
            data-cb-translate-url="${MOUNT}/block/${id}/de/translate"
            data-cb-render-url="/_content-blocks/block/${id}/render?locale=de"`;
}

function mount({ rows = [row()], providers = true, publish = { source: '0', locale: '0' }, links = true } = {}) {
    const blocks = new Map();
    for (const markup of rows) {
        const id = /data-block="(\d+)"/.exec(markup)[1];
        blocks.set(id, (blocks.get(id) ?? '') + markup);
    }

    document.body.innerHTML = `
        <div class="cb-wb" data-cb-i18n-workbench
             data-cb-i18n-workbench-area-id-value="7"
             data-cb-i18n-workbench-locale-value="de"
             data-cb-translate-all-url="${MOUNT}/area/7/de/translate"
             data-cb-csrf-token="tok-123"
             data-cb-upload-url="/admin/content-blocks/upload"
             data-cb-publish-url="${MOUNT}/area/7/de/publish"
             data-cb-discard-url="${MOUNT}/area/7/de/discard"
             data-i18n-published="DE publié"
             data-i18n-discard-confirm="Annuler DE ?"
             data-i18n-nothing-to-publish="Rien à publier"
             data-i18n-source-unpublished="Page modifiée"
             data-i18n-publish-failed="Échec publication"
             data-i18n-upload-failed="Envoi impossible"
             data-i18n-media-no-library="Aucune bibliothèque"
             data-i18n-saved="Enregistré"
             data-i18n-save-failed="Échec"
             data-i18n-translating="Traduction…"
             data-i18n-translate-failed="Traduction impossible"
             data-i18n-translate-all-confirm="Sûr ?"
             ${links ? 'data-cb-link-url="/admin/content-blocks/area/7/links"' : ''}
             data-i18n-link-empty="Aucune page"
             data-i18n-link-failed="Indisponible"
             data-i18n-link-count-one="1 suggestion"
             data-i18n-link-count="%count% suggestions"
             data-i18n-link-clear-named="Retirer le lien vers %label%">
            ${providers ? '<input type="hidden" data-target="provider" value="pseudo">' : ''}
            <button data-act="translateAll"></button>
            <div data-target="publish" data-source-pending="${publish.source}" data-locale-pending="${publish.locale}">
                <button data-act="discardLocale" ${publish.locale === '1' && publish.source === '0' ? '' : 'hidden'}></button>
                <button data-act="publishLocale" aria-disabled="${publish.locale === '1' && publish.source === '0' ? 'false' : 'true'}"><span aria-hidden="true">↑</span></button>
            </div>
            <button data-target="previewToggle" data-act="togglePreview" aria-pressed="true"></button>
            <span data-target="previewToggleLabel" data-hide="Masquer" data-show="Afficher">Masquer</span>

            <button data-act="filter" data-filter-value="all" class="is-active"></button>
            <button data-act="filter" data-filter-value="missing"></button>

            <span data-target="meterFill" style="width: 0%"></span>
            <span data-target="countTranslated"></span>
            <span data-target="countOutdated"></span>
            <span data-target="countMissing"></span>
            <span data-target="percent"></span>

            <section data-target="list">
                ${[...blocks].map(([id, inner]) =>
                    `<article data-cb-block="${id}" ${blockUrls(id)}>${inner}</article>`).join('')}
            </section>

            <main data-target="main">
                <aside data-target="previewPane">
                    <div data-target="previewResize" role="separator"></div>
                    <iframe data-target="preview"></iframe>
                </aside>
            </main>
            <div data-target="toast" hidden></div>
        </div>`;

    return document.querySelector('[data-cb-i18n-workbench]');
}

/**
 * A fetch double that records calls and answers with a given JSON body.
 *
 * The render endpoint is answered separately by default: left to fall through,
 * a body with no `hotReload` sends the workbench down its full-frame-reload
 * path, which jsdom cannot perform and reports as an unimplemented navigation.
 */
function stubFetch(body = { block: { blockId: 1, fields: [] } }) {
    const calls = [];
    const answer = (url) => {
        if (typeof body === 'function') return body(url);

        return url.includes('/render')
            ? { hotReload: true, html: '<div data-cb-block-id="1">neu</div>' }
            : body;
    };

    global.fetch = vi.fn((url, options = {}) => {
        calls.push({ url, options, body: options.body ? JSON.parse(options.body) : null });

        return Promise.resolve({ ok: true, json: () => Promise.resolve(answer(url)) });
    });

    return calls;
}

/** Lets the debounce fire and the awaited fetch chain settle. */
async function settle() {
    await vi.advanceTimersByTimeAsync(SAVE_DEBOUNCE_MS + 10);
    await vi.advanceTimersByTimeAsync(0);
}

function type(root, value, index = 0) {
    const input = root.querySelectorAll('[data-target="input"]')[index];
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));

    return input;
}

beforeEach(() => {
    vi.useFakeTimers();
    window.localStorage.clear();

    // jsdom ships no `CSS` global; every browser the workbench runs in has had
    // CSS.escape for a decade. Field paths carry `[]` and `.`, so escaping them
    // before they go into a selector is not optional — this shim is only here
    // so the assertion below is about the workbench, not about jsdom.
    if (typeof globalThis.CSS === 'undefined') {
        globalThis.CSS = { escape: (value) => String(value).replace(/[^a-zA-Z0-9_-]/g, (c) => `\\${c}`) };
    }
});

afterEach(() => {
    vi.useRealTimers();
    vi.restoreAllMocks();
    delete global.fetch;
});

describe('saving', () => {
    it('batches a block\'s fields into one debounced request', async () => {
        // A translator tabbing through the four fields of a card must produce
        // one request, not four — the endpoint takes a batch for this reason.
        const root = mount({
            rows: [
                row({ block: '1', path: 'heading' }),
                row({ block: '1', path: 'body', widget: 'textarea' }),
            ],
        });
        const calls = stubFetch();
        new Workbench(root);

        type(root, 'Willkommen', 0);
        type(root, 'Wir liefern weltweit.', 1);
        await settle();

        const saves = calls.filter((c) => c.options.method === 'POST');
        expect(saves).toHaveLength(1);
        expect(saves[0].url).toBe(`${MOUNT}/block/1/de`);
        expect(saves[0].body.values).toEqual({
            heading: 'Willkommen',
            body: 'Wir liefern weltweit.',
        });
        expect(saves[0].options.headers['X-CSRF-Token']).toBe('tok-123');
    });

    it('keeps separate blocks in separate requests', async () => {
        const root = mount({
            rows: [row({ block: '1', path: 'heading' }), row({ block: '2', path: 'heading' })],
        });
        const calls = stubFetch();
        new Workbench(root);

        type(root, 'Eins', 0);
        type(root, 'Zwei', 1);
        await settle();

        const saves = calls.filter((c) => c.options.method === 'POST');
        expect(saves.map((c) => c.url)).toEqual([
            `${MOUNT}/block/1/de`,
            `${MOUNT}/block/2/de`,
        ]);
    });

    /**
     * The distinction the whole storage design rests on: `""` is a deliberate
     * blank ("this card has no subtitle in German"), `null` removes the
     * translation so the source shows through. Collapsing them would make the
     * first impossible to express.
     */
    it('reset sends null, not an empty string, and does not wait for the debounce', async () => {
        const root = mount({ rows: [row({ value: 'Willkommen', status: 'translated' })] });
        const calls = stubFetch();
        new Workbench(root);

        root.querySelector('[data-act="reset"]').click();
        await vi.advanceTimersByTimeAsync(0);

        const saves = calls.filter((c) => c.options.method === 'POST');
        expect(saves).toHaveLength(1);
        expect(saves[0].body.values).toEqual({ heading: null });
        expect(root.querySelector('[data-target="input"]').value).toBe('');
    });

    it('the arrow copies the source over the translation and saves it like typing', async () => {
        // Escaped as Twig prints it: rich text copies as its markup.
        const root = mount({ rows: [row({ value: 'Alt', status: 'translated', widget: 'textarea', source: 'Ligne 1\n&lt;b&gt;gras&lt;/b&gt; &amp; co' })] });
        const calls = stubFetch();
        new Workbench(root);

        root.querySelector('[data-act="copySource"]').click();
        expect(root.querySelector('[data-target="input"]').value).toBe('Ligne 1\n<b>gras</b> & co');
        await settle();

        const saves = calls.filter((c) => c.options.method === 'POST');
        expect(saves).toHaveLength(1);
        expect(saves[0].body.values).toEqual({ heading: 'Ligne 1\n<b>gras</b> & co' });
    });

    it('a typed value that is emptied is stored as a blank, not as a removal', async () => {
        const root = mount({ rows: [row({ value: 'Willkommen', status: 'translated' })] });
        const calls = stubFetch();
        new Workbench(root);

        type(root, '');
        await settle();

        expect(calls.filter((c) => c.options.method === 'POST')[0].body.values).toEqual({ heading: '' });
    });

    /**
     * A pending debounce must not be lost to a navigation: the edit is already
     * on screen and the editor considers it saved. `keepalive` is what lets the
     * request outlive the page.
     */
    it('flushes pending edits on unload with keepalive', async () => {
        const root = mount();
        const calls = stubFetch();
        new Workbench(root);

        type(root, 'Willkommen');
        window.dispatchEvent(new Event('beforeunload'));

        const saves = calls.filter((c) => c.options.method === 'POST');
        expect(saves).toHaveLength(1);
        expect(saves[0].options.keepalive).toBe(true);
        expect(saves[0].body.values).toEqual({ heading: 'Willkommen' });
    });

    it('reports a failed save and leaves the row alone', async () => {
        const root = mount();
        global.fetch = vi.fn(() => Promise.resolve({ ok: false, json: () => Promise.resolve({}) }));
        new Workbench(root);

        type(root, 'Willkommen');
        await settle();

        const toast = root.querySelector('[data-target="toast"]');
        expect(toast.hidden).toBe(false);
        expect(toast.textContent).toBe('Échec');
        expect(toast.classList.contains('cb-wb__toast--error')).toBe(true);
        // Still missing: nothing was confirmed, so nothing is repainted.
        expect(root.querySelector('[data-target="row"]').dataset.status).toBe('missing');
    });

    it('survives a network error the same way', async () => {
        const root = mount();
        global.fetch = vi.fn(() => Promise.reject(new Error('offline')));
        new Workbench(root);

        type(root, 'Willkommen');
        await settle();

        expect(root.querySelector('[data-target="toast"]').textContent).toBe('Échec');
    });
});

describe('repainting from the server response', () => {
    it('applies the returned status and recounts the page from the rows', async () => {
        const root = mount({
            rows: [
                row({ block: '1', path: 'heading' }),
                row({ block: '1', path: 'body' }),
            ],
        });
        stubFetch({
            block: {
                blockId: 1,
                fields: [
                    { path: 'heading', status: 'translated', value: 'Willkommen' },
                    { path: 'body', status: 'outdated', value: 'Alt' },
                ],
            },
        });
        new Workbench(root);

        type(root, 'Willkommen');
        await settle();

        const [heading, body] = root.querySelectorAll('[data-target="row"]');
        expect(heading.dataset.status).toBe('translated');
        expect(heading.classList.contains('cb-wb__row--translated')).toBe(true);
        expect(heading.classList.contains('is-dirty')).toBe(false);

        expect(body.dataset.status).toBe('outdated');
        // The staleness note is the only thing that tells a reviewer *why* a
        // filled-in row still needs attention.
        expect(body.querySelector('.cb-wb__stale').hidden).toBe(false);

        // Counters come from the rows, so the bar and the list cannot disagree.
        expect(root.querySelector('[data-target="countTranslated"]').textContent).toBe('1');
        expect(root.querySelector('[data-target="countOutdated"]').textContent).toBe('1');
        expect(root.querySelector('[data-target="countMissing"]').textContent).toBe('0');
        expect(root.querySelector('[data-target="percent"]').textContent).toBe('50%');
        expect(root.querySelector('[data-target="meterFill"]').style.width).toBe('50%');
    });

    /**
     * A response landing while the translator is still typing must not yank the
     * text out from under them — the debounce means a save is always in flight
     * behind the cursor.
     */
    it('does not overwrite the field the editor is focused in', async () => {
        const root = mount();
        stubFetch({
            block: { blockId: 1, fields: [{ path: 'heading', status: 'translated', value: 'Server-Wert' }] },
        });
        new Workbench(root);

        const input = type(root, 'Willkommen');
        input.focus();
        await settle();

        expect(input.value).toBe('Willkommen');
    });

    it('approve re-stamps the row without sending a value', async () => {
        const root = mount({ rows: [row({ status: 'outdated', value: 'Alt' })] });
        const calls = stubFetch({
            block: { blockId: 1, fields: [{ path: 'heading', status: 'translated', value: 'Alt' }] },
        });
        new Workbench(root);

        root.querySelector('[data-act="approve"]').click();
        await vi.advanceTimersByTimeAsync(0);

        expect(calls[0].url).toBe(`${MOUNT}/block/1/de/approve`);
        expect(calls[0].body).toEqual({ paths: ['heading'] });
        expect(root.querySelector('[data-target="row"]').dataset.status).toBe('translated');
        expect(root.querySelector('.cb-wb__stale').hidden).toBe(true);
    });
});

describe('machine translation', () => {
    it('translates one field through the selected provider', async () => {
        const root = mount({ rows: [row({ path: 'heading' })] });
        const calls = stubFetch({
            block: { blockId: 1, fields: [{ path: 'heading', status: 'translated', value: 'Willkommen' }] },
            result: { failed: {} },
        });
        new Workbench(root);

        root.querySelector('[data-act="translateField"]').click();
        await vi.advanceTimersByTimeAsync(0);

        expect(calls[0].url).toBe(`${MOUNT}/block/1/de/translate`);
        expect(calls[0].body).toEqual({ paths: ['heading'], provider: 'pseudo' });
        expect(root.querySelector('[data-target="row"]').dataset.status).toBe('translated');
    });

    /**
     * A provider can fail per field while the request itself succeeds (quota,
     * unsupported pair). Reporting it is what separates "nothing happened" from
     * "the engine said no".
     */
    it('surfaces a per-field provider failure', async () => {
        const root = mount();
        stubFetch({
            block: { blockId: 1, fields: [] },
            result: { failed: { heading: 'quota exceeded' } },
        });
        new Workbench(root);

        root.querySelector('[data-act="translateField"]').click();
        await vi.advanceTimersByTimeAsync(0);

        const toast = root.querySelector('[data-target="toast"]');
        expect(toast.textContent).toBe('Traduction impossible — quota exceeded');
        expect(toast.classList.contains('cb-wb__toast--error')).toBe(true);
    });

    it('asks before translating the whole page, and does nothing if refused', async () => {
        const root = mount();
        const calls = stubFetch();
        vi.spyOn(window, 'confirm').mockReturnValue(false);
        new Workbench(root);

        root.querySelector('[data-act="translateAll"]').click();
        await vi.advanceTimersByTimeAsync(0);

        expect(window.confirm).toHaveBeenCalledWith('Sûr ?');
        expect(calls).toHaveLength(0);
    });

    // A page run outlasts any toast: the button itself says it is running.
    it('marks the page button busy while the run is pending', async () => {
        const root = mount();
        let answer;
        global.fetch = vi.fn(() => new Promise((resolve) => { answer = resolve; }));
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        new Workbench(root);

        const button = root.querySelector('[data-act="translateAll"]');
        button.click();
        await vi.advanceTimersByTimeAsync(0);

        expect(button.disabled).toBe(true);
        expect(button.getAttribute('aria-busy')).toBe('true');
        expect(button.classList.contains('is-busy')).toBe(true);

        // A second click while busy sends nothing more.
        button.disabled = false;
        button.click();
        await vi.advanceTimersByTimeAsync(0);
        expect(global.fetch).toHaveBeenCalledTimes(1);

        answer({ ok: false, json: () => Promise.resolve({}) });
        await vi.advanceTimersByTimeAsync(0);

        expect(button.disabled).toBe(false);
        expect(button.getAttribute('aria-busy')).toBe('false');
        expect(root.querySelector('[data-target="toast"]').textContent).toBe('Traduction impossible');
    });

    it('marks a field button busy while its translation is pending', async () => {
        const root = mount();
        let answer;
        global.fetch = vi.fn(() => new Promise((resolve) => { answer = resolve; }));
        new Workbench(root);

        const button = root.querySelector('[data-act="translateField"]');
        button.click();
        await vi.advanceTimersByTimeAsync(0);
        expect(button.classList.contains('is-busy')).toBe(true);

        answer({ ok: false, json: () => Promise.resolve({}) });
        await vi.advanceTimersByTimeAsync(0);
        expect(button.classList.contains('is-busy')).toBe(false);
    });
});

describe('localized media', () => {
    function file() {
        return new File(['x'], 'de.jpg', { type: 'image/jpeg' });
    }

    /** Upload answers with a path, save answers with the row now stored. */
    function stubUpload({ ok = true } = {}) {
        const calls = [];
        global.fetch = vi.fn((url, options = {}) => {
            calls.push({ url, options });
            if (url.endsWith('/upload')) {
                return Promise.resolve({
                    ok,
                    json: () => Promise.resolve(ok ? { url: '/uploads/de.jpg' } : { error: 'File type "x" is not allowed' }),
                });
            }
            const body = url.includes('/render')
                ? { hotReload: true, html: '<div data-cb-block-id="2">neu</div>' }
                : { block: { blockId: 2, fields: [{ path: 'src', status: 'translated', value: '/uploads/de.jpg' }] } };

            return Promise.resolve({ ok: true, json: () => Promise.resolve(body) });
        });

        return calls;
    }

    function pick(root, picked) {
        const input = root.querySelector('[data-target="mediaFile"]');
        Object.defineProperty(input, 'files', { value: [picked], configurable: true });
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    it('uploads a picked file for the area, then saves its path at once', async () => {
        const root = mount({ rows: [row(), mediaRow()] });
        const calls = stubUpload();
        new Workbench(root);

        pick(root, file());
        await vi.advanceTimersByTimeAsync(0);
        await vi.advanceTimersByTimeAsync(0);

        const [upload, save] = calls;
        expect(upload.url).toBe('/admin/content-blocks/upload');
        expect(upload.options.headers['X-CSRF-Token']).toBe('tok-123');
        expect(upload.options.body.get('area')).toBe('7');
        expect(upload.options.body.get('file').name).toBe('de.jpg');

        // No debounce: the file is already on the server.
        expect(save.url).toBe(`${MOUNT}/block/2/de`);
        expect(JSON.parse(save.options.body)).toEqual({ values: { src: '/uploads/de.jpg' } });

        const media = root.querySelector('[data-media]');
        expect(media.dataset.status).toBe('translated');
        expect(media.querySelector('[data-target="mediaPreview"]').getAttribute('src')).toBe('/uploads/de.jpg');
        expect(media.querySelector('[data-target="mediaPreview"]').hidden).toBe(false);
    });

    it('says why an upload was refused, and saves nothing', async () => {
        const root = mount({ rows: [mediaRow()] });
        const calls = stubUpload({ ok: false });
        new Workbench(root);

        pick(root, file());
        await vi.advanceTimersByTimeAsync(0);

        expect(calls).toHaveLength(1);
        const toast = root.querySelector('[data-target="toast"]');
        expect(toast.textContent).toBe('Envoi impossible — File type "x" is not allowed');
        expect(toast.classList.contains('cb-wb__toast--error')).toBe(true);
        expect(root.querySelector('.cb-wb__media-choose').classList.contains('is-busy')).toBe(false);
    });

    it('takes a file dropped on the zone, and only a file', async () => {
        const root = mount({ rows: [mediaRow()] });
        const calls = stubUpload();
        new Workbench(root);
        const zone = root.querySelector('[data-target="mediaDrop"]');

        const drop = (types, files) => {
            const event = new Event('drop', { bubbles: true, cancelable: true });
            event.dataTransfer = { types, files };
            zone.dispatchEvent(event);
            return event;
        };

        expect(drop(['text/uri-list'], []).defaultPrevented).toBe(false);
        expect(drop(['Files'], [file()]).defaultPrevented).toBe(true);
        await vi.advanceTimersByTimeAsync(0);

        expect(calls[0].url).toBe('/admin/content-blocks/upload');
    });

    // Back to the source's file: a blank preview, and out of the count.
    function claimBrowse(item) {
        const seen = [];
        document.addEventListener('cb:media:browse', (event) => {
            event.preventDefault();
            seen.push(event.detail);
            if (item) event.detail.pick(item);
        }, { once: true });

        return seen;
    }

    it('asks a media library for a file of the row\'s kind', () => {
        const root = mount({ rows: [mediaRow({ kind: 'video', value: '/uploads/de.mp4' })] });
        stubUpload();
        new Workbench(root);
        const seen = claimBrowse();

        root.querySelector('[data-act="browse"]').click();

        expect(seen).toHaveLength(1);
        expect(seen[0]).toMatchObject({ kind: 'video', value: '/uploads/de.mp4' });
    });

    it('saves the picked path at once, uploads nothing, and ignores the alt', async () => {
        const root = mount({ rows: [row({ path: 'alt' }), mediaRow()] });
        const calls = stubUpload();
        new Workbench(root);
        claimBrowse({ path: '/uploads/de.jpg', alt: 'Notre logo' });

        root.querySelector('[data-act="browse"]').click();
        await vi.advanceTimersByTimeAsync(0);

        expect(calls.some((call) => call.url.endsWith('/upload'))).toBe(false);
        const save = calls.find((call) => call.url === `${MOUNT}/block/2/de`);
        // The library's alt is in one language, not necessarily this one.
        expect(JSON.parse(save.options.body)).toEqual({ values: { src: '/uploads/de.jpg' } });
        expect(root.querySelector('[data-path="alt"] [data-target="input"]').value).toBe('');
    });

    it('says so when no library answers', () => {
        const root = mount({ rows: [mediaRow()] });
        const calls = stubUpload();
        new Workbench(root);

        root.querySelector('[data-act="browse"]').click();

        expect(calls).toHaveLength(0);
        const toast = root.querySelector('[data-target="toast"]');
        expect(toast.textContent).toBe('Aucune bibliothèque');
        expect(toast.classList.contains('cb-wb__toast--error')).toBe(true);
    });

    it('reset makes the row shared again and leaves it out of progress', async () => {
        const root = mount({ rows: [row({ status: 'translated' }), mediaRow({ status: 'translated', value: '/uploads/de.jpg' })] });
        const calls = stubFetch({ block: { blockId: 2, fields: [{ path: 'src', status: 'missing', value: null }] } });
        new Workbench(root);

        root.querySelector('[data-media] [data-act="reset"]').click();
        await settle();

        expect(calls[0].body).toEqual({ values: { src: null } });
        const media = root.querySelector('[data-media]');
        expect(media.dataset.status).toBe('shared');
        expect(media.classList.contains('cb-wb__row--shared')).toBe(true);
        expect(media.querySelector('[data-target="mediaPreview"]').hidden).toBe(true);
        expect(root.querySelector('[data-target="percent"]').textContent).toBe('100%');
        expect(root.querySelector('[data-target="countMissing"]').textContent).toBe('0');
    });
});

describe('publishing one language', () => {
    const publishButton = (root) => root.querySelector('[data-act="publishLocale"]');
    const isOff = (root) => publishButton(root).getAttribute('aria-disabled') === 'true';

    // A save is what makes a language publishable, and the server says so.
    it('a save that leaves a draft turns the button on', async () => {
        const root = mount();
        stubFetch({ block: { blockId: 1, fields: [] }, localePending: true });
        new Workbench(root);
        expect(isOff(root)).toBe(true);

        type(root, 'Willkommen');
        await settle();

        expect(isOff(root)).toBe(false);
        expect(publishButton(root).hasAttribute('title')).toBe(false);
        expect(root.querySelector('[data-act="discardLocale"]').hidden).toBe(false);
    });

    it('saves what is still typed, then publishes the language', async () => {
        const root = mount({ publish: { source: '0', locale: '1' } });
        const calls = [];
        global.fetch = vi.fn((url, options = {}) => {
            calls.push(url);
            let body = { block: { blockId: 1, fields: [] }, localePending: true };
            if (url.endsWith('/publish')) body = { pending: false };
            if (url.includes('/render')) body = { hotReload: true, html: '<div data-cb-block-id="1"></div>' };
            return Promise.resolve({ ok: true, json: () => Promise.resolve(body) });
        });
        new Workbench(root);

        type(root, 'Willkommen');
        publishButton(root).click();
        await vi.advanceTimersByTimeAsync(0);
        await vi.advanceTimersByTimeAsync(0);

        expect(calls[0]).toBe(`${MOUNT}/block/1/de`);
        expect(calls).toContain(`${MOUNT}/area/7/de/publish`);
        expect(isOff(root)).toBe(true);
        expect(publishButton(root).title).toBe('Rien à publier');
        expect(root.querySelector('[data-target="toast"]').textContent).toBe('DE publié');
    });

    // An editor saved a draft in the builder meanwhile: say so, and hold off.
    it('a page draft in the way blocks the button and says why', async () => {
        const root = mount({ publish: { source: '0', locale: '1' } });
        global.fetch = vi.fn(() => Promise.resolve({
            ok: false,
            status: 409,
            json: () => Promise.resolve({ error: 'source_unpublished' }),
        }));
        new Workbench(root);

        publishButton(root).click();
        await vi.advanceTimersByTimeAsync(0);

        const group = root.querySelector('[data-target="publish"]');
        expect(group.classList.contains('is-blocked')).toBe(true);
        expect(isOff(root)).toBe(true);
        expect(publishButton(root).title).toBe('Page modifiée');
        expect(root.querySelector('[data-target="toast"]').textContent).toBe('Page modifiée');
    });

    // Off but hoverable: the click has to be ignored by the script itself.
    it('a click on the button while it is off sends nothing', async () => {
        const root = mount();
        const calls = stubFetch();
        new Workbench(root);

        publishButton(root).click();
        await vi.advanceTimersByTimeAsync(0);

        expect(calls).toHaveLength(0);
    });

    it('asks before discarding, and sends nothing if refused', async () => {
        const root = mount({ publish: { source: '0', locale: '1' } });
        const calls = stubFetch();
        vi.spyOn(window, 'confirm').mockReturnValue(false);
        new Workbench(root);

        root.querySelector('[data-act="discardLocale"]').click();
        await vi.advanceTimersByTimeAsync(0);

        expect(window.confirm).toHaveBeenCalledWith('Annuler DE ?');
        expect(calls).toHaveLength(0);
    });
});

describe('the list', () => {
    /**
     * Hiding a row must take it out of the tab order too, or "translate the
     * missing fields" still tabs through all the others.
     */
    it('filtering hides rows and removes them from the tab order', () => {
        const root = mount({
            rows: [
                row({ block: '1', path: 'heading', status: 'translated' }),
                row({ block: '2', path: 'body', status: 'missing' }),
            ],
        });
        stubFetch();
        new Workbench(root);

        root.querySelector('[data-act="filter"][data-filter-value="missing"]').click();

        const [translated, missing] = root.querySelectorAll('[data-target="row"]');
        expect(translated.hidden).toBe(true);
        expect(translated.querySelector('[data-target="input"]').getAttribute('tabindex')).toBe('-1');
        expect(missing.hidden).toBe(false);
        expect(missing.querySelector('[data-target="input"]').hasAttribute('tabindex')).toBe(false);

        // A block whose every row is filtered out goes with them, rather than
        // leaving a bare heading behind.
        const [blockOne, blockTwo] = root.querySelectorAll('[data-cb-block]');
        expect(blockOne.hidden).toBe(true);
        expect(blockTwo.hidden).toBe(false);

        root.querySelector('[data-act="filter"][data-filter-value="all"]').click();
        expect(translated.hidden).toBe(false);
        expect(blockOne.hidden).toBe(false);
    });
});

/**
 * Not covered here: the `hotReload: false` fallback, where the whole frame
 * reloads. jsdom marks `location.reload` unforgeable, so it can be neither
 * performed nor spied on — the branch is exercised by the e2e suite instead.
 */
describe('resizing the preview', () => {
    /** jsdom lays nothing out: give the main area a 2000px box at x=0. */
    function sized(root) {
        root.querySelector('[data-target="main"]').getBoundingClientRect = () => ({ left: 0, right: 2000, width: 2000 });

        return root;
    }

    function pointer(type, clientX) {
        const event = new MouseEvent(type, { bubbles: true, clientX });
        Object.defineProperty(event, 'pointerId', { value: 1 });

        return event;
    }

    it('starts as an even split', () => {
        stubFetch();
        const root = sized(mount());
        new Workbench(root);

        expect(root.querySelector('[data-target="previewPane"]').style.flexBasis).toBe('50%');
    });

    it('follows the pointer and keeps the width for the next visit', () => {
        stubFetch();
        const root = sized(mount());
        new Workbench(root);
        const handle = root.querySelector('[data-target="previewResize"]');

        handle.dispatchEvent(pointer('pointerdown', 1000));
        expect(root.classList.contains('cb-wb--resizing')).toBe(true);
        handle.dispatchEvent(pointer('pointermove', 600));
        handle.dispatchEvent(pointer('pointerup', 600));

        const pane = root.querySelector('[data-target="previewPane"]');
        expect(pane.style.flexBasis).toBe('70%');
        expect(handle.getAttribute('aria-valuenow')).toBe('70');
        expect(root.classList.contains('cb-wb--resizing')).toBe(false);

        const again = sized(mount());
        new Workbench(again);
        expect(again.querySelector('[data-target="previewPane"]').style.flexBasis).toBe('70%');
    });

    it('a pointer move without a press does nothing', () => {
        stubFetch();
        const root = sized(mount());
        new Workbench(root);

        root.querySelector('[data-target="previewResize"]').dispatchEvent(pointer('pointermove', 100));

        expect(root.querySelector('[data-target="previewPane"]').style.flexBasis).toBe('50%');
    });

    it('never squeezes either pane below its minimum width', () => {
        stubFetch();
        const root = sized(mount());
        const workbench = new Workbench(root);
        const pane = root.querySelector('[data-target="previewPane"]');

        workbench.setPreviewRatio(0.95);
        expect(pane.style.flexBasis).toBe('84%');
        workbench.setPreviewRatio(0.01);
        expect(pane.style.flexBasis).toBe('16%');
    });

    it('arrow keys step it, left growing the preview; double-click resets', () => {
        stubFetch();
        const root = sized(mount());
        new Workbench(root);
        const handle = root.querySelector('[data-target="previewResize"]');
        const pane = root.querySelector('[data-target="previewPane"]');

        handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true }));
        expect(pane.style.flexBasis).toBe('52%');
        handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
        handle.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }));
        expect(pane.style.flexBasis).toBe('48%');

        handle.dispatchEvent(new MouseEvent('dblclick', { bubbles: true }));
        expect(pane.style.flexBasis).toBe('50%');
        expect(window.localStorage.getItem('cb-i18n.preview-ratio')).toBe('0.5');
    });
});

describe('the preview pane', () => {
    it('re-renders exactly one block, in the locale being translated', async () => {
        const root = mount();
        const calls = stubFetch((url) => (url.includes('/render')
            ? { hotReload: true, html: '<div data-cb-block-id="1">neu</div>' }
            : { block: { blockId: 1, fields: [] } }));
        const workbench = new Workbench(root);

        const doc = workbench.preview.contentDocument;
        doc.body.innerHTML = '<div data-cb-block-id="1">alt</div>';

        type(root, 'Willkommen');
        await settle();

        const render = calls.find((c) => c.url.includes('/render'));
        expect(render.url).toBe('/_content-blocks/block/1/render?locale=de');
        expect(doc.querySelector('[data-cb-block-id="1"]').textContent).toBe('neu');
        // The frame itself is never reloaded, so scroll position and any JS
        // state in the preview survive the edit.
        expect(doc.querySelector('[data-cb-block-id="1"]').classList.contains('cb-wb-focus')).toBe(true);
    });

    it('does not fetch a preview it is not showing', async () => {
        const root = mount();
        const calls = stubFetch();
        new Workbench(root);

        root.querySelector('[data-act="togglePreview"]').click();
        type(root, 'Willkommen');
        await settle();

        expect(calls.some((c) => c.url.includes('/render'))).toBe(false);
    });

    it('remembers a hidden preview across page loads', () => {
        stubFetch();
        const first = mount();
        new Workbench(first);

        first.querySelector('[data-act="togglePreview"]').click();
        expect(first.classList.contains('cb-wb--no-preview')).toBe(true);
        expect(first.querySelector('[data-target="previewToggle"]').getAttribute('aria-pressed')).toBe('false');
        expect(first.querySelector('[data-target="previewToggleLabel"]').textContent).toBe('Afficher');

        const second = mount();
        new Workbench(second);
        expect(second.classList.contains('cb-wb--no-preview')).toBe(true);
    });

    it('focusing a field highlights its block in the preview', () => {
        const root = mount();
        stubFetch();
        const workbench = new Workbench(root);

        const doc = workbench.preview.contentDocument;
        doc.body.innerHTML = '<div data-cb-block-id="1">alt</div>';
        const target = doc.querySelector('[data-cb-block-id="1"]');
        target.scrollIntoView = vi.fn();

        root.querySelector('[data-target="input"]').dispatchEvent(new Event('focusin', { bubbles: true }));

        expect(target.classList.contains('cb-wb-focus')).toBe(true);
        expect(target.scrollIntoView).toHaveBeenCalled();
    });
});

describe('booting', () => {
    it('start() returns null when the page carries no workbench', () => {
        document.body.innerHTML = '<p>some other page</p>';

        expect(start()).toBe(null);
    });

    it('start() picks up the root by its data attribute', () => {
        stubFetch();
        mount();

        expect(start()).toBeInstanceOf(Workbench);
    });
});

describe('a tab title entry', () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => vi.useRealTimers());

    /** A column article as the template renders one: no render route. */
    function mountWithTab() {
        const root = mount();
        root.querySelector('[data-target="list"]').insertAdjacentHTML('afterbegin', `
            <article data-cb-block="column-10"
                     data-cb-save-url="${MOUNT}/column/10/de"
                     data-cb-approve-url="${MOUNT}/column/10/de/approve"
                     data-cb-translate-url="${MOUNT}/column/10/de/translate"
                     data-cb-preview-selector='[data-cb-section-id="5"]'>
                ${row({ block: 'column-10', path: 'label' })}
            </article>`);

        return root;
    }

    it('saves to its column route and repaints by its key', async () => {
        const root = mountWithTab();
        const calls = stubFetch({
            block: { kind: 'column', key: 'column-10', columnId: 10, fields: [{ path: 'label', status: 'translated', value: 'Details' }] },
        });
        const workbench = new Workbench(root);
        const reload = vi.fn();
        workbench.preview = { contentDocument: document.implementation.createHTMLDocument(), contentWindow: { location: { reload } } };

        type(root, 'Details', 0);
        await settle();

        expect(calls[0].url).toBe(`${MOUNT}/column/10/de`);
        expect(calls[0].body).toEqual({ values: { label: 'Details' } });
        const tabRow = root.querySelector('[data-block="column-10"]');
        expect(tabRow.dataset.status).toBe('translated');
        // No render route: the tab bar only shows through a page reload.
        expect(calls.some((c) => c.url.includes('/render'))).toBe(false);
        expect(reload).toHaveBeenCalledTimes(1);
    });

    it('focusing it highlights its section in the preview', () => {
        const root = mountWithTab();
        stubFetch();
        const workbench = new Workbench(root);

        const doc = workbench.preview.contentDocument;
        doc.body.innerHTML = '<section data-cb-section-id="5">tabs</section>';
        const target = doc.querySelector('[data-cb-section-id="5"]');
        target.scrollIntoView = vi.fn();

        root.querySelector('[data-block="column-10"] [data-target="input"]')
            .dispatchEvent(new Event('focusin', { bubbles: true }));

        expect(target.classList.contains('cb-wb-focus')).toBe(true);
    });
});

describe('link fields', () => {
    const GROUPS = [
        { key: 'page', label: 'Pages', items: [
            { token: 'cb-link:page:4', label: 'Über uns', hint: '/de/about' },
            { token: 'cb-link:page:9', label: 'Team', hint: '/de/team' },
        ] },
        { key: 'area', label: 'Zonen', items: [{ token: 'cb-link:area:3', label: '#3', hint: '/page/3' }] },
    ];

    /** Suggestions on the links route, the saved row everywhere else. */
    function stubLinks({ groups = GROUPS, saved = null } = {}) {
        const calls = [];
        global.fetch = vi.fn((url, options = {}) => {
            calls.push({ url, body: options.body ? JSON.parse(options.body) : null });
            let body = { block: { blockId: 3, fields: saved ? [saved] : [] } };
            if (url.includes('/links?q=')) body = { groups };
            if (url.includes('/render')) body = { hotReload: true, html: '<div data-cb-block-id="3"></div>' };

            return Promise.resolve({ ok: true, json: () => Promise.resolve(body) });
        });

        return calls;
    }

    async function search(root, query) {
        const input = root.querySelector('[data-link] [data-target="input"]');
        input.focus();
        await vi.advanceTimersByTimeAsync(0);
        input.value = query;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        await vi.advanceTimersByTimeAsync(250);
        await vi.advanceTimersByTimeAsync(0);

        return input;
    }

    const key = (input, name) => input.dispatchEvent(new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true }));

    it('searches the host\'s pages, grouped, and says how many', async () => {
        const root = mount({ rows: [row(), linkRow()] });
        const calls = stubLinks();
        new Workbench(root);

        await search(root, 'ub');

        expect(calls.map((c) => c.url)).toContain('/admin/content-blocks/area/7/links?q=ub');
        const list = root.querySelector('[data-target="linkList"]');
        expect(list.hidden).toBe(false);
        const groups = [...list.children];
        expect(groups.map((g) => g.getAttribute('role'))).toEqual(['group', 'group']);
        expect(document.getElementById(groups[0].getAttribute('aria-labelledby')).textContent).toBe('Pages');
        expect(list.querySelectorAll('[role="option"]')).toHaveLength(3);
        const status = root.querySelector('[data-target="linkStatus"]');
        expect(status.textContent).toBe('3 suggestions');
        expect(status.classList.contains('is-visible')).toBe(false);
    });

    it('picks from the keyboard, saves the reference at once and focuses ×', async () => {
        const root = mount({ rows: [row(), linkRow()] });
        const calls = stubLinks({ saved: { path: 'url', status: 'translated', value: 'cb-link:page:9' } });
        new Workbench(root);

        const input = await search(root, 'te');
        key(input, 'ArrowDown');
        key(input, 'ArrowDown');
        expect(input.getAttribute('aria-activedescendant')).toMatch(/-o1$/);
        key(input, 'Enter');
        await vi.advanceTimersByTimeAsync(0);
        await vi.advanceTimersByTimeAsync(0);

        const save = calls.find((c) => c.url === `${MOUNT}/block/3/de`);
        expect(save.body).toEqual({ values: { url: 'cb-link:page:9' } });
        const linkRowEl = root.querySelector('[data-link]');
        expect(linkRowEl.querySelector('[data-target="linkChip"]').hidden).toBe(false);
        expect(linkRowEl.querySelector('[data-target="linkLabel"]').textContent).toBe('Team');
        expect(input.hidden).toBe(true);
        expect(input.value).toBe('');
        const clear = linkRowEl.querySelector('[data-target="linkClear"]');
        expect(document.activeElement).toBe(clear);
        expect(clear.getAttribute('aria-label')).toBe('Retirer le lien vers Team');
        expect(linkRowEl.dataset.status).toBe('translated');
    });

    it('picks with the mouse without leaving the input first', async () => {
        const root = mount({ rows: [linkRow()] });
        const calls = stubLinks();
        new Workbench(root);

        await search(root, 'ub');
        const option = root.querySelector('[role="option"]');
        const down = new MouseEvent('mousedown', { bubbles: true, cancelable: true });
        option.dispatchEvent(down);
        await vi.advanceTimersByTimeAsync(0);

        expect(down.defaultPrevented).toBe(true);
        expect(calls.find((c) => c.url === `${MOUNT}/block/3/de`).body)
            .toEqual({ values: { url: 'cb-link:page:4' } });
    });

    it('says when nothing matches, outside the listbox', async () => {
        const root = mount({ rows: [linkRow()] });
        stubLinks({ groups: [] });
        new Workbench(root);

        await search(root, 'zz');

        const list = root.querySelector('[data-target="linkList"]');
        expect(list.hidden).toBe(true);
        expect(list.children).toHaveLength(0);
        const status = root.querySelector('[data-target="linkStatus"]');
        expect(status.textContent).toBe('Aucune page');
        expect(status.classList.contains('is-visible')).toBe(true);
    });

    it('does not search what reads as a URL, and saves it as typed', async () => {
        const root = mount({ rows: [linkRow()] });
        const calls = stubLinks();
        new Workbench(root);

        await search(root, 'https://example.de/');
        await settle();

        expect(calls.filter((c) => c.url.includes('q=https'))).toHaveLength(0);
        expect(calls.find((c) => c.url === `${MOUNT}/block/3/de`).body)
            .toEqual({ values: { url: 'https://example.de/' } });
    });

    it('× gives the source\'s link back and the text box with the focus', async () => {
        const root = mount({ rows: [row({ status: 'translated' }), linkRow({
            status: 'translated', value: 'cb-link:page:9', picked: { label: 'Team', url: '/de/team' },
        })] });
        const calls = stubLinks({ saved: { path: 'url', status: 'missing', value: null } });
        new Workbench(root);

        root.querySelector('[data-target="linkClear"]').click();
        await settle();

        expect(calls.find((c) => c.url === `${MOUNT}/block/3/de`).body).toEqual({ values: { url: null } });
        const linkRowEl = root.querySelector('[data-link]');
        const input = linkRowEl.querySelector('[data-target="input"]');
        expect(linkRowEl.querySelector('[data-target="linkChip"]').hidden).toBe(true);
        expect(input.hidden).toBe(false);
        expect(input.dataset.linkToken).toBeUndefined();
        expect(document.activeElement).toBe(input);
        // Shared, not missing work.
        expect(linkRowEl.dataset.status).toBe('shared');
        expect(root.querySelector('[data-target="percent"]').textContent).toBe('100%');
    });

    it('Escape closes the list, and no host provider means no search', async () => {
        const root = mount({ rows: [linkRow()] });
        stubLinks();
        new Workbench(root);
        const input = await search(root, 'ub');
        key(input, 'Escape');
        expect(root.querySelector('[data-target="linkList"]').hidden).toBe(true);
        expect(root.querySelector('[data-target="linkStatus"]').textContent).toBe('');

        const plain = mount({ rows: [linkRow()], links: false });
        const calls = stubLinks();
        new Workbench(plain);
        await search(plain, 'ub');
        expect(calls.filter((c) => c.url.includes('/links'))).toHaveLength(0);
    });
});
