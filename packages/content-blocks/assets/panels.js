/**
 * Opens the tab or panel a URL fragment points at (`#anchor-2`, a panel's id,
 * anything inside one), and writes the anchor back when a click opens one.
 *
 * @see docs/internals/rendering.md#opening-a-tab-from-the-url
 */
const PANEL = '.cb-col[role="region"]';

function byId(id) {
    try {
        return document.getElementById(decodeURIComponent(id));
    } catch (_) {
        return document.getElementById(id);
    }
}

/** `#anchor-N`: the Nth panel (from 1) of the section whose anchor it is. */
function nthPanel(id) {
    const match = /^(.+)-([1-9][0-9]*)$/.exec(id);
    if (!match) return null;
    const section = byId(match[1]);
    if (!section || !section.classList.contains('cb-section')) return null;
    const panels = section.querySelectorAll(`:scope > .cb-row > ${PANEL}`);

    return panels[Number(match[2]) - 1] || null;
}

function openPanel(panel) {
    const toggle = byId(panel.id.replace(/-panel$/, ''));
    if (!(toggle instanceof HTMLInputElement) || toggle.checked) return false;
    toggle.checked = true;
    toggle.dispatchEvent(new Event('change', { bubbles: true }));

    return true;
}

/** The tab of a section shown as a tab, when `el` is in one. */
function openSectionTab(el) {
    const section = el && el.closest('[data-cb-tab-panel]');
    const radio = section && byId(section.getAttribute('data-cb-tab-panel'));
    if (!(radio instanceof HTMLInputElement) || radio.checked) return false;
    radio.checked = true;
    radio.dispatchEvent(new Event('change', { bubbles: true }));

    return true;
}

export function openFromHash(hash = window.location.hash) {
    opening = true;
    try {
        return open(hash);
    } finally {
        opening = false;
    }
}

function open(hash) {
    const id = (hash || '').replace(/^#/, '');
    if (id === '') return false;
    const target = byId(id);
    const panel = target ? target.closest(PANEL) : nthPanel(id);
    // A section tab first, then a panel of its own columns: both may be shut.
    const openedTab = openSectionTab(target || panel);
    if (!openedTab && !panel) return false;
    if (panel) openPanel(panel);
    // Hidden when the browser scrolled, so it found nothing to scroll to.
    const into = target || panel.closest('.cb-section');
    if (into) into.scrollIntoView({ block: 'start' });

    return true;
}

/**
 * The fragment naming what `input` opened, when its section has an anchor:
 * `#anchor` for a section tab, `#anchor-N` for a panel of its columns.
 */
export function hashFor(input) {
    if (!(input instanceof HTMLInputElement) || !input.checked) return null;
    const tabbed = [...document.querySelectorAll('[data-cb-tab-panel]')]
        .find((s) => s.getAttribute('data-cb-tab-panel') === input.id);
    if (tabbed) return tabbed.id ? `#${tabbed.id}` : null;
    const panel = byId(`${input.id}-panel`);
    const section = panel && panel.matches(PANEL) ? panel.closest('.cb-section') : null;
    if (!section || !section.id) return null;
    const panels = [...section.querySelectorAll(`:scope > .cb-row > ${PANEL}`)];
    const index = panels.indexOf(panel);

    return index < 0 ? null : `#${section.id}-${index + 1}`;
}

let opening = false;

// replaceState: no history entry per click, no hashchange, no scroll.
document.addEventListener('change', (event) => {
    if (opening) return;
    const hash = hashFor(event.target);
    if (hash && hash !== window.location.hash) {
        window.history.replaceState(window.history.state, '', hash);
    }
});

window.addEventListener('hashchange', () => openFromHash());
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => openFromHash(), { once: true });
} else {
    openFromHash();
}
