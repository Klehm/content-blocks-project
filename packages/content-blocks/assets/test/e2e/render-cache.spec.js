import { test, expect } from './helpers/test.js';

/**
 * The public render from the cache (`content_blocks.render_cache`, on for this
 * suite): the page is rendered once per published revision, and an uncached
 * block (the sandbox's `visitor`, UncachedBlockInterface) on every request.
 *
 * A hit is told apart by a write outside Publish (a sandbox fixture, standing
 * for a host script): the cached page does not see it until the next Publish.
 */

async function createFreshPage(page) {
    const slug = `e2e-render-cache-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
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

/** @return {Promise<list<number>>} the ids of the blocks added */
async function addSection(page, ctx, types) {
    const section = await post(page, ctx, `/area/${ctx.areaId}/sections`, { layout: 'full' });
    const column = section.html.match(/data-cb-column-id="(\d+)"/)[1];
    const ids = [];
    for (const type of types) {
        ids.push((await post(page, ctx, `/column/${column}/blocks`, { type })).id);
    }

    return ids;
}

/** The public page as a visitor named by the cookie reads it. */
async function visit(page, url, visitor) {
    const response = await page.request.get(url, { headers: { cookie: `cb_e2e_visitor=${visitor}` } });
    expect(response.ok()).toBeTruthy();

    return { html: await response.text() };
}

test('the page is rendered once per Publish, its uncached block on each request', async ({ page }) => {
    const builderUrl = await createFreshPage(page);
    const ctx = await builderContext(page, builderUrl);
    const publicUrl = builderUrl.replace('/admin/page/', '/page/');

    const [title] = await addSection(page, ctx, ['title', 'visitor']);
    await post(page, ctx, `/area/${ctx.areaId}/publish`);

    const first = await visit(page, publicUrl, 'Ada');
    expect(first.html).toContain('Bonjour, Ada');
    expect(first.html).not.toContain('cb-uncached');

    // Behind the cache's back: the title changes in the database alone.
    const fixture = await page.request.post(`/test-fixtures/block/${title}/published-data`, {
        data: { text: 'Written outside Publish', tag: 'h2', size: 'h2' },
    });
    expect(fixture.ok()).toBeTruthy();

    // Served from the cache: the old title, the visitor block redone.
    const hit = await visit(page, publicUrl, 'Grace');
    expect(hit.html).not.toContain('Written outside Publish');
    expect(hit.html).toContain('Bonjour, Grace');
    // And what it serves is the render, byte for byte.
    expect((await visit(page, publicUrl, 'Ada')).html).toBe(first.html);

    // A draft edit leaves the public page as it is: still the same render.
    await addSection(page, ctx, ['title']);
    expect((await visit(page, publicUrl, 'Ada')).html).toBe(first.html);

    // A Publish is a new revision: rendered again, the new section in it.
    await post(page, ctx, `/area/${ctx.areaId}/publish`);
    const published = await visit(page, publicUrl, 'Ada');
    expect(published.html).toContain('Written outside Publish');
    expect(published.html.match(/class="cb-section /g)).toHaveLength(2);
});
