import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * A kit image at full width takes a fixed height per viewport: a photo
 * banner edge to edge, with no custom width capping it.
 */

async function createFreshPage(page) {
    const slug = `e2e-kitbanner-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const r = await page.request.post('/page/create', { form: { title: `E2E ${slug}`, slug }, maxRedirects: 0 });
    const location = r.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');
    return location;
}

test('a full image offers the fixed height, fills the row and changes height on a phone', async ({ page, context }) => {
    const name = `Tpl kitbanner ${Date.now()}`;
    await page.request.post('/test-fixtures/section-template', {
        data: {
            name,
            blockTypes: ['image'],
            contentVersion: null,
            payload: {
                format: 'content-blocks/section-v1',
                layout: 'full',
                settings: null,
                columns: [{
                    preset: 'col-12',
                    blocks: [{ type: 'image', data: {
                        src: '/test-fixtures/pixel', alt: '', size: 'md', align: 'center', fit: 'cover',
                    } }],
                }],
            },
        },
    });

    const url = await createFreshPage(page);
    await page.goto(url);
    await launchBuilder(page);
    const frame = page.frameLocator('.cb-shell__iframe');
    await page.locator('.cb-sidebar-library .cb-template-picker__search').fill(name);
    await expect.poll(() => page.locator('.cb-template-picker__item-btn').count()).toBe(1);
    await page.locator('.cb-template-picker__item-btn').first().click();
    await frame.locator('[data-cb-block-id]').first().click();

    const form = page.locator('.cb-shell__sidebar .cb-block__edit-form');
    const size = form.locator('select[name$="[size]"]');
    const auto = form.locator('input[type=checkbox][name$="[customHeightAuto]"]');
    const width = form.locator('[name$="[customWidth]"]').first();
    await reveal(size);
    await expect(auto).toBeHidden();
    // A per-viewport row names itself in the block's own translation domain:
    // a raw key was one unbreakable word, wider than the sidebar.
    await expect(form.locator('.cb-form-row__header > .cb-form-label', { hasText: 'cb_kit.' })).toHaveCount(0);
    const overflow = await page.locator('.cb-shell__sidebar-content')
        .evaluate((el) => el.scrollWidth - el.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);

    await size.selectOption('full');
    await expect(auto).toBeVisible();
    await expect(width).toBeHidden();

    await auto.uncheck();
    const height = form.locator('input[name$="[customHeight]"][type=number]');
    await expect(height).toBeVisible();
    await height.fill('335');
    await height.blur();
    const mobile = form.locator('input[name$="[customHeightMobile]"]');
    await mobile.fill('190');
    await mobile.blur();
    // Saved once the preview renders it.
    await expect(frame.locator('.cb-kit-image__img')).toHaveAttribute(
        'style',
        /--cb-kit-img-h:335px;--cb-kit-img-h-m:190px;/,
        { timeout: 10000 },
    );

    const publish = page.locator('.cb-shell__publish');
    await publish.click();
    await expect(publish).toBeDisabled({ timeout: 10000 });

    const visitor = await context.newPage();
    await visitor.setViewportSize({ width: 1280, height: 800 });
    await visitor.goto(url.replace('/admin/page/', '/page/'));
    const img = visitor.locator('.cb-kit-image__img');
    const box = () => img.evaluate((el) => {
        const rect = el.getBoundingClientRect();
        const figure = el.closest('.cb-kit-image').getBoundingClientRect();
        return { height: Math.round(rect.height), fills: Math.abs(rect.width - figure.width) <= 1 };
    });
    await expect.poll(box).toEqual({ height: 335, fills: true });
    await visitor.setViewportSize({ width: 400, height: 800 });
    await expect.poll(box).toEqual({ height: 190, fills: true });
});
