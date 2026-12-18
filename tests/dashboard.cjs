const { chromium } = require('playwright-core');
const assert = require('node:assert/strict');
const baseURL = 'http://127.0.0.1:8090';
const dashboard = '/wp-admin/admin.php?page=objectnest-cache';
const action = '/wp-admin/admin-post.php';

async function test(browser, role) {
    const context = await browser.newContext({ baseURL, viewport: { width: 1440, height: 1050 } });
    const page = await context.newPage();
    page.setDefaultTimeout(30000);
    const errors = [];
    page.on('pageerror', error => errors.push({ url: page.url(), stack: error.stack }));
    await page.goto('/wp-login.php?redirect_to=' + encodeURIComponent(baseURL + dashboard));
    console.log(role, await page.locator('#loginform').getAttribute('action'));
    await page.fill('#user_login', role === 'administrator' ? 'objectnest' : role);
    await page.fill('#user_pass', 'objectnest-ci-password');
    // Open the target directly after login so the subscriber profile is never interrupted mid-load.
    const [response] = await Promise.all([
        page.waitForResponse(res => res.url() === baseURL + dashboard && res.request().isNavigationRequest()),
        page.click('#wp-submit')
    ]);
    await page.waitForLoadState('load');
    assert.ok((await context.cookies()).some(cookie => cookie.name.startsWith('wordpress_logged_in_')), role + ' authenticated');
    const denied = await context.request.post(action, {
        form: { action: 'objectnest_flush', _wpnonce: 'invalid' }, maxRedirects: 0
    });
    assert.equal(denied.status(), 403, role + ' invalid nonce');
    if (role !== 'administrator') {
        assert.equal(response.status(), 403, role + ' access');
        assert.match(await denied.text(), /Access denied/);
    } else {
        assert.equal(response.status(), 200);
        const clear = page.getByRole('button', { name: 'Clear object cache' });
        const state = page.locator('.objectnest-state');
        const expected = process.env.OBJECTNEST_TEST_BACKEND === 'disk' ? 'Disk fallback is active' : 'Memcached is connected';
        assert.equal((await state.innerText()).trim(), expected);
        assert.ok(await clear.isVisible(), await page.locator('.objectnest-action-bar').innerText());
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 1050 });
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Overflow at ' + width);
            await page.screenshot({ path: 'screens/' + process.env.OBJECTNEST_TEST_BACKEND + '-' + width + '.png', fullPage: true });
        }
        page.once('dialog', dialog => dialog.dismiss());
        await clear.click();
        assert.equal(page.url(), baseURL + dashboard);
        page.once('dialog', dialog => dialog.accept());
        await Promise.all([page.waitForURL(/objectnest_notice_type=success/), clear.click()]);
        await page.getByText('Cleared the object cache for this WordPress installation.', { exact: false }).first().waitFor();
    }
    assert.deepEqual(errors, []);
    await context.close();
    console.log(role + ' passed');
}

(async () => {
    const browser = await chromium.launch({ channel: 'chrome' });
    try {
        for (const role of ['administrator', 'editor', 'author', 'contributor', 'subscriber']) {
            await test(browser, role);
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
