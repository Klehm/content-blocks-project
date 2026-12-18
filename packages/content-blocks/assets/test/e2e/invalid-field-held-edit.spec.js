import { test, expect } from './helpers/test.js';
import { launchBuilder } from './helpers/builder.js';

/**
 * A button group holding a link no provider knows: the whole collection is
 * kept at its stored value, so the error must show on a field the editor did
 * not touch, and saves batched behind a slow one must not answer 500.
 */

async function openGroup(page, items) {
    const slug = `held-${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const created = await page.request.post('/page/create', { form: { title: slug, slug }, maxRedirects: 0 });
    const builderUrl = created.headers()['location'];
    await page.goto(builderUrl);
    const shell = page.locator('[data-cb-csrf-token]').first();
    const token = await shell.getAttribute('data-cb-csrf-token');
    const apiBase = await shell.getAttribute('data-cb-api-base');
    const areaId = await shell.getAttribute('data-cb-area-id');
    const post = async (path, data = {}) => {
        const response = await page.request.post(`${apiBase}${path}`, { headers: { 'X-CSRF-Token': token }, data });
        expect(response.ok(), path).toBeTruthy();

        return response.json();
    };
    const section = await post(`/area/${areaId}/sections`, { layout: 'full' });
    const column = section.html.match(/data-cb-column-id="(\d+)"/)[1];
    const { id } = await post(`/column/${column}/blocks`, { type: 'button_group' });
    // Stored without the form, as an import or a removed page leaves it.
    await post(`/area/${areaId}/publish`);
    await page.request.post(`/test-fixtures/block/${id}/published-data`, {
        data: { items, size: 'md', align: 'start' },
    });
    await post(`/area/${areaId}/discard`);

    await page.goto(builderUrl);
    await launchBuilder(page);
    const frame = page.frameLocator('.cb-shell__iframe');
    await frame.locator('[data-cb-block-id]').first().click();
    const form = page.locator('.cb-shell__sidebar .cb-block__edit-form');
    await expect(form).toBeVisible();

    return { frame, form };
}

const entry = (form, index) => form.locator('.cb-form-collection__item').nth(index);
const button = (text, url) => ({ text, url, variant: 'primary', newTab: false });

test('the error holding an edit is shown, and fixing it saves the edit', async ({ page }) => {
    const { frame, form } = await openGroup(page, [button('Before', 'cb-link:nope:gone')]);
    await expect(form.locator('.cb-form-errors')).toHaveCount(0);
    await entry(form, 0).locator('.cb-form-collection__toggle').click();

    await form.locator('input[name="content_block[items][0][text]"]').fill('After');
    await expect(entry(form, 0).locator('.cb-form-errors')).toHaveCount(1);
    await expect(frame.locator('.cb-kit-btn')).toHaveText('Before');

    await form.locator('.cb-link__clear').click();
    await form.locator('.cb-link__input').fill('/contact');
    await expect(frame.locator('.cb-kit-btn')).toHaveText('After');
    await expect(form.locator('.cb-form-errors')).toHaveCount(0);
});

test('a removal held by a folded entry unfolds it', async ({ page }) => {
    const { form } = await openGroup(page, [button('One', 'cb-link:nope:gone'), button('Two', '/two')]);
    await expect(entry(form, 0)).toHaveClass(/--collapsed/);

    await entry(form, 1).locator('.cb-form-collection__delete').click();

    await expect(entry(form, 0).locator('.cb-form-errors')).toBeVisible();
    await expect(entry(form, 0)).not.toHaveClass(/--collapsed/);
});

test('edits batched behind a slow save do not fail', async ({ page }) => {
    const { form } = await openGroup(page, [button('Before', 'cb-link:nope:gone')]);
    await entry(form, 0).locator('.cb-form-collection__toggle').click();
    await page.route('**/_components/**', async (route) => {
        await new Promise((resolve) => { setTimeout(resolve, 1200); });
        await route.continue();
    });
    const batch = page.waitForResponse((r) => r.url().endsWith('/_batch'));

    const input = form.locator('input[name="content_block[items][0][text]"]');
    for (const text of ['One', 'Two', 'Three']) {
        await input.fill(text);
        await page.waitForTimeout(350);
    }

    expect((await batch).status()).toBe(200);
    await expect(page.locator('.cb-shell__save-error')).toBeHidden();
    await expect(entry(form, 0).locator('.cb-form-errors')).toBeVisible();
});
