import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * A section's anchor (its `id`), a tab or panel opened from the URL
 * (`#anchor-2`), and a slider showing a glimpse of its next slide.
 */

async function createFreshPage(page) {
    const slug = `e2e-anchor-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const response = await page.request.post('/page/create', {
        form: { title: `E2E ${slug}`, slug },
        maxRedirects: 0,
    });
    const location = response.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');
    return location;
}

async function builderWithSection(page, layout) {
    const url = await createFreshPage(page);
    await page.goto(url);
    await launchBuilder(page);
    const frame = page.frameLocator('.cb-shell__iframe');
    await frame.locator(`.cb-add-section-tray__btn[data-cb-add-section="${layout}"]`).click();
    await expect(frame.locator('[data-cb-section-id]')).toHaveCount(1);
    await frame.locator('.cb-section-handle').first().click({ force: true });
    await expect(page.locator('.cb-shell__sidebar input[name$="[anchor]"]')).toBeAttached();

    return { url, frame };
}

function settingsSaved(page) {
    return page.waitForResponse((r) => /\/section\/\d+\/settings$/.test(r.url())
        && r.request().method() === 'POST');
}

async function chooseDesktopDisplay(page, value) {
    const row = await reveal(page.locator('.cb-shell__sidebar .cb-display-row'));
    const saved = settingsSaved(page);
    await row.locator(`input[name$="[display]"][value="${value}"]`).check();
    expect((await saved).ok()).toBe(true);
}

async function setAnchor(page, value) {
    const field = await reveal(page.locator('.cb-shell__sidebar input[name$="[anchor]"]'));
    const saved = settingsSaved(page);
    await field.fill(value);
    await field.blur();

    return saved;
}

async function publish(page) {
    const button = page.locator('.cb-shell__publish');
    await expect(button).toBeEnabled();
    await button.click();
    await expect(button).toBeDisabled({ timeout: 10000 });
}

const publicUrl = (builderUrl) => builderUrl.replace('/admin/page/', '/page/');
const shown = (locator) => locator.evaluate((el) => getComputedStyle(el).display !== 'none');

test('a tab opens from the URL of its section anchor', async ({ page, context }) => {
    const { url, frame } = await builderWithSection(page, 'two_cols');
    await chooseDesktopDisplay(page, 'tabs');
    // A pasted hash and a space are cleaned away on save.
    expect((await setAnchor(page, '#Our prices')).ok()).toBe(true);
    await expect(frame.locator('section#Our-prices')).toHaveCount(1);

    // The sidebar gives the page link to copy, anchor included.
    const link = page.locator('.cb-shell__sidebar .cb-anchor-link');
    const expected = new URL(`${publicUrl(url)}#Our-prices`, page.url()).href;
    await expect(link.locator('.cb-anchor-link__url')).toHaveText(expected);
    await context.grantPermissions(['clipboard-read', 'clipboard-write']);
    await link.getByRole('button').click();
    await expect.poll(() => page.evaluate(() => navigator.clipboard.readText())).toBe(expected);
    await publish(page);

    const viewer = await context.newPage();
    await viewer.goto(`${publicUrl(url)}#Our-prices-2`);
    const section = viewer.locator('section#Our-prices');
    const panels = section.locator(':scope > .cb-row > .cb-col[role="region"]');
    await expect(panels).toHaveCount(2);
    await expect.poll(() => shown(panels.nth(1))).toBe(true);
    expect(await shown(panels.nth(0))).toBe(false);

    // A later link on the same page follows too.
    await viewer.evaluate(() => { window.location.hash = 'Our-prices-1'; });
    await expect.poll(() => shown(panels.nth(0))).toBe(true);
    expect(await shown(panels.nth(1))).toBe(false);

    // A click on a tab puts its link in the address bar, no history entry.
    const entries = await viewer.evaluate(() => window.history.length);
    await section.locator('.cb-tabs__tab').nth(1).click();
    await expect.poll(() => shown(panels.nth(1))).toBe(true);
    expect(new URL(viewer.url()).hash).toBe('#Our-prices-2');
    expect(await viewer.evaluate(() => window.history.length)).toBe(entries);
});

test('an anchor that cannot be an id is refused with its reason', async ({ page }) => {
    const { frame } = await builderWithSection(page, 'full');

    expect((await setAnchor(page, '2-prix')).status()).toBe(422);

    await expect(page.locator('.cb-shell__sidebar')).toContainText(/letter|lettre/i);
    await expect(frame.locator('section[id]')).toHaveCount(0);
});

test('a slider may show a glimpse of the next slide', async ({ page, context }) => {
    const { url } = await builderWithSection(page, 'three_cols');
    await chooseDesktopDisplay(page, 'slider');
    const peek = await reveal(page.locator('.cb-shell__sidebar input[name$="[sliderPeek]"]'));
    const saved = settingsSaved(page);
    await peek.check();
    expect((await saved).ok()).toBe(true);
    await publish(page);

    const viewer = await context.newPage();
    await viewer.setViewportSize({ width: 1200, height: 800 });
    await viewer.goto(publicUrl(url));
    const row = viewer.locator('.cb-section--slider-peek > .cb-row');
    const sizes = await row.evaluate((el) => {
        const box = el.getBoundingClientRect();
        const [first, second] = [...el.children].filter((c) => c.matches('.cb-col'));

        return {
            row: box.width,
            first: first.getBoundingClientRect().width,
            secondLeft: second.getBoundingClientRect().left - box.left,
        };
    });
    // One slide per view, and the next one starts inside the row.
    expect(sizes.first).toBeLessThan(sizes.row * 0.95);
    expect(sizes.secondLeft).toBeLessThan(sizes.row);
});
