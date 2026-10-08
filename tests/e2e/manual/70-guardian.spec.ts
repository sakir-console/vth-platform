import { expect, type Page } from '@playwright/test';

import { enter, onlyForHelpScreenshots, open, shotTest } from './support/run';
import { loadWorld, PASSWORDS, PEOPLE, type World } from './support/world';

/**
 * The user manual's screenshots, 8 of 9: the Guardian's guide. Runs after
 * the student screens, so today counts as a day of learning in the week.
 * Every screen also on a phone, where most guardians read the guide.
 */
onlyForHelpScreenshots();

/** Typed into forms only (never sent): the app's own placeholder, never a real-looking number. */
const FORM = { phone: '017xxxxxxxx' };

/** Finds the example school by its name (no EIIN on screen) and chooses it. */
async function chooseSchool(page: Page, world: World): Promise<void> {
    await page.locator('input[name="institute_search"]').fill('মধুমতি');
    await page.locator('input[name="institute_search"]').press('Enter');
    await page.locator(`input[name="requested_institute_id"][value="${world.institute.id}"]`).check();
}

shotTest({
    id: 'guardian-register',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, null, lang);
        await open(page, '/guardians/register');
        await page.locator('input[name="display_name"]').fill(PEOPLE.newGuardian);
        await page.locator('input[name="phone"]').fill(FORM.phone);
        await page.locator('input[name="password"]').fill(PASSWORDS.learner);
        await page.locator('input[name="password_confirmation"]').fill(PASSWORDS.learner);
    },
});

shotTest({
    id: 'guardian-apply-child',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, loadWorld().guardian2, lang);
        await open(page, '/guardian/enrolments/new');
        await chooseSchool(page, loadWorld());
        await page.locator('input[name="student_display_name"]').fill('নাফিসা জাহান');
        await page.locator('select[name="relationship"]').selectOption('mother');
        await page.locator('textarea[name="applicant_message"]').fill('মেয়েকে তৃতীয় শ্রেণিতে ভর্তি করাতে চাই।');
        await page.locator('input[name="declaration_accepted"]').check();
    },
    // A long form on a phone ends below its last whole field.
    snap: '.p-field, fieldset, .p-actions, .panel-card',
});

shotTest({
    id: 'guardian-link-request',
    phone: true,
    stage: async (page, lang) => {
        const world = loadWorld();
        await enter(page, world.guardian2, lang);
        await open(page, '/guardian/links/new');
        await chooseSchool(page, world);
        await page.locator('input[name="student_username"]').fill(world.children[4]!.username);
        await page.locator('select[name="relationship"]').selectOption('other_guardian');
        await page.locator('input[name="declaration_accepted"]').check();
    },
    // A long form on a phone ends below its last whole field.
    snap: '.p-field, fieldset, .p-actions, .panel-card',
});

shotTest({
    id: 'guardian-panel',
    phone: true,
    stage: async (page, lang) => {
        await enter(page, loadWorld().guardian, lang);
        await open(page, '/guardian');
        await expect(page.getByRole('link', { name: loadWorld().children[0]!.name }).first()).toBeVisible();
    },
});

shotTest({
    id: 'guardian-child-week',
    phone: true,
    stage: async (page, lang) => {
        const world = loadWorld();
        await enter(page, world.guardian, lang);
        await open(page, `/guardian/children/${world.children[0]!.userId}`);
        await expect(page.getByTestId('weekly-summary-card')).toBeVisible();
        await page.getByTestId('weekly-summary-card').scrollIntoViewIfNeeded();
    },
    region: (page) => page.getByTestId('weekly-summary-card'),
});

shotTest({
    id: 'guardian-set-child-password',
    phone: true,
    stage: async (page, lang) => {
        const world = loadWorld();
        await enter(page, world.guardian2, lang);
        await open(page, `/guardian/enrolments/${world.approvedApplicationId}`);
        await page.locator('input[name="current_password"]').fill(PASSWORDS.learner);
        await page.locator('input[name="password"]').fill(PASSWORDS.staff);
        await page.locator('input[name="password_confirmation"]').fill(PASSWORDS.staff);
    },
    // The status, the child's account and the password card; the application's details below are not part of the step.
    until: (page) => page.locator('section[aria-labelledby="enrolment-child-password"]'),
});
