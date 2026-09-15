import { readFileSync } from 'node:fs';

import AxeBuilder from '@axe-core/playwright';
import { type APIResponse, expect, type Page, test } from '@playwright/test';

/**
 * Full-stack instructor onboarding against vth_platform_test: an approved
 * institute with a confirmed setup (prepared through the API), self-service
 * application from staff sign-in, an information request, resubmission,
 * approval and the instructor panel, then an Institute Admin creating an
 * instructor whose one-time temporary password must be changed at first
 * sign-in. Accessibility (WCAG 2.1 A/AA) is checked on each new surface and
 * closed access through the API.
 *
 * Every run uses fresh phone numbers and a fresh EIIN. Tests run in order and
 * share state.
 */
const fixture = JSON.parse(readFileSync('tests/Fixtures/auth-test-accounts.json', 'utf8')) as { password: string };
const ADMIN_EMAIL = 'global.admin@test.vth.invalid';
const RUN = String(Date.now()).slice(-7);
const HEAD_PHONE = `0181${RUN}`;
const HEAD_PASSWORD = 'institute head pass phrase';
const TEACHER_PHONE = `0191${RUN}`;
const TEACHER_PASSWORD = 'teacher own pass phrase';
const CREATED_PHONE = `0161${RUN}`;
const CREATED_PASSWORD = 'created teacher pass phrase';
const EIIN = `8${RUN}`;
const INSTITUTE = `শিক্ষক পরীক্ষা বিদ্যালয় ${RUN}`;
const PDF = '%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n';
const ORIGIN = 'http://127.0.0.1:8010';
const BROWSER = { Accept: 'application/json', Referer: `${ORIGIN}/account`, Origin: ORIGIN };

test.describe.configure({ mode: 'serial' });

let instituteId = '';
let applicationPath = '';
let reviewPath = '';

async function violations(page: Page) {
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();

    return results.violations.map((violation) => ({
        id: violation.id,
        targets: violation.nodes.slice(0, 6).map((node) => node.target.join(' ')),
    }));
}

/** A first-party browser request with the session cookie and the XSRF header, as the SPA sends it. */
async function call(
    page: Page,
    method: 'GET' | 'POST',
    path: string,
    body?: Record<string, unknown>,
    multipart?: Record<string, { name: string; mimeType: string; buffer: Buffer }>,
): Promise<APIResponse> {
    if (method === 'POST') {
        await page.request.get('/sanctum/csrf-cookie', { headers: BROWSER });
    }

    const token = (await page.context().cookies()).find((cookie) => cookie.name === 'XSRF-TOKEN');
    const headers = { ...BROWSER, ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token.value) } : {}) };

    if (method === 'GET') {
        return page.request.get(path, { headers });
    }

    return multipart
        ? page.request.post(path, { headers, multipart })
        : page.request.post(path, { headers, data: body });
}

async function data(response: APIResponse) {
    expect(response.ok(), `${response.url()} answered ${response.status()}`).toBeTruthy();

    return (await response.json()).data;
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

test('an approved institute with a confirmed setup is prepared through the API', async ({ page }) => {
    await page.context().clearCookies();

    const registered = await data(
        await call(page, 'POST', '/api/v1/institute-applications/registrations', {
            display_name: 'শিক্ষক পরীক্ষার প্রধান',
            phone: HEAD_PHONE,
            password: HEAD_PASSWORD,
            password_confirmation: HEAD_PASSWORD,
            institute_name: INSTITUTE,
            institute_type: 'government_primary',
            has_eiin: true,
            eiin: EIIN,
            address_line: 'পরীক্ষা সড়ক',
            division: 'dhaka',
            district: 'gazipur',
            contact_phone: '02-9123456',
            head_name: 'শিক্ষক পরীক্ষার প্রধান',
            head_designation: 'প্রধান শিক্ষক',
        }),
    );
    const applicationId = registered.application.id as string;

    await data(
        await call(page, 'POST', `/api/v1/institute-applications/${applicationId}/documents`, undefined, {
            file: { name: 'recognition.pdf', mimeType: 'application/pdf', buffer: Buffer.from(PDF) },
        }),
    );
    const draft = await data(await call(page, 'GET', `/api/v1/institute-applications/${applicationId}`));
    await data(
        await call(page, 'POST', `/api/v1/institute-applications/${applicationId}/submit`, {
            version: draft.version,
            declaration_accepted: true,
        }),
    );

    await page.context().clearCookies();
    expect(
        (
            await call(page, 'POST', '/api/v1/auth/session', {
                identifier: ADMIN_EMAIL,
                password: fixture.password,
                login_mode: 'phone_or_email',
            })
        ).status(),
    ).toBe(204);
    const review = await data(await call(page, 'GET', `/api/v1/admin/institute-applications/${applicationId}`));
    const approved = await data(
        await call(page, 'POST', `/api/v1/admin/institute-applications/${applicationId}/approve`, {
            version: review.version,
        }),
    );
    instituteId = approved.institute.id as string;

    await page.context().clearCookies();
    expect(
        (
            await call(page, 'POST', '/api/v1/auth/session', {
                identifier: HEAD_PHONE,
                password: HEAD_PASSWORD,
                login_mode: 'phone_or_email',
            })
        ).status(),
    ).toBe(204);
    await data(await call(page, 'POST', `/api/v1/institutes/${instituteId}/setup/complete`));
});

test('a teacher applies from staff sign-in and has no institute access before approval', async ({ page }) => {
    await page.context().clearCookies();
    await page.goto('/staff/login');
    await page.getByRole('link', { name: 'শিক্ষক হিসেবে আবেদন করুন' }).click();
    await expect(page).toHaveURL(/\/instructors\/register$/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('শিক্ষক হিসেবে আবেদন করুন');
    expect(await violations(page)).toEqual([]);

    await page.locator('input[name="display_name"]').fill('ই-টু-ই শিক্ষক');
    await page.locator('input[name="phone"]').fill(TEACHER_PHONE);
    await page.locator('input[name="password"]').fill(TEACHER_PASSWORD);
    await page.locator('input[name="password_confirmation"]').fill(TEACHER_PASSWORD);
    await page.locator('input[name="institute_search"]').fill(EIIN);
    await page.getByRole('button', { name: 'খুঁজুন', exact: true }).click();
    await page.getByRole('radio', { name: new RegExp(INSTITUTE) }).check();
    await page.locator('input[name="designation"]').fill('সহকারী শিক্ষক');
    expect(await violations(page)).toEqual([]);

    await page.locator('input[name="declaration_accepted"]').check();
    await page.getByRole('button', { name: 'অ্যাকাউন্ট খুলুন ও আবেদন জমা দিন' }).click();

    await expect(page).toHaveURL(/\/instructor\/applications\/[0-9a-z]{26}$/i);
    await expect(page.getByText('প্রতিষ্ঠানের অ্যাডমিন আবেদনটি পর্যালোচনা করছেন।')).toBeVisible();
    applicationPath = new URL(page.url()).pathname;
    expect(await violations(page)).toEqual([]);

    expect((await call(page, 'GET', `/api/v1/institutes/${instituteId}`)).status()).toBe(404);
    expect((await call(page, 'GET', `/api/v1/institutes/${instituteId}/instructor-workspace`)).status()).toBe(404);
});

test('the Institute Admin asks for more information and the teacher answers', async ({ page }) => {
    await signIn(page, HEAD_PHONE, HEAD_PASSWORD);
    await page.getByRole('link', { name: `${INSTITUTE} — প্রতিষ্ঠানের প্যানেল` }).click();
    await page.getByRole('link', { name: 'শিক্ষকের আবেদন', exact: true }).click();
    await expect(page).toHaveURL(/\/instructor-applications$/);
    expect(await violations(page)).toEqual([]);

    await page.getByRole('link', { name: 'ই-টু-ই শিক্ষক', exact: true }).click();
    await expect(page).toHaveURL(/\/instructor-applications\/[0-9a-z]{26}$/i);
    await expect(page.getByText(`+880${TEACHER_PHONE.slice(1)}`)).toBeVisible();
    reviewPath = new URL(page.url()).pathname;
    expect(await violations(page)).toEqual([]);

    await page.getByRole('button', { name: 'আরও তথ্য চান' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.locator('textarea[name="message"]').fill('আপনি কোন শ্রেণিতে পড়ান লিখুন।');
    await dialog.locator('textarea[name="internal_note"]').fill('E2E instructor internal note');
    expect(await violations(page)).toEqual([]);
    await dialog.getByRole('button', { name: 'বার্তা পাঠান' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('E2E instructor internal note')).toBeVisible();

    await signIn(page, TEACHER_PHONE, TEACHER_PASSWORD);
    await expect(page.getByRole('link', { name: 'আমার শিক্ষক-আবেদন' })).toBeVisible();
    await page.goto(applicationPath);
    await expect(page.getByText('আপনি কোন শ্রেণিতে পড়ান লিখুন।').first()).toBeVisible();
    await expect(page.getByText('E2E instructor internal note')).toHaveCount(0);

    await page.locator('textarea[name="response_note"]').fill('আমি তৃতীয় শ্রেণিতে গণিত পড়াই।');
    await page.locator('input[name="declaration_accepted"]').check();
    await page.getByRole('button', { name: 'আবার জমা দিন' }).click();
    await expect(page.getByText('প্রতিষ্ঠানের অ্যাডমিন আবেদনটি পর্যালোচনা করছেন।')).toBeVisible();
    expect(await violations(page)).toEqual([]);
});

test('the Institute Admin approves and the teacher opens the instructor panel', async ({ page }) => {
    await signIn(page, HEAD_PHONE, HEAD_PASSWORD);
    await page.goto(reviewPath);
    await page.getByRole('button', { name: 'অনুমোদন দিন' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'অনুমোদন দিন' }).click();
    await expect(page.getByText('অনুমোদন হয়েছে। ব্যক্তিটি এখন এই প্রতিষ্ঠানের শিক্ষক।')).toBeVisible();

    await signIn(page, TEACHER_PHONE, TEACHER_PASSWORD);
    await page.getByRole('link', { name: `${INSTITUTE} — শিক্ষক প্যানেল` }).click();
    await expect(page).toHaveURL(new RegExp(`/instructor/${instituteId}$`, 'i'));
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('শিক্ষক প্যানেল');
    await expect(page.getByText('+880 19')).toBeVisible();
    expect(await violations(page)).toEqual([]);

    expect((await call(page, 'GET', `/api/v1/institutes/${instituteId}/memberships`)).status()).toBe(403);
    await page.goto(`/institute/${instituteId}/instructor-applications`);
    await expect(page).toHaveURL(/\/account$/);
});

test('an Institute Admin creates an instructor whose temporary password must be changed', async ({ page }) => {
    await signIn(page, HEAD_PHONE, HEAD_PASSWORD);
    await page.goto(`/institute/${instituteId}/instructors/new`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('শিক্ষক যুক্ত করুন');
    expect(await violations(page)).toEqual([]);

    await page.locator('input[name="display_name"]').fill('ই-টু-ই নতুন শিক্ষক');
    await page.locator('input[name="phone"]').fill(CREATED_PHONE);
    await page.locator('input[name="current_password"]').fill(HEAD_PASSWORD);
    await page.getByRole('button', { name: 'অ্যাকাউন্ট তৈরি করুন' }).click();

    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    const temporary = ((await dialog.locator('code').textContent()) ?? '').trim();
    expect(temporary).toMatch(/^[A-Za-z0-9]{16}$/);
    expect(await violations(page)).toEqual([]);

    const stored = await page.evaluate(() =>
        JSON.stringify([Object.entries(localStorage), Object.entries(sessionStorage), location.href]),
    );
    expect(stored).not.toContain(temporary);

    await expect(dialog.getByRole('button', { name: 'বন্ধ করুন' })).toBeDisabled();
    await dialog.getByRole('checkbox').check();
    await dialog.getByRole('button', { name: 'বন্ধ করুন' }).click();
    await expect(dialog).toBeHidden();
    expect(await page.content()).not.toContain(temporary);
    await expect(page.locator('input[name="current_password"]')).toHaveValue('');

    await page.getByRole('link', { name: 'সদস্য ও ভূমিকা দেখুন' }).click();
    await expect(page.getByRole('button', { name: 'নতুন অস্থায়ী পাসওয়ার্ড — ই-টু-ই নতুন শিক্ষক' })).toBeVisible();
    await expect(page.getByRole('button', { name: /নতুন অস্থায়ী পাসওয়ার্ড/ })).toHaveCount(1);
    expect(await violations(page)).toEqual([]);

    await page.context().clearCookies();
    await page.goto('/staff/login');
    await page.locator('input[name="identifier"]').fill(CREATED_PHONE);
    await page.locator('input[name="password"]').fill(temporary);
    await page.getByRole('button', { name: 'লগইন', exact: true }).click();
    await expect(page).toHaveURL(/\/account\/password$/);

    await page.locator('input[name="current_password"]').fill(temporary);
    await page.locator('input[name="password"]').fill(CREATED_PASSWORD);
    await page.locator('input[name="password_confirmation"]').fill(CREATED_PASSWORD);
    await page.getByRole('button', { name: 'পাসওয়ার্ড বদলান' }).click();
    await expect(page).toHaveURL(/\/account$/);

    await page.getByRole('link', { name: `${INSTITUTE} — শিক্ষক প্যানেল` }).click();
    await expect(page.getByText('প্রতিষ্ঠানের অ্যাডমিন অ্যাকাউন্ট তৈরি করেছেন')).toBeVisible();
    expect(await violations(page)).toEqual([]);
});
