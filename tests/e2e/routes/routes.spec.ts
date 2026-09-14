import { expect, test } from '@playwright/test';

test.describe('public routes', () => {
    test('the static design addresses redirect permanently', async ({ request }) => {
        const base = 'http://127.0.0.1:8010';

        const home = await request.get('/index.html', { maxRedirects: 0 });
        expect(home.status()).toBe(301);
        expect(new URL(home.headers()['location'] ?? '', base).pathname).toBe('/');

        const login = await request.get('/login.html', { maxRedirects: 0 });
        expect(login.status()).toBe(301);
        expect(new URL(login.headers()['location'] ?? '', base).pathname).toBe('/login');
    });

    test('unknown public routes return a real 404 and the not-found page', async ({ page }) => {
        const response = await page.goto('/no-such-page');

        expect(response?.status()).toBe(404);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('পাতাটি পাওয়া যায়নি');
        await expect(page).toHaveTitle('পাতাটি পাওয়া যায়নি — ভিটিএইচ');
    });

    test('the server renders route metadata for the homepage and login', async ({ request }) => {
        const home = await (await request.get('/')).text();
        expect(home).toContain('<title>ভিটিএইচ — ভার্চুয়াল টিউটরে এসে, শিশু শিখুক ঘরে বসে</title>');
        expect(home).toContain('<meta property="og:locale" content="bn_BD">');
        expect(home).not.toContain('name="robots"');

        const login = await (await request.get('/login')).text();
        expect(login).toContain('<title>লগইন — ভিটিএইচ</title>');
        expect(login).toContain('<meta name="robots" content="noindex">');
    });

    test('the login visual fixtures are available on the testing server', async ({ page }) => {
        const response = await page.goto('/__visual/login/profile');

        expect(response?.status()).toBe(200);
        await expect(page.getByRole('heading', { name: 'কে পড়বে আজ?' })).toBeVisible();
    });
});
