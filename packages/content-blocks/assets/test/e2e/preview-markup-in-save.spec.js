import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * A sidebar save ships the preview markup: one request per edit, the preview
 * swapped without asking `/render`. See frontend.md, "The save carries the
 * preview markup".
 */

async function openBuilder(page) {
    const slug = `e2e-markup-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const response = await page.request.post('/page/create', {
        form: { title: `E2E ${slug}`, slug },
        maxRedirects: 0,
    });
    await page.goto(response.headers()['location']);
    await launchBuilder(page);
    await expect(page.locator('.cb-shell')).toBeVisible();

    return page.frameLocator('.cb-shell__iframe');
}

/** Every request the builder page sends from now on, by path. */
function recordRequests(page) {
    const paths = [];
    page.on('request', (request) => paths.push(new URL(request.url()).pathname));

    return paths;
}

const renders = (paths) => paths.filter((path) => /\/(block|section)\/\d+\/render$/.test(path));

test('a block edit is one request, and the preview follows', async ({ page }) => {
    const frame = await openBuilder(page);
    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="full"]').click();
    await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(1);
    await page.waitForTimeout(200);
    await frame.locator('.cb-add-block-inline').first().click();
    await frame.locator('.cb-overlay-popover button', { hasText: /^(Titre|Title)$/ }).click();
    await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(1);
    const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
    await expect(sidebar.locator('.cb-block__edit-form')).toBeVisible();
    await page.waitForTimeout(300);

    const paths = recordRequests(page);
    const input = sidebar.locator('.cb-block__edit-form input[type="text"]').first();
    await input.fill('Shipped with the save');
    await input.blur();

    await expect(frame.locator('[data-cb-block-id]').first())
        .toContainText('Shipped with the save', { timeout: 5000 });
    // Past the old 500 ms quiet period: no render was fetched behind it.
    await page.waitForTimeout(800);
    expect(paths.filter((path) => path.includes('/_components/'))).toHaveLength(1);
    expect(renders(paths)).toEqual([]);
});

test('a section settings edit is one request, and the preview follows', async ({ page }) => {
    const frame = await openBuilder(page);
    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="full"]').click();
    await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(1);
    const sidebar = page.locator('.cb-shell__sidebar');
    const centered = await reveal(sidebar.locator('input[name$="[widthMode]"][value="centered"]'));
    await page.waitForTimeout(300);

    const paths = recordRequests(page);
    await centered.check();

    await expect(frame.locator('[data-cb-section-id]').first())
        .toHaveClass(/cb-section--centered/, { timeout: 5000 });
    await page.waitForTimeout(800);
    expect(paths.filter((path) => /\/section\/\d+\/settings$/.test(path))).toHaveLength(1);
    expect(renders(paths)).toEqual([]);
});
