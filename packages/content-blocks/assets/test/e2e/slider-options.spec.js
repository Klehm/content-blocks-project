import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';

/**
 * The slider's other options, on block carousels of one published page:
 * pause button, speed on hover, direction, page step, centering, mouse
 * drag, counter and progress indicators, gap between slides.
 */

const view = (desktop) => ({ desktop, tablet: null, mobile: null });
const BASE = {
    enabled: view(true),
    perView: view(2),
    peek: view(0),
    controls: 'both',
    autoplay: 0,
    loop: false,
    continuous: false,
    speed: 40,
};

async function createFreshPage(page) {
    const slug = `e2e-slideropts-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const r = await page.request.post('/page/create', {
        form: { title: `E2E ${slug}`, slug },
        maxRedirects: 0,
    });
    const location = r.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');
    return location;
}

/** Publishes one carousel per entry, in order; returns the public URL. */
async function publishCarousels(page, sliders) {
    const name = `Tpl slideropts ${Date.now()}-${Math.random().toString(36).slice(2, 6)}`;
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
                    blocks: sliders.map((slider) => ({ type: 'carousel', data: {
                        slides: 'Un\nDeux\nTrois\nQuatre\nCinq\nSix',
                        slider: { ...BASE, ...slider },
                    } })),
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
    await expect(frame.locator('.sandbox-carousel')).toHaveCount(sliders.length);
    // No drag in the editor's preview: a click there selects a block.
    await expect(frame.locator('.cb-slider--draggable')).toHaveCount(0);
    const publish = page.locator('.cb-shell__publish');
    await publish.click();
    await expect(publish).toBeDisabled({ timeout: 10000 });
    return url.replace('/admin/page/', '/page/');
}

const left = (track) => track.evaluate((el) => el.scrollLeft);
const maxLeft = (track) => track.evaluate((el) => el.scrollWidth - el.clientWidth);
const stops = (track) => track.evaluate((el) => Array.from(el.children)
    .map((slide) => slide.offsetLeft - el.children[0].offsetLeft));

async function visit(context, url, options = {}) {
    const visitor = await context.newPage();
    if (options.reducedMotion) await visitor.emulateMedia({ reducedMotion: 'reduce' });
    await visitor.setViewportSize({ width: 1280, height: 800 });
    await visitor.goto(url);
    return visitor;
}

/** Distance covered in `ms`, the carousel scrolled into view. */
async function travel(page, track, ms = 800) {
    const from = await left(track);
    await page.waitForTimeout(ms);
    return (await left(track)) - from;
}

test('a moving carousel has a pause button, unless hidden; hover speed 0 stops it', async ({ page, context }) => {
    const url = await publishCarousels(page, [
        { continuous: true, speed: 120 },
        { continuous: true, speed: 120, hoverSpeed: 0 },
        { continuous: true, speed: 120, hidePause: true },
        { autoplay: 3 },
        {},
    ]);
    const visitor = await visit(context, url);
    const carousels = visitor.locator('.sandbox-carousel');

    // Glide, pause, play again.
    const first = carousels.nth(0);
    const track = first.locator('.cb-slider__track');
    await first.scrollIntoViewIfNeeded();
    const pause = first.locator('.cb-slider__pause');
    await expect(pause).toBeVisible();
    await expect(pause).toHaveAttribute('aria-label', /pause/i);
    await expect.poll(() => left(track)).toBeGreaterThan(0);
    await pause.click();
    await expect(pause).toHaveAttribute('aria-label', /play|relancer/i);
    await visitor.mouse.move(0, 0);
    await visitor.waitForTimeout(200);
    expect(Math.abs(await travel(visitor, track))).toBeLessThanOrEqual(1);
    await pause.click();
    await visitor.mouse.move(0, 0);
    await expect.poll(() => travel(visitor, track, 400), { timeout: 6000 }).toBeGreaterThan(10);

    // Hover speed 0: the pointer stops it, and leaving starts it again.
    const still = carousels.nth(1);
    const stillTrack = still.locator('.cb-slider__track');
    await still.scrollIntoViewIfNeeded();
    await expect.poll(() => left(stillTrack)).toBeGreaterThan(0);
    await stillTrack.hover();
    await visitor.waitForTimeout(100);
    expect(Math.abs(await travel(visitor, stillTrack))).toBeLessThanOrEqual(1);
    await visitor.mouse.move(0, 0);
    await expect.poll(() => travel(visitor, stillTrack, 300)).toBeGreaterThan(5);

    await expect(carousels.nth(2).locator('.cb-slider__pause')).toHaveCount(0);
    await expect(carousels.nth(3).locator('.cb-slider__pause')).toHaveCount(1);
    // Nothing moves on its own: no button.
    await expect(carousels.nth(4).locator('.cb-slider__pause')).toHaveCount(0);

    // Reduced motion: nothing moves, so the button has nothing to pause.
    const calm = await visit(context, url, { reducedMotion: true });
    await expect(calm.locator('.sandbox-carousel').first()).toHaveClass(/cb-slider--enhanced/);
    await expect(calm.locator('.sandbox-carousel').first().locator('.cb-slider__pause')).toBeHidden();
});

test('backward starts on the last slide and glides towards the first', async ({ page, context }) => {
    const url = await publishCarousels(page, [
        { continuous: true, speed: 100, direction: 'backward' },
    ]);
    const visitor = await visit(context, url);
    const track = visitor.locator('.sandbox-carousel .cb-slider__track');
    const max = await maxLeft(track);
    await expect.poll(() => left(track)).toBeGreaterThan(max - 150);
    await expect.poll(() => travel(visitor, track, 500)).toBeLessThan(-10);
});

test('a page step moves a whole view; the counter and the progress bar follow', async ({ page, context }) => {
    const url = await publishCarousels(page, [
        { step: 'page', indicator: 'counter' },
        { indicator: 'progress' },
    ]);
    const visitor = await visit(context, url);
    const paged = visitor.locator('.sandbox-carousel').nth(0);
    const track = paged.locator('.cb-slider__track');
    const at = await stops(track);

    await expect(paged.locator('.cb-slider__dots')).toHaveCount(0);
    const counter = paged.locator('.cb-slider__counter');
    await expect(counter).toHaveText('1 / 5');
    await paged.locator('.cb-slider__arrow--next').click();
    await expect.poll(() => left(track)).toBeGreaterThanOrEqual(at[2] - 1);
    await expect(counter).toHaveText('3 / 5');
    await expect(counter).toHaveAttribute('aria-label', /3/);

    const progressed = visitor.locator('.sandbox-carousel').nth(1);
    const ratio = () => progressed.locator('.cb-slider__progress')
        .evaluate((el) => Number(el.style.getPropertyValue('--cb-slider-progress') || 0));
    expect(await ratio()).toBe(0);
    await progressed.locator('.cb-slider__arrow--next').click();
    await expect.poll(ratio).toBeGreaterThan(0.1);
});

test('centering splits the glimpse on both sides; the gap sets the space between slides', async ({ page, context }) => {
    const url = await publishCarousels(page, [
        { perView: view(1), peek: view(30), center: true },
        { gap: view(40) },
    ]);
    const visitor = await visit(context, url);
    const centered = visitor.locator('.sandbox-carousel').nth(0).locator('.cb-slider__track');
    const inset = await centered.evaluate((el) => {
        const track = el.getBoundingClientRect();
        const slide = el.children[0].getBoundingClientRect();
        return { before: slide.left - track.left, after: track.right - slide.right };
    });
    expect(inset.before).toBeGreaterThan(20);
    expect(Math.abs(inset.before - inset.after)).toBeLessThanOrEqual(2);

    const spaced = visitor.locator('.sandbox-carousel').nth(1).locator('.cb-slider__track');
    const gap = await spaced.evaluate((el) => el.children[1].getBoundingClientRect().left
        - el.children[0].getBoundingClientRect().right);
    expect(Math.round(gap)).toBe(40);
});

test('a mouse drags the slides and lets them settle on one', async ({ page, context }) => {
    const url = await publishCarousels(page, [{ drag: true }, {}]);
    const visitor = await visit(context, url);
    const carousel = visitor.locator('.sandbox-carousel').nth(0);
    const track = carousel.locator('.cb-slider__track');
    await expect(carousel).toHaveClass(/cb-slider--draggable/);
    await expect(visitor.locator('.sandbox-carousel').nth(1)).not.toHaveClass(/cb-slider--draggable/);

    const box = await track.boundingBox();
    const y = box.y + box.height / 2;
    await visitor.mouse.move(box.x + box.width * 0.8, y);
    await visitor.mouse.down();
    await visitor.mouse.move(box.x + box.width * 0.5, y, { steps: 6 });
    await expect(carousel).toHaveClass(/cb-slider--dragging/);
    expect(await left(track)).toBeGreaterThan(100);
    await visitor.mouse.up();
    await expect(carousel).not.toHaveClass(/cb-slider--dragging/);

    // Settles on a stop once released.
    const at = await stops(track);
    await expect.poll(async () => {
        const now = await left(track);
        return at.some((stop) => Math.abs(stop - now) <= 1);
    }).toBe(true);
    expect(await left(track)).toBeGreaterThan(0);
});
