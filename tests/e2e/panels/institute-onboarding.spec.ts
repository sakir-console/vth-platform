import { readFileSync } from 'node:fs';

import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, test } from '@playwright/test';

/**
 * Full-stack institute onboarding against vth_platform_test: registration,
 * document upload, submission, information request, resubmission, approval
 * and both panels, with accessibility checks (all WCAG 2.1 A/AA rules,
 * including colour contrast) on each new surface.
 *
 * Every run uses a fresh phone number and EIIN, so earlier runs never
 * interfere. Tests run in order and share state.
 */
const fixture = JSON.parse(readFileSync('tests/Fixtures/auth-test-accounts.json', 'utf8')) as { password: string };
const ADMIN_EMAIL = 'global.admin@test.vth.invalid';
const RUN = String(Date.now()).slice(-7);
const APPLICANT_PHONE = `0171${RUN}`;
const APPLICANT_PASSWORD = 'institute head pass phrase';
const EIIN = `9${RUN}`;
const INSTITUTE = `ই-টু-ই পরীক্ষা বিদ্যালয় ${RUN}`;
const PDF = '%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n';

test.describe.configure({ mode: 'serial' });

let applicationPath = '';

async function violations(page: Page) {
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();

    return results.violations.map((violation) => ({
        id: violation.id,
        targets: violation.nodes.slice(0, 6).map((node) => node.target.join(' ')),
    }));
}

async function signIn(page: Page, identifier: string, password: string) {
    await page.context().clearCookies();
    await page.goto('/staff/login');
    await page.locator('input[name="identifier"]').fill(identifier);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole('button', { name: 'লগইন', exact: true }).click();
    await expect(page).toHaveURL(/\/account$/);
}

test.beforeEach(async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
});

test('an institute head registers, adds a document and submits', async ({ page }) => {
    await page.goto('/staff/login');
    await page.getByRole('link', { name: 'প্রতিষ্ঠান নিবন্ধন করুন' }).click();
    await expect(page).toHaveURL(/\/institutes\/register$/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('আপনার প্রতিষ্ঠান নিবন্ধন করুন');
    expect(await violations(page)).toEqual([]);

    await page.locator('input[name="display_name"]').fill('ই-টু-ই প্রতিষ্ঠানপ্রধান');
    await page.locator('input[name="phone"]').fill(APPLICANT_PHONE);
    await page.locator('input[name="password"]').fill(APPLICANT_PASSWORD);
    await page.locator('input[name="password_confirmation"]').fill(APPLICANT_PASSWORD);
    await page.locator('input[name="institute_name"]').fill(INSTITUTE);
    await page.locator('select[name="institute_type"]').selectOption('government_primary');
    await page.getByLabel('হ্যাঁ', { exact: true }).check();
    await page.locator('input[name="eiin"]').fill(EIIN);
    await page.locator('input[name="address_line"]').fill('পরীক্ষা সড়ক');
    await page.locator('select[name="division"]').selectOption('dhaka');
    await page.locator('select[name="district"]').selectOption('gazipur');
    await page.locator('input[name="contact_phone"]').fill('02-9123456');
    await page.locator('input[name="head_name"]').fill('ই-টু-ই প্রতিষ্ঠানপ্রধান');
    await page.locator('input[name="head_designation"]').fill('প্রধান শিক্ষক');
    await page.getByRole('button', { name: 'অ্যাকাউন্ট খুলুন ও খসড়া সংরক্ষণ করুন' }).click();

    await expect(page).toHaveURL(/\/applications\/[0-9a-z]{26}\/edit$/i);

    await page
        .locator('input[type="file"]')
        .setInputFiles({ name: 'recognition.pdf', mimeType: 'application/pdf', buffer: Buffer.from(PDF) });
    await page.getByRole('button', { name: 'আপলোড করুন' }).click();
    const download = page.getByRole('link', { name: 'recognition.pdf ডাউনলোড করুন' });
    await expect(download).toBeVisible();
    expect(await download.getAttribute('href')).toMatch(
        /^\/api\/v1\/institute-applications\/[0-9a-z]{26}\/documents\/[0-9a-z]{26}\/download$/i,
    );
    expect(await violations(page)).toEqual([]);

    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'আবেদন জমা দিন' }).click();

    await expect(page).toHaveURL(/\/applications\/[0-9a-z]{26}$/i);
    await expect(page.getByText('ভিটিএইচ দল আবেদনটি পর্যালোচনা করছে।')).toBeVisible();
    applicationPath = new URL(page.url()).pathname;
    expect(await violations(page)).toEqual([]);
});

test('the Global Admin finds the application and asks for more information', async ({ page }) => {
    await signIn(page, ADMIN_EMAIL, fixture.password);
    await page.getByRole('link', { name: 'গ্লোবাল অ্যাডমিন প্যানেল' }).click();
    await expect(page).toHaveURL(/\/admin\/applications$/);
    expect(await violations(page)).toEqual([]);

    await page.locator('input[name="q"]').fill(EIIN);
    await page.getByRole('button', { name: 'ফিল্টার করুন' }).click();
    await page.getByRole('link', { name: INSTITUTE }).click();
    await expect(page).toHaveURL(new RegExp(`/admin${applicationPath}$`));
    expect(await violations(page)).toEqual([]);

    await page.getByRole('button', { name: 'আরও তথ্য চান' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    expect(await violations(page)).toEqual([]);

    await dialog.locator('textarea[name="message"]').fill('অনুমোদনপত্রের স্পষ্ট কপি দিন।');
    await dialog.locator('textarea[name="internal_note"]').fill('E2E internal note');
    await dialog.getByRole('button', { name: 'বার্তা পাঠান' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('E2E internal note')).toBeVisible();
});

test('the applicant sees only the visible message, updates the application and resubmits', async ({ page }) => {
    await signIn(page, APPLICANT_PHONE, APPLICANT_PASSWORD);
    await page.goto(applicationPath);

    await expect(page.getByText('অনুমোদনপত্রের স্পষ্ট কপি দিন।').first()).toBeVisible();
    await expect(page.getByText('E2E internal note')).toHaveCount(0);

    await page.getByRole('link', { name: 'তথ্য ও কাগজপত্র হালনাগাদ করুন' }).click();
    await page.locator('input[name="upazila"]').fill('গাজীপুর সদর');
    await page.getByRole('button', { name: 'সংরক্ষণ করুন' }).click();
    await expect(page.getByText('পরিবর্তন সংরক্ষণ হয়েছে।')).toBeVisible();

    await page.locator('textarea[name="response_note"]').fill('স্পষ্ট কপি যোগ করেছি।');
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'আবার জমা দিন' }).click();
    await expect(page.getByText('ভিটিএইচ দল আবেদনটি পর্যালোচনা করছে।')).toBeVisible();
});

test('the Global Admin approves and the applicant manages the institute', async ({ page }) => {
    await signIn(page, ADMIN_EMAIL, fixture.password);
    await page.goto(`/admin${applicationPath}`);
    await page.getByRole('button', { name: 'অনুমোদন দিন' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'অনুমোদন দিন' }).click();
    await expect(page.getByText('আবেদনটি অনুমোদিত হয়েছে এবং প্রতিষ্ঠান তৈরি হয়েছে।')).toBeVisible();

    await page.getByRole('link', { name: 'প্রতিষ্ঠান দেখুন' }).first().click();
    await expect(page.getByRole('cell', { name: 'প্রতিষ্ঠানের অ্যাডমিন' })).toBeVisible();
    expect(await violations(page)).toEqual([]);

    await signIn(page, APPLICANT_PHONE, APPLICANT_PASSWORD);
    await page.getByRole('link', { name: `${INSTITUTE} — প্রতিষ্ঠানের প্যানেল` }).click();
    await expect(page).toHaveURL(/\/institute\/[0-9a-z]{26}$/i);
    expect(await violations(page)).toEqual([]);

    await page.getByRole('button', { name: 'তথ্য সঠিক — সেটআপ সম্পন্ন করুন' }).click();
    await expect(page.getByText('সেটআপ সম্পন্ন হয়েছে।')).toBeVisible();

    await page.getByRole('link', { name: 'সদস্য ও ভূমিকা' }).click();
    await expect(page.getByRole('cell', { name: 'প্রতিষ্ঠানের অ্যাডমিন' })).toBeVisible();

    await page.getByRole('link', { name: 'নিবন্ধনের আবেদন' }).click();
    await expect(page.getByText('অনুমোদনপত্রের স্পষ্ট কপি দিন।')).toBeVisible();
    await expect(page.getByText('E2E internal note')).toHaveCount(0);

    await page.getByRole('button', { name: 'Switch to English' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Registration application');
    expect(await violations(page)).toEqual([]);

    await page.emulateMedia({ reducedMotion: 'reduce', colorScheme: 'dark' });
    await page.evaluate(() => localStorage.setItem('vth-theme', 'dark'));
    await page.reload();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Registration application');
    expect(await violations(page)).toEqual([]);
    await page.evaluate(() => {
        localStorage.setItem('vth-theme', 'light');
        localStorage.setItem('vth-locale', 'bn');
    });
});

test('panels and their APIs stay closed without the matching access', async ({ page }) => {
    await signIn(page, APPLICANT_PHONE, APPLICANT_PASSWORD);

    await page.goto('/admin/applications');
    await expect(page).toHaveURL(/\/account$/);

    // First-party browser requests (Referer and Origin), so the signed-in session is used.
    const browser = {
        Accept: 'application/json',
        Referer: 'http://127.0.0.1:8010/account',
        Origin: 'http://127.0.0.1:8010',
    };

    const queue = await page.request.get('/api/v1/admin/institute-applications', { headers: browser });
    expect(queue.status()).toBe(403);
    expect((await queue.json()).code).toBe('auth.forbidden');

    const otherInstitute = await page.request.get('/api/v1/institutes/01jabcdefghjkmnpqrstvwxyz9', {
        headers: browser,
    });
    expect(otherInstitute.status()).toBe(404);

    const storage = await page.request.get('/storage/institute-documents/anything');
    expect(storage.status()).toBe(404);
});
