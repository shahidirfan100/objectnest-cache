const { chromium } = require('playwright-core');
const assert = require('node:assert/strict');
const { inspect } = require('./browser-diagnostics.cjs');
const baseURL = 'http://127.0.0.1:8090';
const dashboard = '/wp-admin/admin.php?page=objectnest-cache';
const action = '/wp-admin/admin-post.php';

async function test(browser, role) {
    const context = await browser.newContext({ baseURL, viewport: { width: 1440, height: 1050 } });
    const label = process.env.OBJECTNEST_UPGRADE ? 'upgrade' : process.env.OBJECTNEST_TEST_BACKEND + '-' + role;
    await inspect(context, label, async ({ measure, responses }) => {
    const page = await context.newPage();
    page.setDefaultTimeout(30000);
    page.on('response', response => {
        if (response.request().isNavigationRequest()) {
            console.log(role, response.status(), new URL(response.url()).pathname);
        }
    });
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
    if (process.env.OBJECTNEST_UPGRADE) {
        const notice = page.getByText('ObjectNest updated the Memcached drop-in.', { exact: false });
        await notice.waitFor();
        await page.getByRole('button', { name: 'Clear object cache' }).waitFor();
        assert.equal(await page.locator('#objectnest-fallback').inputValue(), 'none');
        assert.equal(await page.locator('#objectnest-port').inputValue(), '11211');
        await page.goto(dashboard);
        assert.equal(await notice.count(), 0);
        assert.equal(await page.getByRole('button', { name: 'Reconnect' }).count(), 0);
        await measure(page, 'upgrade');
        console.log('Automatic upgrade and repeat dashboard visit passed');
        return;
    }
    const denied = await context.request.post(action, {
        form: { action: 'objectnest_flush', _wpnonce: 'invalid' }, maxRedirects: 0
    });
    assert.equal(denied.status(), 403, role + ' invalid nonce');
    if (role !== 'administrator') {
        assert.equal(response.status(), 403, role + ' access');
        assert.match(await denied.text(), /Access denied/);
    } else {
        assert.equal(response.status(), 200);
        await measure(page, 'dashboard');
        const clear = page.getByRole('button', { name: 'Clear object cache' });
        const state = page.locator('.objectnest-state');
        const expected = process.env.OBJECTNEST_TEST_BACKEND === 'disk' ? 'Disk fallback is active' : 'Memcached is connected';
        assert.equal((await state.innerText()).trim(), expected);
        assert.ok(await clear.isVisible(), await page.locator('.objectnest-action-bar').innerText());
        const live = process.env.OBJECTNEST_TEST_BACKEND === 'memcached';
        assert.equal(await page.locator('.objectnest-metric').count(), live ? 4 : 0);
        assert.equal(await page.locator('.objectnest-stats dd').count(), live ? 8 : 0);
        const mode = page.locator('#objectnest-mode');
        const host = page.locator('#objectnest-host');
        await page.keyboard.press('Tab');
        await clear.focus();
        assert.equal(await clear.evaluate(el => getComputedStyle(el).outlineStyle), 'solid');
        await clear.blur();
        await page.evaluate(() => document.fonts.ready);
        for (const width of [1440, 1100, 960, 768, 320, 390]) {
            await page.setViewportSize({ width, height: 1050 });
            for (const selection of ['custom', 'auto']) {
                await mode.selectOption(selection);
                assert.equal(await host.isVisible(), selection === 'custom');
                const issues = await page.locator('.objectnest-shell').evaluate(shell => {
                    const found = [];
                    if (document.documentElement.scrollWidth > innerWidth + 1) found.push('page overflow');
                    for (const el of shell.querySelectorAll('button, input, select, p, label, h1, h2, dt, dd, strong, code')) {
                        if (!el.offsetWidth) continue;
                        const rect = el.getBoundingClientRect();
                        if (rect.left < -1 || rect.right > innerWidth + 1) found.push('clipped ' + el.tagName);
                        if (parseFloat(getComputedStyle(el).fontSize) < 13) found.push('small type ' + el.tagName);
                        if (el.matches('button,input,select') && rect.height < 44) found.push('short control ' + el.id);
                    }
                    return found;
                });
                assert.deepEqual(issues, [], width + ' ' + selection + ' ' + JSON.stringify(issues));
                // Capture the WordPress.org gallery in readme order, without a focus ring.
                await mode.blur();
                await page.evaluate(() => window.scrollTo(0, 0));
                if (width === 1440 && ((live && selection === 'auto') || (!live && selection === 'custom'))) {
                    // Measure document coordinates after Playwright has scrolled the form into view.
                    const { overview, details } = await page.evaluate(() => {
                        const shell = document.querySelector('.objectnest-shell').getBoundingClientRect();
                        const health = document.querySelector('#objectnest-health-heading').closest('section').getBoundingClientRect();
                        const frame = top => ({
                            x: shell.left + scrollX - 12, y: top + scrollY - 12,
                            width: shell.width + 24, height: shell.bottom - top + 24
                        });
                        return { overview: frame(shell.top), details: frame(health.top) };
                    });
                    await page.screenshot({ fullPage: true, clip: overview, path: live ? 'screens/screenshot-1.png' : 'screens/screenshot-3.png' });
                    if (live) {
                        await page.screenshot({ fullPage: true, clip: details, path: 'screens/screenshot-2.png' });
                    }
                }
                if (selection === 'auto' || width === 1440) {
                    await page.screenshot({ path: 'screens/' + process.env.OBJECTNEST_TEST_BACKEND + '-' + width + '-' + selection + '.png', fullPage: true });
                }
            }
        }
        if (live) {
            const widgetContext = await browser.newContext({
                baseURL, storageState: await context.storageState(),
                viewport: { width: 1280, height: 1050 }, deviceScaleFactor: 2
            });
            await inspect(widgetContext, 'dashboard-widget', async ({ measure }) => {
            const home = await widgetContext.newPage();
            await home.goto('/wp-admin/index.php', { waitUntil: 'domcontentloaded' });
            const widget = home.locator('#objectnest_cache_dashboard_widget');
            await widget.locator('.objectnest-widget-metrics').waitFor();
            await home.evaluate(() => document.fonts.ready);
            await widget.screenshot({ path: 'screens/screenshot-4.png' });
            await measure(home, 'widget');
            });
        }
        page.once('dialog', dialog => dialog.dismiss());
        await clear.click();
        assert.equal(page.url(), baseURL + dashboard);
        page.once('dialog', dialog => dialog.accept());
        await Promise.all([page.waitForURL(/objectnest_notice_type=success/), clear.click()]);
        await page.getByText('Cleared the object cache for this WordPress installation.', { exact: false }).first().waitFor();
    }
    if (role === 'administrator') {
        await measure(page, 'after-clear');
        const start = responses.length;
        assert.equal((await page.goto('/')).status(), 200);
        await measure(page, 'front-page');
        assert.ok(!responses.slice(start).some(r => r.url.includes('/wp-content/plugins/objectnest-cache/')), 'Admin-only assets appeared on the front end');
    }
    console.log(role + ' passed');
    }, entry => role !== 'administrator' && entry.method === 'GET' && entry.url === baseURL + dashboard && entry.status === 403);
}

(async () => {
    const browser = await chromium.launch({ channel: 'chrome' });
    try {
        if (process.env.OBJECTNEST_UPGRADE) {
            await test(browser, 'administrator');
            return;
        }
        for (const role of ['administrator', 'editor', 'author', 'contributor', 'subscriber']) {
            await test(browser, role);
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
