import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import Controller from '../controllers/cb-section-settings-form_controller.js';

/**
 * Unit tests for the column-widths logic of cb-section-settings-form.
 *
 * The Stimulus runtime isn't booted; we construct the controller and define
 * its target accessors by hand (same approach as cb-collection-sort.test.js),
 * then call the width handlers directly. The number inputs carry no `name`, so
 * only the hidden `widthsField` is the canonical value — committing dispatches
 * a bubbling `change` on it, which is what cb-autosave would pick up.
 */

function setup({ count = 2, value = '', presets = ['50,50', '40,60', '60,40'] } = {}) {
    const inputsHtml = Array.from({ length: count }, () => '<input type="number" class="wi">').join('');
    const presetsHtml = presets
        .map((v) => `<button class="cb-col-widths__preset" data-cb-widths="${v}"></button>`)
        .join('');
    document.body.innerHTML = `
        <div data-controller="cb-section-settings-form">
            <form>
                <input type="hidden" id="wf" value="${value}">
                <div class="cb-col-widths__presets">
                    ${presetsHtml}
                    <button id="ct" class="cb-col-widths__preset cb-col-widths__preset--custom"></button>
                </div>
                <div id="cr" hidden>
                    ${inputsHtml}
                    <span id="wt"></span>
                </div>
            </form>
        </div>`;

    const root = document.querySelector('[data-controller]');
    const field = document.getElementById('wf');
    const inputs = Array.from(document.querySelectorAll('.wi'));
    const total = document.getElementById('wt');
    const customRow = document.getElementById('cr');
    const customToggle = document.getElementById('ct');

    const c = new Controller();
    Object.defineProperty(c, 'element', { value: root });
    Object.defineProperty(c, 'hasWidthsFieldTarget', { value: true });
    Object.defineProperty(c, 'widthsFieldTarget', { value: field });
    Object.defineProperty(c, 'widthInputTargets', { value: inputs });
    Object.defineProperty(c, 'hasWidthsTotalTarget', { value: true });
    Object.defineProperty(c, 'widthsTotalTarget', { value: total });
    Object.defineProperty(c, 'hasCustomRowTarget', { value: true });
    Object.defineProperty(c, 'customRowTarget', { value: customRow });
    Object.defineProperty(c, 'hasCustomToggleTarget', { value: true });
    Object.defineProperty(c, 'customToggleTarget', { value: customToggle });

    return { c, field, inputs, total, customRow, customToggle };
}

describe('cb-section-settings-form — column widths', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('_equalSplit distributes 100 and absorbs the remainder in the first slot', () => {
        const { c } = setup();
        expect(c._equalSplit(2)).toEqual([50, 50]);
        expect(c._equalSplit(3)).toEqual([34, 33, 33]);
        expect(c._sum(c._equalSplit(3))).toBe(100);
    });

    it('_isValid requires 2+ values in 1..99 summing to 100', () => {
        const { c } = setup();
        expect(c._isValid([40, 60])).toBe(true);
        expect(c._isValid([40, 50])).toBe(false); // sum 90
        expect(c._isValid([0, 100])).toBe(false); // 0 out of range
        expect(c._isValid([100])).toBe(false);    // single column
        expect(c._isValid([34, 33, 33])).toBe(true);
    });

    it('_parseCsv yields ints, empty string yields []', () => {
        const { c } = setup();
        expect(c._parseCsv('40,60')).toEqual([40, 60]);
        expect(c._parseCsv(' 25, 50 ,25')).toEqual([25, 50, 25]);
        expect(c._parseCsv('')).toEqual([]);
    });

    it('applyWidthPreset writes the CSV, fills inputs and dispatches change', () => {
        const { c, field, inputs } = setup();
        const onChange = vi.fn();
        field.addEventListener('change', onChange);

        c.applyWidthPreset({ currentTarget: { dataset: { cbWidths: '40,60' } } });

        expect(field.value).toBe('40,60');
        expect(inputs.map((i) => i.value)).toEqual(['40', '60']);
        expect(onChange).toHaveBeenCalledTimes(1);
    });

    it('applyWidthPreset marks the matching preset button as active', () => {
        const { c } = setup({ value: '40,60' });
        // Re-init so the 40,60 preset starts active, then switch to 50,50.
        c._initWidths();
        const presetEls = c._presetButtons();
        const p4060 = presetEls.find((b) => b.dataset.cbWidths === '40,60');
        const p5050 = presetEls.find((b) => b.dataset.cbWidths === '50,50');
        expect(p4060.classList.contains('cb-col-widths__preset--active')).toBe(true);

        c.applyWidthPreset({ currentTarget: { dataset: { cbWidths: '50,50' } } });
        expect(p5050.classList.contains('cb-col-widths__preset--active')).toBe(true);
        expect(p4060.classList.contains('cb-col-widths__preset--active')).toBe(false);
    });

    it('_initWidths highlights the first/equal preset when no width is set', () => {
        const { c } = setup({ value: '' });
        c._initWidths();
        const first = c._presetButtons()[0];
        expect(first.classList.contains('cb-col-widths__preset--active')).toBe(true);
    });

    it('onWidthInput auto-completes the sibling for a 2-column section and commits', () => {
        const { c, field, inputs } = setup();
        inputs[0].value = '30';

        c.onWidthInput({ currentTarget: inputs[0] });

        expect(inputs[1].value).toBe('70');
        expect(field.value).toBe('30,70');
    });

    it('onWidthInput does not commit an invalid 3-column set', () => {
        const { c, field, inputs } = setup({ count: 3 });
        inputs[0].value = '40';
        inputs[1].value = '40';
        inputs[2].value = '40'; // sum 120 → invalid

        c.onWidthInput({ currentTarget: inputs[2] });

        expect(field.value).toBe(''); // nothing committed
        expect(c.widthsTotalTarget.classList.contains('cb-col-widths__total--invalid')).toBe(true);
    });

    it('onWidthCommit snaps the last input so the set sums to 100, then commits', () => {
        const { c, field, inputs } = setup({ count: 3 });
        inputs[0].value = '30';
        inputs[1].value = '30';
        inputs[2].value = '99'; // sum 159 → last snapped to 40

        c.onWidthCommit();

        expect(inputs.map((i) => i.value)).toEqual(['30', '30', '40']);
        expect(field.value).toBe('30,30,40');
    });

    it('the free inputs are revealed by showCustomWidths and hidden by a preset', () => {
        const { c, customRow, customToggle } = setup();

        c.showCustomWidths();
        expect(customRow.hidden).toBe(false);
        expect(customToggle.classList.contains('cb-col-widths__preset--active')).toBe(true);

        c.applyWidthPreset({ currentTarget: { dataset: { cbWidths: '40,60' } } });
        expect(customRow.hidden).toBe(true);
        expect(customToggle.classList.contains('cb-col-widths__preset--active')).toBe(false);
    });

    it('_initWidths keeps the free inputs hidden for a preset value', () => {
        const { c, customRow } = setup({ value: '40,60' });
        c._initWidths();
        expect(customRow.hidden).toBe(true);
    });

    it('_initWidths reveals the free inputs for a custom (non-preset) value', () => {
        const { c, customRow, inputs } = setup({ value: '35,65' });
        c._initWidths();
        expect(customRow.hidden).toBe(false);
        expect(inputs.map((i) => i.value)).toEqual(['35', '65']);
    });
});

/**
 * Submit error handling: a failed POST (network or non-422 HTTP error) must
 * dispatch a bubbling cb:save:error so cb-autosave resets its baseline and
 * cb-builder shows the persistent topbar banner. A 422 swaps the form HTML
 * (validation feedback) and is NOT a save error.
 */
function setupSubmit() {
    document.body.innerHTML = `
        <div data-cb-csrf-token="tok">
            <div data-controller="cb-section-settings-form">
                <form action="/save"><input name="x" value="1"></form>
            </div>
        </div>`;
    const root = document.querySelector('[data-controller]');
    const form = root.querySelector('form');

    const c = new Controller();
    Object.defineProperty(c, 'element', { value: root });
    Object.defineProperty(c, 'hasFormTarget', { value: true });
    Object.defineProperty(c, 'formTarget', { value: form });
    Object.defineProperty(c, 'sectionIdValue', { value: 5 });
    Object.defineProperty(c, 'widthInputTargets', { value: [] });

    const events = [];
    document.body.addEventListener('cb:save:error', () => events.push('error'));
    document.body.addEventListener('cb:section:saved', () => events.push('saved'));
    return { c, root, form, events };
}

describe('cb-section-settings-form — submit error feedback', () => {
    let errorSpy;

    beforeEach(() => {
        errorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    afterEach(() => {
        errorSpy.mockRestore();
        vi.unstubAllGlobals();
    });

    it('dispatches cb:save:error on a network failure instead of throwing', async () => {
        const { c, events } = setupSubmit();
        vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')));

        await c._onSubmit(new Event('submit', { cancelable: true }));

        expect(events).toEqual(['error']);
    });

    it('dispatches cb:save:error on a non-422 HTTP error', async () => {
        const { c, events } = setupSubmit();
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 500 }));

        await c._onSubmit(new Event('submit', { cancelable: true }));

        expect(events).toEqual(['error']);
    });

    it('a followed login redirect is a lost session, not a save', async () => {
        const { c, events } = setupSubmit();
        const details = [];
        document.body.addEventListener('cb:save:error', (e) => details.push(e.detail));
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
            ok: true, status: 200, redirected: true, url: '/login',
        }));

        await c._onSubmit(new Event('submit', { cancelable: true }));

        expect(events).toEqual(['error']);
        expect(details).toEqual([{ sessionExpired: true }]);
    });

    it('a 401 is a lost session too', async () => {
        const { c, events } = setupSubmit();
        const details = [];
        document.body.addEventListener('cb:save:error', (e) => details.push(e.detail));
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 401 }));

        await c._onSubmit(new Event('submit', { cancelable: true }));

        expect(events).toEqual(['error']);
        expect(details).toEqual([{ sessionExpired: true }]);
    });

    it('a 422 swaps the form with the re-rendered HTML and is not a save error', async () => {
        const { c, events } = setupSubmit();
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
            ok: false,
            status: 422,
            text: () => Promise.resolve('<div id="rerendered"></div>'),
        }));

        await c._onSubmit(new Event('submit', { cancelable: true }));

        expect(events).toEqual([]);
        expect(document.getElementById('rerendered')).not.toBeNull();
    });

    it('a 409 says the listener refusal and is not a save error', async () => {
        const { c, events } = setupSubmit();
        const notices = [];
        document.body.addEventListener('cb:section:refused', () => events.push('refused'));
        document.body.addEventListener('cb:notify', (e) => notices.push(e.detail.message));
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
            ok: false,
            status: 409,
            json: () => Promise.resolve({ error: 'refused', message: 'Locked page', reasons: ['Locked page'] }),
        }));

        await c._onSubmit(new Event('submit', { cancelable: true }));

        expect(events).toEqual(['refused']);
        expect(notices).toEqual(['Locked page']);
    });

    it('a successful POST dispatches cb:section:saved only', async () => {
        const { c, events } = setupSubmit();
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true }));

        await c._onSubmit(new Event('submit', { cancelable: true }));

        expect(events).toEqual(['saved']);
    });

    it('a save answering with markup relays it before cb:section:saved', async () => {
        const { c, events } = setupSubmit();
        const html = '<section data-cb-section-id="5"></section>';
        const previews = [];
        const onPreview = (e) => {
            events.push('preview');
            previews.push(e.detail);
        };
        document.body.addEventListener('cb:section:preview', onPreview);
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
            ok: true,
            status: 200,
            json: () => Promise.resolve({ hotReload: true, html }),
        }));

        await c._onSubmit(new Event('submit', { cancelable: true }));

        expect(events).toEqual(['preview', 'saved']);
        expect(previews).toEqual([{ sectionId: 5, html }]);
        document.body.removeEventListener('cb:section:preview', onPreview);
    });
});

// ---------- One save in flight ----------

describe('cb-section-settings-form — overlapping saves', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    /** A fetch whose responses the test releases one at a time. */
    function deferredFetch() {
        const bodies = [];
        const releases = [];
        const fetch = vi.fn((url, init) => {
            bodies.push(init.body.get('x'));
            return new Promise((resolve) => releases.push(resolve));
        });
        vi.stubGlobal('fetch', fetch);
        return { fetch, bodies, release: (r = { ok: true }) => releases.shift()(r) };
    }

    /** Wired as connect() wires it, so a follow-up submit reaches it. */
    function setup() {
        const ctx = setupSubmit();
        const submits = [];
        ctx.form.addEventListener('submit', (e) => {
            submits.push(e);
            ctx.c._onSubmit(e);
        });
        const submit = () => ctx.form.dispatchEvent(new Event('submit', { cancelable: true }));
        const input = ctx.form.querySelector('input');
        return { ...ctx, submits, submit, input };
    }

    // The race that lost a colour: the older form landing after the newer.
    it('holds a save asked for mid-flight until the first returns', async () => {
        const { submit, input } = setup();
        const { fetch, bodies, release } = deferredFetch();

        submit();
        input.value = '2';
        submit();
        expect(fetch).toHaveBeenCalledTimes(1);

        release();
        await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(2));
        release();

        expect(bodies).toEqual(['1', '2']);
    });

    it('collapses several mid-flight requests into one, with the latest form', async () => {
        const { submit, input } = setup();
        const { fetch, bodies, release } = deferredFetch();

        submit();
        for (const v of ['2', '3', '4']) {
            input.value = v;
            submit();
        }
        release();
        await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(2));
        release();
        await new Promise((r) => setTimeout(r, 0));

        expect(bodies).toEqual(['1', '4']);
    });

    // Symfony's stateless CSRF script stamps its token on `submit`.
    it('sends the follow-up through a real submit event', async () => {
        const { submit, submits } = setup();
        const { fetch, release } = deferredFetch();

        submit();
        submit();
        release();
        await vi.waitFor(() => expect(fetch).toHaveBeenCalledTimes(2));

        expect(submits).toHaveLength(3);
        release();
    });

    it('sends no follow-up once a 422 has swapped the form out', async () => {
        const { submit } = setup();
        const { fetch, release } = deferredFetch();

        submit();
        submit();
        release({ ok: false, status: 422, text: () => Promise.resolve('<div></div>') });
        await new Promise((r) => setTimeout(r, 0));

        expect(fetch).toHaveBeenCalledTimes(1);
    });
});

// ---------- Columns: add, remove, label ----------

function setupColumns({ labels = ['', 'Specs'] } = {}) {
    document.body.innerHTML = `
        <div data-cb-api-base="/admin/cb" data-cb-csrf-token="tok">
            <div data-controller="cb-section-settings-form">
                <section class="cb-columns-editor"
                         data-i18n-cb-columns-last="Keep one"
                         data-i18n-cb-columns-too-many="Too many">
                    ${labels.map((l, i) => `
                        <input class="lbl" data-cb-column-id="${10 + i}" value="${l}">
                        <button class="rm" data-cb-column-id="${10 + i}"></button>`).join('')}
                </section>
            </div>
        </div>`;
    const root = document.querySelector('[data-controller]');
    const inputs = Array.from(root.querySelectorAll('.lbl'));
    const c = new Controller();
    Object.defineProperty(c, 'element', { value: root });
    Object.defineProperty(c, 'columnLabelTargets', { value: inputs });
    Object.defineProperty(c, 'sectionIdValue', { value: 7 });
    inputs.forEach((input) => c.columnLabelTargetConnected(input));

    return { c, root, inputs, removes: Array.from(root.querySelectorAll('.rm')) };
}

describe('cb-section-settings-form — columns', () => {
    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    it('addColumn asks the builder, with the refusal messages', () => {
        const { c, root } = setupColumns();
        const seen = [];
        root.parentElement.addEventListener('cb:column:add-requested', (e) => seen.push(e.detail));

        c.addColumn();

        expect(seen).toEqual([{
            sectionId: 7,
            messages: { last_column: 'Keep one', too_many_columns: 'Too many' },
        }]);
    });

    it('removeColumn names the column', () => {
        const { c, root, removes } = setupColumns();
        const seen = [];
        root.parentElement.addEventListener('cb:column:delete-requested', (e) => seen.push(e.detail));

        c.removeColumn({ currentTarget: removes[1] });

        expect(seen[0]).toMatchObject({ sectionId: 7, columnId: 11 });
    });

    it('a typed label is saved once, after the debounce, then reported', async () => {
        vi.useFakeTimers();
        const { c, root, inputs } = setupColumns();
        const fetchSpy = vi.spyOn(globalThis, 'fetch').mockResolvedValue({ ok: true });
        const saved = vi.fn();
        root.parentElement.addEventListener('cb:section:saved', saved);

        inputs[0].value = 'Over';
        c.onColumnLabelInput({ currentTarget: inputs[0] });
        inputs[0].value = 'Overview';
        c.onColumnLabelInput({ currentTarget: inputs[0] });
        expect(fetchSpy).not.toHaveBeenCalled();

        await vi.advanceTimersByTimeAsync(Controller.COLUMN_LABEL_DEBOUNCE_MS);

        expect(fetchSpy).toHaveBeenCalledTimes(1);
        const [url, init] = fetchSpy.mock.calls[0];
        expect(url).toBe('/admin/cb/column/10/settings');
        expect(init.headers['X-CSRF-Token']).toBe('tok');
        expect(JSON.parse(init.body)).toEqual({ label: 'Overview' });
        expect(saved).toHaveBeenCalledTimes(1);
        expect(saved.mock.calls[0][0].detail).toEqual({ sectionId: 7 });
    });

    it('commit saves at once, and an unchanged label posts nothing', async () => {
        const { c, inputs } = setupColumns();
        const fetchSpy = vi.spyOn(globalThis, 'fetch').mockResolvedValue({ ok: true });

        await c.commitColumnLabel({ currentTarget: inputs[1] });
        expect(fetchSpy).not.toHaveBeenCalled();

        inputs[1].value = 'Details';
        await c.commitColumnLabel({ currentTarget: inputs[1] });
        await c.commitColumnLabel({ currentTarget: inputs[1] });
        expect(fetchSpy).toHaveBeenCalledTimes(1);
    });

    it('a failed save raises the error and lets the next commit retry', async () => {
        const { c, root, inputs } = setupColumns();
        const fetchSpy = vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce({ ok: false, status: 500 });
        const errors = vi.fn();
        root.parentElement.addEventListener('cb:save:error', errors);

        inputs[0].value = 'Nope';
        await c.commitColumnLabel({ currentTarget: inputs[0] });
        expect(errors).toHaveBeenCalledTimes(1);

        fetchSpy.mockResolvedValueOnce({ ok: true });
        await c.commitColumnLabel({ currentTarget: inputs[0] });
        expect(fetchSpy).toHaveBeenCalledTimes(2);
    });

    it('a label still waiting on its debounce is saved on disconnect', () => {
        vi.useFakeTimers();
        const { c, inputs } = setupColumns();
        const fetchSpy = vi.spyOn(globalThis, 'fetch').mockResolvedValue({ ok: true });
        Object.defineProperty(c, 'hasFormTarget', { value: false });

        inputs[0].value = 'Pending';
        c.onColumnLabelInput({ currentTarget: inputs[0] });
        c.disconnect();

        expect(fetchSpy).toHaveBeenCalledTimes(1);
    });
});

describe('cb-section-settings-form — display per viewport', () => {
    function setupDisplay({ desktop = 'grid', tablet = 'inherit', mobile = 'inherit', tab = null } = {}) {
        const radios = (name, values, checked) => values
            .map((v) => `<input type="radio" name="section_settings[${name}]" value="${v}"${v === checked ? ' checked' : ''}>`)
            .join('');
        document.body.innerHTML = `
            <div data-controller="cb-section-settings-form">
                <form>
                    ${radios('display', ['grid', 'slider', 'tabs', 'accordion'], desktop)}
                    ${radios('displayTablet', ['inherit', 'grid', 'slider', 'accordion'], tablet)}
                    ${radios('displayMobile', ['inherit', 'grid', 'slider', 'accordion'], mobile)}
                    ${tab === null ? '' : `<input type="checkbox" name="section_settings[tab]" value="1"${tab ? ' checked' : ''}>`}
                </form>
            </div>`;
        const form = document.querySelector('form');
        const c = new Controller();
        Object.defineProperty(c, 'element', { value: document.querySelector('[data-controller]') });
        Object.defineProperty(c, 'hasFormTarget', { value: true });
        Object.defineProperty(c, 'formTarget', { value: form });
        Object.defineProperty(c, 'columnLabelTargets', { value: [] });
        const radio = (name, value) => form.querySelector(`[name="section_settings[${name}]"][value="${value}"]`);

        return { c, form, radio };
    }

    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('offers only more compact displays below tabs', () => {
        const { c, radio } = setupDisplay({ desktop: 'tabs' });
        c._syncDisplayChoices();

        expect(radio('displayTablet', 'grid').disabled).toBe(true);
        expect(radio('displayTablet', 'slider').disabled).toBe(true);
        expect(radio('displayTablet', 'accordion').disabled).toBe(false);
        expect(radio('displayMobile', 'inherit').disabled).toBe(false);
    });

    it('falls back to inherit when the choice made below is no longer allowed', () => {
        const { c, radio } = setupDisplay({ desktop: 'grid', tablet: 'slider', mobile: 'grid' });
        c.connect();

        radio('display', 'accordion').checked = true;
        radio('display', 'accordion').dispatchEvent(new Event('change', { bubbles: true }));

        expect(radio('displayTablet', 'inherit').checked).toBe(true);
        expect(radio('displayMobile', 'inherit').checked).toBe(true);
        expect(radio('displayMobile', 'grid').disabled).toBe(true);
        c.disconnect();
    });

    it('clamps mobile by what tablet resolves to', () => {
        const { c, radio } = setupDisplay({ desktop: 'slider', tablet: 'accordion' });
        c._syncDisplayChoices();

        expect(radio('displayTablet', 'grid').disabled).toBe(false);
        expect(radio('displayMobile', 'grid').disabled).toBe(true);
        expect(radio('displayMobile', 'accordion').disabled).toBe(false);
    });

    it('stacks a tab of a section group on a phone', () => {
        const { c, radio } = setupDisplay({ desktop: 'tabs', tab: true });
        c._syncDisplayChoices();

        expect(radio('displayTablet', 'accordion').disabled).toBe(false);
        expect(radio('displayMobile', 'grid').disabled).toBe(false);
        expect(radio('displayMobile', 'slider').disabled).toBe(true);
        expect(radio('displayMobile', 'accordion').disabled).toBe(true);
    });

    it('re-clamps mobile when the section becomes a tab', () => {
        const { c, form, radio } = setupDisplay({ desktop: 'tabs', mobile: 'accordion', tab: false });
        c.connect();
        expect(radio('displayMobile', 'accordion').checked).toBe(true);

        const tab = form.querySelector('[name="section_settings[tab]"]');
        tab.checked = true;
        tab.dispatchEvent(new Event('change', { bubbles: true }));

        expect(radio('displayMobile', 'accordion').disabled).toBe(true);
        expect(radio('displayMobile', 'inherit').checked).toBe(true);
        c.disconnect();
    });
});

describe('cb-section-settings-form — the anchor link', () => {
    function anchorSetup({ value = '', page = '/fr/chiffrage' } = {}) {
        const shellAttr = page === null ? '' : ` data-cb-public-url="${page}"`;
        document.body.innerHTML = `
            <div class="cb-shell"${shellAttr}>
                <div data-controller="cb-section-settings-form">
                    <input type="text" id="anchor" value="${value}">
                    <div id="link" hidden>
                        <code id="url"></code>
                        <button id="copy" data-label-copied="Link copied">Copy link</button>
                    </div>
                </div>
            </div>`;
        const c = new Controller();
        const el = (id) => document.getElementById(id);
        const targets = { anchorInput: el('anchor'), anchorLink: el('link'),
            anchorUrl: el('url'), anchorCopy: el('copy') };
        Object.defineProperty(c, 'element', { value: document.querySelector('[data-controller]') });
        for (const [name, node] of Object.entries(targets)) {
            const cap = name[0].toUpperCase() + name.slice(1);
            Object.defineProperty(c, `${name}Target`, { value: node });
            Object.defineProperty(c, `has${cap}Target`, { value: true });
        }

        return { c, ...targets };
    }

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('shows the page URL with the anchor, absolute', () => {
        const { c, anchorLink, anchorUrl } = anchorSetup({ value: 'chiffrage-plan' });

        c.syncAnchorLink();

        expect(anchorLink.hidden).toBe(false);
        expect(anchorUrl.textContent).toBe(`${window.location.origin}/fr/chiffrage#chiffrage-plan`);
    });

    it('cleans the anchor as the server stores it', () => {
        const { c, anchorUrl } = anchorSetup({ value: ' #my plan ', page: 'https://example.test/p?x=1#old' });

        c.syncAnchorLink();

        expect(anchorUrl.textContent).toBe('https://example.test/p?x=1#my-plan');
    });

    it('hides the link for an empty or invalid anchor, or with no page URL', () => {
        for (const [value, page] of [['', '/p'], ['1st', '/p'], ['ok', null]]) {
            const { c, anchorLink } = anchorSetup({ value, page });
            anchorLink.hidden = false;

            c.syncAnchorLink();

            expect(anchorLink.hidden).toBe(true);
        }
    });

    it('follows the typing', () => {
        const { c, anchorInput, anchorLink, anchorUrl } = anchorSetup();
        c.syncAnchorLink();
        expect(anchorLink.hidden).toBe(true);

        anchorInput.value = 'faq';
        c.syncAnchorLink();

        expect(anchorLink.hidden).toBe(false);
        expect(anchorUrl.textContent.endsWith('/fr/chiffrage#faq')).toBe(true);
    });

    it('copies the link and says so for a moment', async () => {
        vi.useFakeTimers();
        const writeText = vi.fn().mockResolvedValue(undefined);
        vi.stubGlobal('navigator', { clipboard: { writeText } });
        const { c, anchorCopy } = anchorSetup({ value: 'faq', page: 'https://example.test/p' });

        await c.copyAnchorLink();

        expect(writeText).toHaveBeenCalledWith('https://example.test/p#faq');
        expect(anchorCopy.textContent).toBe('Link copied');
        vi.advanceTimersByTime(Controller.COPIED_MS);
        expect(anchorCopy.textContent).toBe('Copy link');
    });

    it('selects the link when the clipboard is refused', async () => {
        vi.stubGlobal('navigator', { clipboard: { writeText: vi.fn().mockRejectedValue(new Error('no')) } });
        const { c, anchorUrl, anchorCopy } = anchorSetup({ value: 'faq', page: 'https://example.test/p' });
        anchorUrl.textContent = 'https://example.test/p#faq';

        await c.copyAnchorLink();

        expect(window.getSelection().toString()).toBe('https://example.test/p#faq');
        expect(anchorCopy.textContent).toBe('Copy link');
    });
});
