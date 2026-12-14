import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * The kit button group's stacking per viewport (ResponsiveType). An older
 * `stackOnMobile: true` opens as the mobile's, and desktop can stack too.
 */

async function createFreshPage(page) {
    const slug = `e2e-kitstack-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const r = await page.request.post('/page/create', { form: { title: `E2E ${slug}`, slug }, maxRedirects: 0 });
    const location = r.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');
    return location;
}

test('an older mobile stacking opens as the mobile one, and desktop can stack', async ({ page }) => {
    const name = `Tpl kitstack ${Date.now()}`;
    await page.request.post('/test-fixtures/section-template', {
        data: {
            name,
            blockTypes: ['button_group'],
            contentVersion: null,
            payload: {
                format: 'content-blocks/section-v1',
                layout: 'full',
                settings: null,
                columns: [{
                    preset: 'col-12',
                    blocks: [{ type: 'button_group', data: {
                        items: [
                            { text: 'Shop', url: '/shop', variant: 'primary', newTab: false },
                            { text: 'Contact', url: '/contact', variant: 'outline', newTab: false },
                        ],
                        size: 'md', align: 'start', stackOnMobile: true,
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
    const group = frame.locator('.cb-kit-btn-group');
    await expect(group).toHaveCount(1);
    await expect(group).toHaveClass(/cb-kit-btn-group--stack(\s|$)/);
    const direction = () => group.evaluate((el) => getComputedStyle(el).flexDirection);
    await expect.poll(direction).toBe('row');

    await frame.locator('[data-cb-block-id]').first().click();
    const form = page.locator('.cb-shell__sidebar .cb-block__edit-form');
    const desktop = form.locator('input[name$="[stackOnMobile][desktop]"]');
    await reveal(desktop);
    await expect(desktop).not.toBeChecked();

    const row = form.locator('.cb-responsive:has(input[name$="[stackOnMobile][desktop]"])');
    await row.locator('.cb-viewport-tabs__btn[data-viewport="mobile"]').click();
    const mobile = form.locator('select[name$="[stackOnMobile][mobile]"]');
    await expect(mobile).toBeVisible();
    await expect(mobile.locator('option:checked')).toHaveText(/^(Yes|Oui)$/);
    await expect(mobile.locator('option[value=""]')).toHaveText(/Same as above|Comme au-dessus/);

    await row.locator('.cb-viewport-tabs__btn[data-viewport="desktop"]').click();
    const saved = page.waitForResponse((r) => r.url().includes('/_components/') && r.request().method() === 'POST');
    await desktop.check();
    await saved;

    await expect(group).toHaveClass(/cb-kit-btn-group--stack-d/);
    await expect.poll(direction).toBe('column');
});
