import { expect, test } from '@playwright/test';

import { enter, onlyForHelpScreenshots, open, shotTest } from './support/run';
import { eiin, enableFeature, loadWorld, PASSWORDS, PEOPLE, SURMA } from './support/world';

/** The user manual's screenshots, 3 of 9: the Institute Admin's guide. */
onlyForHelpScreenshots();

const institute = (path = '') => `/institute/${loadWorld().institute.id}${path}`;
/**
 * Typed into the registration form only (never sent): the same in both
 * languages. No mobile number: the head signs in with an email at a
 * reserved example domain, and the school's phone shows the app's own
 * placeholder; the EIIN is an invented one, blanked in the picture like
 * every EIIN and mobile number on screen.
 */
const FORM = { email: 'anwar.hossain@example.com', contact: '017xxxxxxxx', eiin: eiin() };

shotTest({
    id: 'institute-register',
    stage: async (page, lang) => {
        await enter(page, null, lang);
        await open(page, '/institutes/register');
        await page.locator('input[name="display_name"]').fill(PEOPLE.surmaHead);
        await page.locator('input[name="email"]').fill(FORM.email);
        await page.locator('input[name="password"]').fill(PASSWORDS.staff);
        await page.locator('input[name="password_confirmation"]').fill(PASSWORDS.staff);
        await page.locator('input[name="institute_name"]').fill(SURMA.bn);
        await page.locator('input[name="institute_name_en"]').fill(SURMA.en);
        await page.locator('select[name="institute_type"]').selectOption('government_primary');
        await page.locator('input[name="has_eiin"]').first().check();
        await page.locator('input[name="eiin"]').fill(FORM.eiin);
        await page.locator('input[name="address_line"]').fill('জিন্দাবাজার রোড');
        await page.locator('select[name="division"]').selectOption('sylhet');
        await page.locator('select[name="district"]').selectOption('sylhet');
        await page.locator('input[name="contact_phone"]').fill(FORM.contact);
        await page.locator('input[name="head_name"]').fill(PEOPLE.surmaHead);
        await page.locator('input[name="head_designation"]').fill('প্রধান শিক্ষক');
    },
});

/** A school the Global Admin has just approved: setup is still to complete, so the confirm button shows. */
shotTest({
    id: 'institute-overview',
    stage: async (page, lang) => {
        const { surma } = loadWorld();
        await enter(page, surma.head, lang);
        await open(page, `/institute/${surma.id}`);
        await expect(page.locator('section[aria-labelledby="institute-setup"] .p-actions .btn--brand')).toBeVisible();
    },
});

shotTest({
    id: 'institute-applications',
    stage: async (page, lang) => {
        await enter(page, loadWorld().head, lang);
        await open(page, institute('/instructor-applications'));
    },
});

shotTest({
    id: 'institute-members',
    stage: async (page, lang) => {
        await enter(page, loadWorld().head, lang);
        await open(page, institute('/members'));
    },
});

shotTest({
    id: 'institute-session',
    stage: async (page, lang) => {
        await enter(page, loadWorld().head, lang);
        await open(page, institute(`/academics/sessions/${loadWorld().session.id}`));
    },
});

shotTest({
    id: 'institute-enrolments',
    stage: async (page, lang) => {
        await enter(page, loadWorld().head, lang);
        await open(page, institute(`/academics/sections/${loadWorld().session.sections.ka}`));
    },
});

shotTest({
    id: 'institute-assignments',
    stage: async (page, lang) => {
        await enter(page, loadWorld().head, lang);
        await open(page, institute(`/academics/sessions/${loadWorld().session.id}/assignments`));
    },
});

shotTest({
    id: 'institute-library',
    stage: async (page, lang) => {
        await enter(page, loadWorld().head, lang);
        await open(page, institute('/library'));
    },
});

shotTest({
    id: 'institute-learning-overview',
    stage: async (page, lang) => {
        await enter(page, loadWorld().head, lang);
        await open(page, institute('/learning-overview'));
    },
});

shotTest({
    id: 'institute-check-oversight',
    stage: async (page, lang) => {
        await enter(page, loadWorld().head, lang);
        await open(page, institute('/assessments'));
    },
});

/** Guardian links paused by the Global Admin for a moment: the overview names the paused feature. */
shotTest({
    id: 'institute-features',
    stage: async (page, lang) => {
        const world = loadWorld();
        await enableFeature(
            page,
            world,
            'guardian_links',
            false,
            'অভিভাবক যাচাইয়ের নিয়ম হালনাগাদ হচ্ছে, তাই কয়েক দিন বন্ধ।',
        );
        await enter(page, world.head, lang);
        await open(page, institute());
        await expect(page.locator('main .panel-alert').first()).toBeVisible();
    },
    // The menu and the institute card with the notice; the details below are the overview's own screenshot.
    maxHeight: 720,
});

test('guardian links are switched back on after the paused-feature screen', async ({ page }) => {
    await enableFeature(page, loadWorld(), 'guardian_links', true, 'হালনাগাদ শেষ, অভিভাবক যাচাই আবার চালু।');
});
