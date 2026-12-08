import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * Settings that change with the screen: visibility, columns per row, text
 * alignment and the size of a slider's peek.
 */

const WIDTHS = { desktop: 1200, tablet: 700, mobile: 400 };

async function createFreshPage(page) {
    const slug = `e2e-viewport-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const response = await page.request.post('/page/create', {
        form: { title: `E2E ${slug}`, slug },
        maxRedirects: 0,
    });
    const location = response.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');
    return location;
}

async function openBuilder(page, url) {
    await page.goto(url);
    await launchBuilder(page);
    await expect(page.locator('.cb-shell')).toBeVisible();
    const frame = page.frameLocator('.cb-shell__iframe');
    await expect(frame.locator('.cb-add-section-tray')).toBeVisible();
    return frame;
}

async function addBlock(frame, column, label) {
    await column.locator('.cb-add-block-inline').click({ position: { x: 8, y: 3 } });
    await frame.locator('.cb-overlay-popover button', { hasText: label }).click();
    await expect(column.locator('[data-cb-block-id]')).toHaveCount(1);
}

async function publish(page) {
    const button = page.locator('.cb-shell__publish');
    await expect(button).toBeEnabled();
    await button.click();
    await expect(button).toBeDisabled({ timeout: 10000 });
    await page.waitForTimeout(400);
}

const sectionSaved = (page) => page.waitForResponse((r) => /\/section\/\d+\/settings$/.test(r.url())
    && r.request().method() === 'POST');

test('a block and a section are hidden per screen, and stay selectable in the builder', async ({ page, context }) => {
    const builderUrl = await createFreshPage(page);
    const publicUrl = builderUrl.replace('/admin/page/', '/page/');
    const frame = await openBuilder(page, builderUrl);
    const sidebar = page.locator('.cb-shell__sidebar');

    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="full"]').click();
    await addBlock(frame, frame.locator('[data-cb-column-id]').first(), /^(Titre|Title)$/);
    const block = frame.locator('[data-cb-block-id]');
    const blockField = (value) => sidebar.locator(`input[name="content_block[_hiddenOn][]"][value="${value}"]`);
    await (await reveal(blockField('mobile'))).check();
    await expect(block).toHaveClass(/cb-hide-m/, { timeout: 10000 });

    // Two values survive the Live re-render, and one can be taken back.
    await blockField('desktop').check();
    await expect(block).toHaveClass(/cb-hide-d cb-hide-m/, { timeout: 10000 });
    await blockField('desktop').uncheck();
    await expect(block).not.toHaveClass(/cb-hide-d/, { timeout: 10000 });

    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="full"]').click();
    const section = frame.locator('.cb-section').nth(1);
    await expect(section).toBeVisible();
    const save = sectionSaved(page);
    await (await reveal(sidebar.locator('input[name$="[hiddenOn][]"][value="tablet"]'))).check();
    await save;
    await expect(section).toHaveClass(/cb-hide-t/);

    // A phone in the builder: the block is dimmed, and a click still opens it.
    await page.locator('.cb-shell__viewport-btn[data-cb-builder-viewport-param="mobile"]').click();
    await expect.poll(() => block.evaluate((el) => getComputedStyle(el).opacity)).toBe('0.35');
    await block.click();
    await expect(blockField('mobile')).toBeChecked();
    await reveal(blockField('mobile'));

    await publish(page);

    const viewer = await context.newPage();
    // The chromeless preview hides what visitors do not see.
    for (const url of [publicUrl, `${publicUrl}?cb_preview=1&cb_chrome=0`]) {
        await viewer.goto(url);
        for (const [viewport, width] of Object.entries(WIDTHS)) {
            await viewer.setViewportSize({ width, height: 800 });
            const display = (selector) => viewer.locator(selector).evaluate((el) => getComputedStyle(el).display);
            expect(await display('.cb-block.cb-hide-m') === 'none', `${url} block ${viewport}`).toBe(viewport === 'mobile');
            expect(await display('.cb-section.cb-hide-t') === 'none', `${url} section ${viewport}`).toBe(viewport === 'tablet');
        }
    }
    await viewer.close();
});

test('five columns go three per row, two on a phone', async ({ page, context }) => {
    const builderUrl = await createFreshPage(page);
    const frame = await openBuilder(page, builderUrl);
    const sidebar = page.locator('.cb-shell__sidebar');

    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="three_cols"]').click();
    const columns = frame.locator('.cb-section [data-cb-column-id]');
    for (const count of [4, 5]) {
        await (await reveal(sidebar.locator('.cb-columns-editor__add'))).click();
        await expect(columns).toHaveCount(count);
        await expect(sidebar.locator('.cb-columns-editor__item')).toHaveCount(count);
    }

    const field = (viewport) => sidebar.locator(`input[name$="[columnsPerRow][${viewport}]"]`);
    const row = sidebar.locator('.cb-form-row').filter({ has: page.locator('input[name$="[columnsPerRow][desktop]"]') });
    let save = sectionSaved(page);
    await (await reveal(field('desktop'))).fill('3');
    await save;
    await expect(sidebar.locator('.cb-col-widths')).toBeHidden();

    await expect(sidebar.locator('input[name$="[reverseOnMobile]"]')).toBeVisible();
    await row.locator('.cb-viewport-tabs__btn[data-viewport="mobile"]').click();
    save = sectionSaved(page);
    await field('mobile').fill('2');
    await save;
    await expect(sidebar.locator('input[name$="[reverseOnMobile]"]')).toBeHidden();
    await publish(page);

    const viewer = await context.newPage();
    await viewer.goto(builderUrl.replace('/admin/page/', '/page/'));
    const rows = async (width) => {
        await viewer.setViewportSize({ width, height: 800 });
        const boxes = await viewer.locator('.cb-section--cols-d > .cb-row > .cb-col')
            .evaluateAll((cols) => cols.map((c) => {
                const { top, width: w } = c.getBoundingClientRect();
                return { top, w: Math.round(w) };
            }));
        const byTop = new Map();
        boxes.forEach((b) => byTop.set(b.top, (byTop.get(b.top) ?? 0) + 1));
        return { counts: [...byTop.values()], widths: new Set(boxes.map((b) => b.w)).size };
    };
    // Empty columns have no height on the public page: give them one.
    await viewer.addStyleTag({ content: '.cb-col { min-height: 20px; }' });
    expect(await rows(WIDTHS.desktop)).toEqual({ counts: [3, 2], widths: 1 });
    expect(await rows(WIDTHS.mobile)).toEqual({ counts: [2, 2, 1], widths: 1 });
    await viewer.close();
});

test('a button group centred on a phone only', async ({ page, context }) => {
    const builderUrl = await createFreshPage(page);
    const frame = await openBuilder(page, builderUrl);
    const sidebar = page.locator('.cb-shell__sidebar');

    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="full"]').click();
    await addBlock(frame, frame.locator('[data-cb-column-id]').first(), /^(Groupe de boutons|Button group)$/);

    const selector = 'input[name$="[styling][textAlignMobile]"][value="center"]';
    const input = sidebar.locator(selector);
    await reveal(input);
    await expect(input).toBeHidden();
    await sidebar.locator('.cb-form-row').filter({ has: page.locator(selector) }).last()
        .locator('.cb-viewport-tabs__btn[data-viewport="mobile"]').click();
    await input.check();
    await expect(frame.locator('[data-cb-block-id]')).toHaveClass(/cb-block--text-m-center/, { timeout: 10000 });
    // The save re-rendered the form: the mobile tab is still the open one.
    await expect(input).toBeVisible();
    await expect(input).toBeChecked();
    await publish(page);

    const viewer = await context.newPage();
    await viewer.goto(builderUrl.replace('/admin/page/', '/page/'));
    const offset = async (width) => {
        await viewer.setViewportSize({ width, height: 800 });
        return viewer.locator('.cb-kit-btn-group').evaluate((el) => Math.round(
            el.firstElementChild.getBoundingClientRect().left - el.getBoundingClientRect().left,
        ));
    };
    expect(await offset(WIDTHS.desktop)).toBe(0);
    expect(await offset(WIDTHS.mobile)).toBeGreaterThan(0);
    await viewer.close();
});

test('the peek of a slider takes the size the editor sets', async ({ page }) => {
    const frame = await openBuilder(page, await createFreshPage(page));
    const sidebar = page.locator('.cb-shell__sidebar');

    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="two_cols"]').click();
    const size = sidebar.locator('input[name$="[sliderPeekSize]"]');
    await (await reveal(sidebar.locator('input[name$="[display]"][value="slider"]'))).check();
    await expect(size).toBeHidden();
    await sidebar.locator('input[name$="[sliderPeek]"]').check();
    const save = sectionSaved(page);
    await size.fill('30');
    await save;

    // 100% - 30% - the 16px gap, whatever the host put on the row.
    const ratio = () => frame.locator('.cb-section > .cb-row').first().evaluate((row) => {
        row.style.setProperty('--cb-slide-peek', '5%');
        return (row.firstElementChild.getBoundingClientRect().width + 16) / row.getBoundingClientRect().width;
    });
    await expect.poll(ratio).toBeCloseTo(0.7, 2);
});
