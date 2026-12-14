import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * A carousel inside a block (sandbox CarouselBlock): the core's slider on a
 * `[data-cb-slider]` container, through a hot reload and on the public page.
 */

async function createFreshPage(page) {
    const slug = `e2e-blockslider-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const r = await page.request.post('/page/create', { form: { title: `E2E ${slug}`, slug }, maxRedirects: 0 });
    const location = r.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');
    return location;
}

const view = (n) => ({ desktop: n.desktop, tablet: null, mobile: n.mobile });

test('a block carousel gets the slider controls, keeps them on a hot reload and on the public page', async ({ page, context }) => {
    const name = `Tpl blockslider ${Date.now()}`;
    await page.request.post('/test-fixtures/section-template', {
        data: {
            name,
            blockTypes: ['carousel'],
            contentVersion: null,
            payload: {
                format: 'content-blocks/section-v1',
                layout: 'full',
                settings: null,
                columns: [{
                    preset: 'col-12',
                    blocks: [{ type: 'carousel', data: {
                        slides: 'Un\nDeux\nTrois\nQuatre',
                        slider: {
                            enabled: { desktop: true, tablet: null, mobile: null },
                            perView: view({ desktop: 2, mobile: 1 }),
                            peek: view({ desktop: 0, mobile: 0 }),
                            controls: 'both', autoplay: 0, loop: false,
                        },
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

    const carousel = frame.locator('.sandbox-carousel');
    await expect(carousel).toHaveClass(/cb-slider--enhanced/);
    // Four slides, two at a time: three stops, the last one included.
    await expect(carousel.locator('.cb-slider__dot')).toHaveCount(3);
    await expect(carousel.locator('.cb-slider__arrow--prev')).toBeDisabled();
    const track = carousel.locator('.cb-slider__track');
    await carousel.locator('.cb-slider__arrow--next').click();
    await expect.poll(() => track.evaluate((el) => el.scrollLeft)).toBeGreaterThan(0);

    // An edit re-renders the block in place: the new one is a slider too.
    await frame.locator('[data-cb-block-id]').first().click();
    const slides = page.locator('.cb-shell__sidebar textarea[name$="[slides]"]');
    await reveal(slides);
    const saved = page.waitForResponse((r) => r.url().includes('/_components/') && r.request().method() === 'POST');
    await slides.fill('Un\nDeux\nTrois\nQuatre\nCinq\nSix');
    await slides.blur();
    await saved;
    await expect(carousel.locator('.cb-slider__track > *')).toHaveCount(6);
    await expect(carousel.locator('.cb-slider__controls')).toHaveCount(1);
    await expect(carousel.locator('.cb-slider__dot')).toHaveCount(5);

    const publish = page.locator('.cb-shell__publish');
    await publish.click();
    await expect(publish).toBeDisabled({ timeout: 10000 });

    // No section is a slider there: the block's own assets link the script.
    const visitor = await context.newPage();
    await visitor.setViewportSize({ width: 400, height: 800 });
    await visitor.goto(url.replace('/admin/page/', '/page/'));
    await expect(visitor.locator('script[type="module"][src*="slider"]')).toHaveCount(1);
    const pub = visitor.locator('.sandbox-carousel');
    await expect(pub).toHaveClass(/cb-slider--enhanced/);
    await expect(pub.locator('.cb-slider__dot')).toHaveCount(6);
    await expect(pub.locator('.cb-slider__track')).toHaveAttribute('aria-roledescription', /carousel|carrousel/);
});
