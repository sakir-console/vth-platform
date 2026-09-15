import { readFileSync } from 'node:fs';

import { expect, type Page, test } from '@playwright/test';

/**
 * Full-stack password sign-in against vth_platform_test, using the test-only
 * accounts created by the auth-setup project. Runs in order because one test
 * changes a password.
 */
const fixture = JSON.parse(readFileSync('tests/Fixtures/auth-test-accounts.json', 'utf8')) as { password: string };
const PASSWORD = fixture.password;

test.describe.configure({ mode: 'serial' });

async function signIn(
    page: Page,
    path: '/login' | '/staff/login',
    identifier: string,
    password = PASSWORD,
    student = false,
) {
    await page.goto(path);

    if (student) {
        await page.getByRole('radio', { name: 'শিক্ষার্থী' }).check();
    }

    await page.locator('input[name="identifier"]').fill(identifier);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole('button', { name: 'লগইন', exact: true }).click();
}

test.describe('password sign-in (full stack)', () => {
    test('a guardian signs in with a Bangla-digit phone number and sees account setup required', async ({
        page,
        context,
    }) => {
        await signIn(page, '/login', '০১৭০০০০০০০১');

        await expect(page).toHaveURL(/\/account$/);
        await expect(page.getByText('অ্যাকাউন্ট সেটআপ বাকি')).toBeVisible();
        await expect(page.getByText('+880 17•• •••• 01')).toBeVisible();
        await expect(page.getByText('01700000001')).toHaveCount(0);

        const session = (await context.cookies()).find(
            (cookie) => cookie.name === 'vth_session' || cookie.name.endsWith('-session'),
        );
        expect(session?.httpOnly).toBe(true);
        expect(session?.sameSite).toBe('Lax');

        const stored = await page.evaluate(() => JSON.stringify({ ...localStorage, ...sessionStorage }));
        expect(stored).not.toMatch(/token|vth_\w{10}/i);

        await page.getByRole('button', { name: 'লগআউট' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await page.goto('/account');
        await expect(page).toHaveURL(/\/login\?redirect=\/account$/);
    });

    test('a student signs in with a username', async ({ page }) => {
        await signIn(page, '/login', 'STEST0001', PASSWORD, true);

        await expect(page).toHaveURL(/\/account$/);
        await expect(page.getByText('stest0001')).toBeVisible();
    });

    test('staff sign in with an email address or a phone number', async ({ page, context }) => {
        await signIn(page, '/staff/login', 'Staff@Test.VTH.invalid');
        await expect(page).toHaveURL(/\/account$/);

        await context.clearCookies();
        await signIn(page, '/staff/login', '01700000002');
        await expect(page).toHaveURL(/\/account$/);
    });

    test('wrong passwords and unknown identifiers get the same message', async ({ page }) => {
        const generic = 'পরিচয় বা পাসওয়ার্ড সঠিক নয়। আবার চেষ্টা করুন।';

        await signIn(page, '/login', '01700000001', 'not the password');
        await expect(page.getByRole('alert')).toHaveText(generic);

        await signIn(page, '/login', '01799999999', 'not the password');
        await expect(page.getByRole('alert')).toHaveText(generic);
    });

    test('pending, suspended and expired temporary-password accounts are told why after a correct password', async ({
        page,
    }) => {
        await signIn(page, '/login', '01700000003');
        await expect(page.getByRole('alert')).toContainText('অনুমোদনের অপেক্ষায়');

        await signIn(page, '/login', '01700000004');
        await expect(page.getByRole('alert')).toContainText('সাময়িকভাবে বন্ধ');

        await signIn(page, '/login', '01700000005');
        await expect(page.getByRole('alert')).toContainText('অস্থায়ী পাসওয়ার্ডের মেয়াদ শেষ');
    });

    test('an account with a temporary password must change it before anything else', async ({ page }) => {
        await signIn(page, '/login', 'stest0002', PASSWORD, true);
        await expect(page).toHaveURL(/\/account\/password$/);

        await page.goto('/account');
        await expect(page).toHaveURL(/\/account\/password$/);

        await page.locator('input[name="current_password"]').fill(PASSWORD);
        await page.locator('input[name="password"]').fill('a brand new pass phrase');
        await page.locator('input[name="password_confirmation"]').fill('a brand new pass phrase');
        await page.getByRole('button', { name: 'পাসওয়ার্ড বদলান' }).click();

        await expect(page).toHaveURL(/\/account$/);
        await expect(page.getByText('পাসওয়ার্ড পরিবর্তন হয়েছে')).toBeVisible();
    });

    test('a browser request without the CSRF token is refused', async ({ request }) => {
        const response = await request.post('/api/v1/auth/session', {
            headers: {
                Accept: 'application/json',
                Referer: 'http://127.0.0.1:8010/login',
                Origin: 'http://127.0.0.1:8010',
            },
            data: { identifier: '01700000001', password: PASSWORD, login_mode: 'phone' },
        });

        expect(response.status()).toBe(419);
        expect((await response.json()).code).toBe('auth.csrf_token_mismatch');
    });

    test('Bangla API messages are sent as UTF-8 JSON', async ({ request }) => {
        const response = await request.post('/api/v1/auth/tokens', {
            headers: { Accept: 'application/json', 'Accept-Language': 'bn' },
            data: { identifier: '01799999999', password: 'not the password', device_name: 'Playwright' },
        });

        expect(response.status()).toBe(422);
        const body = await response.text();
        expect(body).toContain('পাসওয়ার্ড');
        expect(body).not.toContain('\\u09');
    });
});
