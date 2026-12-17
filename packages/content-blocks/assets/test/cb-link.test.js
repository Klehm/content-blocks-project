import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import Controller from '../controllers/cb-link_controller.js';

/**
 * Vitest unit tests for cb-link, the link field: a typed URL, or a page picked
 * from the suggestions, stored as a `cb-link:` reference shown as a chip.
 */

const GROUPS = [
    { key: 'page', label: 'Pages', items: [
        { token: 'cb-link:page:42', label: 'About', hint: '/p/about' },
        { token: 'cb-link:page:7', label: 'Contact', hint: '/p/contact' },
    ] },
    { key: 'area', label: 'Areas', items: [
        { token: 'cb-link:area:3', label: '#3', hint: '/page/3' },
    ] },
];

function setup({ value = '', picked = false, area = '5' } = {}) {
    document.body.innerHTML = `
        <div data-cb-api-base="/admin/cb" ${area ? `data-cb-area-id="${area}"` : ''}>
            <div id="root" class="cb-link" data-i18n-cb-link-empty="Rien trouvé">
                <div id="chip" class="cb-link__chip" ${picked ? '' : 'hidden'}>
                    <span id="label"></span><span id="hint"></span>
                </div>
                <input id="input" type="text" value="${value}" ${picked ? 'hidden' : ''}>
                <ul id="block_url_links" role="listbox" hidden></ul>
            </div>
        </div>`;

    const element = document.getElementById('root');
    const controller = new Controller();
    Object.defineProperty(controller, 'element', { value: element });
    Object.defineProperty(controller, 'debounceValue', { value: 0 });
    for (const [name, id] of Object.entries({
        input: 'input', chip: 'chip', chipLabel: 'label', chipHint: 'hint', list: 'block_url_links',
    })) {
        Object.defineProperty(controller, `${name}Target`, { value: document.getElementById(id) });
    }
    controller.connect();
    const input = document.getElementById('input');
    input.focus();

    return { controller, element, input, list: document.getElementById('block_url_links') };
}

function answer(groups = GROUPS, ok = true) {
    global.fetch = vi.fn(() => Promise.resolve({
        ok,
        status: ok ? 200 : 500,
        json: () => Promise.resolve({ groups }),
    }));
}

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

function key(name) {
    return new KeyboardEvent('keydown', { key: name, bubbles: true, cancelable: true });
}

describe('cb-link', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    afterEach(() => {
        global.fetch = undefined;
    });

    it('asks the area suggestions for what is typed, on the shell API base', async () => {
        answer();
        const { controller, input, list } = setup();

        input.value = 'abo ut';
        controller.search();
        await flush();
        await flush();

        expect(global.fetch).toHaveBeenCalledWith('/admin/cb/area/5/links?q=abo%20ut', expect.anything());
        expect(list.hidden).toBe(false);
        expect(input.getAttribute('aria-expanded')).toBe('true');
        expect([...list.querySelectorAll('[role=option]')].map((o) => o.textContent))
            .toEqual(['About/p/about', 'Contact/p/contact', '#3/page/3']);
        expect([...list.querySelectorAll('.cb-link__group')].map((g) => g.textContent))
            .toEqual(['Pages', 'Areas']);
    });

    it('draws no heading when one provider answers', async () => {
        answer([GROUPS[0]]);
        const { controller, input, list } = setup();

        input.value = 'a';
        controller.search();
        await flush();
        await flush();

        expect(list.querySelectorAll('.cb-link__group')).toHaveLength(0);
    });

    it('does not search what reads as a URL already', async () => {
        answer();
        const { controller, input, list } = setup();

        for (const value of ['/about', 'https://x.test', '#top', 'mailto:a@b.c']) {
            input.value = value;
            controller.search();
        }
        await flush();

        expect(global.fetch).not.toHaveBeenCalled();
        expect(list.hidden).toBe(true);
    });

    it('lists the first suggestions when an empty field gets the focus', async () => {
        answer();
        const { controller } = setup();

        controller.open();
        await flush();

        expect(global.fetch).toHaveBeenCalledWith('/admin/cb/area/5/links?q=', expect.anything());
    });

    it('stores the token on a pick, shows the chip and tells Live', async () => {
        answer();
        const { controller, input, element } = setup();
        const changes = [];
        input.addEventListener('change', () => changes.push(input.value));

        input.value = 'abo';
        controller.search();
        await flush();
        await flush();
        document.querySelector('[role=option]').dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));

        expect(input.value).toBe('cb-link:page:42');
        expect(changes).toEqual(['cb-link:page:42']);
        expect(input.hidden).toBe(true);
        expect(document.getElementById('chip').hidden).toBe(false);
        expect(document.getElementById('label').textContent).toBe('About');
        expect(document.getElementById('hint').textContent).toBe('/p/about');
        expect(element.classList.contains('cb-link--picked')).toBe(true);
        expect(document.getElementById('block_url_links').hidden).toBe(true);
    });

    it('moves through the options with the arrows and picks with Enter, which does not reach autosave', async () => {
        answer();
        const { controller, input } = setup();

        input.value = 'a';
        controller.search();
        await flush();
        await flush();

        for (const name of ['ArrowDown', 'ArrowDown', 'ArrowDown', 'ArrowDown', 'ArrowUp']) {
            controller.keydown(key(name));
        }
        expect(input.getAttribute('aria-activedescendant')).toBe('block_url_links-2');

        const enter = key('Enter');
        const stop = vi.spyOn(enter, 'stopPropagation');
        controller.keydown(enter);

        expect(enter.defaultPrevented).toBe(true);
        expect(stop).toHaveBeenCalled();
        expect(input.value).toBe('cb-link:area:3');
    });

    it('closes on Escape before anything else hears it', async () => {
        answer();
        const { controller, input, list } = setup();
        input.value = 'a';
        controller.search();
        await flush();
        await flush();

        const escape = key('Escape');
        const stop = vi.spyOn(escape, 'stopPropagation');
        controller.keydown(escape);

        expect(list.hidden).toBe(true);
        expect(stop).toHaveBeenCalled();
    });

    it('says when nothing matches, and when the suggestions failed', async () => {
        answer([]);
        const { controller, input, list } = setup();
        input.value = 'zzz';
        controller.search();
        await flush();
        await flush();
        expect(list.textContent).toBe('Rien trouvé');

        answer([], false);
        input.value = 'zzzz';
        controller.search();
        await flush();
        await flush();
        expect(list.textContent).toBe('Suggestions unavailable');
    });

    it('ignores an answer to an older query', async () => {
        const resolvers = [];
        global.fetch = vi.fn(() => new Promise((resolve) => resolvers.push(resolve)));
        const { controller, input, list } = setup();

        input.value = 'a';
        controller.search();
        await flush();
        input.value = 'ab';
        controller.search();
        await flush();

        resolvers[1]({ ok: true, json: () => Promise.resolve({ groups: [GROUPS[1]] }) });
        await flush();
        await flush();
        resolvers[0]({ ok: true, json: () => Promise.resolve({ groups: [GROUPS[0]] }) });
        await flush();
        await flush();

        expect(list.textContent).toContain('#3');
        expect(list.textContent).not.toContain('About');
    });

    it('clearing the chip empties the value and gives the input back', () => {
        const { controller, input } = setup({ value: 'cb-link:page:42', picked: true });
        const changes = [];
        input.addEventListener('change', () => changes.push(input.value));

        controller.clear();

        expect(input.value).toBe('');
        expect(changes).toEqual(['']);
        expect(input.hidden).toBe(false);
        expect(document.getElementById('chip').hidden).toBe(true);
    });

    it('asks nothing outside the builder', async () => {
        answer();
        const { controller, input } = setup({ area: '' });

        input.value = 'abo';
        controller.search();
        await flush();

        expect(global.fetch).not.toHaveBeenCalled();
    });
});
