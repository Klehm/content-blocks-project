import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { test, expect } from './helpers/test.js';

/**
 * Rows that scroll sideways never scroll up and down: a child a fraction of a
 * pixel taller than its row used to make the row a vertical scroller, which
 * caught a finger's vertical swipe and kept the page from moving.
 */

const css = (path) => readFileSync(join(__dirname, path), 'utf8');
const LAYOUT = css('../../styles/layout.css');
const KIT = css('../../../../content-blocks-kit/assets/styles/kit.css');

// Each row is 244px with a child of 244.1px, the case met on a real site.
// It does not shrink, as a card with its content does not.
const child = '<div style="height:244.1px;flex-shrink:0;background:#ccc">x</div>';
const cols = (n) => Array.from({ length: n }, () => `<div class="cb-col">${child}</div>`).join('');
const slides = (n) => Array.from({ length: n }, () => child).join('');

const ROWS = {
    'section slider': `<section class="cb-section cb-section--display-slider">
        <div class="cb-row" style="height:244px">${cols(4)}</div></section>`,
    'responsive section, mobile slider': `<section class="cb-section cb-section--responsive
        cb-section--display-grid cb-section--t-grid cb-section--m-slider">
        <div class="cb-row" style="height:244px">${cols(4)}</div></section>`,
    'block carousel': `<div data-cb-slider class="cb-slider-d-on cb-slider-t-on cb-slider-m-on">
        <div class="cb-slider__track" style="height:244px">${slides(4)}</div></div>`,
    'kit gallery slider': `<div class="cb-kit-gallery cb-kit-gallery--slider">
        <div class="cb-kit-gallery__track" style="height:244px">${slides(4)}</div></div>`,
};
const SCROLLER = '.cb-row, .cb-slider__track, .cb-kit-gallery__track';

async function mount(page, row, overflowY = null) {
    const override = overflowY ? `${SCROLLER} { overflow-y: ${overflowY} !important; }` : '';
    await page.setContent(`<!doctype html><html><head>
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <style>${LAYOUT}\n${KIT}\n${override}</style></head>
        <body style="margin:0"><div style="height:150px"></div>${row}
        <div style="height:2000px"></div></body></html>`);
}

/** A finger dragged 225px upward, starting on the row. */
async function swipeUp(page) {
    const box = await page.locator(SCROLLER).first().boundingBox();
    const cdp = await page.context().newCDPSession(page);
    const x = Math.round(box.x + box.width / 2);
    let y = Math.round(box.y + box.height - 10);
    const touch = (type) => cdp.send('Input.dispatchTouchEvent', {
        type, touchPoints: type === 'touchEnd' ? [] : [{ x, y }],
    });
    await touch('touchStart');
    for (let i = 0; i < 15; i++) {
        y -= 15;
        await touch('touchMove');
    }
    await touch('touchEnd');
}

test.describe('sideways rows on a phone', () => {
    test.use({ viewport: { width: 390, height: 700 }, hasTouch: true, isMobile: true });

    for (const [name, row] of Object.entries(ROWS)) {
        test(`${name}: scrolls sideways only, a vertical swipe moves the page`, async ({ page }) => {
            await mount(page, row);
            const scroller = page.locator(SCROLLER).first();
            await expect(scroller).toHaveCSS('overflow-x', 'auto');
            await expect(scroller).toHaveCSS('overflow-y', 'hidden');

            await swipeUp(page);
            await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(50);
            expect(await scroller.evaluate((el) => el.scrollTop)).toBe(0);
        });
    }

    test('the swipe does reach the row: an auto overflow-y scrolls it', async ({ page }) => {
        // Otherwise the tests above would pass on a row the swipe never met.
        await mount(page, ROWS['section slider'].replace('244.1px', '260px'), 'auto');
        await swipeUp(page);
        await expect.poll(() => page.locator(SCROLLER).first().evaluate((el) => el.scrollTop)).toBeGreaterThan(0);
    });
});
