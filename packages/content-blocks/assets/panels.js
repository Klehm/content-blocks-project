/**
 * Opens the tab or accordion panel a URL fragment points at: `#anchor-2`, a
 * panel's own id, or anything inside a closed panel or section tab.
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
    const id = (hash || '').replace(/^#/, '');
    if (id === '') return false;
    const target = byId(id);
    if (openSectionTab(target || nthPanel(id))) {
        (target || nthPanel(id)).scrollIntoView({ block: 'start' });
        if (!target || !target.closest(PANEL)) return true;
    }
    const panel = target ? target.closest(PANEL) : nthPanel(id);
    if (!panel) return false;
    openPanel(panel);
    // Hidden when the browser scrolled, so it found nothing to scroll to.
    const into = target || panel.closest('.cb-section');
    if (into) into.scrollIntoView({ block: 'start' });

    return true;
}

window.addEventListener('hashchange', () => openFromHash());
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => openFromHash(), { once: true });
} else {
    openFromHash();
}
