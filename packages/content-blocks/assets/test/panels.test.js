import { describe, it, expect, beforeEach, beforeAll, vi } from 'vitest';

let openFromHash;

beforeAll(async () => {
    Element.prototype.scrollIntoView = vi.fn();
    ({ openFromHash } = await import('../panels.js'));
});

// The markup section.html.twig renders for tabs, two columns, first open.
function tabs(anchor) {
    document.body.innerHTML = `
        <section class="cb-section"${anchor ? ` id="${anchor}"` : ''}>
            <input type="radio" class="cb-tabs__radio" name="cb-tabs-7" id="cb-tabs-7-0" checked>
            <input type="radio" class="cb-tabs__radio" name="cb-tabs-7" id="cb-tabs-7-1">
            <div class="cb-row">
                <div class="cb-col" id="cb-tabs-7-0-panel" role="region"></div>
                <div class="cb-col" id="cb-tabs-7-1-panel" role="region">
                    <p id="deep">inside</p>
                </div>
            </div>
        </section>`;
}

const second = () => document.getElementById('cb-tabs-7-1');

describe('panels: a tab or panel opened from the URL', () => {
    beforeEach(() => Element.prototype.scrollIntoView.mockClear());

    it('opens the Nth panel of the section an anchor names, from 1', () => {
        tabs('pricing');

        expect(openFromHash('#pricing-2')).toBe(true);
        expect(second().checked).toBe(true);
        expect(document.getElementById('cb-tabs-7-0').checked).toBe(false);
        expect(Element.prototype.scrollIntoView).toHaveBeenCalledTimes(1);
    });

    it('opens a panel named by its own id', () => {
        tabs();

        expect(openFromHash('#cb-tabs-7-1-panel')).toBe(true);
        expect(second().checked).toBe(true);
    });

    it('opens the panel an element sits in, and scrolls to that element', () => {
        tabs();

        openFromHash('#deep');

        expect(second().checked).toBe(true);
        expect(Element.prototype.scrollIntoView.mock.contexts[0].id).toBe('deep');
    });

    it('leaves alone what is not a panel, a missing one and the section itself', () => {
        tabs('pricing');

        expect(openFromHash('#pricing')).toBe(false);
        expect(openFromHash('#pricing-9')).toBe(false);
        expect(openFromHash('#elsewhere-2')).toBe(false);
        expect(openFromHash('')).toBe(false);
        expect(second().checked).toBe(false);
    });

    it('an element whose id ends in a number wins over the panel rule', () => {
        tabs('pricing');
        document.body.insertAdjacentHTML('beforeend', '<p id="pricing-2">elsewhere</p>');

        expect(openFromHash('#pricing-2')).toBe(false);
        expect(second().checked).toBe(false);
    });

    it('follows a later change of the hash', () => {
        tabs('pricing');

        window.location.hash = '#pricing-2';
        window.dispatchEvent(new HashChangeEvent('hashchange'));

        expect(second().checked).toBe(true);
    });

    it('an accordion checkbox opens too, and fires change', () => {
        document.body.innerHTML = `
            <section class="cb-section" id="faq"><div class="cb-row">
                <input type="checkbox" class="cb-accordion__toggle" id="cb-accordion-3-0">
                <label for="cb-accordion-3-0" class="cb-accordion__header">Q</label>
                <div class="cb-col" id="cb-accordion-3-0-panel" role="region"></div>
            </div></section>`;
        const toggle = document.getElementById('cb-accordion-3-0');
        const changed = vi.fn();
        toggle.addEventListener('change', changed);

        openFromHash('#faq-1');

        expect(toggle.checked).toBe(true);
        expect(changed).toHaveBeenCalledTimes(1);
    });

    describe('sections shown as tabs', () => {
        // A group of two section tabs, the second with column tabs.
        function group() {
            document.body.innerHTML = `
                <div class="cb-section-tabs">
                    <input type="radio" class="cb-section-tabs__radio" name="cb-stabs-5" id="cb-stabs-5-0" checked>
                    <input type="radio" class="cb-section-tabs__radio" name="cb-stabs-5" id="cb-stabs-5-1">
                    <div class="cb-section-tabs__panels">
                        <section class="cb-section" id="study" data-cb-tab-panel="cb-stabs-5-0"></section>
                        <section class="cb-section" id="pricing" data-cb-tab-panel="cb-stabs-5-1">
                            <input type="radio" class="cb-tabs__radio" name="cb-tabs-7" id="cb-tabs-7-0" checked>
                            <input type="radio" class="cb-tabs__radio" name="cb-tabs-7" id="cb-tabs-7-1">
                            <div class="cb-row">
                                <div class="cb-col" id="cb-tabs-7-0-panel" role="region"></div>
                                <div class="cb-col" id="cb-tabs-7-1-panel" role="region"><p id="deep"></p></div>
                            </div>
                        </section>
                    </div>
                </div>`;
        }
        const sectionTab = () => document.getElementById('cb-stabs-5-1');

        it('opens the tab of the section an anchor names', () => {
            group();

            expect(openFromHash('#pricing')).toBe(true);
            expect(sectionTab().checked).toBe(true);
            expect(second().checked).toBe(false);
        });

        it('opens the section tab and the column tab an `-N` anchor names', () => {
            group();

            expect(openFromHash('#pricing-2')).toBe(true);
            expect(sectionTab().checked).toBe(true);
            expect(second().checked).toBe(true);
            expect(Element.prototype.scrollIntoView).toHaveBeenCalledTimes(1);
        });

        it('opens both around an element deep inside', () => {
            group();

            openFromHash('#deep');

            expect(sectionTab().checked).toBe(true);
            expect(second().checked).toBe(true);
        });
    });
});
