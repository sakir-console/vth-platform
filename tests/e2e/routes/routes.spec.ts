import { expect, test } from '@playwright/test';

import { mockAuthApi } from '../support/auth-mocks';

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

    test('the server renders route metadata for public, sign-in and account pages', async ({ request }) => {
        const home = await (await request.get('/')).text();
        expect(home).toContain('<title>ভিটিএইচ — ভার্চুয়াল টিউটরে এসে, শিশু শিখুক ঘরে বসে</title>');
        expect(home).not.toContain('name="robots"');

        for (const [path, title] of [
            ['/login', 'লগইন — ভিটিএইচ'],
            ['/staff/login', 'স্টাফ লগইন — ভিটিএইচ'],
            ['/account', 'আমার অ্যাকাউন্ট — ভিটিএইচ'],
        ] as const) {
            const html = await (await request.get(path)).text();
            expect(html).toContain(`<title>${title}</title>`);
            expect(html).toContain('<meta name="robots" content="noindex">');
        }
    });

    test('the retired OTP login flow and its visual fixtures are gone', async ({ page }) => {
        const response = await page.goto('/__visual/login/otp');
        expect(response?.status()).toBe(404);

        const signInCalls: string[] = [];
        page.on('request', (request) => request.url().includes('/api/v1/auth/') && signInCalls.push(request.url()));
        await mockAuthApi(page);

        await page.goto('/login');
        await expect(page.getByRole('heading', { level: 2 })).toHaveText('লগইন করুন');
        await expect(page.locator('.otp, .profiles, .steps-dots')).toHaveCount(0);
        await expect(page.locator('input[type="password"]')).toHaveCount(1);
        expect(signInCalls).toEqual([]);
    });

    test('account pages send guests to sign-in', async ({ page }) => {
        await mockAuthApi(page);

        await page.goto('/account');

        await expect(page).toHaveURL(/\/login\?redirect=\/account$/);
    });
});
