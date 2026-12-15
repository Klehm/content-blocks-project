import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * Continuous scrolling: the slides glide instead of stepping, slower under
 * the pointer, held after a hand or an arrow moves them, back to the start
 * at the end; never in the builder, never under reduced motion.
 */

async function createFreshPage(page) {
    const slug = `e2e-glide-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const r = await page.request.post('/page/create', {
        form: { title: `E2E ${slug}`, slug },
        maxRedirects: 0,
    });
    const location = r.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');
    return location;
}

const publicUrl = (url) => url.replace('/admin/page/', '/page/');
const left = (track) => track.evaluate((el) => el.scrollLeft);
const pause = (page, ms) => page.waitForTimeout(ms);

async function publish(page) {
    const button = page.locator('.cb-shell__publish');
    await button.click();
    await expect(button).toBeDisabled({ timeout: 10000 });
}

/** A page holding one carousel block that glides at `speed`. */
async function carouselPage(page, speed) {
    const name = `Tpl glide ${Date.now()}-${Math.random().toString(36).slice(2, 6)}`;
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
                        slides: 'Un\nDeux\nTrois\nQuatre\nCinq\nSix',
                        slider: {
                            enabled: { desktop: true, tablet: null, mobile: null },
                            perView: { desktop: 2, tablet: null, mobile: null },
                            peek: { desktop: 0, tablet: null, mobile: null },
                            controls: 'both',
                            autoplay: 0,
                            loop: false,
                            continuous: true,
                            speed,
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

    // The editor's preview never moves on its own.
    const preview = frame.locator('.sandbox-carousel');
    await expect(preview).toHaveClass(/cb-slider--enhanced/);
    await pause(page, 600);
    await expect(preview).not.toHaveClass(/cb-slider--continuous/);
    expect(await left(preview.locator('.cb-slider__track'))).toBe(0);

    await publish(page);
    return publicUrl(url);
}

test('a continuous block carousel glides, slows on hover, holds after an arrow and rewinds at the end', async ({ page, context }) => {
    const url = await carouselPage(page, 100);

    const visitor = await context.newPage();
    await visitor.setViewportSize({ width: 1280, height: 800 });
    await visitor.goto(url);
    const carousel = visitor.locator('.sandbox-carousel');
    const track = carousel.locator('.cb-slider__track');
    await expect(carousel).toHaveClass(/cb-slider--continuous/);
    // Snapping would pull every small step back to a card.
    await expect(track.locator('> *').first()).toHaveCSS('scroll-snap-align', 'none');

    await expect.poll(() => left(track)).toBeGreaterThan(0);
    let from = await left(track);
    await pause(visitor, 1000);
    const free = (await left(track)) - from;
    expect(free).toBeGreaterThan(30);
    // Between two cards: nothing snaps it back.
    expect(free).toBeLessThan(200);

    await track.hover();
    await pause(visitor, 200);
    from = await left(track);
    await pause(visitor, 1000);
    const hovered = (await left(track)) - from;
    expect(hovered).toBeGreaterThan(0);
    expect(hovered).toBeLessThan(free * 0.6);

    // The arrow goes to the next card and the glide waits before resuming.
    const stops = await track.evaluate((el) => Array.from(el.children)
        .map((slide) => slide.offsetLeft - el.children[0].offsetLeft));
    from = await left(track);
    const next = stops.find((stop) => stop > from + 1);
    await carousel.locator('.cb-slider__arrow--next').click();
    await expect.poll(() => left(track)).toBeGreaterThanOrEqual(next - 1);
    const landed = await left(track);
    expect(Math.abs(landed - next)).toBeLessThanOrEqual(1);
    await pause(visitor, 300);
    expect(Math.abs((await left(track)) - landed)).toBeLessThanOrEqual(1);
    await expect.poll(() => left(track), { timeout: 5000 }).toBeGreaterThan(landed + 2);

    // Put by hand near the end: it holds, reaches the end, then rewinds.
    await visitor.mouse.move(0, 0);
    await track.evaluate((el) => { el.scrollLeft = el.scrollWidth - el.clientWidth - 5; });
    await expect.poll(
        () => track.evaluate((el) => el.scrollWidth - el.clientWidth - el.scrollLeft),
        { timeout: 6000 },
    ).toBeLessThanOrEqual(1);
    // Recorded in the page: the rest at the start is shorter than a poll.
    await track.evaluate((el) => {
        el.cbMin = el.scrollLeft;
        el.addEventListener('scroll', () => { el.cbMin = Math.min(el.cbMin, el.scrollLeft); });
    });
    await expect.poll(() => track.evaluate((el) => el.cbMin), { timeout: 8000 }).toBeLessThan(2);
    await expect.poll(() => left(track), { timeout: 6000 }).toBeGreaterThan(2);
});

test('a continuous carousel stays still for a visitor who prefers reduced motion', async ({ page, context }) => {
    const url = await carouselPage(page, 200);

    const visitor = await context.newPage();
    await visitor.emulateMedia({ reducedMotion: 'reduce' });
    await visitor.goto(url);
    const carousel = visitor.locator('.sandbox-carousel');
    await expect(carousel).toHaveClass(/cb-slider--enhanced/);
    await pause(visitor, 800);
    await expect(carousel).not.toHaveClass(/cb-slider--continuous/);
    expect(await left(carousel.locator('.cb-slider__track'))).toBe(0);
    // Still a slider that snaps, with its arrows.
    await carousel.locator('.cb-slider__arrow--next').click();
    await expect.poll(() => left(carousel.locator('.cb-slider__track'))).toBeGreaterThan(0);
});

test('the section sidebar swaps autoplay for a speed, and the section glides on the public page', async ({ page, context }) => {
    const url = await createFreshPage(page);
    await page.goto(url);
    await launchBuilder(page);
    const frame = page.frameLocator('.cb-shell__iframe');
    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="three_cols"]').click();
    await expect(frame.locator('[data-cb-section-id]')).toHaveCount(1);
    // Empty columns would give the row nothing to scroll.
    for (const column of await frame.locator('[data-cb-column-id]').all()) {
        await column.locator('.cb-add-block-inline').dispatchEvent('click');
        await frame.locator('.cb-overlay-popover button', { hasText: /^(Titre|Title)$/ }).click();
        await expect(column.locator('[data-cb-block-id]')).toHaveCount(1);
    }
    await frame.locator('.cb-section-handle').first().click({ force: true });

    const sidebar = page.locator('.cb-shell__sidebar');
    const save = () => page.waitForResponse((r) => /\/section\/\d+\/settings$/.test(r.url())
        && r.request().method() === 'POST');
    const row = await reveal(sidebar.locator('.cb-display-row'));
    let saved = save();
    await row.locator('input[name$="[display]"][value="slider"]').check();
    expect((await saved).ok()).toBe(true);

    const continuous = sidebar.locator('input[type=checkbox][name$="[sliderContinuous]"]');
    const speed = sidebar.locator('input[name$="[sliderSpeed]"]');
    const autoplay = sidebar.locator('input[name$="[sliderAutoplay]"]');
    // Three folds, only shown for a slider: Slides open, the rest one click
    // away, each saying what it holds while shut.
    const groups = sidebar.locator('details.cb-panel--sub');
    await expect(groups).toHaveCount(3);
    await expect(groups.nth(0)).toHaveAttribute('open', '');
    await expect(sidebar.locator('input[name$="[sliderPerView][desktop]"]')).toBeVisible();
    await expect(continuous).toBeHidden();
    await expect(groups.nth(1).locator('.cb-panel__summary'))
        .toHaveAttribute('data-cb-summary', /^(Flèches et points|Arrows and dots) · /);
    await reveal(continuous);
    await expect(autoplay).toBeVisible();
    await expect(speed).toBeHidden();

    saved = save();
    await continuous.check();
    expect((await saved).ok()).toBe(true);
    await expect(speed).toBeVisible();
    await expect(autoplay).toBeHidden();
    await expect(sidebar.locator('input[name$="[sliderHoverSpeed]"]')).toBeVisible();
    await expect(sidebar.locator('[name$="[sliderDirection]"]')).toBeVisible();
    // Dots shown by default: their style is offered; centering needs a glimpse.
    await expect(await reveal(sidebar.locator('[name$="[sliderIndicator]"]'))).toBeVisible();
    await expect(sidebar.locator('input[name$="[sliderCenter]"]')).toBeHidden();
    await expect(sidebar.locator('input[name$="[sliderDrag]"]')).toBeVisible();
    // A reloaded sidebar keeps the folds as the editor left them.
    await frame.locator('[data-cb-block-id]').first().dispatchEvent('click');
    await expect(sidebar).toHaveAttribute('data-cb-sidebar-block-id', /\d+/);
    await frame.locator('.cb-section-handle').first().click({ force: true });
    await expect(sidebar.locator('details.cb-panel--sub[open]')).toHaveCount(3);
    await reveal(row);
    // Each switch saves: awaited, or a late one answers the speed's wait
    // below and Publish runs while that save is still in flight.
    saved = save();
    await row.locator('input[name$="[display]"][value="grid"]').check();
    expect((await saved).ok()).toBe(true);
    await expect(sidebar.locator('details.cb-panel--sub').first()).toBeHidden();
    saved = save();
    await row.locator('input[name$="[display]"][value="slider"]').check();
    expect((await saved).ok()).toBe(true);
    await reveal(speed);
    saved = save();
    await speed.fill('80');
    await speed.blur();
    expect((await saved).ok()).toBe(true);

    await publish(page);

    const visitor = await context.newPage();
    await visitor.setViewportSize({ width: 1280, height: 800 });
    await visitor.goto(publicUrl(url));
    const section = visitor.locator('.cb-section[data-cb-slider]');
    await expect(section).toHaveAttribute('data-cb-slider', /"continuous":80/);
    await expect(section).toHaveClass(/cb-slider--continuous/);
    await expect.poll(() => left(section.locator(':scope > .cb-row'))).toBeGreaterThan(0);
});
