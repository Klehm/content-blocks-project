import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';

/**
 * The icon block's `custom_svg` option: an uploaded SVG is inlined in the
 * block's colour, its white parts cut out, and a bad file is said on its field.
 */

// A black disc with a white centre, as Figma exports it.
const DISC = `<svg width="40" height="40" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
<g clip-path="url(#clip0)"><circle cx="20" cy="20" r="20" fill="#1D1E21"/><circle cx="20" cy="20" r="8" fill="white"/></g>
<defs><clipPath id="clip0"><rect width="40" height="40" fill="white"/></clipPath></defs></svg>`;

const ILLUSTRATOR = `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><defs><style>.cls-1{fill:none;stroke:#000;}</style></defs>
<path class="cls-1" d="M2 2h20"/></svg>`;

const svg = (name, body) => ({ name, mimeType: 'image/svg+xml', buffer: Buffer.from(body) });

async function createFreshPage(page) {
    const slug = `e2e-icon-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const r = await page.request.post('/page/create', { form: { title: `E2E ${slug}`, slug }, maxRedirects: 0 });
    const location = r.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');
    return location;
}

/** The painted pixel at a point of the icon, given as a fraction of its box. */
async function pixel(page, icon, x, y) {
    const png = (await icon.screenshot()).toString('base64');
    return page.evaluate(async ([data, fx, fy]) => {
        const img = new Image();
        img.src = `data:image/png;base64,${data}`;
        await img.decode();
        const canvas = document.createElement('canvas');
        canvas.width = img.width;
        canvas.height = img.height;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(img, 0, 0);
        return [...ctx.getImageData(Math.floor(img.width * fx), Math.floor(img.height * fy), 1, 1).data].slice(0, 3);
    }, [png, x, y]);
}

// The builder tints a hovered block, so a painted pixel is only close.
const near = (a, b) => a.every((channel, i) => Math.abs(channel - b[i]) < 16);

test('an uploaded SVG is drawn in the block colour', async ({ page }) => {
    await page.goto(await createFreshPage(page));
    await launchBuilder(page);
    await expect(page.locator('.cb-shell')).toBeVisible();
    const frame = page.frameLocator('.cb-shell__iframe');

    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="full"]').click();
    await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(1);
    await page.waitForTimeout(300);
    await frame.locator('.cb-add-block-inline').first().click();
    await frame.locator('.cb-overlay-popover button', { hasText: /^(Icône|Icon)$/ }).click();
    await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(1);

    const form = page.locator('.cb-shell__sidebar');
    const widget = form.locator('.cb-image-upload').first();
    await expect(form.locator('select[name$="[name]"]')).toBeVisible();
    await expect(widget).toBeHidden();

    // The label is translated, the icon names are not.
    const choice = form.locator('select[name$="[name]"] option[value=custom]');
    await expect(choice).toHaveText(/SVG/);
    await form.locator('select[name$="[name]"]').selectOption('custom');
    await expect(widget).toBeVisible();
    await expect(frame.locator('.cb-kit-icon')).toHaveCount(0);

    // Refused, with the way out; nothing is drawn meanwhile.
    await widget.locator('input[type=file]').setInputFiles(svg('ai.svg', ILLUSTRATOR));
    await expect(form.getByText(/presentation attributes|attributs de présentation/)).toBeVisible();
    await expect(frame.locator('.cb-kit-icon')).toHaveCount(0);

    await widget.locator('input[type=file]').setInputFiles(svg('disc.svg', DISC));
    const icon = frame.locator('.cb-kit-icon svg');
    await expect(icon).toBeVisible();
    await expect(form.getByText(/presentation attributes|attributs de présentation/)).toHaveCount(0);

    const ink = await icon.evaluate((el) => getComputedStyle(el).color.match(/\d+/g).slice(0, 3).map(Number));
    expect(near(await pixel(page, icon, 0.15, 0.5), ink)).toBe(true);
    expect(near(await pixel(page, icon, 0.5, 0.5), ink)).toBe(false);

    // Another colour of the palette repaints the same drawing.
    await form.locator('input[type=radio][value="#111827"]').first().check({ force: true });
    await expect.poll(() => icon.evaluate((el) => getComputedStyle(el).color)).toBe('rgb(17, 24, 39)');
    expect(near(await pixel(page, icon, 0.15, 0.5), [17, 24, 39])).toBe(true);
});
