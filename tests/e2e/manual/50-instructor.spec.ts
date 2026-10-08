import { expect } from '@playwright/test';

import { enter, onlyForHelpScreenshots, open, shotTest } from './support/run';
import { loadWorld, PASSWORDS, PEOPLE } from './support/world';

/** The user manual's screenshots, 6 of 9: the Instructor's guide. */
onlyForHelpScreenshots();

const classPath = (path = '') => {
    const world = loadWorld();

    return `/instructor/${world.institute.id}/classes/${world.assignments.banglaKa}${path}`;
};
/**
 * Typed into the application form only (never sent): the same in both
 * languages. An email at a reserved example domain, no mobile number; the
 * school is found by its name, not its EIIN.
 */
const FORM = { email: 'shamim.ahmed@example.com' };

shotTest({
    id: 'instructor-apply',
    stage: async (page, lang) => {
        await enter(page, null, lang);
        await open(page, '/instructors/register');
        await page.locator('input[name="display_name"]').fill(PEOPLE.newTeacher);
        await page.locator('input[name="email"]').fill(FORM.email);
        await page.locator('input[name="password"]').fill(PASSWORDS.staff);
        await page.locator('input[name="password_confirmation"]').fill(PASSWORDS.staff);
        await page.locator('input[name="institute_search"]').fill('মধুমতি');
        await page.locator('input[name="institute_search"]').press('Enter');
        await page.locator(`input[name="requested_institute_id"][value="${loadWorld().institute.id}"]`).check();
        await page.locator('input[name="designation"]').fill('সহকারী শিক্ষক');
        await page.locator('input[name="declaration_accepted"]').check();
    },
});

shotTest({
    id: 'instructor-classes',
    stage: async (page, lang) => {
        await enter(page, loadWorld().teacher, lang);
        await open(page, `/instructor/${loadWorld().institute.id}/classes`);
    },
});

shotTest({
    id: 'instructor-class',
    stage: async (page, lang) => {
        await enter(page, loadWorld().teacher, lang);
        await open(page, classPath());
    },
});

shotTest({
    id: 'instructor-check-builder',
    stage: async (page, lang) => {
        await enter(page, loadWorld().teacher, lang);
        await open(page, classPath(`/assessments/${loadWorld().checks.draft}`));
        await expect(page.getByTestId('question-picker').getByTestId('bank-question').first()).toBeVisible();
    },
});

/** The paper check: one child's answers entered on a phone (chosen, not yet saved). */
shotTest({
    id: 'instructor-paper-marks',
    phone: true,
    stage: async (page, lang) => {
        const world = loadWorld();
        await enter(page, world.teacher, lang);
        await open(
            page,
            classPath(`/assessments/${world.checks.paper}/marks?enrollment=${world.children[0]!.enrollmentId}`),
        );
        const items = page.getByTestId('sheet-item');
        await expect(items).toHaveCount(4);
        await items.nth(0).getByRole('radio').first().check();
        await items.nth(1).getByRole('radio').first().check();
        await items
            .nth(2)
            .getByTestId('sheet-number')
            .fill(lang === 'bn' ? '২' : '2');
    },
});

shotTest({
    id: 'instructor-check-results',
    stage: async (page, lang) => {
        await enter(page, loadWorld().teacher, lang);
        await open(page, classPath(`/assessments/${loadWorld().checks.inApp}/results`));
        await expect(page.getByTestId('results-participation')).toBeVisible();
    },
});

shotTest({
    id: 'instructor-insights',
    stage: async (page, lang) => {
        await enter(page, loadWorld().teacher, lang);
        await open(page, classPath('/insights'));
        await expect(page.getByTestId('insights-notice')).toBeVisible();
    },
});

shotTest({
    id: 'instructor-child',
    stage: async (page, lang) => {
        await enter(page, loadWorld().teacher, lang);
        await open(page, classPath(`/insights/students/${loadWorld().children[1]!.enrollmentId}`));
    },
});
