import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import Controller from '../controllers/cb-link_controller.js';
import { __setMockComponent } from './__stubs__/ux-live-component.js';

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
        <div data-controller="live" data-cb-api-base="/admin/cb"
             ${area ? `data-cb-area-id="${area}"` : ''}>
            <div id="root" class="cb-link" data-i18n-cb-link-empty="Rien trouvé"
                 data-i18n-cb-link-count="%count% suggestions"
                 data-i18n-cb-link-count-one="1 suggestion"
                 data-i18n-cb-link-clear-named="Retirer le lien vers %label%">
                <div id="chip" class="cb-link__chip" ${picked ? '' : 'hidden'}>
                    <span id="label"></span><span id="hint"></span>
                    <button type="button" id="clear" aria-label="Retirer le lien">×</button>
                </div>
                <input id="input" type="text" value="${value}" ${picked ? 'hidden' : ''}>
                <ul id="block_url_links" role="listbox" hidden></ul>
                <div id="status" role="status" aria-live="polite"></div>
            </div>
        </div>`;

    const element = document.getElementById('root');
    const controller = new Controller();
    Object.defineProperty(controller, 'element', { value: element });
    Object.defineProperty(controller, 'debounceValue', { value: 0 });
    for (const [name, id] of Object.entries({
        input: 'input', chip: 'chip', chipLabel: 'label', chipHint: 'hint', list: 'block_url_links',
        clear: 'clear', status: 'status',
    })) {
        Object.defineProperty(controller, `${name}Target`, { value: document.getElementById(id) });
    }
    Object.defineProperty(controller, 'hasStatusTarget', { value: true });
    controller.connect();
    const input = document.getElementById('input');
    input.focus();

    return {
        controller,
        element,
        input,
        list: document.getElementById('block_url_links'),
        status: document.getElementById('status'),
    };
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

    it('exposes each provider as a named group of options', async () => {
        answer();
        const { controller, input, list } = setup();

        input.value = 'a';
        controller.search();
        await flush();
        await flush();

        const groups = [...list.children];
        expect(groups.map((g) => g.getAttribute('role'))).toEqual(['group', 'group']);
        for (const group of groups) {
            const heading = document.getElementById(group.getAttribute('aria-labelledby'));
            expect(heading?.parentElement).toBe(group);
            expect(group.querySelector('ul').getAttribute('role')).toBe('none');
        }
        expect(groups[1].querySelectorAll('[role=option]')).toHaveLength(1);
    });

    it('announces how many suggestions there are, without showing it', async () => {
        answer();
        const { controller, input, status } = setup();

        input.value = 'a';
        controller.search();
        await flush();
        await flush();
        expect(status.textContent).toBe('3 suggestions');
        expect(status.classList.contains('cb-link__status--visible')).toBe(false);

        answer([{ key: 'page', label: 'Pages', items: [GROUPS[0].items[0]] }]);
        input.value = 'ab';
        controller.search();
        await flush();
        await flush();
        expect(status.textContent).toBe('1 suggestion');

        controller.close();
        expect(status.textContent).toBe('');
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

    it('hands the focus to the chip remove button, named after the page', async () => {
        answer();
        const { controller, input } = setup();

        input.value = 'a';
        controller.search();
        await flush();
        await flush();
        controller.keydown(key('ArrowDown'));
        controller.keydown(key('Enter'));

        const clear = document.getElementById('clear');
        expect(document.activeElement).toBe(clear);
        expect(clear.getAttribute('aria-label')).toBe('Retirer le lien vers About');
        expect(clear.title).toBe('Retirer le lien vers About');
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
        const { controller, input, list, status } = setup();
        input.value = 'zzz';
        controller.search();
        await flush();
        await flush();
        expect(status.textContent).toBe('Rien trouvé');
        expect(status.classList.contains('cb-link__status--visible')).toBe(true);
        // Nothing but options in a listbox: the message is not one.
        expect(list.hidden).toBe(true);
        expect(list.children).toHaveLength(0);
        expect(input.getAttribute('aria-expanded')).toBe('false');

        answer([], false);
        input.value = 'zzzz';
        controller.search();
        await flush();
        await flush();
        expect(status.textContent).toBe('Suggestions unavailable');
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
        expect(document.activeElement).toBe(input);
        expect(document.getElementById('chip').hidden).toBe(true);
    });

    describe('after a Live re-render', () => {
        let hooks;

        beforeEach(() => {
            hooks = {};
            __setMockComponent({ on: (name, cb) => { hooks[name] = cb; }, off: vi.fn() });
        });

        afterEach(() => __setMockComponent(null));

        // What a save answered late puts back: the chip and its token.
        function staleMorph(input) {
            hooks['render:started']();
            input.value = 'cb-link:page:42';
            input.hidden = true;
            document.getElementById('chip').hidden = false;
            document.getElementById('label').textContent = 'About';
            hooks['render:finished']();
        }

        it('keeps what the editor typed after removing the link', async () => {
            const { controller, input } = setup({ value: 'cb-link:page:42', picked: true });
            await flush();
            controller.clear();
            input.value = 'abc';
            const typed = [];
            input.addEventListener('input', () => typed.push(input.value));

            staleMorph(input);

            expect(input.hidden).toBe(false);
            expect(document.getElementById('chip').hidden).toBe(true);
            expect(input.value).toBe('abc');
            expect(document.activeElement).toBe(input);
            // Said like typing, so the next save sends it.
            expect(typed).toEqual(['abc']);
        });

        it('keeps the focus on the remove button after a pick', async () => {
            answer();
            const { controller } = setup();
            await flush();
            controller.pick(GROUPS[0].items[1]);
            const clear = document.getElementById('clear');

            hooks['render:started']();
            document.getElementById('label').textContent = '';
            hooks['render:finished']();

            expect(document.activeElement).toBe(clear);
            expect(document.getElementById('label').textContent).toBe('Contact');
        });

        it('lets the server have its way when the editor is elsewhere', async () => {
            const { input } = setup();
            await flush();
            input.blur();

            staleMorph(input);

            expect(input.value).toBe('cb-link:page:42');
            expect(input.hidden).toBe(true);
            expect(document.getElementById('chip').hidden).toBe(false);
        });

        it('lets go of the component on disconnect', async () => {
            const off = vi.fn();
            __setMockComponent({ on: vi.fn(), off });
            const { controller } = setup();
            await flush();

            controller.disconnect();

            expect(off).toHaveBeenCalledWith('render:started', expect.any(Function));
            expect(off).toHaveBeenCalledWith('render:finished', expect.any(Function));
        });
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
