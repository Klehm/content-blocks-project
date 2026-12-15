import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';

/**
 * The kit's video block: a pasted path reaches both the sidebar's <video>
 * preview and the rendered player, and the playback options follow autoplay.
 */

async function createFreshPage(page) {
    const slug = `e2e-video-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const r = await page.request.post('/page/create', { form: { title: `E2E ${slug}`, slug }, maxRedirects: 0 });
    const location = r.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');
    return location;
}

test('a video block renders a native player from a pasted path', async ({ page }) => {
    await page.goto(await createFreshPage(page));
    await launchBuilder(page);
    await expect(page.locator('.cb-shell')).toBeVisible();
    const frame = page.frameLocator('.cb-shell__iframe');

    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="full"]').click();
    await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(1);
    await page.waitForTimeout(300);
    await frame.locator('.cb-add-block-inline').first().click();
    await frame.locator('.cb-overlay-popover button', { hasText: /^(Vidéo|Video)$/ }).click();
    await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(1);

    // No file yet: the view says so instead of an empty player.
    await expect(frame.locator('.cb-kit-video__player')).toHaveCount(0);

    const widget = page.locator('.cb-image-upload').first();
    await expect(widget).toBeVisible();
    await expect(widget.locator('input[type=file]')).toHaveAttribute('accept', /video\/mp4/);

    await widget.locator('.cb-image-upload__path-toggle').click();
    const path = widget.locator('.cb-image-upload__path');
    await path.fill('/uploads/content-blocks/clip.mp4');
    await path.press('Enter');

    // The sidebar previews a video, not a broken <img>.
    await expect(widget.locator('video.cb-thumbnail'))
        .toHaveAttribute('src', '/uploads/content-blocks/clip.mp4');
    await expect(widget.locator('img.cb-thumbnail')).toHaveCount(0);

    const player = frame.locator('video.cb-kit-video__player');
    await expect(player).toHaveAttribute('src', '/uploads/content-blocks/clip.mp4');
    await expect(player).toHaveAttribute('controls', '');

    // Muting is only a choice without autoplay; controls only with it.
    const form = page.locator('.cb-shell__sidebar');
    const muted = form.locator('input[type=checkbox][name$="[muted]"]');
    const controls = form.locator('input[type=checkbox][name$="[controls]"]');
    // The playback switches open from one link (`cb_fold_display: popover`),
    // in a panel attached under it; Escape closes the panel, not the builder.
    const link = form.locator('.cb-fold-pop__trigger');
    const panel = form.locator('.cb-fold-pop__panel');
    await expect(link).toHaveText(/Lecture|Playback/);
    await expect(muted).toBeHidden();
    await link.click();
    await expect(muted).toBeVisible();
    await expect(controls).toBeHidden();
    // Under the link, or over it when the room is above.
    await expect(panel).toHaveAttribute('data-cb-placement', /below|above/);
    const [linkBox, panelBox] = [await link.boundingBox(), await panel.boundingBox()];
    const distance = (await panel.getAttribute('data-cb-placement')) === 'below'
        ? panelBox.y - (linkBox.y + linkBox.height)
        : linkBox.y - (panelBox.y + panelBox.height);
    expect(distance).toBeGreaterThanOrEqual(0);
    expect(distance).toBeLessThan(20);
    expect(Math.abs(panelBox.x - linkBox.x)).toBeLessThan(8);
    await page.keyboard.press('Escape');
    await expect(muted).toBeHidden();
    await expect(page.locator('.cb-shell')).toBeVisible();

    await link.click();
    await form.locator('input[type=checkbox][name$="[autoplay]"]').check();
    await expect(muted).toBeHidden();
    await expect(controls).toBeVisible();
    // Open through the save's re-render, and the link says what is set.
    await expect(frame.locator('video.cb-kit-video__player')).toHaveAttribute('autoplay', '');
    await expect(panel).toBeVisible();
    await expect(link.locator('.cb-panel__summary')).toHaveAttribute('data-cb-summary', /\S/);
    // A click in the preview never reaches this document: it closes too.
    await page.mouse.click(900, 600);
    await expect(panel).toBeHidden();

    await expect(player).toHaveAttribute('autoplay', '');
    await expect(player).toHaveAttribute('muted', '');
    await expect(player).toHaveAttribute('playsinline', '');
});
