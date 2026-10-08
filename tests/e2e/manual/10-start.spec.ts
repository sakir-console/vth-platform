import { expect } from '@playwright/test';

import { enter, onlyForHelpScreenshots, open, shotTest } from './support/run';
import { loadWorld, PASSWORDS } from './support/world';

/**
 * The user manual's screenshots, 2 of 9: signing in and passwords (the
 * “start” guide). Every screen also on a phone, where most guardians and
 * students read it. The capture keeps the sign-in form side only. A mobile
 * number typed into a form is the app's own placeholder, never a number.
 */
onlyForHelpScreenshots();

const MOBILE_EXAMPLE = '017xxxxxxxx';

shotTest({
    id: 'login-guardian',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, null, lang);
        await page.goto('/login');
        await expect(page.getByRole('radio').first()).toBeChecked();
        await page.locator('input[name="identifier"]').fill(MOBILE_EXAMPLE);
        await page.locator('input[name="password"]').fill(PASSWORDS.learner);
    },
});

shotTest({
    id: 'login-student',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, null, lang);
        await page.goto('/login');
        await page.getByRole('radio').nth(1).check();
        await page.locator('input[name="identifier"]').fill(loadWorld().children[0]!.username);
        await page.locator('input[name="password"]').fill(PASSWORDS.learner);
    },
});

shotTest({
    id: 'staff-login',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, null, lang);
        await page.goto('/staff/login');
        await page.locator('input[name="identifier"]').fill(MOBILE_EXAMPLE);
        await page.locator('input[name="password"]').fill(PASSWORDS.staff);
    },
});

shotTest({
    id: 'change-password',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, loadWorld().guardian, lang);
        await open(page, '/account/password');
        await page.locator('input[name="current_password"]').fill(PASSWORDS.learner);
        await page.locator('input[name="password"]').fill(PASSWORDS.staff);
        await page.locator('input[name="password_confirmation"]').fill(PASSWORDS.staff);
    },
});

shotTest({
    id: 'account',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, loadWorld().teacher, lang);
        await page.goto('/account');
        await expect(page.locator('main')).toContainText(loadWorld().teacher.name);
    },
});

shotTest({
    id: 'forgot-password',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, null, lang);
        await page.goto('/login');
        await page.locator('details.auth-recovery summary').click();
        await expect(page.locator('details.auth-recovery')).toHaveAttribute('open', '');
    },
});
