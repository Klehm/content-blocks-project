import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * The published page does not move until Publish is pressed.
 *
 * The unit-level guarantee lives in
 * `tests/Rendering/PublishedRenderImmutabilityTest.php`; this is the same
 * contract observed the way an editor's visitors observe it — a real browser,
 * a real database, the sandbox's own public route, and the builder driven
 * through its actual buttons.
 *
 * The bug this pins down was reported from a live site: an editor rearranged a
 * page without publishing and the public page changed under them, into
 * something that matched neither the old page nor the builder. It had several
 * causes at once (the public render honoured the draft `deleted` flag, showed
 * sections that had never been published, and followed a block dragged into
 * another column), so the assertion here is deliberately blunt: the public
 * markup must come back byte for byte. So must the JSON of the same page.
 */

/**
 * A render cache key of its own (the sandbox's `cb_e2e_cache` cookie): the net
 * compares renders, never a page the cache kept from before.
 */
async function uncached(context, page) {
    await context.addCookies([{
        name: 'cb_e2e_cache',
        value: String(Math.random()),
        url: new URL(page.url()).origin,
    }]);
}

async function createFreshPage(page) {
    const slug = `e2e-immutable-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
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

    return page.frameLocator('.cb-shell__iframe');
}

async function addSection(page, frame, layout) {
    const before = await frame.locator('[data-cb-section-id]').count();
    await frame.locator(`.cb-add-section-tray__btn[data-cb-add-section="${layout}"]`).click();
    await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(before + 1);
    await page.waitForTimeout(250);
}

/** Adds a Title block through the nth "+ Block" pill of the preview. */
async function addBlock(page, frame, pillIndex) {
    const before = await frame.locator('[data-cb-block-id]').count();
    await frame.locator('.cb-add-block-inline').nth(pillIndex).click({ position: { x: 8, y: 3 } });
    await frame.locator('.cb-overlay-popover button', { hasText: /^(Titre|Title)$/ }).click();
    await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(before + 1);
    await page.waitForTimeout(250);
}

/**
 * Clicks the overlay toolbar's delete button for the first matching element.
 */
async function deleteViaToolbar(page, frame, selector) {
    await page.locator('.cb-shell__iframe').evaluate((iframe, sel) => {
        iframe.contentDocument.querySelector(sel)
            ?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    }, selector);
    await frame.locator('.cb-overlay-toolbar.is-visible .cb-overlay-toolbar__btn[data-cb-action="delete"]').click();
    await page.waitForTimeout(400);
}

async function publish(page) {
    const button = page.locator('.cb-shell__publish');
    await expect(button).toBeEnabled();
    await button.click();
    await expect(button).toBeDisabled({ timeout: 10000 });
    await page.waitForTimeout(400);
}

/**
 * Drives the block-move endpoint the drag-and-drop handler calls. A synthetic
 * HTML5 drag across two columns is the one interaction Playwright cannot
 * reproduce faithfully, and the endpoint is the whole of what the drag does.
 */
async function moveBlockToColumn(page, frame, blockIndex, columnIndex) {
    const blockId = await frame.locator('[data-cb-block-id]').nth(blockIndex).getAttribute('data-cb-block-id');
    const columnId = await frame.locator('[data-cb-column-id]').nth(columnIndex).getAttribute('data-cb-column-id');
    const token = await page.locator('[data-cb-csrf-token]').first().getAttribute('data-cb-csrf-token');

    const response = await page.request.post(`/admin/content-blocks/block/${blockId}/move`, {
        headers: { 'X-CSRF-Token': token, 'Content-Type': 'application/json' },
        data: { toColumnId: Number(columnId), position: 0 },
    });
    expect(response.ok()).toBeTruthy();
}

test('no builder action changes the published page until Publish', async ({ page, context }) => {
    const builderUrl = await createFreshPage(page);
    const frame = await openBuilder(page, builderUrl);

    // A published starting point: two columns with a block each, plus a
    // second, single-column section — enough shape for a delete, a reorder
    // and a cross-column move to have somewhere to go.
    await addSection(page, frame, 'two_cols');
    await addBlock(page, frame, 0);
    await addBlock(page, frame, 1);
    await addSection(page, frame, 'full');
    await addBlock(page, frame, 2);
    await publish(page);

    // The public page, read the way a visitor reads it.
    const publicUrl = builderUrl.replace('/admin/page/', '/page/');
    const viewer = await context.newPage();
    // The markup and the JSON a headless front reads: both public renders.
    const publicMarkup = async () => {
        await uncached(context, page);
        await viewer.goto(publicUrl);
        const json = await viewer.request.get(publicUrl.replace('/page/', '/api/page/'));

        return await viewer.locator('.cb-content-area').innerHTML() + '\n' + await json.text();
    };

    const published = await publicMarkup();
    expect(published).toContain('cb-block');
    expect(published).toContain('"type":"title"');

    // ---- A full editing session, nothing published ----

    // Add a section, and a block inside it.
    await addSection(page, frame, 'two_cols');
    await addBlock(page, frame, 3);
    expect(await publicMarkup()).toBe(published);

    // Delete a block that IS published.
    await deleteViaToolbar(page, frame, '[data-cb-block-id]');
    expect(await publicMarkup()).toBe(published);

    // Drag a published block into the other column.
    await moveBlockToColumn(page, frame, 0, 1);
    await page.reload();
    await launchBuilder(page);
    await expect(page.locator('.cb-shell')).toBeVisible();
    expect(await publicMarkup()).toBe(published);

    // Delete a whole published section.
    const reopened = page.frameLocator('.cb-shell__iframe');
    await deleteViaToolbar(page, reopened, '[data-cb-section-id]');
    expect(await publicMarkup()).toBe(published);

    // Walk the last action back, then forward again: undo replays an inverse
    // through the same draft fields, so it is a builder action like the rest.
    await page.keyboard.press('Control+z');
    await page.waitForTimeout(800);
    expect(await publicMarkup()).toBe(published);

    await page.keyboard.press('Control+Shift+z');
    await page.waitForTimeout(800);
    expect(await publicMarkup()).toBe(published);

    // Content added by the AI (the sandbox's demo provider), then the whole
    // page rewritten from it: sections deleted and written, all in the draft.
    for (const scope of ['add', 'edit_page']) {
        await page.locator('.cb-shell__ai').click();
        await page.locator('.cb-ai-dialog textarea').fill('A generated page');
        await page.locator(`.cb-ai-dialog input[value="${scope}"]`).check();
        await page.locator('.cb-ai-dialog__submit').click();
        await expect(page.locator('.cb-ai-dialog')).toBeHidden();
        expect(await publicMarkup()).toBe(published);
    }

    // ---- …and now Publish ----

    await publish(page);
    expect(await publicMarkup()).not.toBe(published);

    await viewer.close();
});

test('discarding a session leaves the published page exactly where it was', async ({ page, context }) => {
    const builderUrl = await createFreshPage(page);
    const frame = await openBuilder(page, builderUrl);

    await addSection(page, frame, 'two_cols');
    await addBlock(page, frame, 0);
    await addBlock(page, frame, 1);
    await publish(page);

    const publicUrl = builderUrl.replace('/admin/page/', '/page/');
    const viewer = await context.newPage();
    const publicMarkup = async () => {
        await uncached(context, page);
        await viewer.goto(publicUrl);

        return viewer.locator('.cb-content-area').innerHTML();
    };

    const published = await publicMarkup();

    // Delete first, then move: the toolbar needs the overlay bound to the
    // preview it is looking at, and the cross-column move is a server-side
    // action whose effect on the DOM this test never reads.
    await deleteViaToolbar(page, frame, '[data-cb-block-id]');
    await addSection(page, frame, 'full');
    await moveBlockToColumn(page, frame, 0, 1);

    expect(await publicMarkup()).toBe(published);

    page.once('dialog', (dialog) => dialog.accept());
    await page.locator('.cb-shell__discard').click();
    await expect(page.locator('.cb-shell__publish')).toBeDisabled({ timeout: 10000 });

    // Discard is the other exit from a session: it must land the public page
    // where it already was, and the draft with it.
    expect(await publicMarkup()).toBe(published);

    await viewer.close();
});

test('column edits and the tabs display wait for Publish too', async ({ page, context }) => {
    const builderUrl = await createFreshPage(page);
    const frame = await openBuilder(page, builderUrl);

    await addSection(page, frame, 'two_cols');
    await addBlock(page, frame, 0);
    await addBlock(page, frame, 1);
    await publish(page);

    const publicUrl = builderUrl.replace('/admin/page/', '/page/');
    const viewer = await context.newPage();
    const publicMarkup = async () => {
        await uncached(context, page);
        await viewer.goto(publicUrl);

        return viewer.locator('.cb-content-area').innerHTML();
    };
    const published = await publicMarkup();

    // Open the section's sidebar, where the columns are edited.
    await frame.locator('.cb-section-handle').first().click({ force: true });
    const sidebar = page.locator('.cb-shell__sidebar');
    const items = sidebar.locator('.cb-columns-editor__item');
    await expect(items).toHaveCount(2);

    // Adding a column re-spans the published ones in the draft only.
    await sidebar.locator('.cb-columns-editor__add').click();
    await expect(items).toHaveCount(3);
    expect(await publicMarkup()).toBe(published);

    // Naming a published column.
    const save = page.waitForResponse((r) => /\/column\/\d+\/settings$/.test(r.url()));
    await items.nth(0).locator('.cb-columns-editor__label').fill('Overview');
    await items.nth(0).locator('.cb-columns-editor__label').press('Tab');
    await save;
    expect(await publicMarkup()).toBe(published);

    // Styling a published column.
    const radius = sidebar.locator('.cb-column-style').first().locator('input[name$="[borderRadius][desktop][top]"]');
    const styled = page.waitForResponse((r) => /\/section\/\d+\/settings$/.test(r.url()) && r.request().method() === 'POST');
    await (await reveal(radius)).fill('16');
    await radius.press('Tab');
    await styled;
    await expect(frame.locator('.cb-col__inner')).toHaveCount(1);
    expect(await publicMarkup()).toBe(published);

    // Deleting a published column, blocks and all.
    await (await reveal(items.nth(1).locator('.cb-columns-editor__remove'))).click();
    await expect(items).toHaveCount(2);
    expect(await publicMarkup()).toBe(published);

    // Showing the section as tabs.
    const saved = page.waitForResponse((r) => /\/section\/\d+\/settings$/.test(r.url()) && r.request().method() === 'POST');
    await (await reveal(sidebar.locator('input[name$="[display]"][value="tabs"]'))).check();
    await saved;
    expect(await publicMarkup()).toBe(published);

    // Discard walks every one of them back.
    page.once('dialog', (dialog) => dialog.accept());
    await page.locator('.cb-shell__discard').click();
    await expect(page.locator('.cb-shell__publish')).toBeDisabled({ timeout: 10000 });
    expect(await publicMarkup()).toBe(published);
    await expect.poll(() => frame.locator('[data-cb-column-id]:not([data-cb-deleted="1"])').count()).toBe(2);
    await expect(frame.locator('.cb-col--col-6')).toHaveCount(2);

    await viewer.close();
});

test('sections turned into tabs wait for Publish too', async ({ page, context }) => {
    const builderUrl = await createFreshPage(page);
    const frame = await openBuilder(page, builderUrl);

    await addSection(page, frame, 'full');
    await addBlock(page, frame, 0);
    await publish(page);

    const publicUrl = builderUrl.replace('/admin/page/', '/page/');
    const viewer = await context.newPage();
    const publicMarkup = async () => {
        await uncached(context, page);
        await viewer.goto(publicUrl);
        const json = await viewer.request.get(publicUrl.replace('/page/', '/api/page/'));

        return await viewer.locator('.cb-content-area').innerHTML() + '\n' + await json.text();
    };
    const published = await publicMarkup();

    // Turn into tabs, from the section toolbar.
    await page.locator('.cb-shell__iframe').evaluate((iframe) => {
        iframe.contentDocument.querySelector('[data-cb-section-id]')
            ?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    });
    await frame.locator('.cb-overlay-toolbar.is-visible .cb-overlay-toolbar__btn[data-cb-action="make-tabs"]').click();
    await expect(frame.locator('.cb-section-tabs__tab')).toHaveCount(2);
    expect(await publicMarkup()).toBe(published);

    // + Tab, from the group's nav.
    await frame.locator('.cb-section-tabs__add').click();
    await expect(frame.locator('.cb-section-tabs__tab')).toHaveCount(3);
    expect(await publicMarkup()).toBe(published);

    await publish(page);
    const after = await publicMarkup();
    expect(after).not.toBe(published);
    expect(after).toContain('cb-section-tabs__nav');

    await viewer.close();
});
