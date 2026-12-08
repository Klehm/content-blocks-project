import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';

/**
 * PreviewDependentInterface, through the sandbox's counter total
 * (apps/content-blocks-sandbox/src/ContentBlocks/Block/CounterTotalBlock.php):
 * editing, duplicating or deleting a counter re-renders the total in place.
 */

async function openBuilder(page) {
    const slug = `e2e-dependents-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const response = await page.request.post('/page/create', {
        form: { title: `E2E ${slug}`, slug },
        maxRedirects: 0,
    });
    const url = response.headers()['location'];
    await page.goto(url);
    await launchBuilder(page);

    return { frame: page.frameLocator('.cb-shell__iframe'), id: url.match(/\/admin\/page\/(\d+)/)[1] };
}

async function addBlock(page, frame, label, count) {
    const column = frame.locator('[data-cb-column-id]').first();
    await column.hover();
    await column.locator('.cb-add-block-inline').click();
    await frame.locator('.cb-overlay-popover button', { hasText: new RegExp(`^${label}$`) }).click();
    await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(count);
}

async function stampReloadSentinel(page) {
    await page.locator('.cb-shell__iframe').evaluate((el) => {
        el.contentWindow.__cbReloadSentinel = 'alive';
    });
}

const sentinelSurvived = (page) => page.locator('.cb-shell__iframe').evaluate(
    (el) => el.contentWindow.__cbReloadSentinel === 'alive',
);

async function clickInPreview(page, selector, n) {
    await page.locator('.cb-shell__iframe').evaluate((iframe, [sel, idx]) => {
        const els = iframe.contentDocument.querySelectorAll(sel);
        els[idx]?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    }, [selector, n]);
}

test('a total follows its counters without reloading the preview', async ({ page }) => {
    const { frame, id } = await openBuilder(page);
    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="full"]').click();
    await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(1);
    await page.waitForTimeout(200);

    // The total first: the counter added after it is what it must follow.
    await addBlock(page, frame, 'Total des compteurs', 1);
    const total = frame.locator('.demo-counter-total__value');
    await expect(total).toHaveText('0');
    await stampReloadSentinel(page);
    await addBlock(page, frame, 'Compteur', 2);

    const counterId = await frame.locator('[data-cb-block-id]').last().getAttribute('data-cb-block-id');
    const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
    await expect(sidebar).toHaveAttribute('data-cb-sidebar-block-id', counterId);
    const value = sidebar.locator('input[name="content_block[value]"]');
    await expect(value).toBeVisible();
    await page.waitForTimeout(300);
    await value.fill('5');
    await value.blur();
    await expect(total).toHaveText('5', { timeout: 5000 });

    await clickInPreview(page, '[data-cb-block-id]', 1);
    const toolbar = frame.locator('.cb-overlay-toolbar.is-visible');
    await toolbar.locator('.cb-overlay-toolbar__btn[data-cb-action="duplicate"]').click();
    await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(3);
    await expect(total).toHaveText('10');

    await clickInPreview(page, '[data-cb-block-id]', 2);
    await toolbar.locator('.cb-overlay-toolbar__btn[data-cb-action="delete"]').click();
    await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(2);
    await expect(total).toHaveText('5');
    expect(await sentinelSurvived(page)).toBe(true);

    // The public page reads the published counters, not the draft.
    const publish = page.locator('.cb-shell__publish');
    await publish.click();
    await expect(publish).toBeDisabled({ timeout: 10000 });
    // Publish reloads the preview: a click landing before that is lost.
    await page.waitForTimeout(400);
    await expect(async () => {
        await clickInPreview(page, '[data-cb-block-id]', 1);
        await expect(sidebar).toHaveAttribute('data-cb-sidebar-block-id', counterId, { timeout: 1000 });
    }).toPass({ timeout: 10000 });
    await expect(value).toBeVisible();
    await page.waitForTimeout(300);
    await value.fill('7');
    await value.blur();
    await expect(total).toHaveText('7', { timeout: 5000 });
    await page.goto(`/page/${id}`);
    await expect(page.locator('.demo-counter-total__value')).toHaveText('5');
});
