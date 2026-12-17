import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';

/**
 * Link fields: a page picked from the suggestions is stored as a reference
 * (`cb-link:page:ID`) and built into a URL at render, so a renamed slug moves
 * every link to it, render cache included. Suggestions come from the
 * sandbox's App\ContentBlocks\Link\PageLinkProvider (and the area provider).
 */

function unique(prefix) {
    return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
}

async function createPage(page, title, slug) {
    const response = await page.request.post('/page/create', {
        form: { title, slug },
        maxRedirects: 0,
    });
    const location = response.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');

    return { builderUrl: location, id: location.match(/(\d+)$/)[1], slug };
}

async function builderContext(page, builderUrl) {
    await page.goto(builderUrl);
    const shell = page.locator('[data-cb-csrf-token]').first();
    await expect(shell).toBeAttached();

    return {
        token: await shell.getAttribute('data-cb-csrf-token'),
        apiBase: await shell.getAttribute('data-cb-api-base'),
        areaId: await shell.getAttribute('data-cb-area-id'),
    };
}

async function post(page, ctx, path, body = {}) {
    const response = await page.request.post(`${ctx.apiBase}${path}`, {
        headers: { 'X-CSRF-Token': ctx.token, 'Content-Type': 'application/json' },
        data: body,
    });
    expect(response.ok(), `${path} answered ${response.status()}`).toBeTruthy();

    return response.json();
}

async function addButton(page, ctx) {
    const section = await post(page, ctx, `/area/${ctx.areaId}/sections`, { layout: 'full' });
    const column = section.html.match(/data-cb-column-id="(\d+)"/)[1];

    return (await post(page, ctx, `/column/${column}/blocks`, { type: 'button' })).id;
}

async function publicHref(page, linkingPage) {
    const response = await page.request.get(`/page/${linkingPage.id}`);
    expect(response.ok()).toBeTruthy();
    const html = await response.text();

    return html.match(/class="cb-kit-btn[^"]*"\s+href="([^"]*)"/)?.[1] ?? null;
}

test('a page picked in a link field follows its slug, render cache included', async ({ page }) => {
    const marker = unique('linktarget');
    const target = await createPage(page, `E2E ${marker}`, marker);
    const linking = await createPage(page, `E2E ${unique('linking')}`, unique('linking'));
    const ctx = await builderContext(page, linking.builderUrl);
    await addButton(page, ctx);

    await page.goto(linking.builderUrl);
    await launchBuilder(page);
    const frame = page.frameLocator('.cb-shell__iframe');
    await frame.locator('[data-cb-block-id]').first().click();
    const form = page.locator('.cb-shell__sidebar .cb-block__edit-form');
    const input = form.locator('.cb-link__input');
    await expect(input).toBeVisible();

    await input.fill(marker);
    const option = form.locator('.cb-link__option', { hasText: `E2E ${marker}` });
    await expect(option).toBeVisible();
    await expect(form.locator('.cb-link__group', { hasText: 'Pages' })).toHaveCount(0);

    const saved = page.waitForResponse((r) => r.url().includes('/_components/') && r.request().method() === 'POST');
    await option.click();
    await saved;

    const chip = form.locator('.cb-link__chip');
    await expect(chip).toBeVisible();
    await expect(chip).toContainText(`E2E ${marker}`);
    await expect(chip).toContainText(`/p/${marker}`);
    await expect(input).toBeHidden();
    // The preview renders the resolved URL, never the reference.
    await expect(frame.locator('a.cb-kit-btn')).toHaveAttribute('href', `/p/${marker}`);

    await post(page, ctx, `/area/${ctx.areaId}/publish`);
    expect(await publicHref(page, linking)).toBe(`/p/${marker}`);

    // Renamed in the host's admin: its listener frees the cached page.
    const renamed = `${marker}-renamed`;
    const rename = await page.request.post(`/test-fixtures/page/${target.id}/slug`, { data: { slug: renamed } });
    expect(rename.ok()).toBeTruthy();
    expect(await publicHref(page, linking)).toBe(`/p/${renamed}`);
    expect((await page.request.get(`/p/${renamed}`)).ok()).toBeTruthy();

    // Back to a typed URL: the chip goes, the value is what is typed.
    await form.locator('.cb-link__clear').click();
    await expect(input).toBeVisible();
    await expect(input).toHaveValue('');
    const savedAgain = page.waitForResponse((r) => r.url().includes('/_components/') && r.request().method() === 'POST');
    await input.fill('https://example.com/typed');
    await input.press('Tab');
    await savedAgain;
    await expect(frame.locator('a.cb-kit-btn')).toHaveAttribute('href', 'https://example.com/typed');
});

test('a reference whose page is gone renders no link', async ({ page }) => {
    const linking = await createPage(page, `E2E ${unique('linkgone')}`, unique('linkgone'));
    const ctx = await builderContext(page, linking.builderUrl);
    const button = await addButton(page, ctx);
    await post(page, ctx, `/area/${ctx.areaId}/publish`);

    // Written behind the form, as an import would, before the first render.
    const fixture = await page.request.post(`/test-fixtures/block/${button}/published-data`, {
        data: { text: 'Gone', url: 'cb-link:page:999999999', variant: 'primary', size: 'md', align: 'start' },
    });
    expect(fixture.ok()).toBeTruthy();

    const href = await publicHref(page, linking);
    expect(href).toBe('#');
    const html = await (await page.request.get(`/page/${linking.id}`)).text();
    expect(html).not.toContain('cb-link:');
});

test('the suggestions are grouped by provider and need edit rights', async ({ page }) => {
    const marker = unique('linksuggest');
    await createPage(page, `E2E ${marker}`, marker);
    const linking = await createPage(page, `E2E ${unique('linker')}`, unique('linker'));
    const ctx = await builderContext(page, linking.builderUrl);

    const pages = await (await page.request.get(`${ctx.apiBase}/area/${ctx.areaId}/links?q=${marker}`)).json();
    expect(pages.groups.map((g) => g.key)).toEqual(['page']);
    expect(pages.groups[0].items[0]).toMatchObject({ label: `E2E ${marker}`, hint: `/p/${marker}` });
    expect(pages.groups[0].items[0].token).toMatch(/^cb-link:page:\d+$/);

    // Empty query: the latest of each provider, areas included.
    const first = await (await page.request.get(`${ctx.apiBase}/area/${ctx.areaId}/links?q=`)).json();
    expect(first.groups.map((g) => g.key)).toEqual(['page', 'area']);
    expect(first.groups[1].items[0].token).toMatch(/^cb-link:area:\d+$/);

    const { origin } = new URL(page.url());
    await page.context().addCookies([{ name: 'cb_e2e_deny_area', value: String(ctx.areaId), url: origin }]);
    const denied = await page.request.get(`${ctx.apiBase}/area/${ctx.areaId}/links?q=`);
    expect(denied.status()).toBe(403);
});

test('the suggestions can be picked from the keyboard alone', async ({ page }) => {
    const marker = unique('linkkeys');
    await createPage(page, `E2E ${marker}`, marker);
    const linking = await createPage(page, `E2E ${unique('linkkb')}`, unique('linkkb'));
    const ctx = await builderContext(page, linking.builderUrl);
    await addButton(page, ctx);

    await page.goto(linking.builderUrl);
    await launchBuilder(page);
    await page.frameLocator('.cb-shell__iframe').locator('[data-cb-block-id]').first().click();
    const form = page.locator('.cb-shell__sidebar .cb-block__edit-form');
    const input = form.locator('.cb-link__input');
    const list = form.locator('.cb-link__list');
    await expect(list).toHaveAttribute('aria-label', /\S/);

    await input.fill(marker);
    const status = form.locator('.cb-link__status');
    await expect(status).toHaveText(/^1\b/);
    await expect(status).not.toHaveClass(/cb-link__status--visible/);
    await input.press('ArrowDown');
    const active = await input.getAttribute('aria-activedescendant');
    await expect(form.locator(`[id="${active}"]`)).toContainText(`E2E ${marker}`);

    const saved = page.waitForResponse((r) => r.url().includes('/_components/') && r.request().method() === 'POST');
    await input.press('Enter');
    await saved;

    // The input is gone: the focus lands on the remove button, named.
    const clear = form.locator('.cb-link__clear');
    await expect(clear).toBeFocused();
    await expect(clear).toHaveAttribute('aria-label', new RegExp(`E2E ${marker}`));

    await page.keyboard.press('Enter');
    await expect(input).toBeVisible();
    await expect(input).toBeFocused();
    await input.fill(`${marker}-nothing-matches`);
    await expect(status).toHaveClass(/cb-link__status--visible/);
    await expect(list).toBeHidden();
    await expect(input).toHaveAttribute('aria-expanded', 'false');
    // Typed right after the ×: the save of the cleared value must not undo it.
    await page.waitForTimeout(800);
    await expect(input).toHaveValue(`${marker}-nothing-matches`);
});

async function localizedHref(page, linkingPage, locale) {
    const path = locale ? `/${locale}/page/${linkingPage.id}` : `/page/${linkingPage.id}`;
    const html = await (await page.request.get(path)).text();

    return html.match(/class="cb-kit-btn[^"]*"\s+href="([^"]*)"/)?.[1] ?? null;
}

test('a link is shared across languages until one points elsewhere', async ({ page }) => {
    const first = unique('linkfr');
    const second = unique('linkde');
    await createPage(page, `E2E ${first}`, first);
    await createPage(page, `E2E ${second}`, second);
    const linking = await createPage(page, `E2E ${unique('linki18n')}`, unique('linki18n'));
    const ctx = await builderContext(page, linking.builderUrl);
    await addButton(page, ctx);

    await page.goto(linking.builderUrl);
    await launchBuilder(page);
    await page.frameLocator('.cb-shell__iframe').locator('[data-cb-block-id]').first().click();
    const form = page.locator('.cb-shell__sidebar .cb-block__edit-form');
    await form.locator('.cb-link__input').fill(first);
    const saved = page.waitForResponse((r) => r.url().includes('/_components/') && r.request().method() === 'POST');
    await form.locator('.cb-link__option', { hasText: `E2E ${first}` }).click();
    await saved;
    await post(page, ctx, `/area/${ctx.areaId}/publish`);

    // One reference, one URL per language: the German page links in German.
    expect(await localizedHref(page, linking, null)).toBe(`/p/${first}`);
    expect(await localizedHref(page, linking, 'de')).toBe(`/de/p/${first}`);

    await page.goto(linking.builderUrl);
    await launchBuilder(page);
    await page.locator('.cb-shell__actions-toggle').click();
    const [workbench] = await Promise.all([
        page.waitForEvent('popup'),
        page.locator('.cb-shell__action--translate').click(),
    ]);
    await workbench.waitForLoadState('domcontentloaded');
    if (!workbench.url().endsWith('/de')) {
        await workbench.goto(workbench.url().replace(/\/[^/]+$/, '/de'));
    }

    // Shared: not work left to do, and the source's page is named.
    const row = workbench.locator('.cb-wb__row--link');
    await expect(row).toHaveAttribute('data-status', 'shared');
    await expect(row.locator('.cb-wb__source')).toContainText(`E2E ${first}`);
    await expect(row.locator('[data-act="translateField"]')).toHaveCount(0);

    const input = row.locator('[data-target="input"]');
    await input.fill(second);
    await expect(row.locator('[data-target="linkStatus"]')).toHaveText(/^1\b/);
    await input.press('ArrowDown');
    await input.press('Enter');
    await expect(row).toHaveAttribute('data-status', 'translated');
    const clear = row.locator('[data-target="linkClear"]');
    await expect(clear).toBeFocused();
    await expect(clear).toHaveAttribute('aria-label', new RegExp(`E2E ${second}`));

    await workbench.locator('[data-act="publishLocale"]').click();
    await expect(workbench.locator('[data-target="toast"]')).toContainText(/DE/);
    expect(await localizedHref(page, linking, 'de')).toBe(`/de/p/${second}`);
    expect(await localizedHref(page, linking, null)).toBe(`/p/${first}`);
    expect(await localizedHref(page, linking, 'en')).toBe(`/en/p/${first}`);

    // × gives the source's page back.
    await clear.focus();
    await workbench.keyboard.press('Enter');
    await expect(row).toHaveAttribute('data-status', 'shared');
    await expect(input).toBeVisible();
    await expect(input).toBeFocused();
});
