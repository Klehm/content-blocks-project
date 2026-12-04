import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * The kit image's rounded corners: per corner and per viewport, and a radius
 * stored before it had viewports still opens (and renders) as the desktop one.
 */

async function createFreshPage(page) {
    const slug = `e2e-kitradius-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const r = await page.request.post('/page/create', { form: { title: `E2E ${slug}`, slug }, maxRedirects: 0 });
    const location = r.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');
    return location;
}

test('an older radius opens as the desktop one, and mobile can differ', async ({ page }) => {
    const name = `Tpl kitradius ${Date.now()}`;
    const older = { top: 18, right: 18, bottom: 18, left: 18, linked: true };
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
                        src: '/test-fixtures/pixel', alt: '', size: 'md', align: 'center',
                        fit: 'cover', borderRadius: older,
                    } }],
                }],
            },
        },
    });

    await page.goto(await createFreshPage(page));
    await launchBuilder(page);
    const frame = page.frameLocator('.cb-shell__iframe');
    await page.locator('.cb-sidebar-library .cb-template-picker__search').fill(name);
    await expect.poll(() => page.locator('.cb-template-picker__item-btn').count()).toBe(1);
    await page.locator('.cb-template-picker__item-btn').first().click();
    const img = frame.locator('.cb-kit-image__img');
    await expect(img).toHaveCount(1);
    const radius = () => img.evaluate((el) => getComputedStyle(el).borderRadius);
    await expect.poll(radius).toBe('18px');

    await frame.locator('[data-cb-block-id]').first().click();
    const form = page.locator('.cb-shell__sidebar .cb-block__edit-form');
    const desktop = form.locator('input[name$="[borderRadius][desktop][top]"]');
    await reveal(desktop);
    await expect(desktop).toHaveValue('18');

    // Square on a phone: all four corners at once, the set being uniform.
    const row = form.locator('.cb-form-row:has(input[name$="[borderRadius][desktop][top]"])');
    await row.locator('.cb-viewport-tabs__btn[data-viewport="mobile"]').click();
    const mobile = form.locator('input[name$="[borderRadius][mobile][top]"]');
    await expect(mobile).toBeVisible();
    await expect(row.locator('[data-viewport="mobile"] .cb-box-spacing__label').first())
        .toHaveAttribute('title', /Haut gauche|Top left/);
    const saved = page.waitForResponse((r) => r.url().includes('/_components/') && r.request().method() === 'POST');
    await mobile.fill('0');
    await saved;

    await expect(img).toHaveClass(/cb-kit-image__img--vp-radius/);
    await expect.poll(radius).toBe('18px');
    await page.locator('.cb-shell__viewport-btn[data-cb-builder-viewport-param="mobile"]').click();
    await expect.poll(radius).toBe('0px');
});
