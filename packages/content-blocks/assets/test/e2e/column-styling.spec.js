import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * A column is styled from its section's sidebar. A styled column wraps its
 * blocks in `.cb-col__inner`, so padding never makes it wider than its span.
 */

async function createFreshPage(page) {
    const slug = `e2e-colstyle-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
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

async function publish(page) {
    const button = page.locator('.cb-shell__publish');
    await expect(button).toBeEnabled();
    await button.click();
    await expect(button).toBeDisabled({ timeout: 10000 });
    await page.waitForTimeout(400);
}

const sectionSaved = (page) => page.waitForResponse((r) => /\/section\/\d+\/settings$/.test(r.url())
    && r.request().method() === 'POST');

/**
 * Adds a Title block to a column and waits for its sidebar to land: typing
 * before that goes into a form a late mount replaces.
 */
async function addTitle(page, frame, column) {
    const before = await frame.locator('[data-cb-block-id]').count();
    // "+ Block" takes clicks only while its section is hovered.
    await column.hover();
    await column.locator('.cb-add-block-inline').click({ position: { x: 8, y: 3 } });
    await frame.locator('.cb-overlay-popover button', { hasText: /^(Titre|Title)$/ }).click();
    await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(before + 1);
    const id = await frame.locator('[data-cb-block-id]').last().getAttribute('data-cb-block-id');
    await expect(page.locator('.cb-shell__sidebar')).toHaveAttribute('data-cb-sidebar-block-id', id);
}

/** Adds a two-column section and waits for its sidebar to land. */
async function addSection(page, frame) {
    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="two_cols"]').click();
    await expect(page.locator('.cb-shell__sidebar')).toHaveAttribute('data-cb-sidebar-section-id', /\d+/);
    await expect(page.locator('.cb-shell__sidebar .cb-column-style')).toHaveCount(2);
}

/** Opens the first section's sidebar and waits for it to land. */
async function selectSection(page, frame) {
    const section = frame.locator('[data-cb-section-id]').first();
    const id = await section.getAttribute('data-cb-section-id');
    await frame.locator('.cb-section-handle').first().click({ force: true });
    await expect(page.locator('.cb-shell__sidebar')).toHaveAttribute('data-cb-sidebar-section-id', id);
    await expect(page.locator('.cb-shell__sidebar .cb-column-style')).toHaveCount(2);
}

/** Width of the live columns, in order. */
function widths(scope) {
    return scope.locator('.cb-row > .cb-col').evaluateAll((cols) => cols
        .filter((c) => getComputedStyle(c).display !== 'none')
        .map((c) => Math.round(c.getBoundingClientRect().width)));
}

test('a styled column keeps its width, its blocks and reaches the page on Publish', async ({ page, context }) => {
    const builderUrl = await createFreshPage(page);
    const frame = await openBuilder(page, builderUrl);
    const sidebar = page.locator('.cb-shell__sidebar');

    await addSection(page, frame);
    const first = frame.locator('[data-cb-column-id]').first();
    await addTitle(page, frame, first);
    await expect(first.locator('[data-cb-block-id]')).toHaveCount(1);
    const blockId = await first.locator('[data-cb-block-id]').getAttribute('data-cb-block-id');

    // One panel per column.
    await selectSection(page, frame);
    const panels = sidebar.locator('.cb-column-style');
    // The sandbox's ornament fields extend StylingType: a column would drop
    // them, so its tab does not offer them.
    await expect(sidebar.locator('input[name$="[styling][ornamentCorner]"]').first()).toBeAttached();
    await expect(panels.locator('input[name*="ornament"]')).toHaveCount(0);

    const top = panels.first().locator('input[name$="[padding][desktop][top]"]');
    let save = sectionSaved(page);
    await (await reveal(top)).fill('40');
    await top.press('Tab');
    await save;

    // One corner only: unlinked, like padding's sides (empty starts linked).
    const radius = panels.first().locator('input[name$="[borderRadius][desktop][top]"]');
    const link = panels.first()
        .locator('.cb-box-spacing:has(input[name$="[borderRadius][desktop][top]"]) .cb-box-spacing__link');
    await expect(link).toHaveAttribute('aria-pressed', 'true');
    await link.click();
    save = sectionSaved(page);
    await radius.fill('16');
    await radius.press('Tab');
    await save;

    // Patched in place: the block moved into the wrapper, still the same node.
    const inner = first.locator(':scope > .cb-col__inner');
    await expect(inner).toHaveCount(1);
    await expect(first).toHaveClass(/cb-col--styled/);
    await expect(inner.locator(`[data-cb-block-id="${blockId}"]`)).toHaveCount(1);
    await expect(inner.locator('.cb-add-block-inline')).toHaveCount(1);
    // The save answers before the preview is patched: poll.
    await expect.poll(() => inner.evaluate((el) => getComputedStyle(el).paddingTop)).toBe('40px');
    await expect.poll(() => inner.evaluate((el) => getComputedStyle(el).borderTopLeftRadius)).toBe('16px');
    expect(await inner.evaluate((el) => getComputedStyle(el).borderTopRightRadius)).toBe('0px');
    const [a, b] = await widths(frame.locator('.cb-section').first());
    expect(Math.abs(a - b)).toBeLessThanOrEqual(1);

    // A block added afterwards lands inside the wrapper too.
    await addTitle(page, frame, inner);
    await expect(inner.locator('[data-cb-block-id]')).toHaveCount(2);

    await publish(page);
    const viewer = await context.newPage();
    await viewer.goto(builderUrl.replace('/admin/page/', '/page/'));
    const publicFirst = viewer.locator('.cb-col').first();
    await expect(publicFirst.locator(':scope > .cb-col__inner > .cb-block')).toHaveCount(2);
    await expect(viewer.locator('.cb-col__inner')).toHaveCount(1);
    const [pa, pb] = await widths(viewer.locator('.cb-section').first());
    expect(Math.abs(pa - pb)).toBeLessThanOrEqual(1);
    await viewer.close();
});

test('clearing a column style takes the wrapper away, its blocks stay', async ({ page }) => {
    const frame = await openBuilder(page, await createFreshPage(page));
    const sidebar = page.locator('.cb-shell__sidebar');

    await addSection(page, frame);
    const first = frame.locator('[data-cb-column-id]').first();
    await addTitle(page, frame, first);
    await expect(first.locator('[data-cb-block-id]')).toHaveCount(1);

    await selectSection(page, frame);
    const panel = sidebar.locator('.cb-column-style').first();
    const radius = panel.locator('input[name$="[borderRadius][desktop][top]"]');
    await reveal(radius);
    // Linked while empty: one value sets the four corners.
    await expect(panel.locator('.cb-box-spacing:has(input[name$="[borderRadius][desktop][top]"]) .cb-box-spacing__link'))
        .toHaveAttribute('aria-pressed', 'true');
    let save = sectionSaved(page);
    await radius.fill('12');
    await radius.press('Tab');
    await save;
    const inner = first.locator(':scope > .cb-col__inner');
    await expect(inner).toHaveCount(1);
    await expect.poll(() => inner.evaluate((el) => getComputedStyle(el).borderRadius)).toBe('12px');

    // Square on a phone: the mobile tab of the same field.
    const row = panel.locator('.cb-form-row:has(input[name$="[borderRadius][desktop][top]"])');
    await row.locator('.cb-viewport-tabs__btn[data-viewport="mobile"]').click();
    const mobile = panel.locator('input[name$="[borderRadius][mobile][top]"]');
    save = sectionSaved(page);
    await mobile.fill('0');
    await mobile.press('Tab');
    await save;
    await page.locator('.cb-shell__viewport-btn[data-cb-builder-viewport-param="mobile"]').click();
    await expect.poll(() => inner.evaluate((el) => getComputedStyle(el).borderRadius)).toBe('0px');
    await page.locator('.cb-shell__viewport-btn[data-cb-builder-viewport-param="desktop"]').click();
    await expect.poll(() => inner.evaluate((el) => getComputedStyle(el).borderRadius)).toBe('12px');
    await row.locator('.cb-viewport-tabs__btn[data-viewport="desktop"]').click();

    save = sectionSaved(page);
    await radius.fill('');
    await radius.press('Tab');
    await save;
    await expect(first.locator(':scope > .cb-col__inner')).toHaveCount(0);
    await expect(first.locator(':scope > [data-cb-block-id]')).toHaveCount(1);

});

test('the veil of a column image waits for the image, in its own panel', async ({ page }) => {
    const frame = await openBuilder(page, await createFreshPage(page));
    const sidebar = page.locator('.cb-shell__sidebar');

    await addSection(page, frame);

    const panel = sidebar.locator('.cb-column-style').nth(1);
    const upload = panel.locator('.cb-image-upload');
    await reveal(upload);
    const opacity = panel.locator('input[name$="[overlayOpacity]"]');
    await expect(opacity).toBeHidden();
    await upload.locator('.cb-image-upload__path-toggle').click();
    const save = sectionSaved(page);
    await upload.locator('.cb-image-upload__path').fill('/uploads/e2e-col.jpg');
    await upload.locator('.cb-image-upload__path').press('Enter');
    await save;
    await expect(opacity).toBeVisible();
    // The first column has no image: its veil stays hidden.
    await reveal(sidebar.locator('.cb-column-style').first().locator('.cb-image-upload'));
    await expect(sidebar.locator('.cb-column-style').first().locator('input[name$="[overlayOpacity]"]')).toBeHidden();

    const second = frame.locator('[data-cb-column-id]').nth(1);
    await expect(second).toHaveClass(/cb-col--bg-image/, { timeout: 10000 });
    await expect.poll(() => second.getAttribute('style')).toMatch(/--cb-c-bg-img:url\("[^"]*\/uploads\/e2e-col\.jpg"\)/);
});
