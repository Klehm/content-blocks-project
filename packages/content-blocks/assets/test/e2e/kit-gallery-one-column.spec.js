import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';

/**
 * The kit gallery offers one column: in the slider, one picture fills the
 * view between the two arrows, and the track snaps picture by picture.
 */

test('a one-column gallery slider shows one picture a view, an arrow moves one', async ({ page }) => {
    const name = `Tpl gallery1 ${Date.now()}`;
    const items = ['a', 'b', 'c'].map((k) => ({ src: `/uploads/${k}.png`, alt: k }));
    await page.request.post('/test-fixtures/section-template', {
        data: {
            name,
            blockTypes: ['gallery'],
            contentVersion: null,
            payload: {
                format: 'content-blocks/section-v1',
                layout: 'full',
                settings: null,
                columns: [{
                    preset: 'col-12',
                    blocks: [{ type: 'gallery', data: { layout: 'slider', columns: 1, fit: 'contain', items } }],
                }],
            },
        },
    });
    const slug = `e2e-gallery1-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const created = await page.request.post('/page/create', { form: { title: `E2E ${slug}`, slug }, maxRedirects: 0 });
    await page.goto(created.headers()['location']);

    await launchBuilder(page);
    await page.locator('.cb-sidebar-library .cb-template-picker__search').fill(name);
    await expect.poll(() => page.locator('.cb-template-picker__item-btn').count()).toBe(1);
    await page.locator('.cb-template-picker__item-btn').first().click();

    const frame = page.frameLocator('.cb-shell__iframe');
    const track = frame.locator('.cb-kit-gallery__track');
    await expect(track.locator('.cb-kit-gallery__item')).toHaveCount(3);
    const [trackWidth, itemWidth] = await track.evaluate((el) => [
        el.clientWidth, el.querySelector('.cb-kit-gallery__item').getBoundingClientRect().width,
    ]);
    expect(Math.abs(trackWidth - itemWidth)).toBeLessThan(1);

    // The arrows are pinned in the kit's Vitest (cb-gallery.test.js): the
    // sandbox's pages start no Stimulus. Here, a nudge snaps to picture two.
    await track.evaluate((el) => el.scrollBy({ left: 60 }));
    const second = await track.evaluate((el) => el.children[1].offsetLeft - el.children[0].offsetLeft);
    await expect.poll(() => track.evaluate((el) => el.scrollLeft)).toBeCloseTo(second, 0);
});
