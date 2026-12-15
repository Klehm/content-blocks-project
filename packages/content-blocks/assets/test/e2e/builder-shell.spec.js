import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';
import { reveal } from './helpers/sidebar.js';

/**
 * E2E for the builder shell + structural ops.
 *
 * Each test creates its own fresh Page (via the sandbox's /page/create
 * endpoint) so structural mutations don't leak between tests. Tests that
 * need pre-existing content (a section, a block) seed it through the same
 * UI flow they exercise — that way the seed step also doubles as
 * regression coverage for the action it triggers.
 */

async function createFreshPage(page) {
    const slug = `e2e-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const response = await page.request.post('/page/create', {
        form: { title: `E2E ${slug}`, slug },
        maxRedirects: 0,
    });
    const location = response.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');
    return location;
}

async function openBuilder(page) {
    const url = await createFreshPage(page);
    await page.goto(url);
    return launchBuilder(page);
}

/** Adds a 1-column section by clicking the in-iframe add-section tray. */
async function addFullSection(page, frame) {
    const before = await frame.locator('[data-cb-section-id]').count();
    await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="full"]').click();
    await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(before + 1);
    // Allow the iframe load to fully settle so subsequent locators don't hit
    // a destroyed execution context.
    await page.waitForTimeout(200);
}

/**
 * Adds the first available block type to the first column via the permanent
 * inline `+ Block` affordance rendered at the bottom of every column.
 */
async function addFirstBlock(page, frame) {
    const before = await frame.locator('[data-cb-block-id]').count();
    // Target the LAST pill (the just-added, empty section) and click its upper
    // half: the pill floats half-below its column (translateY 50%), so an
    // earlier section's pill is both pointer-events:none (non-empty column) and
    // overlapped by the next section. The last section's column is empty (pill
    // always interactive) with nothing below to intercept the pointer.
    await frame.locator('.cb-add-block-inline').last().click({ position: { x: 8, y: 3 } });
    await clickPopoverTile(page, frame);
    await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(before + 1);
    await page.waitForTimeout(200);
}

/**
 * Dispatches a click on the nth element matching `selector` INSIDE the preview
 * iframe. Routing the click through the overlay's own document handler (rather
 * than a coordinate click) sidesteps two obstacles that otherwise intercept the
 * pointer: the section's top-left "select" handle (z-index 5, revealed on
 * hover) and the sidebar that floats over the iframe once it's open. Same
 * technique the outside-click test already relies on.
 */
async function clickInPreview(page, selector, n = 0) {
    await page.locator('.cb-shell__iframe').evaluate((iframe, [sel, idx]) => {
        const els = iframe.contentDocument.querySelectorAll(sel);
        els[idx]?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    }, [selector, n]);
}

/**
 * Dispatches a keydown on the preview iframe's document, driving the overlay's
 * keyboard-shortcut handler directly. A real `page.keyboard.press` would land
 * in whatever currently holds focus (often a sidebar form field that the editor
 * auto-focuses), never reaching the in-iframe handler.
 */
async function pressInPreview(page, key) {
    await page.locator('.cb-shell__iframe').evaluate((iframe, k) => {
        iframe.contentDocument.dispatchEvent(
            new KeyboardEvent('keydown', { key: k, bubbles: true, cancelable: true }),
        );
    }, key);
}

/**
 * Opens a block's editor in the sidebar. The overlay toolbar no longer carries
 * an "edit" button — clicking the block itself opens the editor.
 */
async function openBlockEditor(page, frame, n = 0) {
    await clickInPreview(page, '[data-cb-block-id]', n);
    const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
    await expect(sidebar.locator('.cb-block__edit-form')).toBeVisible();
}

/**
 * Opens a section's settings in the sidebar. As with blocks, the toolbar has no
 * "settings" button — clicking the section opens it.
 */
async function openSectionSettings(page, frame, n = 0) {
    await clickInPreview(page, '[data-cb-section-id]', n);
    const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
    await expect(sidebar.locator('.cb-sidebar__section-settings .cb-sidebar-tabs__tab').first()).toBeVisible();
    // Give the form's autosave controller a beat to connect before callers
    // start editing — a fill fired before connect never triggers a save.
    await page.waitForTimeout(300);
}

/**
 * Picks a block type from the (already-open) overlay popover by dispatching the
 * tile's click in-iframe. On mobile the sidebar bottom-sheet floats over the
 * lower preview and intercepts a real pointer click on the popover; dispatching
 * the tile's own click event drives the overlay handler directly. `title`
 * matches the tile's title attribute; omit it to pick the first tile.
 */
async function clickPopoverTile(page, frame, { title } = {}) {
    await frame.locator('.cb-overlay-popover button').first().waitFor();
    await page.locator('.cb-shell__iframe').evaluate((iframe, t) => {
        const tiles = Array.from(iframe.contentDocument.querySelectorAll('.cb-overlay-popover button'));
        const tile = t ? tiles.find((b) => new RegExp(t).test(b.getAttribute('title') || '')) : tiles[0];
        tile?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    }, title ?? null);
}

/**
 * Adds a Title block (a deterministic single <input type="text"> bound to
 * data.text) to the just-added section — handy for autosave assertions that
 * need a known editable text field.
 */
async function addTitleBlock(page, frame) {
    const before = await frame.locator('[data-cb-block-id]').count();
    await frame.locator('.cb-add-block-inline').last().click({ position: { x: 8, y: 3 } });
    await clickPopoverTile(page, frame, { title: '^(Titre|Title)$' });
    await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(before + 1);
    await page.waitForTimeout(200);
}

function attachConsoleSink(page) {
    const lines = [];
    page.on('console', (msg) => {
        if (msg.type() === 'log') {
            const text = msg.text();
            if (text.startsWith('[cb-builder]')) lines.push(text);
        }
    });
    return lines;
}

test.describe('builder shell — basics', () => {
    test('launcher opens the dialog and renders shell skeleton', async ({ page }) => {
        const url = await createFreshPage(page);
        await page.goto(url);

        const launcher = page.locator('.cb-launcher__button');
        await expect(launcher).toBeVisible();

        const dialog = page.locator('.cb-builder-dialog');
        await expect(dialog).not.toHaveAttribute('open');
        // Connected once its dialog has moved under <body>.
        await expect(page.locator('body > dialog.cb-builder-dialog')).toBeAttached();

        await launcher.click();

        await expect(dialog).toHaveAttribute('open', '');
        await expect(page.locator('.cb-shell__topbar')).toBeVisible();
        await expect(page.locator('.cb-shell__iframe')).toBeVisible();
    });

    test('iframe loads the preview URL with cb_preview=1 and the overlay comes up', async ({ page }) => {
        const url = await createFreshPage(page);
        await page.goto(url);
        await launchBuilder(page);

        const iframe = page.locator('.cb-shell__iframe');
        await expect(iframe).toHaveAttribute('src', /\/page\/\d+\?cb_preview=1$/);

        // The preview rendered and the overlay is live (the in-iframe add-
        // section tray is injected by preview-overlay once it signals
        // cb:ready).
        await expect(
            page.frameLocator('.cb-shell__iframe').locator('.cb-add-section-tray__btn').first(),
        ).toBeVisible();
    });

    test('the viewport switcher sits in the right cluster, ahead of publish', async ({ page }) => {
        const url = await createFreshPage(page);
        await page.goto(url);
        await launchBuilder(page);

        // It belongs to the right cluster, not a centre one: the topbar has no
        // centre column any more, because a switcher centred on the *window*
        // never lined up with a preview frame centred on the *canvas* (which
        // the sidebar offsets).
        await expect(page.locator('.cb-shell__topbar-right .cb-shell__viewport')).toBeVisible();
        await expect(page.locator('.cb-shell__topbar-center')).toHaveCount(0);

        const switcher = await page.locator('.cb-shell__viewport').boundingBox();
        const publish = await page.locator('.cb-shell__publish').boundingBox();
        const topbar = await page.locator('.cb-shell__topbar').boundingBox();

        // Ordered left-to-right, and hugging the right edge rather than the
        // topbar's midpoint (which is what "aligned with the preview" meant
        // before and no longer holds).
        expect(switcher.x + switcher.width).toBeLessThanOrEqual(publish.x);
        expect(switcher.x).toBeGreaterThan(topbar.x + topbar.width / 2);
    });
});

test.describe('builder shell — sections', () => {
    test('in-iframe add-section tray creates a new section', async ({ page }) => {
        const frame = await openBuilder(page);
        await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(0);

        await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="two_cols"]').click();

        await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(1);
        // two_cols → 2 columns inside the new section.
        await expect.poll(() => frame.locator('[data-cb-column-id]').count()).toBe(2);
    });

    test('section move-up overlay swaps order with previous section', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFullSection(page, frame);

        const readOrder = async () => {
            const count = await frame.locator('[data-cb-section-id]').count();
            const ids = [];
            for (let i = 0; i < count; i++) {
                ids.push(await frame.locator('[data-cb-section-id]').nth(i).getAttribute('data-cb-section-id'));
            }
            return ids;
        };

        const before = await readOrder();
        expect(before).toHaveLength(2);

        // Hover the top strip of the section (above the column grid) so the
        // section toolbar wins over the inner column toolbar.
        await clickInPreview(page, '[data-cb-section-id]', 1);
        await frame.locator('.cb-overlay-toolbar.is-visible .cb-overlay-toolbar__btn[data-cb-action="move-up"]').click();

        await expect.poll(async () => (await readOrder()).join(',')).toBe([before[1], before[0]].join(','));
    });

    test('section delete overlay marks the section deleted', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        await clickInPreview(page, '[data-cb-section-id]');
        await frame.locator('.cb-overlay-toolbar.is-visible .cb-overlay-toolbar__btn[data-cb-action="delete"]').click();

        await expect.poll(() => frame.locator('[data-cb-section-id][data-cb-deleted="1"]').count()).toBe(1);
    });

    test('section settings overlay (⚙) opens the sidebar with the settings form', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        await openSectionSettings(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await expect(sidebar).not.toHaveAttribute('hidden');
        // Built-in fields, in three tabs: Structure / Columns style / Style.
        await expect(sidebar.locator('.cb-sidebar-tabs__tab')).toHaveCount(3);
        await expect(await reveal(sidebar.locator('input[name="section_settings[classes]"]'))).toBeVisible();
        await expect(sidebar.locator('input[name="section_settings[widthMode]"][value="full"]')).toBeAttached();
        await expect(sidebar.locator('input[name="section_settings[widthMode]"][value="centered"]')).toBeAttached();
        // maxWidth only un-hides once the section is "centered"; in the default
        // "full" mode it's present but hidden.
        await expect(sidebar.locator('input[name="section_settings[maxWidth]"]')).toBeAttached();
        // Palette color field (config-declared palette): a swatch per named
        // color + a "Custom…" free picker, each over its native radio.
        await expect(sidebar.locator('input[name="section_settings[styling][backgroundColor][palette]"][value="#4f46e5"]')).toBeAttached();
        // Styling fields sit behind the "Customize styling" switch, off by
        // default on a fresh section (progressive disclosure).
        const stylingSwitch = await reveal(sidebar.locator('input[name="section_settings[stylingCustom]"]'));
        await expect(stylingSwitch).not.toBeChecked();
        await expect(sidebar.locator('#section_settings_styling_backgroundColor_palette')).toBeHidden();
    });

    test('sidebar captions render in the mono uppercase style, and check labels do not', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await openSectionSettings(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');

        // A field label names its control: mono + uppercase, so the eye can
        // skip it when scanning the column for a value.
        const fieldLabel = sidebar.locator('.cb-form-label').first();
        await expect(fieldLabel).toHaveCSS('text-transform', 'uppercase');
        expect(await fieldLabel.evaluate((el) => getComputedStyle(el).fontFamily)).toMatch(/mono/i);

        // A checkbox label is the sentence the user reads to decide, so it
        // stays in the host's body font. This exclusion is easy to undo by
        // accident — a rule on `.cb-shell label` would swallow it.
        const checkLabel = sidebar.locator('.cb-form-check__label').first();
        await expect(checkLabel).toHaveCSS('text-transform', 'none');
        expect(await checkLabel.evaluate((el) => getComputedStyle(el).fontFamily)).not.toMatch(/mono/i);

        // The token is the documented override point: flipping it puts every
        // label back to sentence case without touching the rule.
        await page.locator('.cb-shell').evaluate((el) => {
            el.style.setProperty('--cb-form-label-transform', 'none');
        });
        await expect(fieldLabel).toHaveCSS('text-transform', 'none');
    });

    test('a standalone checkbox has one label, a radio group keeps its group label', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await openSectionSettings(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');

        // The "Customize styling" checkbox labels itself next to the box, so
        // the row-level label would print the same words twice — once as a
        // caption, once as the sentence. `checkbox_row` drops the caption.
        const checkRow = sidebar.locator(
            '.cb-form-row:has(input[name="section_settings[stylingCustom]"])',
        );
        await expect(checkRow.locator('> .cb-form-label')).toHaveCount(0);
        await expect(checkRow.locator('.cb-form-check__label')).toHaveCount(1);

        // A radio group is the opposite case: the row label names the group
        // ("Width"), each option names itself — here an icon button, whose
        // name is its title and its screen-reader text. Both are needed.
        const radioRow = sidebar.locator(
            '.cb-form-row:has(input[name="section_settings[widthMode]"])',
        );
        await expect(radioRow.locator('> .cb-form-label, > legend.cb-form-label')).toHaveCount(1);
        await expect(radioRow.locator('.cb-icon-choice__option[title]')).toHaveCount(2);
    });

    test('section settings save applies custom classes + width and the palette background', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        // Open settings.
        await openSectionSettings(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await (await reveal(sidebar.locator('input[name="section_settings[classes]"]'))).fill('e2e-decorated');
        await (await reveal(sidebar.locator('input[name="section_settings[widthMode]"][value="centered"]'))).check();
        await sidebar.locator('input[name="section_settings[maxWidth]"]').fill('900');
        // Reveal the styling fields, then pick a palette color (Indigo from
        // the sandbox's content_blocks.palette config).
        await (await reveal(sidebar.locator('input[name="section_settings[stylingCustom]"]'))).check();
        await (await reveal(sidebar.locator('input[name="section_settings[styling][backgroundColor][palette]"][value="#4f46e5"]'))).check();
        // No manual Save button anymore — autosave persists each field change
        // (fill/check/select fire input/change, which the cb-autosave
        // controller debounces into a save). The section hot-reloads with the
        // new draft. The sidebar stays on screen (permanent-sidebar model).
        const section = frame.locator('[data-cb-section-id]').first();
        await expect.poll(async () => section.getAttribute('class')).toContain('e2e-decorated');
        await expect.poll(async () => section.getAttribute('class')).toContain('cb-section--centered');
        // The decorators emit CSS custom properties (responsive-friendly), not
        // raw properties: maxWidth → --cb-row-max-w, backgroundColor → --cb-s-
        // bg.
        await expect.poll(async () => section.getAttribute('style')).toContain('--cb-row-max-w:900px');
        await expect.poll(async () => section.getAttribute('style')).toContain('--cb-s-bg:#4f46e5');
    });

    // The swatch is clicked as an editor would, not `.check()`ed.
    test('a theme-variable swatch saves the variable, toned by its fallback', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await openSectionSettings(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await (await reveal(sidebar.locator('input[name="section_settings[stylingCustom]"]'))).check();
        const swatch = sidebar.locator('#section_settings_styling_backgroundColor_palette')
            .locator('label.cb-swatch[title="Theme accent"]');
        await expect(swatch.locator('.cb-swatch__face')).toHaveAttribute('style', '--cb-swatch: #be185d');
        await (await reveal(swatch)).click();

        const section = frame.locator('[data-cb-section-id]').first();
        await expect.poll(async () => section.getAttribute('style'))
            .toContain('--cb-s-bg:var(--demo-accent, #be185d)');
        await expect.poll(async () => section.getAttribute('class')).toContain('cb-section--bg-dark');

        await openSectionSettings(page, frame);
        await expect(swatch.locator('input')).toBeChecked();
    });

    // The sandbox's BackOfficePaletteProvider: `var(--demo-brand)` + its hex.
    test('a back-office colour previews its hex and stores the variable', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await openSectionSettings(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await (await reveal(sidebar.locator('input[name="section_settings[stylingCustom]"]'))).check();
        const swatch = sidebar.locator('#section_settings_styling_backgroundColor_palette')
            .locator('label.cb-swatch[title="Brand (back office)"]');
        await expect(swatch.locator('.cb-swatch__face')).toHaveAttribute('style', '--cb-swatch: #0f766e');
        await (await reveal(swatch)).click();

        const section = frame.locator('[data-cb-section-id]').first();
        await expect.poll(async () => section.getAttribute('style')).toContain('--cb-s-bg:var(--demo-brand)');
        await expect.poll(async () => section.getAttribute('class')).toContain('cb-section--bg-dark');
        // The page declares the variable, so the preview paints the theme.
        await expect.poll(async () => section.evaluate((el) => getComputedStyle(el).backgroundColor))
            .toBe('rgb(15, 118, 110)');
    });

    test('section settings saved with the framework default value do not pollute the rendered markup', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        await openSectionSettings(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        // The palette backgroundColor opens on "None" — the styling default
        // is transparent (no #ffffff hack anymore).
        await expect(sidebar.locator('input[name="section_settings[styling][backgroundColor][palette]"][value=""]')).toBeChecked();

        // Autosave only fires on a change, so force a save via an unrelated
        // field (classes) while leaving backgroundColor unset — the point is
        // that the default (no color) must not leak into the markup.
        await (await reveal(sidebar.locator('input[name="section_settings[classes]"]'))).fill('e2e-default-probe');

        const section = frame.locator('[data-cb-section-id]').first();
        // Wait until the save round-trip applied the class to the section,
        // then assert no background var was emitted.
        await expect.poll(async () => section.getAttribute('class')).toContain('e2e-default-probe');
        const style = await section.getAttribute('style');
        expect(style ?? '').not.toContain('--cb-s-bg');
    });

    test('a style preset applies its class and settings; custom values refine it', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        await openSectionSettings(page, frame);
        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');

        // Pick the "Boxed" preset from the sandbox config: CSS class +
        // settings (background #f1f5f9, padding 40) — no styling fields
        // touched, the switch stays off.
        await (await reveal(sidebar.locator('select[name="section_settings[styleName]"]'))).selectOption('boxed');

        const section = frame.locator('[data-cb-section-id]').first();
        await expect.poll(async () => section.getAttribute('class')).toContain('demo-section--boxed');
        await expect.poll(async () => section.getAttribute('style')).toContain('--cb-s-bg:#f1f5f9');
        await expect.poll(async () => section.getAttribute('style')).toContain('--cb-s-pad-d-t:40px');

        // Flip "Customize styling": the fields reveal client-side, and an
        // explicit value wins over the preset's key-by-key. Selecting the
        // palette color right away puts the switch and the color in the
        // same autosave POST — the visible --cb-s-bg change below doubles
        // as the "save round-trip completed" barrier.
        await sidebar.locator('input[name="section_settings[stylingCustom]"]').check();
        await reveal(sidebar.locator('input[name="section_settings[styling][backgroundColor][palette]"][value="#4f46e5"]'));
        await expect(sidebar.locator('#section_settings_styling_backgroundColor_palette')).toBeVisible();
        await sidebar.locator('input[name="section_settings[styling][backgroundColor][palette]"][value="#4f46e5"]').check();
        await expect.poll(async () => section.getAttribute('style')).toContain('--cb-s-bg:#4f46e5');
        // Preset padding still applies underneath the custom background.
        await expect.poll(async () => section.getAttribute('style')).toContain('--cb-s-pad-d-t:40px');
        await expect.poll(async () => section.getAttribute('class')).toContain('demo-section--boxed');

        // Close and reopen the sidebar: the saved state prefills the form —
        // switch on, custom color selected, the preset's padding as start.
        // (A click on the open section keeps its form: it does not reload.)
        await clickInPreview(page, 'body');
        await expect(sidebar.locator('input[name="section_settings[stylingCustom]"]')).toHaveCount(0);
        await openSectionSettings(page, frame);
        await expect(sidebar.locator('input[name="section_settings[stylingCustom]"]')).toBeChecked();
        await expect(sidebar.locator('input[name="section_settings[styling][backgroundColor][palette]"][value="#4f46e5"]')).toBeChecked();
        await expect(sidebar.locator('input[name="section_settings[styling][padding][desktop][top]"]')).toHaveValue('40');
    });
});

test.describe('builder shell — blocks', () => {
    test('inline + Block button + popover adds a block of the chosen type', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(0);

        await frame.locator('.cb-add-block-inline').first().click();

        const popover = frame.locator('.cb-overlay-popover');
        await expect(popover).toBeVisible();

        // The list reflects the registered block types: the kit, html_raw
        // off, plus the sandbox's counter, counter total, visitor, page
        // teaser and carousel blocks.
        const items = popover.locator('button');
        await expect(items).toHaveCount(24);

        await items.first().click();
        await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(1);
    });

    test('clicking a block mounts the BlockComponent in the sidebar', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);

        await openBlockEditor(page, frame);

        // Permanent-sidebar model: the sidebar is always on screen (never
        // `hidden`) and now carries the mounted block edit form. There is no
        // manual Save button — autosave persists changes.
        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await expect(sidebar).not.toHaveAttribute('hidden');
        await expect(sidebar.locator('.cb-block__edit-form')).toBeVisible();
    });

    test('clicking outside the form (in the iframe preview) reverts the sidebar to its empty state', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);

        await openBlockEditor(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await expect(sidebar.locator('.cb-block__edit-form')).toBeVisible();

        // Click empty preview space. The permanent sidebar stays on screen but
        // drops the mounted form and reverts to its empty placeholder.
        await clickInPreview(page, 'body');

        await expect(sidebar.locator('.cb-block__edit-form')).toHaveCount(0);
    });

    test('autosave persists a block edit and keeps the form mounted', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        // addTitleBlock auto-opens the editor (and waits long enough for the
        // autosave controller to connect), so we don't re-open it.
        await addTitleBlock(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await expect(sidebar.locator('.cb-block__edit-form')).toBeVisible();

        // No manual Save — type into the title field and let autosave persist.
        // The "Saved" pill flashing is the observable signal a save happened.
        await sidebar.locator('.cb-block__edit-form input[type="text"]').first().fill('e2e-autosave');
        await expect(page.locator('[data-cb-builder-target="savedFlash"]')).toBeVisible();

        // The form stays mounted after the autosave (permanent-sidebar model).
        await expect(sidebar).not.toHaveAttribute('hidden');
        await expect(sidebar.locator('.cb-block__edit-form')).toBeVisible();
    });

    test('autosave persists the typed value across a reopen (no value loss with focus still in the field)', async ({ page }) => {
        // Regression for the "last keystrokes lost" class of bug: with Live's
        // `on(change)` binding, a save fired while the input still holds focus
        // must flush the pending value first. We type, let autosave persist
        // while focus stays in the field, then reopen the form and read the
        // value back — verifying the round-trip, not just the iframe re-render.
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        // Title block: its form has a single <input type="text"> bound to
        // data.text and the view template echoes that value, making the
        // assertion unambiguous.
        await frame.locator('.cb-add-block-inline').first().click();
        await frame.locator('.cb-overlay-popover button', { hasText: /^Titre$|^Title$/ }).click();
        await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(1);
        await page.waitForTimeout(200);

        await openBlockEditor(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await expect(sidebar.locator('.cb-block__edit-form')).toBeVisible();

        const typed = `e2e-typed-${Date.now()}`;
        const field = sidebar.locator('.cb-block__edit-form input[type="text"]').first();
        await field.click();
        await field.fill('');
        // pressSequentially mimics real keystrokes (input events only, no
        // implicit change) — leaves focus on the input at the end.
        await field.pressSequentially(typed, { delay: 5 });
        await expect(field).toBeFocused();
        // The preview re-renders the block once the autosave has landed.
        await expect(frame.locator('[data-cb-block-id]').first()).toContainText(typed);

        // Revert the sidebar to empty, then reopen: if autosave persisted, the
        // input should now show the typed value.
        await clickInPreview(page, 'body');
        await expect(sidebar.locator('.cb-block__edit-form')).toHaveCount(0);
        await openBlockEditor(page, frame);

        await expect(sidebar.locator('.cb-block__edit-form input[type="text"]').first()).toHaveValue(typed);
    });

    test('mobile viewport: sidebar slides from the bottom and the iframe area leaves room for it', async ({ page }) => {
        await page.setViewportSize({ width: 390, height: 800 });

        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);

        await openBlockEditor(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await expect(sidebar).not.toHaveAttribute('hidden');
        await expect(sidebar.locator('.cb-block__edit-form')).toBeVisible();

        // On mobile the sidebar is full-width (not the 380px desktop fixed
        // size) and its computed `bottom` is 0 — i.e., it's pinned to the
        // bottom of its containing dialog rather than the right edge.
        const box = await sidebar.boundingBox();
        expect(box.width).toBeGreaterThan(300);
        const computedBottom = await sidebar.evaluate((el) => getComputedStyle(el).bottom);
        expect(computedBottom).toBe('0px');
    });

    test('sidebar is resizable and the chosen width persists across opens', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);

        await openBlockEditor(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await expect(sidebar).not.toHaveAttribute('hidden');

        // Synthesize the drag from inside the page: Playwright's mouse API
        // routing through the dialog overlay is flaky for resize handles
        // pinned to the iframe boundary; firing the event chain in-page is
        // both faster and more deterministic here.
        const widthAfter = await page.evaluate(() => {
            const sb = document.querySelector('aside[data-cb-builder-target="sidebar"]');
            const handle = sb.querySelector('.cb-shell__sidebar-resize');
            const rect = handle.getBoundingClientRect();
            const startX = rect.x + rect.width / 2;
            const startY = rect.y + rect.height / 2;

            // Sidebar is left-anchored with the handle on its right edge —
            // drag the handle RIGHT to grow it.
            handle.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true, clientX: startX, clientY: startY }));
            document.dispatchEvent(new MouseEvent('mousemove', { bubbles: true, cancelable: true, clientX: startX + 120, clientY: startY }));
            document.dispatchEvent(new MouseEvent('mouseup', { bubbles: true, cancelable: true, clientX: startX + 120, clientY: startY }));

            return sb.getBoundingClientRect().width;
        });

        expect(widthAfter).toBeGreaterThan(420);
        const storedWidth = await page.evaluate(() => window.localStorage.getItem('cb-builder.sidebarWidth'));
        expect(parseInt(storedWidth, 10)).toBeGreaterThan(420);

        // Re-mount a form into the (permanent) sidebar: the resized width is
        // held on the shell, so it survives the content swap.
        await openBlockEditor(page, frame);
        await expect(sidebar.locator('.cb-block__edit-form')).toBeVisible();

        const widthAfterReopen = await sidebar.evaluate((el) => el.getBoundingClientRect().width);
        expect(widthAfterReopen).toBeCloseTo(widthAfter, 0);
    });

    test('block delete removes the block from the preview in place', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);

        await clickInPreview(page, '[data-cb-block-id]');
        await frame.locator('.cb-overlay-toolbar.is-visible .cb-overlay-toolbar__btn[data-cb-action="delete"]').click();

        // A never-published block is dropped from the preview in place
        // (soft-deleted on the server; Discard can still bring it back).
        await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(0);
    });
});

test.describe('builder shell — preview hardening', () => {
    test('the preview loads the kit stylesheet, so a preset-width image stays inside its column', async ({ page }) => {
        // Regression guard, and it bites twice over. The preview iframe loads
        // the host's own public page, so anything that layout forgets to link
        // is missing from the preview too — here the kit stylesheet, whose
        // `.cb-kit-image__img { max-width: 100% }` is the only thing keeping a
        // 1200px preset image inside a col-4. Without it the image renders at
        // its literal width and bursts out of the section.
        //
        // Staged through the template library purely because it is the shortest
        // route to a section holding a preset-width image (the UI path would
        // need a real upload).
        const name = `Tpl ${Date.now()}-${Math.random().toString(36).slice(2, 6)}`;
        await page.request.post('/test-fixtures/section-template', {
            data: {
                name,
                blockTypes: ['image'],
                contentVersion: null,
                payload: {
                    format: 'content-blocks/section-v1',
                    layout: 'three_cols',
                    settings: null,
                    columns: [
                        {
                            preset: 'col-4',
                            blocks: [{
                                type: 'image',
                                data: { src: '/test-fixtures/pixel', alt: '', size: 'lg', align: 'center', fit: 'cover' },
                            }],
                        },
                        { preset: 'col-4', blocks: [] },
                        { preset: 'col-4', blocks: [] },
                    ],
                },
            },
        });

        const frame = await openBuilder(page);
        await page.locator('.cb-sidebar-library .cb-template-picker__search').fill(name);
        await expect.poll(() => page.locator('.cb-template-picker__item-btn').count()).toBe(1);
        await page.locator('.cb-template-picker__item-btn').first().click();
        await expect.poll(() => frame.locator('.cb-kit-image__img').count()).toBe(1);

        const measured = await page.locator('.cb-shell__iframe').evaluate((iframe) => {
            const doc = iframe.contentDocument;
            const img = doc.querySelector('.cb-kit-image__img');
            return {
                kitStylesheetLoaded: [...doc.styleSheets].some((s) => (s.href ?? '').includes('/_content-blocks-kit/')),
                imgWidth: img.getBoundingClientRect().width,
                columnWidth: img.closest('.cb-col').getBoundingClientRect().width,
                scrollWidth: doc.body.scrollWidth,
                clientWidth: doc.body.clientWidth,
            };
        });

        expect(measured.kitStylesheetLoaded).toBe(true);
        expect(measured.imgWidth).toBeLessThanOrEqual(measured.columnWidth);
        // And nothing else pushed the page sideways either.
        expect(measured.scrollWidth).toBeLessThanOrEqual(measured.clientWidth);
    });

    test('three-column section renders columns side by side, not stacked', async ({ page }) => {
        const frame = await openBuilder(page);
        await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="three_cols"]').click();

        await expect.poll(() => frame.locator('[data-cb-column-id]').count()).toBe(3);

        const tops = await frame.locator('[data-cb-column-id]').evaluateAll((els) =>
            els.map((el) => Math.round(el.getBoundingClientRect().top)),
        );
        // All three columns share the same top → they're on the same row.
        expect(new Set(tops).size).toBe(1);
    });

    test('a wide column gap keeps two columns side by side, not stacked', async ({ page }) => {
        // Regression: the col presets subtracted a hardcoded 1rem gap from
        // flex-basis. Once the configured gap grew past 1rem (here 40px) the
        // two col-6 columns no longer fit on one row and wrapped. The presets
        // now reserve the actual --cb-gap-d, so they stay side by side.
        const frame = await openBuilder(page);
        await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="two_cols"]').click();
        await expect.poll(() => frame.locator('[data-cb-column-id]').count()).toBe(2);
        await page.waitForTimeout(200);

        await openSectionSettings(page, frame);
        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');

        // Styling fields are behind the "Customize styling" switch.
        await (await reveal(sidebar.locator('input[name="section_settings[stylingCustom]"]'))).check();
        await reveal(sidebar.locator('input[name="section_settings[styling][gap][desktop]"]'));
        // Set the desktop column gap to 40px (the desktop viewport tab is
        // active by default, so its input is the visible one). Autosave
        // persists it and the preview reloads with --cb-gap-d:40px on the
        // section (stored keys are spelled out; CSS var names stay terse).
        await sidebar.locator('input[name="section_settings[styling][gap][desktop]"]').fill('40');
        const section = frame.locator('[data-cb-section-id]').first();
        await expect.poll(async () => section.getAttribute('style')).toContain('--cb-gap-d:40px');

        const tops = await frame.locator('[data-cb-column-id]').evaluateAll((els) =>
            els.map((el) => Math.round(el.getBoundingClientRect().top)),
        );
        // Both columns share the same top → the 40px gap did not push the
        // second column onto a new row.
        expect(new Set(tops).size).toBe(1);
    });

    test('mounting a block form does not shrink the iframe', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);

        const iframe = page.locator('.cb-shell__iframe');
        const widthBefore = await iframe.evaluate((el) => el.getBoundingClientRect().width);

        await openBlockEditor(page, frame);

        await expect(page.locator('aside[data-cb-builder-target="sidebar"]')).not.toHaveAttribute('hidden');

        // The sidebar is permanent, so mounting a form into it doesn't reflow
        // the iframe — its width is unchanged.
        const widthAfter = await iframe.evaluate((el) => el.getBoundingClientRect().width);
        expect(widthAfter).toBe(widthBefore);
    });

    test('clicks on links inside the iframe preview are intercepted', async ({ page }) => {
        const frame = await openBuilder(page);

        // Inject a real <a> into the iframe and verify the click is blocked.
        const initialUrl = await page.locator('.cb-shell__iframe').evaluate((el) => el.src);

        const blocked = await page.locator('.cb-shell__iframe').evaluate((iframe) => {
            const idoc = iframe.contentDocument;
            const a = idoc.createElement('a');
            a.href = 'http://example.test/somewhere-else';
            a.id = '__cb_test_link__';
            a.textContent = 'External';
            idoc.body.appendChild(a);

            const event = new MouseEvent('click', { bubbles: true, cancelable: true });
            a.dispatchEvent(event);

            return {
                defaultPrevented: event.defaultPrevented,
                stillSameUrl: iframe.contentWindow.location.href === iframe.src,
            };
        });

        expect(blocked.defaultPrevented).toBe(true);
        expect(blocked.stillSameUrl).toBe(true);
    });
});

test.describe('builder shell — duplicate', () => {
    test('section duplicate creates a sibling immediately after the source', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFullSection(page, frame);
        const before = await frame.locator('[data-cb-section-id]').count();

        await clickInPreview(page, '[data-cb-section-id]');
        await frame.locator('.cb-overlay-toolbar.is-visible .cb-overlay-toolbar__btn[data-cb-action="duplicate"]').click();

        await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(before + 1);
    });

    test('block duplicate adds a copy of the same type next to the source', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);
        const sourceType = await frame.locator('[data-cb-block-id]').first().getAttribute('data-cb-block-type');

        // The freshly-added block is already focused (its toolbar is pinned
        // visible), so fire the duplicate action straight from the toolbar —
        // no hover needed (a top-left hover would hit the section handle).
        await frame.locator('.cb-overlay-toolbar.is-visible .cb-overlay-toolbar__btn[data-cb-action="duplicate"]').click();

        await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(2);
        // Both blocks share the same type — the copy carries the source's data.
        const types = await frame.locator('[data-cb-block-id]').evaluateAll(
            (els) => els.map((el) => el.getAttribute('data-cb-block-type')),
        );
        expect(types.every((t) => t === sourceType)).toBe(true);
    });
});

test.describe('builder shell — feedback', () => {
    test('saving a block flashes a "Saved" pill in the sidebar header', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        // addTitleBlock auto-opens the editor (and waits long enough for the
        // autosave controller to connect), so we don't re-open it.
        await addTitleBlock(page, frame);

        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await expect(sidebar.locator('.cb-block__edit-form')).toBeVisible();

        const flash = page.locator('[data-cb-builder-target="savedFlash"]');
        await expect(flash).toBeHidden();

        // Autosave: typing into the title field persists it and flashes the
        // pill.
        await sidebar.locator('.cb-block__edit-form input[type="text"]').first().fill('e2e-pill');

        // Visible briefly, then auto-hidden — assert the visible window only.
        await expect(flash).toBeVisible();
    });

    test('a structural mutation toggles the cb-shell--loading flag while in flight', async ({ page }) => {
        const frame = await openBuilder(page);

        // Watch the shell class around the section-create AJAX. We can't
        // assert the *exact* in-flight moment reliably, but we can verify
        // the class returns to a stable "not loading" state after the op.
        await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="full"]').click();

        await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(1);
        // Once the iframe has fully reloaded, the loading class is cleared.
        await expect(page.locator('.cb-shell.cb-shell--loading')).toHaveCount(0);
    });
});

test.describe('builder shell — focus + permanent affordances', () => {
    test('inline + Block button is rendered for every column without hovering', async ({ page }) => {
        const frame = await openBuilder(page);
        await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="three_cols"]').click();
        await expect.poll(() => frame.locator('[data-cb-column-id]').count()).toBe(3);

        // No hover — every column has a permanent +Block affordance below it.
        await expect(frame.locator('.cb-add-block-inline')).toHaveCount(3);
    });

    test('clicking a block pins the toolbar (focus mode) so it stays visible after hovering away', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);

        // Click the block — pinning the focus instead of just hovering.
        await clickInPreview(page, '[data-cb-block-id]');

        const toolbar = frame.locator('.cb-overlay-toolbar.is-visible');
        await expect(toolbar).toBeVisible();

        // Move the cursor far from the block + toolbar; the toolbar should
        // stay because the block is now focused.
        await frame.locator('body').hover({ position: { x: 5, y: 5 }, force: true });
        await page.waitForTimeout(300);
        await expect(toolbar).toBeVisible();
    });

    test('overlay toolbar buttons are labelled from the translated catalog, not the JS fallbacks', async ({ page }) => {
        // The overlay runs as a plain module inside the preview iframe, with no
        // Stimulus element to carry `data-i18n-*`. Its labels come from the
        // `cb-overlay-labels` JSON block, translated server-side — and when that
        // wiring is missing, nothing breaks visibly: the buttons just quietly
        // render their English fallbacks. Which is how "Duplicate" survived in
        // a French UI. Asserted against the injected values rather than literal
        // French so the test says "the channel is used", whatever the locale.
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await frame.locator('[data-cb-section-id]').first().click({ position: { x: 5, y: 5 } });
        await expect(frame.locator('.cb-overlay-toolbar.is-visible')).toBeVisible();
        // The sandbox's demo AI provider revises sections: its ✦ is announced
        // by the builder after the preview loads.
        await expect(frame.locator('.cb-overlay-toolbar [data-cb-action="ai-edit"]')).toBeAttached();

        const observed = await page.locator('.cb-shell__iframe').evaluate((iframe) => {
            const doc = iframe.contentDocument;
            return {
                labels: JSON.parse(doc.getElementById('cb-overlay-labels').textContent),
                buttons: [...doc.querySelectorAll('.cb-overlay-toolbar__btn')].map((b) => ({
                    action: b.dataset.cbAction,
                    title: b.title,
                    ariaLabel: b.getAttribute('aria-label'),
                })),
            };
        });

        const expected = {
            drag: observed.labels.section_drag,
            'move-up': observed.labels.section_move_up,
            'move-down': observed.labels.section_move_down,
            duplicate: observed.labels.section_duplicate,
            'make-tabs': observed.labels.section_make_tabs,
            'save-template': observed.labels.section_save_template,
            'ai-edit': observed.labels.section_ai_edit,
            delete: observed.labels.section_delete,
        };

        expect(observed.buttons.map((b) => b.action)).toEqual(Object.keys(expected));
        for (const button of observed.buttons) {
            expect(button.title).toBe(expected[button.action]);
            // The accessible name has to move with the tooltip, not lag behind
            // it.
            expect(button.ariaLabel).toBe(expected[button.action]);
        }

        // The sandbox runs in French, so any English fallback still on screen
        // means that button never went through the label channel.
        const fallbacks = ['Duplicate', 'Remove', 'Move up', 'Move down', 'Save as template', 'Drag to move'];
        expect(observed.buttons.filter((b) => fallbacks.includes(b.title))).toEqual([]);
    });

    test('section toolbar is rendered as an overlapping chip on the section top border', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        const section = frame.locator('[data-cb-section-id]').first();
        await section.hover({ position: { x: 5, y: 5 } });

        const toolbar = frame.locator('.cb-overlay-toolbar.is-visible');
        await expect(toolbar).toBeVisible();

        // The toolbar's vertical center is within a few pixels of the
        // section's top edge — it overlaps the border like a "chip".
        const toolbarBox = await toolbar.boundingBox();
        const sectionBox = await section.boundingBox();
        const toolbarCenterY = toolbarBox.y + toolbarBox.height / 2;
        expect(Math.abs(toolbarCenterY - sectionBox.y)).toBeLessThan(8);
    });
});

test.describe('builder shell — polish', () => {
    // The "opening sidebar auto-focuses the first form field" test was removed:
    // block edit forms no longer auto-focus a field on mount (only the section
    // settings form focuses its width input), so the behavior it asserted is
    // gone.

    test('close button without sidebar form just closes the dialog', async ({ page }) => {
        await openBuilder(page);
        const dialog = page.locator('.cb-builder-dialog');
        await expect(dialog).toHaveAttribute('open', '');

        await page.locator('.cb-shell__close').click();
        await expect(dialog).not.toHaveAttribute('open');
    });

    // The public page, in a new tab: the resolver URL with no preview flag.
    test('the topbar links the published page', async ({ page }) => {
        const url = await createFreshPage(page);
        await page.goto(url);
        await launchBuilder(page);

        const link = page.locator('.cb-shell__public-link');
        await expect(link).toBeVisible();
        await expect(link).toHaveAttribute('target', '_blank');
        const href = await link.getAttribute('href');
        expect(href).toMatch(/^\/page\/\d+$/);

        const [tab] = await Promise.all([page.waitForEvent('popup'), link.click()]);
        await tab.waitForLoadState('domcontentloaded');
        expect(new URL(tab.url()).pathname).toBe(href);
        await expect(tab.locator('.cb-overlay-toolbar')).toHaveCount(0);
    });

    // The host page must not show its scrollbar beside the fullscreen dialog,
    // and gets it back once the builder closes.
    test('the host page does not scroll while the builder is open', async ({ page }) => {
        const overflow = () => page.evaluate(() => [
            getComputedStyle(document.documentElement).overflow,
            getComputedStyle(document.body).overflow,
        ]);
        await page.goto(await createFreshPage(page));
        const before = await overflow();
        expect(before).not.toEqual(['hidden', 'hidden']);

        await launchBuilder(page);
        await expect(page.locator('.cb-shell')).toBeVisible();
        expect(await overflow()).toEqual(['hidden', 'hidden']);

        await page.locator('.cb-shell__close').click();
        await expect(page.locator('.cb-builder-dialog')).not.toHaveAttribute('open');
        expect(await overflow()).toEqual(before);
    });

    // The "close while a form is open prompts a confirmation" tests were
    // removed: autosave replaced manual save, so there are no unsaved changes
    // to confirm — close() now just closes the dialog (covered above).
});

test.describe('builder shell — publish / discard', () => {
    test('Publish flushes drafts: never-published blocks become public, area is clean', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);

        // Before publish: badge present, Discard visible, Publish enabled.
        await expect(page.locator('.cb-shell__discard')).toBeVisible();
        await expect(page.locator('.cb-shell__publish')).toBeEnabled();

        await page.locator('.cb-shell__publish').click();

        // After publish: badge gone, Discard hidden, Publish disabled.
        await expect(page.locator('.cb-shell__discard')).toBeHidden();
        await expect(page.locator('.cb-shell__publish')).toBeDisabled();
        await expect(page.locator('.cb-launcher__badge')).toHaveCount(0);

        // The block is still there and no longer flagged deleted (it never
        // was, but we want to verify the section/block didn't disappear).
        await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBeGreaterThanOrEqual(1);
    });

    test('Discard removes a never-published section entirely', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        expect(await frame.locator('[data-cb-section-id]').count()).toBe(1);

        // Discard is gated behind a native confirm — accept it.
        page.once('dialog', (dialog) => dialog.accept());
        await page.locator('.cb-shell__discard').click();

        // Section was added but never published → discardDraft removes it.
        await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(0);
        // Discard button is hidden (no pending changes left), Publish disabled.
        await expect(page.locator('.cb-shell__discard')).toBeHidden();
        await expect(page.locator('.cb-shell__publish')).toBeDisabled();
    });

    test('Discard asks for confirmation; dismissing it keeps the draft', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        expect(await frame.locator('[data-cb-section-id]').count()).toBe(1);

        // Dismiss the confirm → the discard is aborted and nothing changes.
        let dialogShown = false;
        page.once('dialog', (dialog) => { dialogShown = true; dialog.dismiss(); });
        await page.locator('.cb-shell__discard').click();

        // After the locale check: no translation pending, so the prompt.
        await expect.poll(() => dialogShown).toBe(true);
        await expect(page.locator('.cb-shell__discard')).toBeVisible();
        expect(await frame.locator('[data-cb-section-id]').count()).toBe(1);
    });

    test('Discard restores a soft-deleted block from a published area', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);
        // Snapshot current block id, publish so it's now part of the public
        // state.
        await page.locator('.cb-shell__publish').click();
        await expect(page.locator('.cb-shell__discard')).toBeHidden();

        // Now soft-delete the block — it's dropped from the preview in place
        // (soft-deleted on the server since the area is published).
        await clickInPreview(page, '[data-cb-block-id]');
        await frame.locator('.cb-overlay-toolbar.is-visible .cb-overlay-toolbar__btn[data-cb-action="delete"]').click();
        await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(0);
        await expect(page.locator('.cb-shell__discard')).toBeVisible();

        // Discard the soft-delete → the published block comes back. Accept
        // the confirm dialog that now guards the discard action.
        page.once('dialog', (dialog) => dialog.accept());
        await page.locator('.cb-shell__discard').click();

        await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(1);
    });
});

test.describe('builder shell — keyboard shortcuts', () => {
    test('Delete on a focused section soft-deletes it (mirrors the toolbar ×)', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        // Click the section's top strip to pin focus on it (not a
        // column/block), then press Delete — the overlay forwards the same
        // delete intent as the toolbar × button.
        await clickInPreview(page, '[data-cb-section-id]');
        await pressInPreview(page, 'Delete');

        await expect.poll(() => frame.locator('[data-cb-section-id][data-cb-deleted="1"]').count()).toBe(1);
    });

    test('Delete on a focused block removes it from the preview', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);

        await clickInPreview(page, '[data-cb-block-id]');
        await pressInPreview(page, 'Delete');

        // A never-published block is removed from the preview in place.
        await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(0);
    });

    test('Backspace deletes the focused element too', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);

        await clickInPreview(page, '[data-cb-block-id]');
        await pressInPreview(page, 'Backspace');

        await expect.poll(() => frame.locator('[data-cb-block-id]').count()).toBe(0);
    });

    test('Escape deselects the focused element (retracts the pinned toolbar)', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        await clickInPreview(page, '[data-cb-section-id]');
        await expect(frame.locator('.cb-overlay-toolbar.is-visible')).toBeVisible();

        await pressInPreview(page, 'Escape');
        await expect(frame.locator('.cb-overlay-toolbar.is-visible')).toHaveCount(0);
    });

    test('Delete does nothing when no element is focused', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        // Click empty preview space to ensure nothing is pinned.
        await clickInPreview(page, 'body');
        await pressInPreview(page, 'Delete');

        // The section is untouched.
        await expect.poll(() => frame.locator('[data-cb-section-id][data-cb-deleted="1"]').count()).toBe(0);
        await expect(frame.locator('[data-cb-section-id]')).toHaveCount(1);
    });
});

test.describe('builder shell — selection affordances', () => {
    test('section handle selects a section even when it is full of blocks', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);
        await addFirstBlock(page, frame);

        // The block fills the section, so a plain click inside would hit the
        // block. The hover-revealed handle is the dependable way in.
        const section = frame.locator('[data-cb-section-id]').first();
        await section.hover();
        await section.locator('.cb-section-handle').click();

        // The section settings sidebar opens (its width radios are unique to
        // it).
        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        await expect(sidebar.locator('input[name="section_settings[widthMode]"][value="full"]')).toBeAttached();
    });

    test('+ Block pill is interactable on an empty column without hovering first', async ({ page }) => {
        const frame = await openBuilder(page);
        await addFullSection(page, frame);

        // Empty column → the pill is revealed (pointer-events:auto) right away.
        const addBtn = frame.locator('.cb-add-block-inline').first();
        await addBtn.click();
        await expect(frame.locator('.cb-overlay-popover')).toBeVisible();
    });
});

test.describe('builder shell — column widths', () => {
    test('applying a 40/60 preset weights the two columns and persists after reload', async ({ page }) => {
        const frame = await openBuilder(page);

        // Add a two-column section.
        await frame.locator('.cb-add-section-tray__btn[data-cb-add-section="two_cols"]').click();
        await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(1);
        await page.waitForTimeout(200);

        // Open the section settings (clicking the section opens them).
        await openSectionSettings(page, frame);
        const sidebar = page.locator('aside[data-cb-builder-target="sidebar"]');
        // In the Layout panel, beside the display that gates them.
        await expect(await reveal(sidebar.locator('.cb-col-widths'))).toBeVisible();

        // Apply the 40/60 preset → save → preview reload re-renders weighted.
        await sidebar.locator('.cb-col-widths__preset', { hasText: '40/60' }).click();
        await expect
            .poll(() => frame.locator('[data-cb-column-id]').first().getAttribute('style'))
            .toContain('--cb-col-grow: 40');

        // Reopen the builder: the weight is persisted to the draft.
        await page.reload();
        await launchBuilder(page);
        await expect(page.locator('.cb-shell')).toBeVisible();
        const reloaded = page.frameLocator('.cb-shell__iframe');
        await expect
            .poll(() => reloaded.locator('[data-cb-column-id]').first().getAttribute('style'))
            .toContain('--cb-col-grow: 40');
    });
});

test.describe('builder shell — the preview follows a new section', () => {
    /**
     * A section is appended at the end of the area. On any page taller than the
     * viewport that is off screen, and the reload used to restore the editor's
     * previous scroll position — so the one thing they were waiting to see was
     * the one thing they could not see.
     */
    test('inserting a section scrolls the preview to it instead of staying put', async ({ page }) => {
        const frame = await openBuilder(page);
        const iframe = page.locator('.cb-shell__iframe');

        // Grow the page until it actually scrolls; nothing to prove otherwise.
        for (let i = 0; i < 12; i++) {
            const overflows = await iframe.evaluate(
                (el) => el.contentDocument.documentElement.scrollHeight > el.contentWindow.innerHeight + 200,
            );
            if (overflows) break;
            await addFullSection(page, frame);
        }
        expect(await iframe.evaluate(
            (el) => el.contentDocument.documentElement.scrollHeight > el.contentWindow.innerHeight,
        )).toBe(true);

        // Send the editor back to the top, so "stayed put" and "followed the
        // new section" are unambiguously different outcomes.
        await iframe.evaluate((el) => el.contentWindow.scrollTo(0, 0));
        const countBefore = await frame.locator('[data-cb-section-id]').count();

        await addFullSection(page, frame);
        await expect.poll(() => frame.locator('[data-cb-section-id]').count()).toBe(countBefore + 1);

        // The scroll is animated, hence the poll rather than a single read.
        await expect.poll(
            () => iframe.evaluate((el) => el.contentWindow.scrollY),
            { timeout: 5000 },
        ).toBeGreaterThan(0);

        // And it landed on the *new* section, not merely somewhere below.
        await expect.poll(() => iframe.evaluate((el) => {
            const sections = el.contentDocument.querySelectorAll('[data-cb-section-id]');
            const last = sections[sections.length - 1];
            if (!last) return false;
            const rect = last.getBoundingClientRect();
            return rect.top < el.contentWindow.innerHeight && rect.bottom > 0;
        }), { timeout: 5000 }).toBe(true);
    });
});
