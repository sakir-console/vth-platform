import { type Page, test } from '@playwright/test';

import {
    capture,
    isReference,
    preparePage,
    scrollThrough,
    THEMES,
    VIEWPORTS,
    waitForContent,
    waitForImages,
} from '../support/browser';

/**
 * Login parity. The reference reaches each state through its own simulated
 * flow; the candidate renders the same state from /login (phone) or the
 * local/testing visual fixture route. Clock, pointer and keyboard steps are
 * matched so focus rings and hover states are equivalent on both sides.
 */
const STATES = ['phone', 'phone-error', 'loading', 'otp', 'otp-error', 'profile', 'welcome'] as const;

type State = (typeof STATES)[number];

async function driveReference(page: Page, state: State): Promise<void> {
    await page.goto('/login.html');
    await waitForContent(page, '.auth');
    await page.clock.runFor(300); // the step focuses its first control after 220 ms

    if (state === 'phone') {
        return;
    }

    if (state === 'phone-error') {
        await page.locator('#formPhone button[type="submit"]').click();
        await page.mouse.move(1, 1);

        return;
    }

    await page.locator('#phone').fill('1712345678');
    await page.locator('#formPhone button[type="submit"]').click();
    await page.mouse.move(1, 1);

    if (state === 'loading') {
        return; // the simulated request never completes while the clock is frozen
    }

    await page.clock.runFor(650 + 300); // simulated send, then the OTP step's focus

    if (state === 'otp') {
        return;
    }

    if (state === 'otp-error') {
        await page.locator('#otpSubmit').click();
        await page.mouse.move(1, 1);

        return;
    }

    await page.locator('#otpBoxes input').first().focus();
    await page.keyboard.type('123456');
    await page.clock.runFor(120 + 700 + 300); // auto-submit, simulated verify, profile focus

    if (state === 'profile') {
        return;
    }

    await page.locator('#profiles button').first().click();
    await page.mouse.move(1, 1);
}

async function driveCandidate(page: Page, state: State): Promise<void> {
    await page.goto(state === 'phone' ? '/login' : `/__visual/login/${state}`);
    await waitForContent(page, '.auth');

    // Match the reference's last interaction before the step focuses a control. The reference
    // arrives by clicking a focusable button, so programmatic focus shows no focus ring; pressing
    // the mouse on the back link and releasing elsewhere gives the same modality without navigating.
    if (state === 'profile') {
        await page.keyboard.press('Tab');
    } else if (!['phone', 'phone-error'].includes(state)) {
        const box = await page.locator('.auth__back').boundingBox();

        if (box === null) {
            throw new Error('The back link is needed to set mouse focus modality.');
        }

        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
        await page.mouse.down();
        await page.mouse.move(1, 1);
        await page.mouse.up();
    }

    await page.clock.runFor(300);

    if (state !== 'phone' && state !== 'profile') {
        await page.mouse.move(1, 1);
    }
}

for (const state of STATES) {
    for (const width of VIEWPORTS) {
        for (const theme of THEMES) {
            test(`login ${state} ${width}px ${theme}`, async ({ page }, testInfo) => {
                await preparePage(page, { width, theme });

                if (isReference(testInfo)) {
                    await driveReference(page, state);
                } else {
                    await driveCandidate(page, state);
                }

                await page.evaluate(() => document.fonts.ready.then(() => true));
                // The art photo is lazy-loaded and sits below the first screen at narrow widths.
                await scrollThrough(page);
                await waitForImages(page);
                await capture(page, testInfo, `login-${state}-${width}-${theme}`, page.locator('.auth'), {
                    // Lossy WebP derivative of the original JPEG; its box is still compared.
                    mask: ['.auth__art img'],
                });
            });
        }
    }
}
