import { expect, test } from '@playwright/test';

import { FIXED_TIME, VIEWPORTS } from '../support/browser';

test.describe('login', () => {
    test('starts at the phone step and never simulates authentication', async ({ page, context }) => {
        const backendCalls: string[] = [];

        page.on('request', (request) => {
            const { pathname } = new URL(request.url());

            if (pathname.startsWith('/api') || pathname.startsWith('/sanctum')) {
                backendCalls.push(pathname);
            }
        });

        await page.goto('/login');

        await expect(page.locator('html')).toHaveAttribute('lang', 'bn');
        await expect(page.getByRole('heading', { name: 'মোবাইল নম্বর দিন' })).toBeVisible();

        const phone = page.getByLabel('মোবাইল নম্বর');
        await phone.pressSequentially('০১৭১২৩৪৫৬৭৮');
        await expect(phone).toHaveValue('১৭১২৩৪৫৬৭৮');

        await page.getByRole('button', { name: 'কোড পাঠান' }).click();

        await expect(page.getByRole('status')).toContainText('লগইন ব্যবস্থা পরবর্তী ধাপে যুক্ত হবে');
        await expect(page.locator('[data-step="otp"]')).toHaveCount(0);
        await expect(page.locator('.profiles')).toHaveCount(0);
        expect(backendCalls).toEqual([]);
        expect((await context.cookies()).map((cookie) => cookie.name)).toEqual([]);
    });

    test('validates the phone number with the approved messages', async ({ page }) => {
        await page.goto('/login');

        const submit = page.getByRole('button', { name: 'কোড পাঠান' });
        const phone = page.getByLabel('মোবাইল নম্বর');

        await submit.click();
        await expect(page.getByRole('alert').first()).toHaveText('মোবাইল নম্বরটি লিখুন।');
        await expect(phone).toBeFocused();
        await expect(phone).toHaveAttribute('aria-invalid', 'true');

        await phone.fill('2712345678');
        await submit.click();
        await expect(page.getByRole('alert').first()).toHaveText('বাংলাদেশি মোবাইল নম্বর ১ দিয়ে শুরু হয়।');

        await phone.fill('+8801712345');
        await submit.click();
        await expect(page.getByRole('alert').first()).toHaveText('নম্বরটি ১০ সংখ্যার হতে হবে, যেমন ১৭১২৩৪৫৬৭৮।');
    });

    test('OTP boxes support typing, Backspace, arrow keys and paste', async ({ page }) => {
        await page.goto('/__visual/login/otp');

        const boxes = page.getByRole('group', { name: 'ছয় সংখ্যার কোড' }).locator('input');

        await boxes.nth(0).click();
        await page.keyboard.type('12');
        await expect(boxes.nth(0)).toHaveValue('১');
        await expect(boxes.nth(1)).toHaveValue('২');
        await expect(boxes.nth(2)).toBeFocused();

        await page.keyboard.press('Backspace');
        await expect(boxes.nth(1)).toBeFocused();
        await expect(boxes.nth(1)).toHaveValue('');

        await page.keyboard.press('ArrowLeft');
        await expect(boxes.nth(0)).toBeFocused();
        await page.keyboard.press('ArrowRight');
        await expect(boxes.nth(1)).toBeFocused();

        await boxes.nth(0).evaluate((element) => {
            const data = new DataTransfer();
            data.setData('text/plain', 'কোড ৯৮৭৬৫৪');
            element.dispatchEvent(
                new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }),
            );
        });

        for (const [index, digit] of ['৯', '৮', '৭', '৬', '৫', '৪'].entries()) {
            await expect(boxes.nth(index)).toHaveValue(digit);
        }
    });

    test('an incomplete code shows the approved error', async ({ page }) => {
        await page.goto('/__visual/login/otp');

        await page.getByRole('button', { name: 'যাচাই করুন' }).click();

        await expect(page.locator('.otp-err')).toHaveText('ছয় সংখ্যার কোডটি পুরো লিখুন।');
        await expect(page.locator('.otp')).toHaveClass(/is-invalid/);
    });

    test('the resend countdown runs, then enables resending', async ({ page }) => {
        await page.clock.install({ time: FIXED_TIME });
        await page.goto('/__visual/login/otp');

        const resend = page.getByRole('button', { name: 'আবার পাঠান' });
        await expect(resend).toBeDisabled();
        await expect(page.locator('.auth-step__timer')).toHaveText('০১:০০');

        await page.clock.runFor(60_000);
        await expect(resend).toBeEnabled();
        await expect(page.locator('.auth-step__timer')).toHaveCount(0);

        await resend.click();
        await expect(page.locator('.auth-step__timer')).toHaveText('০১:০০');
    });

    test('every visual fixture state renders', async ({ page }) => {
        const expectations: [string, string][] = [
            ['phone', 'মোবাইল নম্বর দিন'],
            ['phone-error', 'মোবাইল নম্বর দিন'],
            ['loading', 'মোবাইল নম্বর দিন'],
            ['otp', 'কোডটি লিখুন'],
            ['otp-error', 'কোডটি লিখুন'],
            ['profile', 'কে পড়বে আজ?'],
            ['welcome', 'স্বাগতম, সাজিদ!'],
        ];

        for (const [state, heading] of expectations) {
            await page.goto(`/__visual/login/${state}`);
            await expect(page.getByRole('heading', { level: 2 })).toHaveText(heading);
        }

        await page.goto('/__visual/login/profile');
        await page.getByRole('button', { name: /রুমি/ }).click();
        await expect(page.getByRole('heading', { level: 2 })).toHaveText('স্বাগতম, রুমি!');
    });

    test('has no horizontal overflow and no console errors at any viewport', async ({ page }) => {
        const problems: string[] = [];

        page.on('console', (message) => message.type() === 'error' && problems.push(message.text()));
        page.on('pageerror', (error) => problems.push(error.message));

        for (const width of VIEWPORTS) {
            await page.setViewportSize({ width, height: 900 });

            for (const url of ['/login', '/__visual/login/otp', '/__visual/login/profile']) {
                await page.goto(url);
                await page.locator('.auth').waitFor();

                const overflow = await page.evaluate(
                    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
                );
                expect(overflow, `overflow on ${url} at ${width}px`).toBeLessThanOrEqual(0);
            }
        }

        expect(problems).toEqual([]);
    });
});
