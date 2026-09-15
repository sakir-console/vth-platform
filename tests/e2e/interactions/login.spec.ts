import { expect, test } from '@playwright/test';

import { mockAccount, mockAuthApi } from '../support/auth-mocks';

/**
 * Password sign-in interface with a mocked API (no database). Full-stack
 * sign-in against the test database lives in tests/e2e/auth.
 */
test.describe('password sign-in interface', () => {
    test('Guardian and Student only change the identifier field, and no role is sent', async ({ page }) => {
        const api = await mockAuthApi(page);

        await page.goto('/login');
        await expect(page.getByRole('heading', { level: 2 })).toHaveText('লগইন করুন');

        const identifier = page.locator('input[name="identifier"]');
        await expect(identifier).toHaveAttribute('type', 'tel');
        await expect(page.getByLabel('মোবাইল নম্বর')).toBeVisible();

        await page.getByRole('radio', { name: 'শিক্ষার্থী' }).check();
        await expect(identifier).toHaveAttribute('type', 'text');
        await expect(page.getByLabel('ইউজারনেম')).toBeVisible();

        await identifier.fill('stest0001');
        await page.locator('input[name="password"]').fill('a long pass phrase');
        await page.getByRole('button', { name: 'লগইন', exact: true }).click();

        await expect(page).toHaveURL(/\/account$/);
        await expect(page.getByText('অ্যাকাউন্ট সেটআপ বাকি')).toBeVisible();
        expect(api.loginBodies).toEqual([
            { identifier: 'stest0001', password: 'a long pass phrase', login_mode: 'username' },
        ]);

        const stored = await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }));
        expect(stored).not.toMatch(/token|vth_|pass phrase/i);
    });

    test('wrong credentials show one generic message, clear the password and keep focus in the form', async ({
        page,
    }) => {
        await mockAuthApi(page, {
            login: () => ({ status: 422, body: { message: 'x', code: 'auth.invalid_credentials' } }),
        });

        await page.goto('/login');
        await page.locator('input[name="identifier"]').fill('01712345678');
        await page.locator('input[name="password"]').fill('wrong password');
        await page.getByRole('button', { name: 'লগইন', exact: true }).click();

        await expect(page.getByRole('alert')).toHaveText('পরিচয় বা পাসওয়ার্ড সঠিক নয়। আবার চেষ্টা করুন।');
        await expect(page.locator('input[name="password"]')).toHaveValue('');
        await expect(page.locator('input[name="password"]')).toBeFocused();
    });

    test('rate limiting tells the reader how long to wait, in Bengali digits', async ({ page }) => {
        await mockAuthApi(page, {
            login: () => ({ status: 429, body: { message: 'x', code: 'auth.too_many_attempts', retry_after: 42 } }),
        });

        await page.goto('/login');
        await page.locator('input[name="identifier"]').fill('01712345678');
        await page.locator('input[name="password"]').fill('wrong password');
        await page.getByRole('button', { name: 'লগইন', exact: true }).click();

        await expect(page.getByRole('alert')).toContainText('৪২ সেকেন্ড');
    });

    test('a CSRF mismatch refreshes the cookie and retries once', async ({ page }) => {
        const api = await mockAuthApi(page, {
            login: (attempt) =>
                attempt === 1
                    ? { status: 419, body: { message: 'x', code: 'auth.csrf_token_mismatch' } }
                    : { status: 204 },
        });

        await page.goto('/login');
        await page.locator('input[name="identifier"]').fill('01712345678');
        await page.locator('input[name="password"]').fill('a long pass phrase');
        await page.getByRole('button', { name: 'লগইন', exact: true }).click();

        await expect(page).toHaveURL(/\/account$/);
        expect(api.loginBodies).toHaveLength(2);
    });

    test('staff sign-in takes a phone number or email and links back to the main sign-in', async ({ page }) => {
        const api = await mockAuthApi(page);

        await page.goto('/staff/login');
        await expect(page.getByRole('heading', { level: 2 })).toHaveText('স্টাফ লগইন');
        await expect(page.locator('input[name="identifier"]')).toHaveAttribute('inputmode', 'email');
        await expect(page.getByRole('link', { name: 'সাধারণ লগইন' })).toHaveAttribute('href', '/login');

        await page.locator('input[name="identifier"]').fill('staff@test.vth.invalid');
        await page.locator('input[name="password"]').fill('a long pass phrase');
        await page.getByRole('button', { name: 'লগইন', exact: true }).click();

        await expect(page).toHaveURL(/\/account$/);
        expect(api.loginBodies[0]?.login_mode).toBe('phone_or_email');
    });

    test('an account that must change its password cannot reach anything else first', async ({ page }) => {
        const api = await mockAuthApi(page, { account: mockAccount({ must_change_password: true }) });

        await page.goto('/login');
        await page.locator('input[name="identifier"]').fill('01712345678');
        await page.locator('input[name="password"]').fill('temporary pass');
        await page.getByRole('button', { name: 'লগইন', exact: true }).click();

        await expect(page).toHaveURL(/\/account\/password$/);
        await expect(page.getByText('অস্থায়ী পাসওয়ার্ড দিয়ে ঢুকেছেন')).toBeVisible();

        await page.goto('/account');
        await expect(page).toHaveURL(/\/account\/password$/);

        await page.locator('input[name="current_password"]').fill('temporary pass');
        await page.locator('input[name="password"]').fill('a brand new pass phrase');
        await page.locator('input[name="password_confirmation"]').fill('a brand new pass phrase');
        await page.getByRole('button', { name: 'পাসওয়ার্ড বদলান' }).click();

        await expect(page).toHaveURL(/\/account$/);
        await expect(page.getByRole('status').filter({ hasText: 'পাসওয়ার্ড পরিবর্তন হয়েছে' })).toBeVisible();
        expect(api.passwordBodies).toHaveLength(1);
    });

    test('the Guardian / Student choice works from the keyboard', async ({ page }) => {
        await mockAuthApi(page);
        await page.goto('/login');

        await page.getByRole('radio', { name: 'অভিভাবক' }).focus();
        await page.keyboard.press('ArrowRight');

        await expect(page.getByRole('radio', { name: 'শিক্ষার্থী' })).toBeChecked();
        await expect(page.locator('input[name="identifier"]')).toHaveAttribute('type', 'text');

        await page.keyboard.press('Tab');
        await expect(page.locator('input[name="identifier"]')).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(page.locator('input[name="password"]')).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(page.getByRole('button', { name: 'পাসওয়ার্ড দেখান' })).toBeFocused();
    });

    test('auth pages have no horizontal overflow and no console errors', async ({ page }) => {
        const problems: string[] = [];

        page.on('console', (message) => {
            // Guest session lookups answer 401 by design.
            if (message.type() === 'error' && !message.text().includes('401')) {
                problems.push(message.text());
            }
        });
        page.on('pageerror', (error) => problems.push(error.message));

        for (const width of [1440, 760, 375]) {
            await page.setViewportSize({ width, height: 900 });

            for (const [url, signedIn] of [
                ['/login', false],
                ['/staff/login', false],
                ['/account', true],
                ['/account/password', true],
            ] as const) {
                await page.unrouteAll({ behavior: 'ignoreErrors' });
                await mockAuthApi(page, { signedIn });
                await page.goto(url);
                await page.locator('.auth-step').waitFor();

                const overflow = await page.evaluate(
                    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
                );
                expect(overflow, `overflow on ${url} at ${width}px`).toBeLessThanOrEqual(0);
            }
        }

        expect(problems).toEqual([]);
    });
});
