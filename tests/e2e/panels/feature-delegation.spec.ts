import { readFileSync } from 'node:fs';

import AxeBuilder from '@axe-core/playwright';
import { type APIResponse, expect, type Page, test } from '@playwright/test';

/**
 * Full-stack feature control and Instructor delegation against
 * vth_platform_test: an Institute Admin delegates instructor-application
 * review to an instructor, who then reviews with a restricted view; a Global
 * Admin turns the feature off, which pauses the delegated access without
 * deleting it, and turning it back on restores it. Accessibility (WCAG 2.1
 * A/AA) is checked on each new surface.
 *
 * Every run uses fresh phone numbers and a fresh EIIN. Tests run in order and
 * share state.
 */
const fixture = JSON.parse(readFileSync('tests/Fixtures/auth-test-accounts.json', 'utf8')) as { password: string };
const ADMIN_EMAIL = 'global.admin@test.vth.invalid';
const RUN = String(Date.now()).slice(-7);
const HEAD_PHONE = `0182${RUN}`;
const HEAD_PASSWORD = 'delegation head pass phrase';
const HELPER_PHONE = `0192${RUN}`;
const HELPER_PASSWORD = 'delegated helper pass phrase';
const APPLICANT_PHONE = `0162${RUN}`;
const APPLICANT_PASSWORD = 'pending applicant pass phrase';
const EIIN = `7${RUN}`;
const INSTITUTE = `অনুমতি পরীক্ষা বিদ্যালয় ${RUN}`;
const HELPER = 'ই-টু-ই সহকারী শিক্ষক';
const APPLICANT = 'ই-টু-ই অপেক্ষমাণ শিক্ষক';
const PDF = '%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n';
const ORIGIN = 'http://127.0.0.1:8010';
const BROWSER = { Accept: 'application/json', Referer: `${ORIGIN}/account`, Origin: ORIGIN };

test.describe.configure({ mode: 'serial' });

let instituteId = '';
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
    method: 'GET' | 'POST' | 'PUT',
    path: string,
    body?: Record<string, unknown>,
    multipart?: Record<string, { name: string; mimeType: string; buffer: Buffer }>,
): Promise<APIResponse> {
    if (method !== 'GET') {
        await page.request.get('/sanctum/csrf-cookie', { headers: BROWSER });
    }

    const token = (await page.context().cookies()).find((cookie) => cookie.name === 'XSRF-TOKEN');
    const headers = { ...BROWSER, ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token.value) } : {}) };

    if (method === 'GET') {
        return page.request.get(path, { headers });
    }

    if (method === 'PUT') {
        return page.request.put(path, { headers, data: body });
    }

    return multipart
        ? page.request.post(path, { headers, multipart })
        : page.request.post(path, { headers, data: body });
}

async function data(response: APIResponse) {
    expect(response.ok(), `${response.url()} answered ${response.status()}`).toBeTruthy();

    return (await response.json()).data;
}

async function apiSignIn(page: Page, identifier: string, password: string) {
    await page.context().clearCookies();
    expect(
        (
            await call(page, 'POST', '/api/v1/auth/session', { identifier, password, login_mode: 'phone_or_email' })
        ).status(),
    ).toBe(204);
}

async function signIn(page: Page, identifier: string, password: string) {
    await page.context().clearCookies();
    await page.goto('/staff/login');
    await page.locator('input[name="identifier"]').fill(identifier);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole('button', { name: 'লগইন', exact: true }).click();
    await expect(page).toHaveURL(/\/account$/);
}

async function applyAsInstructor(page: Page, name: string, phone: string, password: string) {
    await page.context().clearCookies();

    return data(
        await call(page, 'POST', '/api/v1/instructor-applications/registrations', {
            display_name: name,
            phone,
            password,
            password_confirmation: password,
            requested_institute_id: instituteId,
            designation: 'সহকারী শিক্ষক',
            declaration_accepted: true,
        }),
    );
}

test.beforeEach(async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
});

test('an institute with an approved instructor and a pending applicant is prepared through the API', async ({
    page,
}) => {
    await page.context().clearCookies();
    const registered = await data(
        await call(page, 'POST', '/api/v1/institute-applications/registrations', {
            display_name: 'অনুমতি পরীক্ষার প্রধান',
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
            head_name: 'অনুমতি পরীক্ষার প্রধান',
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

    await apiSignIn(page, ADMIN_EMAIL, fixture.password);
    const review = await data(await call(page, 'GET', `/api/v1/admin/institute-applications/${applicationId}`));
    const approved = await data(
        await call(page, 'POST', `/api/v1/admin/institute-applications/${applicationId}/approve`, {
            version: review.version,
        }),
    );
    instituteId = approved.institute.id as string;

    await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
    await data(await call(page, 'POST', `/api/v1/institutes/${instituteId}/setup/complete`));

    const helper = await applyAsInstructor(page, HELPER, HELPER_PHONE, HELPER_PASSWORD);
    await applyAsInstructor(page, APPLICANT, APPLICANT_PHONE, APPLICANT_PASSWORD);

    await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
    const helperReview = await data(
        await call(page, 'GET', `/api/v1/institutes/${instituteId}/instructor-applications/${helper.application.id}`),
    );
    await data(
        await call(
            page,
            'POST',
            `/api/v1/institutes/${instituteId}/instructor-applications/${helper.application.id}/approve`,
            { version: helperReview.version },
        ),
    );
});

test('the Institute Admin delegates instructor-application review from the members list', async ({ page }) => {
    await signIn(page, HELPER_PHONE, HELPER_PASSWORD);
    expect((await call(page, 'GET', `/api/v1/institutes/${instituteId}/instructor-applications`)).status()).toBe(403);

    await signIn(page, HEAD_PHONE, HEAD_PASSWORD);
    await page.goto(`/institute/${instituteId}/members`);
    await page.getByRole('link', { name: `অনুমতি — ${HELPER}` }).click();
    await expect(page).toHaveURL(/\/memberships\/[0-9a-z]{26}\/permissions$/i);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('শিক্ষকের অনুমতি');
    await expect(page.getByRole('checkbox')).toHaveCount(3);
    expect(await violations(page)).toEqual([]);

    await page.getByRole('checkbox', { name: 'শিক্ষকের আবেদন দেখা' }).check();
    await page.getByRole('checkbox', { name: 'শিক্ষকের আবেদনে আরও তথ্য চাওয়া' }).check();
    await page.getByRole('button', { name: 'পরিবর্তন সংরক্ষণ করুন' }).click();

    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('দেওয়া হবে: শিক্ষকের আবেদন দেখা, শিক্ষকের আবেদনে আরও তথ্য চাওয়া');
    expect(await violations(page)).toEqual([]);
    await dialog.getByRole('button', { name: 'সংরক্ষণ করুন', exact: true }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('অনুমতি সংরক্ষণ হয়েছে।')).toBeVisible();
    await expect(page.getByText(/এখন চালু/)).toHaveCount(2);
});

test('the delegated instructor reviews with a restricted view and cannot decide', async ({ page }) => {
    await signIn(page, HELPER_PHONE, HELPER_PASSWORD);
    await page.getByRole('link', { name: `${INSTITUTE} — শিক্ষক প্যানেল` }).click();
    const tools = page.getByRole('region', { name: 'প্রতিষ্ঠান থেকে দেওয়া কাজ' });
    await expect(tools).toBeVisible();
    expect(await violations(page)).toEqual([]);

    await tools.getByRole('link', { name: 'শিক্ষকের আবেদন' }).click();
    await expect(page).toHaveURL(/\/instructor-applications$/);
    await page.getByRole('link', { name: APPLICANT, exact: true }).click();
    await expect(page).toHaveURL(/\/instructor-applications\/[0-9a-z]{26}$/i);
    reviewPath = new URL(page.url()).pathname;

    await expect(page.getByText(/আপনি দেওয়া অনুমতি নিয়ে দেখছেন/)).toBeVisible();
    await expect(page.getByText(`+880${APPLICANT_PHONE.slice(1)}`)).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'অনুমোদন দিন' })).toHaveCount(0);
    expect(await violations(page)).toEqual([]);

    await page.getByRole('button', { name: 'আরও তথ্য চান' }).click();
    const dialog = page.getByRole('dialog');
    await expect(dialog.locator('textarea[name="internal_note"]')).toHaveCount(0);
    await dialog.locator('textarea[name="message"]').fill('আপনি কোন বিষয় পড়ান লিখুন।');
    await dialog.getByRole('button', { name: 'বার্তা পাঠান' }).click();
    await expect(dialog).toBeHidden();

    expect((await call(page, 'GET', `/api/v1/institutes/${instituteId}/memberships`)).status()).toBe(403);
    await page.goto(`/institute/${instituteId}/members`);
    await expect(page).toHaveURL(/\/account$/);
});

test('turning the feature off pauses delegated access and turning it on restores it', async ({ page }) => {
    await signIn(page, ADMIN_EMAIL, fixture.password);
    await page.goto(`/admin/institutes/${instituteId}`);
    await page.getByRole('button', { name: 'শিক্ষক যুক্ত করা বন্ধ করুন' }).click();

    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('আবার চালু করলে সেগুলো সঙ্গে সঙ্গে আবার কাজ করবে');
    await dialog.locator('textarea[name="reason"]').fill('ই-টু-ই পরীক্ষার জন্য সাময়িক বন্ধ');
    expect(await violations(page)).toEqual([]);
    await dialog.getByRole('button', { name: 'বন্ধ করুন', exact: true }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText('শিক্ষক যুক্ত করা বন্ধ হয়েছে।')).toBeVisible();
    expect(await violations(page)).toEqual([]);
    const features = await data(await call(page, 'GET', `/api/v1/admin/institutes/${instituteId}/features`));
    const instructorFeature = features.find((feature: { key: string }) => feature.key === 'instructor_onboarding');

    await signIn(page, HELPER_PHONE, HELPER_PASSWORD);
    const paused = await call(page, 'GET', `/api/v1/institutes/${instituteId}/instructor-applications`);
    expect(paused.status()).toBe(403);
    expect((await paused.json()).code).toBe('institute.feature_disabled');
    await page.getByRole('link', { name: `${INSTITUTE} — শিক্ষক প্যানেল` }).click();
    await expect(page.getByText(/ভিটিএইচ এই প্রতিষ্ঠানে “শিক্ষক যুক্ত করা” এখন বন্ধ রেখেছে।/)).toBeVisible();
    expect(await violations(page)).toEqual([]);

    await signIn(page, APPLICANT_PHONE, APPLICANT_PASSWORD);
    const applications = await data(await call(page, 'GET', '/api/v1/instructor-applications'));
    await page.goto(`/instructor/applications/${applications[0].id}`);
    await expect(page.getByText('এই প্রতিষ্ঠান এখন নতুন আবেদন নিচ্ছে না।', { exact: false })).toBeVisible();

    await apiSignIn(page, ADMIN_EMAIL, fixture.password);
    await data(
        await call(page, 'PUT', `/api/v1/admin/institutes/${instituteId}/features/instructor_onboarding`, {
            enabled: true,
            version: instructorFeature.version,
        }),
    );

    await apiSignIn(page, HELPER_PHONE, HELPER_PASSWORD);
    expect(
        (
            await call(page, 'GET', `/api/v1/institutes/${instituteId}${reviewPath.replace(/^\/institute\/[^/]+/, '')}`)
        ).status(),
    ).toBe(200);
});
