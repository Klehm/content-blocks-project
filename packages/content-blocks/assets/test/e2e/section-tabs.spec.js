import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * Sections shown as tabs: a group made from the toolbar, a tab added from
 * the nav, the tab nav as a way to select a section, and the phone layout.
 */

async function createFreshPage(page) {
    const slug = `e2e-stabs-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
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

async function addSection(frame, layout) {
    const before = await frame.locator('[data-cb-section-id]').count();
    await frame.locator(`.cb-add-section-tray__btn[data-cb-add-section="${layout}"]`).click();
    await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(before + 1);
}

async function publish(page) {
    const button = page.locator('.cb-shell__publish');
    await expect(button).toBeEnabled();
    await button.click();
    await expect(button).toBeDisabled({ timeout: 10000 });
}

/** Counts the section sidebar fetches answered so far. */
function sidebarMounts(page) {
    const mounts = { count: 0 };
    page.on('response', (r) => {
        if (/\/section\/\d+\/settings$/.test(r.url()) && r.request().method() === 'GET') {
            mounts.count += 1;
        }
    });
    return mounts;
}

/** Selects a section the way a click does, then runs a toolbar action. */
async function toolbarAction(page, frame, sectionId, action) {
    await page.locator('.cb-shell__iframe').evaluate((iframe, id) => {
        iframe.contentDocument.querySelector(`[data-cb-section-id="${id}"]`)
            ?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    }, sectionId);
    await frame.locator(`.cb-overlay-toolbar.is-visible .cb-overlay-toolbar__btn[data-cb-action="${action}"]`).click();
}

/** Types into a field of the section sidebar and waits for the save. */
async function fillSectionField(page, field, value) {
    const input = await reveal(page.locator(`.cb-shell__sidebar input[name$="[${field}]"]`));
    const saved = page.waitForResponse((r) => /\/section\/\d+\/settings$/.test(r.url())
        && r.request().method() === 'POST');
    await input.fill(value);
    await input.press('Tab');
    expect((await saved).ok()).toBe(true);
}

/** A page with one plain section turned into a group of two tabs. */
async function groupOfTwo(page) {
    const builderUrl = await createFreshPage(page);
    const frame = await openBuilder(page, builderUrl);
    await addSection(frame, 'full');
    const first = await frame.locator('[data-cb-section-id]').first().getAttribute('data-cb-section-id');

    // Typing before the sidebar is mounted again would be lost.
    const mounts = sidebarMounts(page);
    const made = page.waitForResponse((r) => /\/section\/\d+\/tabs$/.test(r.url()));
    await toolbarAction(page, frame, first, 'make-tabs');
    await made;
    const before = mounts.count;
    await expect.poll(() => mounts.count).toBeGreaterThan(before);
    const tabs = frame.locator('.cb-section-tabs__tab');
    await expect(tabs).toHaveCount(2);
    // The first tab's sidebar opens, to name it.
    await expect(page.locator('.cb-shell__sidebar')).toHaveAttribute('data-cb-sidebar-section-id', first);

    return { builderUrl, frame, first, tabs };
}

test('turning a section into tabs makes a group of two, undone in one step', async ({ page }) => {
    const { frame, tabs } = await groupOfTwo(page);

    await expect(frame.locator('[data-cb-tab-group]')).toHaveCount(1);
    await expect(frame.locator('[data-cb-section-id]')).toHaveCount(2);
    // A tab already: the toolbar no longer offers the action.
    await expect(frame.locator('[data-cb-section-id][data-cb-tab]')).toHaveCount(2);

    await page.keyboard.press('Control+z');
    await expect(tabs).toHaveCount(0);
    await expect(frame.locator('[data-cb-section-id]:not([data-cb-deleted="1"])')).toHaveCount(1);
});

test('the nav selects a tab, adds one, and follows its title', async ({ page }) => {
    const { frame, first, tabs } = await groupOfTwo(page);
    const sidebar = page.locator('.cb-shell__sidebar');

    // A new title relabels the tab in place: the preview is not reloaded.
    const iframe = page.locator('.cb-shell__iframe');
    await iframe.evaluate((el) => { el.contentWindow.cbKept = true; });
    await fillSectionField(page, 'tabTitle', 'Overview');
    await expect(tabs.first()).toContainText('Overview');
    expect(await iframe.evaluate((el) => el.contentWindow.cbKept === true)).toBe(true);

    // A click on the second tab shows its panel and opens its sidebar.
    const second = await tabs.nth(1).getAttribute('data-cb-tab-section');
    await tabs.nth(1).click();
    await expect(sidebar).toHaveAttribute('data-cb-sidebar-section-id', second);
    await expect(frame.locator(`[data-cb-section-id="${second}"]`)).toBeVisible();
    await expect(frame.locator(`[data-cb-section-id="${first}"]`)).toBeHidden();

    // + Tab adds a third, right after the last, and selects it.
    await frame.locator('.cb-section-tabs__add').click();
    await expect(tabs).toHaveCount(3);
    const third = await tabs.nth(2).getAttribute('data-cb-tab-section');
    await expect(sidebar).toHaveAttribute('data-cb-sidebar-section-id', third);
});

test('deleting the middle tab keeps one group', async ({ page }) => {
    const { frame, tabs } = await groupOfTwo(page);
    await frame.locator('.cb-section-tabs__add').click();
    await expect(tabs).toHaveCount(3);

    const middle = await tabs.nth(1).getAttribute('data-cb-tab-section');
    await toolbarAction(page, frame, middle, 'delete');

    await expect(frame.locator('.cb-section-tabs__tab:not(.cb-section-tabs__tab--deleted)')).toHaveCount(2);
    await expect(frame.locator('[data-cb-tab-group]')).toHaveCount(1);
});

test('the published group: tabs on desktop, an accordion with stacked columns on a phone', async ({ page, context }) => {
    const { builderUrl, frame, tabs } = await groupOfTwo(page);
    await fillSectionField(page, 'tabTitle', 'Overview');

    // The second tab shows its two columns as tabs of their own.
    const second = await tabs.nth(1).getAttribute('data-cb-tab-section');
    await tabs.nth(1).click();
    const sidebar = page.locator('.cb-shell__sidebar');
    await expect(sidebar).toHaveAttribute('data-cb-sidebar-section-id', second);
    await (await reveal(sidebar.locator('.cb-columns-editor__add'))).click();
    await expect(sidebar.locator('.cb-columns-editor__item')).toHaveCount(2);
    const saved = page.waitForResponse((r) => /\/section\/\d+\/settings$/.test(r.url())
        && r.request().method() === 'POST');
    await (await reveal(sidebar.locator('input[name$="[display]"][value="tabs"]'))).check();
    expect((await saved).ok()).toBe(true);
    // Nested on a phone is refused in the sidebar too.
    await expect(sidebar.locator('input[name$="[displayMobile]"][value="accordion"]')).toBeDisabled();
    await expect(frame.locator('.cb-section-tabs .cb-tabs__nav')).toHaveCount(1);

    await publish(page);

    const viewer = await context.newPage();
    const url = builderUrl.replace('/admin/page/', '/page/');

    await viewer.setViewportSize({ width: 1280, height: 900 });
    await viewer.goto(url);
    await expect(viewer.locator('.cb-section-tabs__tab')).toHaveCount(2);
    await expect(viewer.locator('.cb-section-tabs__tab').first()).toHaveText('Overview');
    await expect(viewer.locator('.cb-section-tabs__header').first()).toBeHidden();
    await expect(viewer.locator('.cb-col-title').first()).toBeHidden();

    await viewer.setViewportSize({ width: 390, height: 900 });
    await viewer.goto(url);
    await expect(viewer.locator('.cb-section-tabs__tab').first()).toBeHidden();
    await expect(viewer.locator('.cb-section-tabs__header')).toHaveCount(2);
    await expect(viewer.locator('.cb-section-tabs__header').first()).toBeVisible();

    // The second tab, opened from its header: columns stacked under titles.
    await viewer.locator('.cb-section-tabs__header').nth(1).click();
    const nested = viewer.locator('.cb-section-tabs__panels > .cb-section').nth(1);
    await expect(nested.locator(':scope > .cb-tabs__nav')).toBeHidden();
    await expect(nested.locator('.cb-col-title')).toHaveCount(2);
    await expect(nested.locator('.cb-col-title').first()).toBeVisible();
    await expect(nested.locator('.cb-col')).toHaveCount(2);
    // Empty columns have no height: read the display, not the box.
    const displays = await nested.locator('.cb-col')
        .evaluateAll((cols) => cols.map((c) => getComputedStyle(c).display));
    expect(displays).toEqual(['flex', 'flex']);

    await viewer.close();
});

test('the group takes its first tab\'s max width, and the nav aligns on it', async ({ page, context }) => {
    const { builderUrl, frame } = await groupOfTwo(page);
    const sidebar = page.locator('.cb-shell__sidebar');
    const group = frame.locator('[data-cb-tab-group]');
    await expect(group).not.toHaveAttribute('style', /--cb-tabs-max-w/);

    // Centered at 900: the group follows in place, no preview reload.
    const iframe = page.locator('.cb-shell__iframe');
    await iframe.evaluate((el) => { el.contentWindow.cbKept = true; });
    const centered = page.waitForResponse((r) => /\/section\/\d+\/settings$/.test(r.url())
        && r.request().method() === 'POST');
    await (await reveal(sidebar.locator('input[name$="[widthMode]"][value="centered"]'))).check();
    expect((await centered).ok()).toBe(true);
    await fillSectionField(page, 'maxWidth', '900');
    await expect(group).toHaveAttribute('style', /--cb-tabs-max-w:\s*900px/);
    expect(await iframe.evaluate((el) => el.contentWindow.cbKept === true)).toBe(true);

    await publish(page);

    const viewer = await context.newPage();
    await viewer.setViewportSize({ width: 1280, height: 900 });
    await viewer.goto(builderUrl.replace('/admin/page/', '/page/'));
    await expect(viewer.locator('.cb-section-tabs')).toHaveAttribute('style', '--cb-tabs-max-w: 900px');
    const nav = await viewer.locator('.cb-section-tabs__nav').boundingBox();
    const row = await viewer.locator('.cb-section-tabs__panels > .cb-section').first()
        .locator(':scope > .cb-row').boundingBox();
    expect(Math.round(nav.width)).toBe(900);
    expect(Math.abs(nav.x - row.x)).toBeLessThan(1);
    expect(Math.abs(nav.width - row.width)).toBeLessThan(1);
    await viewer.close();

    // Back to full width: the variable goes, the nav spans the group again.
    const full = page.waitForResponse((r) => /\/section\/\d+\/settings$/.test(r.url())
        && r.request().method() === 'POST');
    await (await reveal(sidebar.locator('input[name$="[widthMode]"][value="full"]'))).check();
    expect((await full).ok()).toBe(true);
    await expect(group).not.toHaveAttribute('style', /--cb-tabs-max-w/);
});
