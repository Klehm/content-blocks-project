import { test, expect } from './helpers/test.js';

/**
 * A page costs the same number of SQL queries whatever its size: the area's
 * tree is read in one query, not one per section and per column.
 *
 * The count comes from the sandbox (`X-E2e-Query-Count`, debug only).
 */

async function createFreshPage(page) {
    const slug = `e2e-query-count-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const response = await page.request.post('/page/create', {
        form: { title: `E2E ${slug}`, slug },
        maxRedirects: 0,
    });
    const location = response.headers()['location'];
    if (!location) throw new Error('Page create did not redirect');

    return location;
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

/** Two-column sections, a title in each column. */
async function addSections(page, ctx, count) {
    for (let i = 0; i < count; i++) {
        const section = await post(page, ctx, `/area/${ctx.areaId}/sections`, { layout: 'two_cols' });
        const columns = [...section.html.matchAll(/data-cb-column-id="(\d+)"/g)].map((m) => m[1]);
        expect(columns).toHaveLength(2);
        for (const column of columns) {
            await post(page, ctx, `/column/${column}/blocks`, { type: 'title' });
        }
    }
    await post(page, ctx, `/area/${ctx.areaId}/publish`);
}

async function queries(page, url) {
    const response = await page.request.get(url);
    expect(response.ok(), `${url} answered ${response.status()}`).toBeTruthy();
    const count = response.headers()['x-e2e-query-count'];
    expect(count, 'the sandbox counts queries in debug').toBeDefined();

    return Number(count);
}

test('a page costs as many queries with eight sections as with two', async ({ page }) => {
    const builderUrl = await createFreshPage(page);
    const pageId = builderUrl.match(/(\d+)$/)[1];
    const ctx = await builderContext(page, builderUrl);
    const urls = {
        public: `/page/${pageId}`,
        headless: `/api/page/${pageId}`,
        preview: `/page/${pageId}?cb_preview=1`,
        navigator: `${ctx.apiBase}/area/${ctx.areaId}/tree`,
    };

    await addSections(page, ctx, 2);
    const small = {};
    for (const [name, url] of Object.entries(urls)) small[name] = await queries(page, url);

    await addSections(page, ctx, 6);
    for (const [name, url] of Object.entries(urls)) {
        expect(await queries(page, url), name).toBe(small[name]);
    }
});
