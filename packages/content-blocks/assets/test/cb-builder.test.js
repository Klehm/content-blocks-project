import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import Controller from '../controllers/cb-builder_controller.js';

/**
 * Vitest unit tests for the cb-builder controller.
 * Stimulus runtime is not booted: we instantiate the class directly and
 * stub the framework-supplied properties (element, targets, values).
 */

function setupController(options = {}) {
    document.body.innerHTML = `
        <div data-controller="cb-builder">
            <button class="cb-shell__viewport-btn cb-shell__viewport-btn--active"
                    data-cb-builder-viewport-param="desktop"></button>
            <button class="cb-shell__viewport-btn"
                    data-cb-builder-viewport-param="tablet"></button>
            <button class="cb-shell__viewport-btn"
                    data-cb-builder-viewport-param="mobile"></button>
            <iframe></iframe>
            <span class="cb-shell__save-error" hidden></span>
            <div class="cb-shell__undo"
                 data-cb-builder-undo-block-deleted="Block deleted"
                 data-cb-builder-undo-section-deleted="Section deleted"
                 hidden>
                <span class="cb-shell__undo-label"></span>
                <button type="button" class="cb-shell__undo-btn"></button>
                <a class="cb-shell__undo-link" hidden></a>
            </div>
            <aside>
                <button class="cb-shell__sidebar-toggle"></button>
                <div class="cb-shell__sidebar-content">__EMPTY__</div>
                <div class="cb-shell__sidebar-resize"></div>
            </aside>
        </div>
    `;
    const element = document.querySelector('[data-controller="cb-builder"]');
    const iframe = element.querySelector('iframe');
    const saveError = element.querySelector('.cb-shell__save-error');
    const undoBar = element.querySelector('.cb-shell__undo');
    const undoLabel = element.querySelector('.cb-shell__undo-label');
    const undoButton = element.querySelector('.cb-shell__undo-btn');
    const undoLink = element.querySelector('.cb-shell__undo-link');
    const sidebar = element.querySelector('aside');
    const sidebarContent = sidebar.querySelector('.cb-shell__sidebar-content');
    const sidebarToggle = sidebar.querySelector('.cb-shell__sidebar-toggle');
    const sidebarResize = sidebar.querySelector('.cb-shell__sidebar-resize');

    const controller = new Controller();
    Object.defineProperty(controller, 'element', { value: element });
    Object.defineProperty(controller, 'hasIframeTarget', { value: true });
    Object.defineProperty(controller, 'iframeTarget', { value: iframe });
    Object.defineProperty(controller, 'hasSidebarTarget', { value: true });
    Object.defineProperty(controller, 'sidebarTarget', { value: sidebar });
    Object.defineProperty(controller, 'hasSidebarContentTarget', { value: true });
    Object.defineProperty(controller, 'sidebarContentTarget', { value: sidebarContent });
    Object.defineProperty(controller, 'hasSidebarToggleTarget', { value: true });
    Object.defineProperty(controller, 'sidebarToggleTarget', { value: sidebarToggle });
    Object.defineProperty(controller, 'hasSidebarResizeTarget', { value: true });
    Object.defineProperty(controller, 'sidebarResizeTarget', { value: sidebarResize });
    Object.defineProperty(controller, 'hasSaveErrorTarget', { value: true });
    Object.defineProperty(controller, 'saveErrorTarget', { value: saveError });
    Object.defineProperty(controller, 'hasUndoBarTarget', { value: true });
    Object.defineProperty(controller, 'undoBarTarget', { value: undoBar });
    Object.defineProperty(controller, 'hasUndoLabelTarget', { value: true });
    Object.defineProperty(controller, 'undoLabelTarget', { value: undoLabel });
    Object.defineProperty(controller, 'hasUndoButtonTarget', { value: true });
    Object.defineProperty(controller, 'undoButtonTarget', { value: undoButton });
    Object.defineProperty(controller, 'hasUndoLinkTarget', { value: true });
    Object.defineProperty(controller, 'undoLinkTarget', { value: undoLink });
    Object.defineProperty(controller, 'areaIdValue', { value: options.areaId ?? 42 });
    Object.defineProperty(controller, 'iframeUrlValue', { value: options.iframeUrl ?? 'http://localhost/page/1?cb_preview=1' });

    // Seed the empty-state snapshot the way connect() would; tests that
    // don't run connect() still need _resetSidebarToEmptyState to work.
    controller._sidebarEmptyHtml = sidebarContent.innerHTML;

    return { controller, element, iframe, saveError, undoBar, undoLabel, undoButton, undoLink, sidebar, sidebarContent, sidebarToggle, sidebarResize };
}

function postMessage(data, origin = window.location.origin) {
    return { data, origin };
}

// jsdom doesn't implement window.matchMedia, which the controller calls via
// _isMobile(). Default every test to "desktop"; tests that need the mobile
// branch override this within their own block (see the resize specs).
beforeEach(() => {
    window.matchMedia = vi.fn(() => ({
        matches: false,
        addEventListener() {},
        removeEventListener() {},
    }));
});

describe('cb-builder: postMessage origin check', () => {
    let controller, errorSpy;

    beforeEach(() => {
        ({ controller } = setupController());
        errorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    it('ignores messages from other origins', () => {
        const spy = vi.spyOn(controller, '_mountSidebar');
        controller._onMessage(postMessage({ type: 'cb:block:edit', blockId: 1 }, 'https://evil.com'));
        expect(spy).not.toHaveBeenCalled();
    });

    it('ignores messages without a cb: type prefix', () => {
        const spy = vi.spyOn(controller, '_mountSidebar');
        controller._onMessage(postMessage({ type: 'unrelated:event' }));
        expect(spy).not.toHaveBeenCalled();
    });

    it('ignores messages whose data is not a typed object', () => {
        const spy = vi.spyOn(controller, '_mountSidebar');
        controller._onMessage(postMessage('plain string'));
        controller._onMessage(postMessage(null));
        controller._onMessage(postMessage(42));
        expect(spy).not.toHaveBeenCalled();
    });
});

describe('cb-builder: postMessage routing', () => {
    let controller;

    beforeEach(() => {
        ({ controller } = setupController());
    });

    it('cb:block:edit triggers sidebar mount', async () => {
        const mountSpy = vi.spyOn(controller, '_mountSidebar').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:block:edit', blockId: 7 }));
        expect(mountSpy).toHaveBeenCalledWith(7);
    });

    it('cb:block:delete-requested routes to _deleteBlock', () => {
        const spy = vi.spyOn(controller, '_deleteBlock').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:block:delete-requested', blockId: 7 }));
        expect(spy).toHaveBeenCalledWith(7);
    });

    it('cb:block:add-requested routes to _addBlock', () => {
        const spy = vi.spyOn(controller, '_addBlock').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:block:add-requested', columnId: 3, blockType: 'text' }));
        expect(spy).toHaveBeenCalledWith(3, 'text');
    });

    it('cb:block:reorder routes to _moveBlock', () => {
        const spy = vi.spyOn(controller, '_moveBlock').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:block:reorder', blockId: 7, toColumnId: 2, position: 1 }));
        expect(spy).toHaveBeenCalledWith(7, 2, 1);
    });

    it('cb:section:move-requested routes to _moveSection', () => {
        const spy = vi.spyOn(controller, '_moveSection').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:section:move-requested', sectionId: 5, direction: 'up' }));
        expect(spy).toHaveBeenCalledWith(5, 'up');
    });

    it('cb:section:add-requested routes to _addSection with the requested layout', () => {
        const spy = vi.spyOn(controller, '_addSection').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:section:add-requested', layout: 'three_cols' }));
        expect(spy).toHaveBeenCalledWith('three_cols');
    });

    it('cb:section:reorder routes to _reorderSection', () => {
        const spy = vi.spyOn(controller, '_reorderSection').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:section:reorder', sectionId: 7, position: 2 }));
        expect(spy).toHaveBeenCalledWith(7, 2);
    });

    it('cb:section:duplicate-requested routes to _duplicateSection', () => {
        const spy = vi.spyOn(controller, '_duplicateSection').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:section:duplicate-requested', sectionId: 5 }));
        expect(spy).toHaveBeenCalledWith(5);
    });

    it('cb:block:duplicate-requested routes to _duplicateBlock', () => {
        const spy = vi.spyOn(controller, '_duplicateBlock').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:block:duplicate-requested', blockId: 11 }));
        expect(spy).toHaveBeenCalledWith(11);
    });

    it('cb:section:delete-requested routes to _deleteSection', () => {
        const spy = vi.spyOn(controller, '_deleteSection').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:section:delete-requested', sectionId: 5 }));
        expect(spy).toHaveBeenCalledWith(5);
    });

    it('cb:preview:outside-click resets the sidebar to the empty state', () => {
        const spy = vi.spyOn(controller, '_resetSidebarToEmptyState');
        controller._onMessage(postMessage({ type: 'cb:preview:outside-click' }));
        expect(spy).toHaveBeenCalled();
    });
});

describe('cb-builder: sidebar mount + empty state', () => {
    let controller, sidebar, sidebarContent;

    beforeEach(() => {
        ({ controller, sidebar, sidebarContent } = setupController());
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    it('_mountSidebar fetches the block edit URL and injects HTML into the content slot', async () => {
        const html = '<div class="cb-sidebar__block">FORM</div>';
        global.fetch = vi.fn(() => Promise.resolve({
            ok: true,
            text: () => Promise.resolve(html),
        }));

        await controller._mountSidebar(42);

        expect(global.fetch).toHaveBeenCalledWith(
            '/_content-blocks/block/42/edit',
            expect.objectContaining({ headers: { Accept: 'text/html' } }),
        );
        // HTML lands in the content slot, NOT on the wrapper itself —
        // the wrapper keeps its persistent header/resize chrome.
        expect(sidebarContent.innerHTML).toBe(html);
        expect(sidebar.getAttribute('data-cb-sidebar-block-id')).toBe('42');
    });

    it('_mountSidebar does not inject HTML on non-OK response', async () => {
        global.fetch = vi.fn(() => Promise.resolve({ ok: false, status: 404 }));

        await controller._mountSidebar(99);

        // The empty-state HTML is left untouched on a failed mount.
        expect(sidebarContent.innerHTML).toBe('__EMPTY__');
    });

    it('_mountSidebar expands a collapsed sidebar so the freshly mounted form is visible', async () => {
        controller.element.classList.add('cb-shell--sidebar-collapsed');
        global.fetch = vi.fn(() => Promise.resolve({
            ok: true,
            text: () => Promise.resolve('<form></form>'),
        }));

        await controller._mountSidebar(1);

        expect(controller.element.classList.contains('cb-shell--sidebar-collapsed')).toBe(false);
    });

    // A block added opens its form; clicking it then must not reload the
    // form the editor may already be typing in.
    it('a click on the block the sidebar shows reloads nothing', async () => {
        global.fetch = vi.fn(() => Promise.resolve({ ok: true, text: () => Promise.resolve('<form>A</form>') }));
        await controller._mountSidebar(42);
        sidebarContent.querySelector('form').dataset.typing = '1';

        controller._onMessage(postMessage({ type: 'cb:block:edit', blockId: 42 }));
        await Promise.resolve();

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(sidebarContent.querySelector('form').dataset.typing).toBe('1');
    });

    it('a click on another block loads its form', async () => {
        global.fetch = vi.fn(() => Promise.resolve({ ok: true, text: () => Promise.resolve('<form></form>') }));
        await controller._mountSidebar(42);

        controller._onMessage(postMessage({ type: 'cb:block:edit', blockId: 43 }));
        await vi.waitFor(() => expect(sidebar.getAttribute('data-cb-sidebar-block-id')).toBe('43'));

        expect(global.fetch).toHaveBeenLastCalledWith('/_content-blocks/block/43/edit', expect.anything());
    });

    // Another form is on its way: the click has to win over it, as before.
    it('a click on the shown block still loads while another mount is pending', async () => {
        global.fetch = vi.fn(() => Promise.resolve({ ok: true, text: () => Promise.resolve('<form></form>') }));
        await controller._mountSidebar(42);
        let release;
        global.fetch = vi.fn(() => new Promise((resolve) => { release = resolve; }));
        const pending = controller._mountSidebar(43);

        const spy = vi.spyOn(controller, '_mountSidebar').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:block:edit', blockId: 42 }));

        expect(spy).toHaveBeenCalledWith(42);
        release({ ok: true, text: () => Promise.resolve('<form>43</form>') });
        await pending;
    });

    it('a click on the section the sidebar shows reloads nothing', async () => {
        global.fetch = vi.fn(() => Promise.resolve({ ok: true, text: () => Promise.resolve('<form></form>') }));
        await controller._mountSectionSettings(5);

        controller._onMessage(postMessage({ type: 'cb:section:settings', sectionId: 5 }));
        await Promise.resolve();

        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('the Navigator follows the same rule', async () => {
        global.fetch = vi.fn(() => Promise.resolve({ ok: true, text: () => Promise.resolve('<form></form>') }));
        await controller._mountSidebar(42);
        vi.spyOn(controller, '_postToPreview').mockImplementation(() => {});

        controller._onTreeSelect({ detail: { kind: 'block', id: 42 } });
        await Promise.resolve();

        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('_resetSidebarToEmptyState restores the captured empty-state HTML and clears mount attrs', () => {
        sidebarContent.innerHTML = '<form>x</form>';
        sidebar.setAttribute('data-cb-sidebar-block-id', '42');

        controller._resetSidebarToEmptyState();

        expect(sidebarContent.innerHTML).toBe('__EMPTY__');
        expect(sidebar.hasAttribute('data-cb-sidebar-block-id')).toBe(false);
    });

    it('cb:block:saved schedules an iframe reload (debounced) and flashes the saved pill', () => {
        vi.useFakeTimers();
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        controller._onBlockSaved({ detail: { blockId: 42 } });

        // Reload is debounced — not fired synchronously.
        expect(reloadSpy).not.toHaveBeenCalled();
        vi.advanceTimersByTime(Controller.SAVE_RELOAD_DEBOUNCE_MS + 10);
        expect(reloadSpy).toHaveBeenCalledTimes(1);
        vi.useRealTimers();
    });

    it('cb:section:saved schedules a debounced reload too', () => {
        vi.useFakeTimers();
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        controller._onSectionSaved({ detail: { sectionId: 5 } });

        expect(reloadSpy).not.toHaveBeenCalled();
        vi.advanceTimersByTime(Controller.SAVE_RELOAD_DEBOUNCE_MS + 10);
        expect(reloadSpy).toHaveBeenCalledTimes(1);
        vi.useRealTimers();
    });

    it('back-to-back saves coalesce into a single reload', () => {
        vi.useFakeTimers();
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        controller._onBlockSaved({ detail: { blockId: 1 } });
        vi.advanceTimersByTime(100);
        controller._onBlockSaved({ detail: { blockId: 1 } });
        vi.advanceTimersByTime(100);
        controller._onBlockSaved({ detail: { blockId: 1 } });

        // None fired yet — the debounce timer keeps getting reset.
        expect(reloadSpy).not.toHaveBeenCalled();

        // Once the quiet period elapses we get exactly one reload, not
        // three.
        vi.advanceTimersByTime(Controller.SAVE_RELOAD_DEBOUNCE_MS + 10);
        expect(reloadSpy).toHaveBeenCalledTimes(1);
        vi.useRealTimers();
    });
});

describe('cb-builder: block hot reload', () => {
    let controller, sidebar, iframe;

    beforeEach(() => {
        ({ controller, sidebar, iframe } = setupController());
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    it('cb:block:saved on a focused block schedules a hot refresh, not a full reload', () => {
        vi.useFakeTimers();
        sidebar.setAttribute('data-cb-sidebar-block-id', '7');
        const refreshSpy = vi.spyOn(controller, '_refreshBlock').mockImplementation(() => {});
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        controller._onBlockSaved({ detail: {} });

        expect(refreshSpy).not.toHaveBeenCalled(); // debounced
        vi.advanceTimersByTime(Controller.SAVE_RELOAD_DEBOUNCE_MS + 10);
        expect(refreshSpy).toHaveBeenCalledWith(7);
        expect(reloadSpy).not.toHaveBeenCalled();
        vi.useRealTimers();
    });

    it('cb:block:saved with no focused block falls back to a full reload', () => {
        vi.useFakeTimers();
        const refreshSpy = vi.spyOn(controller, '_refreshBlock').mockImplementation(() => {});
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        controller._onBlockSaved({ detail: {} });

        vi.advanceTimersByTime(Controller.SAVE_RELOAD_DEBOUNCE_MS + 10);
        expect(reloadSpy).toHaveBeenCalledTimes(1);
        expect(refreshSpy).not.toHaveBeenCalled();
        vi.useRealTimers();
    });

    it('a save that shipped the markup swaps the block at once, with no request', () => {
        vi.useFakeTimers();
        sidebar.setAttribute('data-cb-sidebar-block-id', '7');
        const html = '<div class="cb-block" data-cb-block-id="7">Fresh</div>';
        global.fetch = vi.fn();
        const postSpy = vi.spyOn(iframe.contentWindow, 'postMessage').mockImplementation(() => {});
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});
        controller.connect();

        // As Live dispatches them: the markup first, then the saved-event.
        sidebar.dispatchEvent(new CustomEvent('cb:block:preview', {
            bubbles: true, detail: { blockId: 7, html },
        }));
        sidebar.dispatchEvent(new CustomEvent('cb:block:saved', {
            bubbles: true, detail: { blockId: 7 },
        }));

        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:block:replace', blockId: 7, html },
            window.location.origin,
        );
        vi.advanceTimersByTime(Controller.SAVE_RELOAD_DEBOUNCE_MS + 10);
        expect(global.fetch).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
        controller.disconnect();
        vi.useRealTimers();
    });

    it('markup shipped for another block is dropped, and the render is fetched', () => {
        vi.useFakeTimers();
        sidebar.setAttribute('data-cb-sidebar-block-id', '7');
        const refreshSpy = vi.spyOn(controller, '_refreshBlock').mockImplementation(() => {});
        const postSpy = vi.spyOn(iframe.contentWindow, 'postMessage').mockImplementation(() => {});

        controller._onPreviewMarkup({ type: 'cb:block:preview', detail: { blockId: 8, html: '<p></p>' } });
        controller._onBlockSaved({ detail: { blockId: 7 } });
        vi.advanceTimersByTime(Controller.SAVE_RELOAD_DEBOUNCE_MS + 10);

        expect(postSpy).not.toHaveBeenCalled();
        expect(refreshSpy).toHaveBeenCalledWith(7);
        // Taken once: a later save of block 8 shipping nothing fetches too.
        expect(controller._takePreviewMarkup('block', 8)).toBeNull();
        vi.useRealTimers();
    });

    it('_refreshBlock posts cb:block:replace when the server allows hot reload', async () => {
        const html = '<div class="cb-block" data-cb-block-id="7">Fresh</div>';
        global.fetch = vi.fn(() => Promise.resolve({
            ok: true,
            json: () => Promise.resolve({ hotReload: true, type: 'text', html }),
        }));
        const postSpy = vi.spyOn(iframe.contentWindow, 'postMessage').mockImplementation(() => {});
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller._refreshBlock(7);

        expect(global.fetch).toHaveBeenCalledWith(
            '/_content-blocks/block/7/render',
            expect.objectContaining({ headers: { Accept: 'application/json' } }),
        );
        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:block:replace', blockId: 7, html },
            window.location.origin,
        );
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_refreshBlock falls back to a full reload when the server opts out', async () => {
        global.fetch = vi.fn(() => Promise.resolve({
            ok: true,
            json: () => Promise.resolve({ hotReload: false }),
        }));
        const postSpy = vi.spyOn(iframe.contentWindow, 'postMessage').mockImplementation(() => {});
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller._refreshBlock(7);

        expect(postSpy).not.toHaveBeenCalled();
        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });

    it('_refreshBlock falls back to a full reload on a network error', async () => {
        global.fetch = vi.fn(() => Promise.reject(new Error('offline')));
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller._refreshBlock(7);

        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });

    it('_refreshBlock falls back to a full reload on a non-OK response', async () => {
        global.fetch = vi.fn(() => Promise.resolve({ ok: false, status: 404 }));
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller._refreshBlock(7);

        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });
});

describe('cb-builder: section hot reload', () => {
    let controller, sidebar, iframe;

    beforeEach(() => {
        ({ controller, sidebar, iframe } = setupController());
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    it('cb:section:saved on a focused section schedules a hot refresh, not a full reload', () => {
        vi.useFakeTimers();
        sidebar.setAttribute('data-cb-sidebar-section-id', '5');
        const refreshSpy = vi.spyOn(controller, '_refreshSection').mockImplementation(() => {});
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        controller._onSectionSaved({ detail: {} });

        expect(refreshSpy).not.toHaveBeenCalled(); // debounced
        vi.advanceTimersByTime(Controller.SAVE_RELOAD_DEBOUNCE_MS + 10);
        expect(refreshSpy).toHaveBeenCalledWith(5);
        expect(reloadSpy).not.toHaveBeenCalled();
        vi.useRealTimers();
    });

    it('a save that shipped the markup patches the section at once, with no request', () => {
        vi.useFakeTimers();
        sidebar.setAttribute('data-cb-sidebar-section-id', '5');
        const html = '<section class="cb-section" data-cb-section-id="5"></section>';
        global.fetch = vi.fn();
        const postSpy = vi.spyOn(iframe.contentWindow, 'postMessage').mockImplementation(() => {});
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});
        controller.connect();

        sidebar.dispatchEvent(new CustomEvent('cb:section:preview', {
            bubbles: true, detail: { sectionId: 5, html },
        }));
        sidebar.dispatchEvent(new CustomEvent('cb:section:saved', {
            bubbles: true, detail: { sectionId: 5 },
        }));

        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:section:patch', sectionId: 5, html },
            window.location.origin,
        );
        vi.advanceTimersByTime(Controller.SAVE_RELOAD_DEBOUNCE_MS + 10);
        expect(global.fetch).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
        controller.disconnect();
        vi.useRealTimers();
    });

    it('_refreshSection posts cb:section:patch when the server allows hot reload', async () => {
        const html = '<section class="cb-section cb-section--styled" data-cb-section-id="5"></section>';
        global.fetch = vi.fn(() => Promise.resolve({
            ok: true,
            json: () => Promise.resolve({ hotReload: true, html }),
        }));
        const postSpy = vi.spyOn(iframe.contentWindow, 'postMessage').mockImplementation(() => {});
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller._refreshSection(5);

        expect(global.fetch).toHaveBeenCalledWith(
            '/_content-blocks/section/5/render',
            expect.objectContaining({ headers: { Accept: 'application/json' } }),
        );
        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:section:patch', sectionId: 5, html },
            window.location.origin,
        );
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_refreshSection falls back to a full reload on a network error', async () => {
        global.fetch = vi.fn(() => Promise.reject(new Error('offline')));
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller._refreshSection(5);

        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });
});

describe('cb-builder: sidebar toggle', () => {
    let controller, sidebarToggle, store;

    beforeEach(() => {
        store = {};
        global.localStorage = {
            getItem: (k) => (k in store ? store[k] : null),
            setItem: (k, v) => { store[k] = String(v); },
            removeItem: (k) => { delete store[k]; },
        };
        ({ controller, sidebarToggle } = setupController());
    });

    it('toggleSidebar adds the collapsed class on first click', () => {
        controller.toggleSidebar({ preventDefault: () => {} });

        expect(controller.element.classList.contains('cb-shell--sidebar-collapsed')).toBe(true);
        expect(sidebarToggle.getAttribute('aria-expanded')).toBe('false');
        expect(store['cb-builder.sidebarCollapsed']).toBe('1');
    });

    it('toggleSidebar removes the collapsed class on a second click', () => {
        controller.toggleSidebar({ preventDefault: () => {} });
        controller.toggleSidebar({ preventDefault: () => {} });

        expect(controller.element.classList.contains('cb-shell--sidebar-collapsed')).toBe(false);
        expect(sidebarToggle.getAttribute('aria-expanded')).toBe('true');
        expect(store['cb-builder.sidebarCollapsed']).toBe('0');
    });

    it('_restoreSidebarCollapsed applies the persisted collapsed flag', () => {
        store['cb-builder.sidebarCollapsed'] = '1';
        controller._restoreSidebarCollapsed();

        expect(controller.element.classList.contains('cb-shell--sidebar-collapsed')).toBe(true);
    });
});

describe('cb-builder: close', () => {
    it('close() closes the enclosing <dialog>', () => {
        // The launcher re-parents the dialog out of its own element, so the
        // close button's action is handled here instead. Wrap the shell in a
        // dialog the way the real markup does.
        const { controller, element } = setupController();
        const dialog = document.createElement('dialog');
        dialog.setAttribute('open', '');
        dialog.close = vi.fn(() => dialog.removeAttribute('open'));
        element.parentElement.insertBefore(dialog, element);
        dialog.appendChild(element);

        controller.close({ preventDefault: () => {} });

        expect(dialog.close).toHaveBeenCalled();
        expect(dialog.hasAttribute('open')).toBe(false);
    });

    it('close() is a no-op (no throw) when not inside a dialog', () => {
        const { controller } = setupController();
        expect(() => controller.close({ preventDefault: () => {} })).not.toThrow();
    });
});

describe('cb-builder: sidebar resize', () => {
    let controller, sidebar, iframe, store;

    beforeEach(() => {
        store = {};
        global.localStorage = {
            getItem: (k) => (k in store ? store[k] : null),
            setItem: (k, v) => { store[k] = String(v); },
            removeItem: (k) => { delete store[k]; },
        };
        // matchMedia not implemented in jsdom; stub to "desktop".
        window.matchMedia = vi.fn(() => ({ matches: false, addEventListener() {} }));
    });

    it('_restoreSidebarWidth applies the stored width on connect', () => {
        store['cb-builder.sidebarWidth'] = '500';
        ({ controller } = setupController());
        controller._restoreSidebarWidth();

        expect(controller.element.style.getPropertyValue('--cb-sidebar-width')).toBe('500px');
    });

    it('_restoreSidebarWidth clamps stored values to the [MIN, MAX] range', () => {
        store['cb-builder.sidebarWidth'] = '99999';
        ({ controller } = setupController());
        controller._restoreSidebarWidth();

        expect(controller.element.style.getPropertyValue('--cb-sidebar-width')).toBe('800px');
    });

    it('_restoreSidebarWidth skips when no value is stored', () => {
        ({ controller } = setupController());
        controller._restoreSidebarWidth();

        expect(controller.element.style.getPropertyValue('--cb-sidebar-width')).toBe('');
    });

    it('startSidebarResize + _onResizeMove + _onResizeEnd resize and persist the width', () => {
        ({ controller, sidebar, iframe } = setupController());
        // Pretend the sidebar was 340px wide before drag.
        Object.defineProperty(sidebar, 'getBoundingClientRect', {
            configurable: true,
            value: () => ({ width: 340, top: 0, bottom: 0, left: 0, right: 0, height: 0 }),
        });

        controller.startSidebarResize({ clientX: 100, clientY: 500, preventDefault: () => {} });
        // Iframe gets pointer-events: none during the drag so mousemove
        // events bubble up to the document.
        expect(iframe.style.pointerEvents).toBe('none');

        // Drag rightward by 60px — sidebar is left-anchored, so it grows.
        controller._onResizeMove({ clientX: 160, clientY: 500 });
        expect(controller.element.style.getPropertyValue('--cb-sidebar-width')).toBe('400px');

        Object.defineProperty(sidebar, 'getBoundingClientRect', {
            configurable: true,
            value: () => ({ width: 400, top: 0, bottom: 0, left: 0, right: 0, height: 0 }),
        });
        controller._onResizeEnd();

        expect(iframe.style.pointerEvents).toBe('');
        expect(store['cb-builder.sidebarWidth']).toBe('400');
    });

    it('startSidebarResize is a no-op on mobile (resize handle is hidden)', () => {
        window.matchMedia = vi.fn(() => ({ matches: true, addEventListener() {} }));
        ({ controller, iframe } = setupController());

        controller.startSidebarResize({ clientX: 100, clientY: 500, preventDefault: () => {} });

        // No iframe lock means no drag was started.
        expect(iframe.style.pointerEvents).toBe('');
    });
});

describe('cb-builder: action methods', () => {
    let controller;

    beforeEach(() => {
        ({ controller } = setupController({ areaId: 99 }));
    });

    it('addSection POSTs to area/{id}/sections with the layout, then reloads', async () => {
        const reqSpy = vi.spyOn(controller, '_jsonRequest').mockResolvedValue({});
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller.addSection({ params: { layout: 'two_cols' }, preventDefault: () => {} });

        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/area/99/sections', { layout: 'two_cols' });
        expect(reloadSpy).toHaveBeenCalled();
    });

    it('addSection defaults to "full" when layout is missing', async () => {
        const reqSpy = vi.spyOn(controller, '_jsonRequest').mockResolvedValue({});
        vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller.addSection();

        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/area/99/sections', { layout: 'full' });
    });

    // Layouts are host config, so a name the client has never heard of is
    // sent as is and the server rules on it.
    it('_addSection sends a host-configured layout name untouched', async () => {
        const reqSpy = vi.spyOn(controller, '_jsonRequest').mockResolvedValue({});
        vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller._addSection('four_cols');

        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/area/99/sections', { layout: 'four_cols' });
    });

    it('_addSection falls back to "full" for a non-string layout', async () => {
        const reqSpy = vi.spyOn(controller, '_jsonRequest').mockResolvedValue({});
        vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller._addSection({ layout: 'two_cols' });

        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/area/99/sections', { layout: 'full' });
    });

    it('_addSection leaves the preview alone when the server refuses the layout', async () => {
        vi.spyOn(controller, '_jsonRequest').mockResolvedValue(null);
        const mountSpy = vi.spyOn(controller, '_mountSectionSettings').mockImplementation(() => {});

        await controller._addSection('not_configured');

        expect(mountSpy).not.toHaveBeenCalled();
    });
});

describe('cb-builder: structural AJAX handlers', () => {
    let controller, reqSpy, reloadSpy;

    beforeEach(() => {
        ({ controller } = setupController({ areaId: 99 }));
        // Stamp the CSRF token onto the element since _jsonRequest reads it.
        controller.element.dataset.cbCsrfToken = 'tok-123';
        reqSpy = vi.spyOn(controller, '_jsonRequest').mockResolvedValue({});
        reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});
    });

    it('_addBlock inserts the block in place when the server ships hot-reload html', async () => {
        reqSpy.mockResolvedValueOnce({ id: 9, hotReload: true, html: '<div data-cb-block-id="9"></div>' });
        const insertSpy = vi.spyOn(controller, '_insertBlockInPreview').mockImplementation(() => {});

        await controller._addBlock(7, 'text');

        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/column/7/blocks', { type: 'text' });
        expect(insertSpy).toHaveBeenCalledWith(7, '<div data-cb-block-id="9"></div>');
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_addBlock falls back to a full reload for a JS-dependent block (no html)', async () => {
        reqSpy.mockResolvedValueOnce({ id: 9, hotReload: false });
        const insertSpy = vi.spyOn(controller, '_insertBlockInPreview').mockImplementation(() => {});

        await controller._addBlock(7, 'custom');

        expect(reloadSpy).toHaveBeenCalled();
        expect(insertSpy).not.toHaveBeenCalled();
    });

    it('_addBlock leaves the preview untouched when create fails', async () => {
        reqSpy.mockResolvedValueOnce(null);
        const insertSpy = vi.spyOn(controller, '_insertBlockInPreview').mockImplementation(() => {});

        await controller._addBlock(7, 'text');

        expect(insertSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_insertBlockInPreview posts cb:block:insert to the iframe', () => {
        const postSpy = vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {});

        controller._insertBlockInPreview(7, '<div data-cb-block-id="9"></div>');

        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:block:insert', columnId: 7, html: '<div data-cb-block-id="9"></div>' },
            window.location.origin,
        );
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_addBlock no-ops when the type is missing', async () => {
        await controller._addBlock(7, undefined);
        await controller._addBlock(null, undefined);
        expect(reqSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    // Blocks only, empty area: the server adds the section the block needs.
    it('_addBlock without a column appends to the area and reloads', async () => {
        reqSpy.mockResolvedValueOnce({ id: 31, hotReload: false });
        const mountSpy = vi.spyOn(controller, '_mountSidebar').mockImplementation(() => {});

        await controller._addBlock(null, 'text');

        expect(reqSpy).toHaveBeenCalledWith(
            'POST', '/_content-blocks/area/99/blocks', { type: 'text' }, { tolerate: [422] },
        );
        expect(reloadSpy).toHaveBeenCalled();
        expect(mountSpy).toHaveBeenCalledWith(31);
    });

    it('_addBlock without a column says so when the area has nowhere to put it', async () => {
        reqSpy.mockResolvedValueOnce({ error: 'no_target' });
        const notifySpy = vi.spyOn(controller, '_notify').mockImplementation(() => {});

        await controller._addBlock(null, 'text');

        expect(notifySpy).toHaveBeenCalledWith('There is no section to add this block to');
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_addBlock auto-opens the edit sidebar on the freshly created block', async () => {
        reqSpy.mockResolvedValueOnce({ id: 123 });
        const mountSpy = vi.spyOn(controller, '_mountSidebar').mockImplementation(() => {});

        await controller._addBlock(7, 'text');

        expect(mountSpy).toHaveBeenCalledWith(123);
    });

    it('_addBlock skips sidebar mount when the response has no id', async () => {
        reqSpy.mockResolvedValueOnce(null);
        const mountSpy = vi.spyOn(controller, '_mountSidebar').mockImplementation(() => {});

        await controller._addBlock(7, 'text');

        expect(mountSpy).not.toHaveBeenCalled();
    });

    it('_addSection auto-opens the settings sidebar on the freshly created section', async () => {
        reqSpy.mockResolvedValueOnce({ id: 456 });
        const mountSpy = vi.spyOn(controller, '_mountSectionSettings').mockImplementation(() => {});

        await controller._addSection('two_cols');

        expect(mountSpy).toHaveBeenCalledWith(456);
    });

    it('_addSection skips settings mount when the response has no id', async () => {
        reqSpy.mockResolvedValueOnce(null);
        const mountSpy = vi.spyOn(controller, '_mountSectionSettings').mockImplementation(() => {});

        await controller._addSection('full');

        expect(mountSpy).not.toHaveBeenCalled();
    });

    it('_deleteBlock issues DELETE and removes the block in place (no full reload)', async () => {
        reqSpy.mockResolvedValueOnce({ deleted: true });
        const removeSpy = vi.spyOn(controller, '_removeBlockFromPreview').mockImplementation(() => {});

        await controller._deleteBlock(42);

        expect(reqSpy).toHaveBeenCalledWith('DELETE', '/_content-blocks/block/42', undefined, { tolerate: [409] });
        expect(removeSpy).toHaveBeenCalledWith(42);
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_deleteBlock leaves the preview untouched when the DELETE fails', async () => {
        reqSpy.mockResolvedValueOnce(null);
        const removeSpy = vi.spyOn(controller, '_removeBlockFromPreview').mockImplementation(() => {});

        await controller._deleteBlock(42);

        expect(removeSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_deleteBlock says a refusal and keeps the block', async () => {
        reqSpy.mockResolvedValueOnce({ error: 'refused', message: 'This block is required.' });
        const removeSpy = vi.spyOn(controller, '_removeBlockFromPreview').mockImplementation(() => {});
        const notifySpy = vi.spyOn(controller, '_notify').mockImplementation(() => {});

        await controller._deleteBlock(42);

        expect(notifySpy).toHaveBeenCalledWith('This block is required.');
        expect(removeSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_removeBlockFromPreview posts cb:block:remove to the iframe', () => {
        const postSpy = vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {});

        controller._removeBlockFromPreview(42);

        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:block:remove', blockId: 42 },
            window.location.origin,
        );
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_moveBlock posts the move then relocates the block in place (no full reload)', async () => {
        const postSpy = vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {});
        await controller._moveBlock(42, 3, 2);
        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/block/42/move', {
            toColumnId: 3,
            position: 2,
        });
        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:block:reorder:apply', blockId: 42, toColumnId: 3, position: 2 },
            window.location.origin,
        );
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_moveBlock leaves the preview untouched when the move fails', async () => {
        reqSpy.mockResolvedValueOnce(null);
        const postSpy = vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {});
        await controller._moveBlock(42, 3, 2);
        expect(postSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_moveSection posts the move then nudges the section in place (no full reload)', async () => {
        const postSpy = vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {});
        await controller._moveSection(5, 'up');
        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/section/5/move', { direction: 'up' });
        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:section:move:apply', sectionId: 5, direction: 'up' },
            window.location.origin,
        );
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_moveSection does not touch the preview when the section is already at the edge', async () => {
        reqSpy.mockResolvedValueOnce({ moved: false });
        const postSpy = vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {});
        await controller._moveSection(5, 'up');
        expect(postSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_moveSection rejects unknown direction', async () => {
        await controller._moveSection(5, 'sideways');
        expect(reqSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_reorderSection posts the move then relocates the section in place (no full reload)', async () => {
        const postSpy = vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {});
        await controller._reorderSection(5, 3);
        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/section/5/move', { position: 3 });
        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:section:reorder:apply', sectionId: 5, position: 3 },
            window.location.origin,
        );
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_reorderSection no-ops on a missing or invalid position', async () => {
        await controller._reorderSection(5, undefined);
        await controller._reorderSection(5, -1);
        await controller._reorderSection(5, 'top');
        expect(reqSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_duplicateSection inserts the copy in place when the server ships hot-reload html', async () => {
        reqSpy.mockResolvedValueOnce({ id: 8, sourceId: 7, hotReload: true, html: '<section data-cb-section-id="8"></section>' });
        const dupSpy = vi.spyOn(controller, '_duplicateInPreview').mockImplementation(() => {});

        await controller._duplicateSection(7);

        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/section/7/duplicate');
        expect(dupSpy).toHaveBeenCalledWith({ type: 'cb:section:duplicate:apply', sourceId: 7, html: '<section data-cb-section-id="8"></section>' });
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_duplicateSection falls back to a full reload when a block opts out of hot reload', async () => {
        reqSpy.mockResolvedValueOnce({ id: 8, sourceId: 7, hotReload: false });
        const dupSpy = vi.spyOn(controller, '_duplicateInPreview').mockImplementation(() => {});

        await controller._duplicateSection(7);

        expect(reloadSpy).toHaveBeenCalled();
        expect(dupSpy).not.toHaveBeenCalled();
    });

    it('_duplicateSection leaves the preview untouched when the duplicate fails', async () => {
        reqSpy.mockResolvedValueOnce(null);
        const dupSpy = vi.spyOn(controller, '_duplicateInPreview').mockImplementation(() => {});

        await controller._duplicateSection(7);

        expect(dupSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_duplicateBlock inserts the copy in place when the server ships hot-reload html', async () => {
        reqSpy.mockResolvedValueOnce({ id: 43, sourceId: 42, hotReload: true, html: '<div data-cb-block-id="43"></div>' });
        const dupSpy = vi.spyOn(controller, '_duplicateInPreview').mockImplementation(() => {});

        await controller._duplicateBlock(42);

        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/block/42/duplicate');
        expect(dupSpy).toHaveBeenCalledWith({ type: 'cb:block:duplicate:apply', sourceId: 42, html: '<div data-cb-block-id="43"></div>' });
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_duplicateBlock falls back to a full reload for a JS-dependent block (no html)', async () => {
        reqSpy.mockResolvedValueOnce({ id: 43, sourceId: 42, hotReload: false });
        const dupSpy = vi.spyOn(controller, '_duplicateInPreview').mockImplementation(() => {});

        await controller._duplicateBlock(42);

        expect(reloadSpy).toHaveBeenCalled();
        expect(dupSpy).not.toHaveBeenCalled();
    });

    it('_duplicateBlock leaves the preview untouched when the duplicate fails', async () => {
        reqSpy.mockResolvedValueOnce(null);
        const dupSpy = vi.spyOn(controller, '_duplicateInPreview').mockImplementation(() => {});

        await controller._duplicateBlock(42);

        expect(dupSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_duplicateInPreview posts the apply message to the iframe', () => {
        const postSpy = vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {});

        controller._duplicateInPreview({ type: 'cb:block:duplicate:apply', sourceId: 42, html: '<div data-cb-block-id="43"></div>' });

        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:block:duplicate:apply', sourceId: 42, html: '<div data-cb-block-id="43"></div>' },
            window.location.origin,
        );
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_deleteSection issues DELETE and flags the section in place (no full reload)', async () => {
        reqSpy.mockResolvedValueOnce({ deleted: true });
        const removeSpy = vi.spyOn(controller, '_removeSectionFromPreview').mockImplementation(() => {});

        await controller._deleteSection(5);

        expect(reqSpy).toHaveBeenCalledWith(
            'DELETE', '/_content-blocks/section/5', undefined, { tolerate: [409] },
        );
        expect(removeSpy).toHaveBeenCalledWith(5);
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_deleteSection says a listener refusal and leaves the preview', async () => {
        reqSpy.mockResolvedValueOnce({ error: 'refused', message: 'Locked page', reasons: ['Locked page'] });
        const removeSpy = vi.spyOn(controller, '_removeSectionFromPreview').mockImplementation(() => {});
        const notifySpy = vi.spyOn(controller, '_notify').mockImplementation(() => {});

        await controller._deleteSection(5);

        expect(notifySpy).toHaveBeenCalledWith('Locked page');
        expect(removeSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_deleteSection leaves the preview untouched when the delete fails', async () => {
        reqSpy.mockResolvedValueOnce(null);
        const removeSpy = vi.spyOn(controller, '_removeSectionFromPreview').mockImplementation(() => {});

        await controller._deleteSection(5);

        expect(removeSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_removeSectionFromPreview posts cb:section:remove, then re-pins the open block', () => {
        const postSpy = vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {});
        // A block inside the section is open: the re-pin is what lets the
        // overlay answer cb:focus:not-found.
        controller.sidebarTarget.setAttribute('data-cb-sidebar-block-id', '31');

        controller._removeSectionFromPreview(5);

        expect(postSpy.mock.calls.map(([message]) => message)).toEqual([
            { type: 'cb:section:remove', sectionId: 5 },
            { type: 'cb:focus:block', blockId: 31 },
        ]);
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_removeSectionFromPreview falls back to a reload when the preview is unreachable', () => {
        vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {
            throw new Error('detached');
        });

        controller._removeSectionFromPreview(5);

        expect(reloadSpy).toHaveBeenCalled();
    });

    it('_addSection inserts the new section in place when the server ships html', async () => {
        reqSpy.mockResolvedValueOnce({ id: 8, hotReload: true, html: '<section data-cb-section-id="8"></section>' });
        vi.spyOn(controller, '_mountSectionSettings').mockImplementation(() => {});
        const insertSpy = vi.spyOn(controller, '_insertSectionInPreview').mockImplementation(() => {});

        await controller._addSection('full');

        expect(insertSpy).toHaveBeenCalledWith(8, '<section data-cb-section-id="8"></section>');
        expect(reloadSpy).not.toHaveBeenCalled();
        // Nothing left for a later, unrelated reload to scroll to.
        expect(controller._pendingScrollSectionId ?? null).toBeNull();
    });

    it('_addSection falls back to a reload that scrolls to the section without html', async () => {
        reqSpy.mockResolvedValueOnce({ id: 8 });
        vi.spyOn(controller, '_mountSectionSettings').mockImplementation(() => {});
        const insertSpy = vi.spyOn(controller, '_insertSectionInPreview').mockImplementation(() => {});

        await controller._addSection('full');

        expect(insertSpy).not.toHaveBeenCalled();
        expect(reloadSpy).toHaveBeenCalled();
        expect(controller._pendingScrollSectionId).toBe(8);
    });

    it('_addSection leaves the preview untouched when create fails', async () => {
        reqSpy.mockResolvedValueOnce(null);
        const insertSpy = vi.spyOn(controller, '_insertSectionInPreview').mockImplementation(() => {});

        await controller._addSection('full');

        expect(insertSpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_insertSectionInPreview posts cb:section:insert to the iframe', () => {
        const postSpy = vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {});

        controller._insertSectionInPreview(8, '<section data-cb-section-id="8"></section>');

        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:section:insert', sectionId: 8, html: '<section data-cb-section-id="8"></section>' },
            window.location.origin,
        );
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_insertSectionInPreview falls back to a scrolling reload when unreachable', () => {
        vi.spyOn(controller.iframeTarget.contentWindow, 'postMessage').mockImplementation(() => {
            throw new Error('detached');
        });

        controller._insertSectionInPreview(8, '<section></section>');

        expect(reloadSpy).toHaveBeenCalled();
        expect(controller._pendingScrollSectionId).toBe(8);
    });
});

describe('cb-builder: host-mounted routes', () => {
    it('prefixes every endpoint with the base the shell carries', async () => {
        const { controller } = setupController({ areaId: 99 });
        controller.element.dataset.cbApiBase = '/admin/cb';
        const reqSpy = vi.spyOn(controller, '_jsonRequest').mockResolvedValue({});
        vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller.publish();
        await controller._deleteSection(5);

        expect(reqSpy).toHaveBeenCalledWith('POST', '/admin/cb/area/99/publish', undefined, { tolerate: [409] });
        expect(reqSpy).toHaveBeenCalledWith('DELETE', '/admin/cb/section/5', undefined, { tolerate: [409] });
    });

    it('keeps the default mount when the shell predates the attribute', () => {
        const { controller } = setupController();

        expect(controller._apiBase).toBe('/_content-blocks');
    });
});

describe('cb-builder: publish/discard', () => {
    let controller, reqSpy, reloadSpy, applySpy;

    beforeEach(() => {
        ({ controller } = setupController({ areaId: 99 }));
        controller.element.dataset.cbCsrfToken = 'tok';
        // Add a topbar Discard + Publish button + launcher badge so we can
        // verify the draft-state side-effects.
        const discard = document.createElement('button');
        discard.className = 'cb-shell__discard';
        controller.element.appendChild(discard);
        const publish = document.createElement('button');
        publish.className = 'cb-shell__publish';
        controller.element.appendChild(publish);

        const badge = document.createElement('span');
        badge.className = 'cb-launcher__badge';
        document.body.appendChild(badge);

        vi.spyOn(console, 'error').mockImplementation(() => {});
        reqSpy = vi.spyOn(controller, '_jsonRequest');
        reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});
        applySpy = vi.spyOn(controller, '_applyDraftState');
    });

    it('publish posts to area/{id}/publish, applies state, reloads', async () => {
        reqSpy.mockResolvedValue({ hasUnpublishedChanges: false });

        await controller.publish({ preventDefault: () => {} });

        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/area/99/publish', undefined, { tolerate: [409] });
        expect(applySpy).toHaveBeenCalledWith(false);
        expect(reloadSpy).toHaveBeenCalled();
    });

    it('discard posts to area/{id}/discard, applies state, reloads (when confirmed)', async () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        reqSpy.mockResolvedValue({ hasUnpublishedChanges: false });

        await controller.discard({ preventDefault: () => {} });

        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/area/99/discard', undefined, { tolerate: [409] });
        expect(applySpy).toHaveBeenCalledWith(false);
        expect(reloadSpy).toHaveBeenCalled();
    });

    it('discard asks for confirmation and does nothing when declined', async () => {
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);

        await controller.discard({ preventDefault: () => {} });

        expect(confirmSpy).toHaveBeenCalled();
        expect(reqSpy).not.toHaveBeenCalled();
        expect(applySpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('discard confirm prompt uses the localized text from the shell root', async () => {
        controller.element.setAttribute('data-i18n-cb-builder-discard-confirm', 'Tout annuler ?');
        const confirmSpy = vi.spyOn(window, 'confirm').mockReturnValue(false);

        await controller.discard({ preventDefault: () => {} });

        expect(confirmSpy).toHaveBeenCalledWith('Tout annuler ?');
    });

    it('publish does not act when the request fails', async () => {
        reqSpy.mockResolvedValue(null);

        await controller.publish();

        expect(applySpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('publish says a refusal and changes nothing', async () => {
        reqSpy.mockResolvedValue({ error: 'refused', message: 'The page needs a title.' });
        const notifySpy = vi.spyOn(controller, '_notify').mockImplementation(() => {});

        await controller.publish();

        expect(notifySpy).toHaveBeenCalledWith('The page needs a title.');
        expect(applySpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('discard says a refusal and changes nothing', async () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        reqSpy.mockResolvedValue({ error: 'refused', message: '' });
        controller.element.setAttribute('data-i18n-cb-builder-refused', 'Refusé');
        const notifySpy = vi.spyOn(controller, '_notify').mockImplementation(() => {});

        await controller.discard();

        // An empty reason falls back to the shell's localized sentence.
        expect(notifySpy).toHaveBeenCalledWith('Refusé');
        expect(applySpy).not.toHaveBeenCalled();
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('_applyDraftState hides Discard, disables Publish and removes the badge when clean', () => {
        const discardBtn = controller.element.querySelector('.cb-shell__discard');
        const publishBtn = controller.element.querySelector('.cb-shell__publish');
        const badge = document.querySelector('.cb-launcher__badge');

        controller._applyDraftState(false);

        expect(discardBtn.hidden).toBe(true);
        expect(publishBtn.disabled).toBe(true);
        expect(document.querySelector('.cb-launcher__badge')).toBeNull();
        expect(badge.isConnected).toBe(false);
    });

    it('_applyDraftState reveals Discard and enables Publish when the area is dirty', () => {
        const discardBtn = controller.element.querySelector('.cb-shell__discard');
        discardBtn.hidden = true;
        const publishBtn = controller.element.querySelector('.cb-shell__publish');
        publishBtn.disabled = true;

        controller._applyDraftState(true);

        expect(discardBtn.hidden).toBe(false);
        expect(publishBtn.disabled).toBe(false);
    });
});

/**
 * `cb:area:changed` is the one *inbound* public event: a shell fragment (see
 * BuilderShellExtensionInterface) or the host changed the area through its
 * own endpoint and asks the builder to catch up.
 */
describe('cb-builder: cb:area:changed (inbound)', () => {
    let controller, reloadSpy, applySpy;

    beforeEach(() => {
        ({ controller } = setupController({ areaId: 99 }));
        const discard = document.createElement('button');
        discard.className = 'cb-shell__discard';
        discard.hidden = true;
        controller.element.appendChild(discard);
        const publish = document.createElement('button');
        publish.className = 'cb-shell__publish';
        publish.disabled = true;
        controller.element.appendChild(publish);

        reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});
        applySpy = vi.spyOn(controller, '_applyDraftState');
        // Bind the listener the way connect() does, without the rest of it.
        controller._onAreaChanged = controller._onAreaChanged.bind(controller);
        controller.element.addEventListener('cb:area:changed', controller._onAreaChanged);
    });

    afterEach(() => {
        controller.element.removeEventListener('cb:area:changed', controller._onAreaChanged);
        vi.useRealTimers();
    });

    it('reloads the preview at once and marks the area dirty by default', () => {
        // Dispatched from a descendant, as a fragment rendered inside the
        // shell would — it must bubble up to the controller element.
        const fragment = document.createElement('div');
        controller.element.appendChild(fragment);

        fragment.dispatchEvent(new CustomEvent('cb:area:changed', { bubbles: true }));

        expect(applySpy).toHaveBeenCalledWith(true);
        expect(controller.element.querySelector('.cb-shell__discard').hidden).toBe(false);
        expect(controller.element.querySelector('.cb-shell__publish').disabled).toBe(false);
        // Not debounced: the area changed wholesale, nothing to coalesce.
        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });

    it('honours an explicit hasUnpublishedChanges in the detail', () => {
        controller.element.dispatchEvent(new CustomEvent('cb:area:changed', {
            bubbles: true,
            detail: { hasUnpublishedChanges: false },
        }));

        expect(applySpy).toHaveBeenCalledWith(false);
        expect(controller.element.querySelector('.cb-shell__publish').disabled).toBe(true);
        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });

    it('supersedes a pending debounced reload rather than reloading twice', () => {
        vi.useFakeTimers();
        controller._onSectionSaved({ detail: { sectionId: 7 } });
        expect(reloadSpy).not.toHaveBeenCalled();

        controller.element.dispatchEvent(new CustomEvent('cb:area:changed', { bubbles: true }));
        expect(reloadSpy).toHaveBeenCalledTimes(1);

        // The earlier timer must not fire a second, now-pointless reload.
        vi.advanceTimersByTime(Controller.SAVE_RELOAD_DEBOUNCE_MS + 10);
        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });
});

/**
 * `cb:notify`, the second inbound event: a host action or a fragment reports
 * its outcome in the snackbar, above the modal that hides the host page.
 */
describe('cb-builder: cb:notify (inbound)', () => {
    let controller, undoBar, undoLabel, undoButton, undoLink;

    beforeEach(() => {
        ({ controller, undoBar, undoLabel, undoButton, undoLink } = setupController());
        controller._onNotify = controller._onNotify.bind(controller);
        controller.element.addEventListener('cb:notify', controller._onNotify);
    });

    afterEach(() => {
        controller.element.removeEventListener('cb:notify', controller._onNotify);
        vi.useRealTimers();
    });

    const notify = (target, detail) => target.dispatchEvent(
        new CustomEvent('cb:notify', { bubbles: true, detail }),
    );

    it('shows the message from a descendant, with no undo to click', () => {
        const action = document.createElement('button');
        controller.element.appendChild(action);
        controller._pendingUndo = { kind: 'block', id: 3 };

        notify(action, { message: 'Model created' });

        expect(undoBar.hidden).toBe(false);
        expect(undoLabel.textContent).toBe('Model created');
        expect(undoButton.hidden).toBe(true);
        expect(undoLink.hidden).toBe(true);
        // It takes the slot: the undo offer it replaced is disarmed.
        expect(controller._pendingUndo).toBeNull();
    });

    it('adds a link, and leaves it up longer than a plain message', () => {
        vi.useFakeTimers();
        notify(controller.element, {
            message: 'Model created',
            link: { label: 'Open', href: '/admin/page/12' },
        });

        expect(undoLink.hidden).toBe(false);
        expect(undoLink.textContent).toBe('Open');
        expect(undoLink.getAttribute('href'))
            .toBe(new URL('/admin/page/12', window.location.href).href);

        vi.advanceTimersByTime(Controller.UNDO_TIMEOUT_MS + 10);
        expect(undoBar.hidden).toBe(false);
        vi.advanceTimersByTime(Controller.NOTIFY_LINK_TIMEOUT_MS);
        expect(undoBar.hidden).toBe(true);
    });

    it('renders the message as text, never markup', () => {
        notify(controller.element, { message: '<img src=x onerror=alert(1)>' });

        expect(undoLabel.textContent).toBe('<img src=x onerror=alert(1)>');
        expect(undoLabel.querySelector('img')).toBeNull();
    });

    it('drops a link that is not http(s)', () => {
        notify(controller.element, {
            message: 'Done',
            link: { label: 'Open', href: 'javascript:alert(1)' },
        });

        expect(undoBar.hidden).toBe(false);
        expect(undoLink.hidden).toBe(true);
        expect(undoLink.hasAttribute('href')).toBe(false);
    });

    it('ignores an event without a message', () => {
        notify(controller.element, {});
        notify(controller.element, { message: '   ' });

        expect(undoBar.hidden).toBe(true);
    });

    it('hides the link again when an undo offer takes the slot', () => {
        notify(controller.element, { message: 'Done', link: { label: 'Open', href: '/x' } });
        controller._offerUndo('block', 5);

        expect(undoLink.hidden).toBe(true);
        expect(undoButton.hidden).toBe(false);
    });
});

describe('cb-builder: waiting for a flushed save', () => {
    it('stops waiting when a listener refused the save', async () => {
        const { controller } = setupController();
        vi.useFakeTimers();
        let settled = false;
        controller._nextSaveSettled().then(() => { settled = true; });

        controller.element.dispatchEvent(new CustomEvent('cb:block:refused', { bubbles: true }));
        await Promise.resolve();

        expect(settled).toBe(true);
        vi.useRealTimers();
    });
});

describe('cb-builder: _jsonRequest', () => {
    let controller;

    beforeEach(() => {
        ({ controller } = setupController());
        controller.element.dataset.cbCsrfToken = 'csrf-xyz';
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    it('forwards the CSRF token in the X-CSRF-Token header', async () => {
        global.fetch = vi.fn(() => Promise.resolve({
            ok: true,
            json: () => Promise.resolve({ ok: 1 }),
        }));

        await controller._jsonRequest('POST', '/some/url', { foo: 'bar' });

        const init = global.fetch.mock.calls[0][1];
        expect(init.method).toBe('POST');
        expect(init.headers['X-CSRF-Token']).toBe('csrf-xyz');
        expect(init.headers['Content-Type']).toBe('application/json');
        expect(init.body).toBe(JSON.stringify({ foo: 'bar' }));
    });

    it('returns null on non-OK response', async () => {
        global.fetch = vi.fn(() => Promise.resolve({ ok: false, status: 500 }));
        const result = await controller._jsonRequest('DELETE', '/some/url');
        expect(result).toBeNull();
    });
});

describe('cb-builder: _jsonRequest serialization', () => {
    let controller;
    // setTimeout(0) drains the microtask queue AND lets the serialization
    // chain advance to the next request — robust without fake timers.
    const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

    beforeEach(() => {
        ({ controller } = setupController());
        controller.element.dataset.cbCsrfToken = 'csrf-xyz';
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    it('runs structural requests one at a time, in submission order', async () => {
        // Each fetch hangs until we resolve it by hand, so we can observe that
        // the second request never starts while the first is still in flight.
        const resolvers = [];
        global.fetch = vi.fn(() => new Promise((resolve) => { resolvers.push(resolve); }));

        controller._jsonRequest('POST', '/first');
        controller._jsonRequest('POST', '/second');
        await flush();

        // Only the first request was dispatched; the second waits in the queue.
        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][0]).toBe('/first');

        // Settling the first must release the slot for the second.
        resolvers[0]({ ok: true, json: () => Promise.resolve({}) });
        await flush();

        expect(global.fetch).toHaveBeenCalledTimes(2);
        expect(global.fetch.mock.calls[1][0]).toBe('/second');

        resolvers[1]({ ok: true, json: () => Promise.resolve({}) });
        await flush();
    });

    it('a failed request does not wedge the queued ones behind it', async () => {
        global.fetch = vi.fn()
            .mockImplementationOnce(() => Promise.reject(new Error('offline')))
            .mockImplementationOnce(() => Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: 1 }) }));

        const firstP = controller._jsonRequest('POST', '/first');
        const secondP = controller._jsonRequest('POST', '/second');
        const [first, second] = await Promise.all([firstP, secondP]);
        await flush();

        expect(first).toBeNull();           // network failure → null, slot released
        expect(second).toEqual({ ok: 1 });  // the queue advanced past the failure
        expect(global.fetch).toHaveBeenCalledTimes(2);
    });
});

describe('cb-builder: setViewport', () => {
    let controller, element, iframe;

    beforeEach(() => {
        ({ controller, element, iframe } = setupController());
    });

    it('toggles --active on the clicked button and resizes iframe', () => {
        const buttons = element.querySelectorAll('.cb-shell__viewport-btn');
        const tabletBtn = buttons[1];

        controller.setViewport({
            params: { viewport: 'tablet' },
            currentTarget: tabletBtn,
            preventDefault: () => {},
        });

        expect(buttons[0].classList.contains('cb-shell__viewport-btn--active')).toBe(false);
        expect(tabletBtn.classList.contains('cb-shell__viewport-btn--active')).toBe(true);
        expect(iframe.style.maxWidth).toBe('768px');
        expect(iframe.style.margin).toBe('0px auto');
    });

    it('resets to full width on desktop', () => {
        controller.setViewport({
            params: { viewport: 'desktop' },
            preventDefault: () => {},
        });

        expect(iframe.style.maxWidth).toBe('100%');
        expect(iframe.style.margin).toBe('0px');
    });
});

describe('cb-builder: runAction (host topbar actions)', () => {
    let controller, element;

    beforeEach(() => {
        ({ controller, element } = setupController({ areaId: 42 }));
    });

    it('dispatches a single generic cb:builder:action carrying the key', () => {
        const button = document.createElement('button');
        const received = [];
        element.addEventListener('cb:builder:action', (e) => received.push(e));

        controller.runAction({
            params: { actionKey: 'save-as-model' },
            currentTarget: button,
            preventDefault: () => {},
        });

        expect(received).toHaveLength(1);
        const event = received[0];
        expect(event.bubbles).toBe(true);
        expect(event.detail.key).toBe('save-as-model');
        expect(event.detail.areaId).toBe(42);
        expect(event.detail.button).toBe(button);
    });

    it('re-dispatches the preview cb:ready as a bubbling DOM event', () => {
        const received = [];
        document.addEventListener('cb:ready', (e) => received.push(e));

        controller._onMessage(postMessage({ type: 'cb:ready' }));

        expect(received).toHaveLength(1);
        expect(received[0].bubbles).toBe(true);
        expect(received[0].detail.areaId).toBe(42);
    });

    it('ignores a cross-origin cb:ready', () => {
        const spy = vi.fn();
        element.addEventListener('cb:ready', spy);

        controller._onMessage(postMessage({ type: 'cb:ready' }, 'https://evil.com'));

        expect(spy).not.toHaveBeenCalled();
    });

    it('does nothing when the action key is missing', () => {
        const spy = vi.fn();
        element.addEventListener('cb:builder:action', spy);

        controller.runAction({ params: {}, preventDefault: () => {} });
        controller.runAction({ preventDefault: () => {} });

        expect(spy).not.toHaveBeenCalled();
    });
});

describe('cb-builder: viewport visibility', () => {
    let controller, element, iframe;

    beforeEach(() => {
        ({ controller, element, iframe } = setupController());
    });

    function setShellWidth(width) {
        Object.defineProperty(element, 'clientWidth', { value: width, configurable: true });
    }

    it('hides viewport buttons whose target width exceeds the shell width', () => {
        setShellWidth(500);
        controller._refreshViewportButtons();

        const desktop = element.querySelector('[data-cb-builder-viewport-param="desktop"]');
        const tablet = element.querySelector('[data-cb-builder-viewport-param="tablet"]');
        const mobile = element.querySelector('[data-cb-builder-viewport-param="mobile"]');

        // Desktop tracks the shell width, always available.
        expect(desktop.hidden).toBe(false);
        // Mobile preview = 375px, fits in a 500px shell.
        expect(mobile.hidden).toBe(false);
        // Tablet preview = 768px, doesn't fit in a 500px shell — hidden.
        expect(tablet.hidden).toBe(true);
    });

    it('keeps every viewport visible on a wide shell', () => {
        setShellWidth(1400);
        controller._refreshViewportButtons();
        element.querySelectorAll('.cb-shell__viewport-btn').forEach((btn) => {
            expect(btn.hidden).toBe(false);
        });
    });

    it('falls back to desktop when the active viewport gets hidden by a resize', () => {
        // Start active on mobile in a wide shell.
        setShellWidth(1400);
        controller._applyViewport('mobile');
        const mobile = element.querySelector('[data-cb-builder-viewport-param="mobile"]');
        const desktop = element.querySelector('[data-cb-builder-viewport-param="desktop"]');
        expect(mobile.classList.contains('cb-shell__viewport-btn--active')).toBe(true);

        // Shrink the shell below the mobile preview width — mobile button
        // should hide and the active viewport should snap back to desktop.
        setShellWidth(300);
        controller._refreshViewportButtons();

        expect(mobile.hidden).toBe(true);
        expect(mobile.classList.contains('cb-shell__viewport-btn--active')).toBe(false);
        expect(desktop.classList.contains('cb-shell__viewport-btn--active')).toBe(true);
        expect(iframe.style.maxWidth).toBe('100%');
    });
});

describe('cb-builder: save-error feedback', () => {
    let controller, saveError, element, errorSpy;

    beforeEach(() => {
        ({ controller, saveError, element } = setupController());
        errorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    afterEach(() => {
        errorSpy.mockRestore();
        vi.unstubAllGlobals();
    });

    it('_jsonRequest shows the banner on an HTTP error response', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 500 }));

        const result = await controller._jsonRequest('POST', '/_content-blocks/area/42/publish');

        expect(result).toBeNull();
        expect(saveError.hidden).toBe(false);
    });

    it('_jsonRequest shows the banner on a network failure instead of throwing', async () => {
        vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')));

        // Must resolve to null, NOT reject — callers never catch.
        const result = await controller._jsonRequest('DELETE', '/_content-blocks/block/7');

        expect(result).toBeNull();
        expect(saveError.hidden).toBe(false);
    });

    it('a later successful _jsonRequest clears the banner', async () => {
        controller._showSaveError();
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({
            ok: true,
            json: () => Promise.resolve({ ok: true }),
        }));

        await controller._jsonRequest('POST', '/_content-blocks/area/42/sections', { layout: 'full' });

        expect(saveError.hidden).toBe(true);
    });

    it('a later successful autosave (_flashSaved) clears the banner', () => {
        controller._showSaveError();
        expect(saveError.hidden).toBe(false);

        controller._flashSaved();

        expect(saveError.hidden).toBe(true);
    });

    it('a bubbling cb:save:error event shows the banner', () => {
        controller.connect();
        const inner = document.createElement('div');
        element.appendChild(inner);

        inner.dispatchEvent(new CustomEvent('cb:save:error', { bubbles: true }));

        expect(saveError.hidden).toBe(false);
        controller.disconnect();
    });

    it('live:connect hooks response:error — suppresses the Live modal and signals the failure', () => {
        controller.connect();
        // Simulated Live component root containing an autosave wrapper, the
        // way Block.html.twig nests them.
        const liveRoot = document.createElement('div');
        liveRoot.innerHTML = '<div data-controller="cb-autosave"></div>';
        element.appendChild(liveRoot);

        const hooks = {};
        const component = {
            element: liveRoot,
            on: (name, cb) => { hooks[name] = cb; },
        };
        element.dispatchEvent(new CustomEvent('live:connect', { bubbles: true, detail: { component } }));
        expect(typeof hooks['response:error']).toBe('function');
        expect(typeof hooks['loading.state:started']).toBe('function');

        // The autosave wrapper must receive cb:save:error (baseline reset)…
        const autosaveEl = liveRoot.querySelector('[data-controller~="cb-autosave"]');
        const received = vi.fn();
        autosaveEl.addEventListener('cb:save:error', received);

        const controls = { displayError: true };
        hooks['response:error']({}, controls);

        // …Live's raw error modal is suppressed, and the banner is up.
        expect(controls.displayError).toBe(false);
        expect(received).toHaveBeenCalledOnce();
        expect(saveError.hidden).toBe(false);
        controller.disconnect();
    });

    it('live:connect hooks the request promise — a network rejection signals the failure', async () => {
        controller.connect();
        const liveRoot = document.createElement('div');
        element.appendChild(liveRoot);

        const hooks = {};
        const component = {
            element: liveRoot,
            on: (name, cb) => { hooks[name] = cb; },
        };
        element.dispatchEvent(new CustomEvent('live:connect', { bubbles: true, detail: { component } }));

        // Live never attaches a rejection handler to its own request — ours
        // must catch it and surface the banner (no autosave wrapper here, so
        // the direct fallback path shows it).
        const request = { promise: Promise.reject(new Error('offline')) };
        component.backendRequest = request;
        hooks['loading.state:started'](liveRoot, request);
        await new Promise((r) => setTimeout(r, 0));

        expect(saveError.hidden).toBe(false);
        // The wedged component was unblocked: Live leaves `backendRequest`
        // set forever on rejection, which queues every later save behind a
        // dead request. Our catch must clear it so retries can run.
        expect(component.backendRequest).toBeNull();
        controller.disconnect();
    });

    it('ignores live:connect events without a usable component', () => {
        controller.connect();
        // Must not throw.
        element.dispatchEvent(new CustomEvent('live:connect', { bubbles: true, detail: {} }));
        element.dispatchEvent(new CustomEvent('live:connect', { bubbles: true }));
        expect(saveError.hidden).toBe(true);
        controller.disconnect();
    });
});

describe('cb-builder: undo delete snackbar', () => {
    let controller, undoBar, undoLabel, saveError, errorSpy;

    function okJson(payload = {}) {
        return { ok: true, json: () => Promise.resolve(payload) };
    }

    beforeEach(() => {
        ({ controller, undoBar, undoLabel, saveError } = setupController());
        errorSpy = vi.spyOn(console, 'error').mockImplementation(() => {});
        // Deletes route preview updates through these; not under test here.
        vi.spyOn(controller, '_removeBlockFromPreview').mockImplementation(() => {});
        vi.spyOn(controller, '_removeSectionFromPreview').mockImplementation(() => {});
        vi.spyOn(controller, '_afterStructuralOp').mockImplementation(() => {});
        vi.spyOn(controller, '_applyDraftState').mockImplementation(() => {});
        vi.spyOn(controller, 'reload').mockImplementation(() => {});
    });

    afterEach(() => {
        errorSpy.mockRestore();
        vi.unstubAllGlobals();
        vi.useRealTimers();
    });

    it('a successful block delete offers the undo with the block label', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(okJson({ deleted: true })));

        await controller._deleteBlock(7);

        expect(undoBar.hidden).toBe(false);
        expect(undoLabel.textContent).toBe('Block deleted');
        expect(controller._pendingUndo).toEqual({ kind: 'block', id: 7 });
    });

    it('a successful section delete offers the undo with the section label', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(okJson({ deleted: true })));

        await controller._deleteSection(5);

        expect(undoBar.hidden).toBe(false);
        expect(undoLabel.textContent).toBe('Section deleted');
        expect(controller._pendingUndo).toEqual({ kind: 'section', id: 5 });
    });

    it('a failed section delete neither reloads nor offers an undo', async () => {
        // Regression: _deleteSection used to ignore the request result and
        // reload anyway, hiding the failure.
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 500 }));

        await controller._deleteSection(5);

        expect(undoBar.hidden).toBe(true);
        expect(controller._removeSectionFromPreview).not.toHaveBeenCalled();
        expect(controller.reload).not.toHaveBeenCalled();
        expect(saveError.hidden).toBe(false);
    });

    it('undoDelete POSTs the restore endpoint, hides the bar and reloads', async () => {
        const fetchMock = vi.fn().mockResolvedValue(okJson({ deleted: true }));
        vi.stubGlobal('fetch', fetchMock);
        await controller._deleteBlock(7);

        fetchMock.mockResolvedValue(okJson({ restored: true }));
        await controller.undoDelete();

        const [url, init] = fetchMock.mock.calls.at(-1);
        expect(url).toBe('/_content-blocks/block/7/restore');
        expect(init.method).toBe('POST');
        expect(undoBar.hidden).toBe(true);
        expect(controller._pendingUndo).toBeNull();
        expect(controller.reload).toHaveBeenCalled();
    });

    it('a failed restore consumes the offer and surfaces the save-error banner', async () => {
        const fetchMock = vi.fn().mockResolvedValue(okJson({ deleted: true }));
        vi.stubGlobal('fetch', fetchMock);
        await controller._deleteBlock(7);

        fetchMock.mockResolvedValue({ ok: false, status: 404 });
        await controller.undoDelete();

        expect(undoBar.hidden).toBe(true);
        expect(controller.reload).not.toHaveBeenCalled();
        expect(saveError.hidden).toBe(false);
    });

    it('undoDelete without a pending offer is a no-op', async () => {
        const fetchMock = vi.fn();
        vi.stubGlobal('fetch', fetchMock);

        await controller.undoDelete();

        expect(fetchMock).not.toHaveBeenCalled();
        expect(controller.reload).not.toHaveBeenCalled();
    });

    it('the offer expires after UNDO_TIMEOUT_MS', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(okJson({ deleted: true })));
        vi.useFakeTimers();

        await controller._deleteBlock(7);
        expect(undoBar.hidden).toBe(false);

        vi.advanceTimersByTime(controller.constructor.UNDO_TIMEOUT_MS + 1);

        expect(undoBar.hidden).toBe(true);
        expect(controller._pendingUndo).toBeNull();
    });

    it('a newer delete replaces the pending offer (single slot)', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(okJson({ deleted: true })));

        await controller._deleteBlock(7);
        await controller._deleteSection(5);

        expect(controller._pendingUndo).toEqual({ kind: 'section', id: 5 });
        expect(undoLabel.textContent).toBe('Section deleted');
    });

    it('publish and discard withdraw the pending offer', async () => {
        const fetchMock = vi.fn().mockResolvedValue(okJson({ deleted: true }));
        vi.stubGlobal('fetch', fetchMock);
        await controller._deleteBlock(7);
        expect(undoBar.hidden).toBe(false);

        fetchMock.mockResolvedValue(okJson({ hasUnpublishedChanges: false }));
        await controller.publish();
        expect(undoBar.hidden).toBe(true);
        expect(controller._pendingUndo).toBeNull();

        await controller._deleteBlock(8);
        expect(undoBar.hidden).toBe(false);
        vi.spyOn(window, 'confirm').mockReturnValue(true); // discard is now gated by a confirm
        await controller.discard();
        expect(undoBar.hidden).toBe(true);
        expect(controller._pendingUndo).toBeNull();
    });
});

describe('cb-builder: scrolling the preview to a new section', () => {
    let controller, iframe;

    beforeEach(() => {
        ({ controller, iframe } = setupController());
        vi.spyOn(console, 'error').mockImplementation(() => {});
    });

    const okJson = (payload = {}) => ({ ok: true, json: () => Promise.resolve(payload) });

    it('adding a section asks the next reload to go find it', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(okJson({ id: 77 })));
        vi.spyOn(controller, '_afterStructuralOp').mockImplementation(() => {});
        vi.spyOn(controller, '_mountSectionSettings').mockImplementation(() => {});

        await controller._addSection('full');

        expect(controller._pendingScrollSectionId).toBe(77);
    });

    it('a failed create leaves nothing pending', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 403 }));
        vi.spyOn(controller, '_afterStructuralOp').mockImplementation(() => {});

        await controller._addSection('full');

        expect(controller._pendingScrollSectionId ?? null).toBeNull();
    });

    /**
     * The whole point: a new section lands at the end of the area, so restoring
     * the previous scroll position is exactly the wrong thing — it hides the
     * one element the editor is waiting to see.
     */
    it('reload posts the scroll request instead of restoring the old position', () => {
        const scrollTo = vi.fn();
        const postMessageSpy = vi.fn();
        Object.defineProperty(iframe, 'contentWindow', {
            value: { scrollY: 900, scrollTo, postMessage: postMessageSpy, location: { reload() {} } },
            configurable: true,
        });

        controller._scrollPreviewTo(77);
        controller.reload();
        iframe.dispatchEvent(new Event('load'));

        expect(scrollTo).not.toHaveBeenCalled();
        expect(postMessageSpy).toHaveBeenCalledWith(
            { type: 'cb:section:scroll-into-view', sectionId: 77 },
            window.location.origin,
        );
        // One-shot: the next reload is an ordinary one again.
        expect(controller._pendingScrollSectionId).toBeNull();
    });

    it('an ordinary reload still restores the scroll position', () => {
        const scrollTo = vi.fn();
        const postMessageSpy = vi.fn();
        Object.defineProperty(iframe, 'contentWindow', {
            value: { scrollY: 900, scrollTo, postMessage: postMessageSpy, location: { reload() {} } },
            configurable: true,
        });

        controller.reload();
        iframe.dispatchEvent(new Event('load'));

        expect(scrollTo).toHaveBeenCalledWith(0, 900);
        expect(postMessageSpy).not.toHaveBeenCalledWith(
            expect.objectContaining({ type: 'cb:section:scroll-into-view' }),
            expect.anything(),
        );
    });

    it('ignores a create that came back without an id', () => {
        controller._scrollPreviewTo(undefined);
        expect(controller._pendingScrollSectionId ?? null).toBeNull();
    });
});

describe('cb-builder: column add / delete', () => {
    let controller, element, reqSpy;

    beforeEach(() => {
        ({ controller, element } = setupController({ areaId: 99 }));
        reqSpy = vi.spyOn(controller, '_jsonRequest');
        vi.spyOn(controller, '_afterStructuralOp').mockImplementation(() => {});
    });

    it('adding goes through the queue, then rebuilds the preview and sidebar', async () => {
        reqSpy.mockResolvedValue({ id: 5, columnCount: 3 });
        const mount = vi.spyOn(controller, '_mountSectionSettings').mockResolvedValue();
        vi.spyOn(controller, '_isSidebarFocusedOnSection').mockReturnValue(true);

        await controller._onColumnAddRequested({ detail: { sectionId: 7, messages: {} } });

        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/section/7/columns', {}, { tolerate: [400] });
        expect(controller._afterStructuralOp).toHaveBeenCalled();
        expect(mount).toHaveBeenCalledWith(7);
    });

    it('deleting names the column endpoint', async () => {
        reqSpy.mockResolvedValue({ deleted: true, columnCount: 1 });
        vi.spyOn(controller, '_mountSectionSettings').mockResolvedValue();

        await controller._onColumnDeleteRequested({ detail: { sectionId: 7, columnId: 12 } });

        expect(reqSpy).toHaveBeenCalledWith('POST', '/_content-blocks/column/12/delete', {}, { tolerate: [400] });
    });

    it('a refusal is said in the snackbar and changes nothing', async () => {
        reqSpy.mockResolvedValue({ error: 'last_column' });
        const notify = vi.spyOn(controller, '_notify').mockImplementation(() => {});

        await controller._onColumnDeleteRequested({
            detail: { sectionId: 7, columnId: 12, messages: { last_column: 'Keep one' } },
        });

        expect(notify).toHaveBeenCalledWith('Keep one');
        expect(controller._afterStructuralOp).not.toHaveBeenCalled();
    });

    it('a failed request leaves everything alone', async () => {
        reqSpy.mockResolvedValue(null);

        await controller._onColumnAddRequested({ detail: { sectionId: 7 } });

        expect(controller._afterStructuralOp).not.toHaveBeenCalled();
    });

    it('the sidebar events reach the handlers', () => {
        const add = vi.spyOn(controller, '_columnOp').mockResolvedValue();
        controller.connect();

        element.dispatchEvent(new CustomEvent('cb:column:add-requested', { detail: { sectionId: 3 } }));

        expect(add).toHaveBeenCalledWith(3, 'section/3/columns', undefined);
        controller.disconnect();
    });
});

describe('cb-builder: order per viewport', () => {
    let controller, element, iframe;

    function withHint() {
        const hint = document.createElement('span');
        hint.hidden = true;
        const label = document.createElement('span');
        const reset = document.createElement('button');
        hint.append(label, reset);
        element.appendChild(hint);
        element.setAttribute('data-i18n-cb-builder-viewport-order-mobile', 'Ordre mobile');
        Object.defineProperty(controller, 'hasViewportOrderTarget', { value: true });
        Object.defineProperty(controller, 'viewportOrderTarget', { value: hint });
        Object.defineProperty(controller, 'hasViewportOrderLabelTarget', { value: true });
        Object.defineProperty(controller, 'viewportOrderLabelTarget', { value: label });
        Object.defineProperty(controller, 'hasViewportOrderResetTarget', { value: true });
        Object.defineProperty(controller, 'viewportOrderResetTarget', { value: reset });

        return { hint, label, reset };
    }

    beforeEach(() => {
        ({ controller, element, iframe } = setupController());
        element.dataset.cbCsrfToken = 'tok';
    });

    it('shows the hint only while the preview renders tablet or mobile', () => {
        const { hint, label, reset } = withHint();

        controller._onMessage(postMessage({ type: 'cb:viewport:changed', viewport: 'mobile' }));
        expect(hint.hidden).toBe(false);
        expect(label.textContent).toBe('Ordre mobile');
        expect(reset.getAttribute('aria-label')).toBe('Reset the mobile order');

        controller._onMessage(postMessage({ type: 'cb:viewport:changed', viewport: 'desktop' }));
        expect(hint.hidden).toBe(true);
    });

    it('posts the new order and hands the variables to the preview', async () => {
        const orders = { 5: { '--cb-order-m': '1' }, 6: { '--cb-order-m': '0' } };
        global.fetch = vi.fn(() => Promise.resolve({
            ok: true,
            json: () => Promise.resolve({ ok: true, orders }),
        }));
        const postSpy = vi.spyOn(iframe.contentWindow, 'postMessage').mockImplementation(() => {});

        await controller._setViewportOrder({ viewport: 'mobile', scope: 'block', ids: [6, 5], columnId: 3 });

        const [url, init] = global.fetch.mock.calls[0];
        expect(url).toBe('/_content-blocks/area/42/viewport-order');
        expect(JSON.parse(init.body)).toEqual({ viewport: 'mobile', scope: 'block', ids: [6, 5], columnId: 3 });
        expect(postSpy).toHaveBeenCalledWith(
            { type: 'cb:viewport-order:apply', scope: 'block', orders },
            window.location.origin,
        );
    });

    it('reloads the preview when the server refuses the order', async () => {
        global.fetch = vi.fn(() => Promise.resolve({
            ok: false,
            status: 400,
            json: () => Promise.resolve({ error: 'not_siblings' }),
        }));
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});

        await controller._setViewportOrder({ viewport: 'tablet', scope: 'section', ids: [1] });

        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });

    it('says why a block cannot leave its column', () => {
        const notifySpy = vi.spyOn(controller, '_notify').mockImplementation(() => {});

        controller._onMessage(postMessage({ type: 'cb:viewport-order:refused', viewport: 'mobile' }));

        expect(notifySpy).toHaveBeenCalledWith(expect.stringContaining('within its column'));
    });

    it('resets the viewport the preview renders, then reloads', async () => {
        global.fetch = vi.fn(() => Promise.resolve({ ok: true, json: () => Promise.resolve({ ok: true }) }));
        const reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});
        controller._onMessage(postMessage({ type: 'cb:viewport:changed', viewport: 'tablet' }));

        await controller.resetViewportOrder();

        const [url, init] = global.fetch.mock.calls[0];
        expect(url).toBe('/_content-blocks/area/42/viewport-order/reset');
        expect(JSON.parse(init.body)).toEqual({ viewport: 'tablet' });
        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });

    it('does nothing to reset on desktop', async () => {
        global.fetch = vi.fn();
        controller._onMessage(postMessage({ type: 'cb:viewport:changed', viewport: 'desktop' }));

        await controller.resetViewportOrder();

        expect(global.fetch).not.toHaveBeenCalled();
    });
});

describe('cb-builder: blocks that read other blocks', () => {
    let controller, sidebar, iframe, postSpy, reloadSpy, reqSpy;
    const replaced = () => postSpy.mock.calls
        .map(([message]) => message)
        .filter((message) => message.type === 'cb:block:replace');

    beforeEach(() => {
        ({ controller, sidebar, iframe } = setupController({ areaId: 99 }));
        postSpy = vi.spyOn(iframe.contentWindow, 'postMessage').mockImplementation(() => {});
        reloadSpy = vi.spyOn(controller, 'reload').mockImplementation(() => {});
        reqSpy = vi.spyOn(controller, '_jsonRequest');
        vi.spyOn(controller, '_offerUndo').mockImplementation(() => {});
    });

    it('a save swaps the blocks that read the saved one, flagged as such', () => {
        sidebar.setAttribute('data-cb-sidebar-block-id', '7');
        controller._onPreviewMarkup({
            type: 'cb:block:preview',
            detail: { blockId: 7, html: '<p>7</p>', dependents: [{ id: 8, html: '<p>8</p>' }] },
        });

        controller._onBlockSaved({ detail: { blockId: 7 } });

        expect(replaced()).toEqual([
            { type: 'cb:block:replace', blockId: 7, html: '<p>7</p>' },
            { type: 'cb:block:replace', blockId: 8, html: '<p>8</p>', dependent: true },
        ]);
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('one the server could not render reloads the preview', () => {
        sidebar.setAttribute('data-cb-sidebar-block-id', '7');
        controller._onPreviewMarkup({
            type: 'cb:block:preview',
            detail: { blockId: 7, html: '<p>7</p>', dependentsReload: true },
        });

        controller._onBlockSaved({ detail: { blockId: 7 } });

        expect(reloadSpy).toHaveBeenCalledTimes(1);
    });

    it('the render fallback swaps them too', async () => {
        global.fetch = vi.fn(() => Promise.resolve({
            ok: true,
            json: () => Promise.resolve({
                hotReload: true, html: '<p>7</p>', dependents: [{ id: 8, html: '<p>8</p>' }],
            }),
        }));

        await controller._refreshBlock(7);

        expect(replaced().map((message) => message.blockId)).toEqual([7, 8]);
    });

    it.each([
        ['adding', (c) => c._addBlock(3, 'source'), { id: 7, hotReload: true, html: '<p>7</p>' }],
        ['deleting', (c) => c._deleteBlock(7), { deleted: true }],
        ['moving', (c) => c._moveBlock(7, 3, 0), { moved: true }],
        ['duplicating', (c) => c._duplicateBlock(7), { id: 9, hotReload: true, html: '<p>9</p>' }],
        ['deleting a section', (c) => c._deleteSection(2), { deleted: true }],
        ['moving a section', (c) => c._moveSection(2, 'up'), { moved: true }],
        ['duplicating a section', (c) => c._duplicateSection(2), { id: 4, hotReload: true, html: '<section></section>' }],
    ])('%s swaps them in place', async (_, act, result) => {
        vi.spyOn(controller, '_mountSidebar').mockImplementation(() => {});
        reqSpy.mockResolvedValueOnce({ ...result, dependents: [{ id: 8, html: '<p>8</p>' }] });

        await act(controller);

        expect(replaced()).toContainEqual({ type: 'cb:block:replace', blockId: 8, html: '<p>8</p>', dependent: true });
        expect(reloadSpy).not.toHaveBeenCalled();
    });

    it('a move the server did not make swaps nothing', async () => {
        reqSpy.mockResolvedValueOnce({ moved: false });

        await controller._moveBlock(7, 3, 0);

        expect(replaced()).toEqual([]);
    });
});
