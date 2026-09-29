import { readFileSync } from 'node:fs';

import AxeBuilder from '@axe-core/playwright';
import { type APIResponse, expect, type Page, test } from '@playwright/test';

/**
 * Full-stack guardian and student onboarding against vth_platform_test: an
 * approved institute with a confirmed setup (prepared through the API), a
 * guardian registering from the main sign-in page and applying to enrol a
 * child, a pending guardian seeing no child data, Institute Admin approval,
 * the guardian setting the child's first password, the child's own panel, and
 * an Institute Admin creating a student with a new guardian whose one-time
 * temporary passwords must be changed. Accessibility (WCAG 2.1 A/AA) is
 * checked on each new surface.
 *
 * Every run uses fresh phone numbers, names and a fresh EIIN. Tests run in
 * order and share state.
 */
const fixture = JSON.parse(readFileSync('tests/Fixtures/auth-test-accounts.json', 'utf8')) as { password: string };
const ADMIN_EMAIL = 'global.admin@test.vth.invalid';
const RUN = String(Date.now()).slice(-7);
const HEAD_PHONE = `0182${RUN}`;
const HEAD_PASSWORD = 'institute head pass phrase';
const GUARDIAN_PHONE = `0192${RUN}`;
const GUARDIAN_NAME = `ই-টু-ই অভিভাবক ${RUN}`;
const GUARDIAN_PASSWORD = 'guardian own pass phrase';
const CHILD = `ই-টু-ই শিশু ${RUN}`;
const CHILD_PASSWORD = 'child first pass phrase';
const CREATED_CHILD = `ই-টু-ই নতুন শিক্ষার্থী ${RUN}`;
const CREATED_GUARDIAN = `ই-টু-ই নতুন অভিভাবক ${RUN}`;
const CREATED_GUARDIAN_PHONE = `0162${RUN}`;
const CREATED_GUARDIAN_PASSWORD = 'created guardian pass phrase';
const EIIN = `7${RUN}`;
const INSTITUTE = `শিক্ষার্থী পরীক্ষা বিদ্যালয় ${RUN}`;
const PDF = '%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n';
const ORIGIN = 'http://127.0.0.1:8010';
const BROWSER = { Accept: 'application/json', Referer: `${ORIGIN}/account`, Origin: ORIGIN };

test.describe.configure({ mode: 'serial' });

let instituteId = '';
let enrolmentPath = '';
let studentUsername = '';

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

async function staffSignIn(page: Page, identifier: string, password: string) {
    await page.context().clearCookies();
    await page.goto('/staff/login');
    await page.locator('input[name="identifier"]').fill(identifier);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole('button', { name: 'লগইন', exact: true }).click();
    await expect(page).toHaveURL(/\/account$/);
}

/** The main sign-in page; Guardian is the default option. */
async function learnerSignIn(page: Page, identifier: string, password: string, student = false) {
    await page.context().clearCookies();
    await page.goto('/login');

    if (student) {
        await page.getByRole('radio', { name: 'শিক্ষার্থী' }).check();
    }

    await page.locator('input[name="identifier"]').fill(identifier);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole('button', { name: 'লগইন', exact: true }).click();
}

async function nothingStored(page: Page, secret: string) {
    const stored = await page.evaluate(() =>
        JSON.stringify([Object.entries(localStorage), Object.entries(sessionStorage), location.href]),
    );

    expect(stored).not.toContain(secret);
}

test.beforeEach(async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
});

test('an approved institute with a confirmed setup is prepared through the API', async ({ page }) => {
    await page.context().clearCookies();

    const registered = await data(
        await call(page, 'POST', '/api/v1/institute-applications/registrations', {
            display_name: 'শিক্ষার্থী পরীক্ষার প্রধান',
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
            head_name: 'শিক্ষার্থী পরীক্ষার প্রধান',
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

test('a guardian registers from the main sign-in page and applies to enrol a child', async ({ page }) => {
    await page.context().clearCookies();
    await page.goto('/login');
    await page.getByRole('link', { name: 'অভিভাবক হিসেবে নিবন্ধন করুন' }).click();
    await expect(page).toHaveURL(/\/guardians\/register$/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('অভিভাবক হিসেবে নিবন্ধন');
    expect(await violations(page)).toEqual([]);

    await page.locator('input[name="display_name"]').fill(GUARDIAN_NAME);
    await page.locator('input[name="phone"]').fill(GUARDIAN_PHONE);
    await page.locator('input[name="password"]').fill(GUARDIAN_PASSWORD);
    await page.locator('input[name="password_confirmation"]').fill(GUARDIAN_PASSWORD);
    await page.getByRole('button', { name: 'অ্যাকাউন্ট খুলুন' }).click();

    await expect(page).toHaveURL(/\/guardian\/enrolments\/new$/);
    await page.locator('input[name="institute_search"]').fill(EIIN);
    await page.getByRole('button', { name: 'খুঁজুন', exact: true }).click();
    await page.getByRole('radio', { name: new RegExp(INSTITUTE) }).check();
    await page.locator('input[name="student_display_name"]').fill(CHILD);
    await page.locator('select[name="relationship"]').selectOption('mother');
    await page.locator('input[name="declaration_accepted"]').check();
    expect(await violations(page)).toEqual([]);

    await page.getByRole('button', { name: 'আবেদন জমা দিন' }).click();
    await expect(page).toHaveURL(/\/guardian\/enrolments\/[0-9a-z]{26}$/i);
    await expect(page.getByText('প্রতিষ্ঠানের অ্যাডমিন ভর্তির আবেদনটি পর্যালোচনা করছেন।')).toBeVisible();
    enrolmentPath = new URL(page.url()).pathname;
    expect(await violations(page)).toEqual([]);
});

test('a pending guardian reaches the guardian panel with no child data and no institute access', async ({ page }) => {
    await learnerSignIn(page, GUARDIAN_PHONE, GUARDIAN_PASSWORD);
    await expect(page).toHaveURL(/\/account$/);
    await page.getByRole('link', { name: 'অভিভাবক প্যানেল' }).click();

    await expect(page).toHaveURL(/\/guardian$/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('অভিভাবক প্যানেল');
    await expect(page.getByText('এখনো কোনো সন্তান আপনার সঙ্গে যুক্ত হয়নি।')).toBeVisible();
    await expect(page.getByRole('link', { name: CHILD, exact: true })).toHaveCount(1);
    expect(await violations(page)).toEqual([]);

    const overview = await data(await call(page, 'GET', '/api/v1/guardian/overview'));
    expect(overview.children).toEqual([]);
    expect(overview.applications[0].student_display_name).toBe(CHILD);
    expect((await call(page, 'GET', `/api/v1/institutes/${instituteId}`)).status()).toBe(404);
});

test('the Institute Admin reviews the application and approves it', async ({ page }) => {
    await staffSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
    await page.getByRole('link', { name: `${INSTITUTE} — প্রতিষ্ঠানের প্যানেল` }).click();
    await page.getByRole('link', { name: 'শিক্ষার্থী ভর্তির আবেদন', exact: true }).click();
    await expect(page).toHaveURL(/\/student-applications$/);
    expect(await violations(page)).toEqual([]);

    await page.getByRole('link', { name: CHILD, exact: true }).click();
    await expect(page).toHaveURL(/\/student-applications\/[0-9a-z]{26}$/i);
    await expect(page.getByText(`+880${GUARDIAN_PHONE.slice(1)}`)).toBeVisible();
    expect(await violations(page)).toEqual([]);

    await page.getByRole('button', { name: 'অনুমোদন দিন' }).click();
    const dialog = page.getByRole('dialog');
    expect(await violations(page)).toEqual([]);
    await dialog.getByRole('button', { name: 'অনুমোদন দিন' }).click();
    await expect(dialog).toBeHidden();

    await expect(
        page.getByText('অনুমোদন হয়েছে। শিক্ষার্থীর অ্যাকাউন্ট তৈরি হয়েছে এবং অভিভাবক যুক্ত হয়েছেন।'),
    ).toBeVisible();
    await expect(page.getByText('এখনো পাসওয়ার্ড ঠিক করা হয়নি')).toBeVisible();
    expect(await violations(page)).toEqual([]);
});

test('the guardian sets the child’s first password once and opens the child’s page', async ({ page }) => {
    await learnerSignIn(page, GUARDIAN_PHONE, GUARDIAN_PASSWORD);
    await expect(page).toHaveURL(/\/account$/);
    await page.goto('/guardian');
    await expect(page.getByRole('link', { name: CHILD, exact: true })).toHaveCount(2);

    await page.goto(enrolmentPath);
    studentUsername = ((await page.getByTestId('student-username').textContent()) ?? '').trim();
    expect(studentUsername).toMatch(/^s[a-z0-9]{7}$/);

    await page.locator('input[name="current_password"]').fill(GUARDIAN_PASSWORD);
    await page.locator('input[name="password"]').fill(CHILD_PASSWORD);
    await page.locator('input[name="password_confirmation"]').fill(CHILD_PASSWORD);
    expect(await violations(page)).toEqual([]);
    await page.getByRole('button', { name: 'সন্তানের পাসওয়ার্ড ঠিক করুন' }).click();

    await expect(page.getByText(`শিক্ষার্থী ট্যাবে ${studentUsername} ইউজারনেম দিয়ে লগইন করতে পারবে।`)).toBeVisible();
    await expect(page.getByRole('button', { name: 'সন্তানের পাসওয়ার্ড ঠিক করুন' })).toHaveCount(0);
    await expect(page.getByText('পাসওয়ার্ড ঠিক করা আছে')).toBeVisible();
    expect(await page.content()).not.toContain(CHILD_PASSWORD);
    await nothingStored(page, CHILD_PASSWORD);

    await page.getByRole('link', { name: 'সন্তানের পাতা খুলুন' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('সন্তানের তথ্য');
    await expect(page.getByText(studentUsername, { exact: true })).toBeVisible();
    // Phase 4: learning starts off at a new institute, and the child is not enrolled in a class there yet.
    const learning = page.getByTestId('child-learning-card');
    await expect(learning.getByTestId('child-learning-paused')).toHaveText('প্রতিষ্ঠান এখন শেখার অংশটি বন্ধ রেখেছে।');
    await expect(learning.getByTestId('child-learning-not-here')).toBeVisible();
    expect(await violations(page)).toEqual([]);
});

test('the child signs in with the username and sees only their own student panel', async ({ page }) => {
    await learnerSignIn(page, studentUsername, CHILD_PASSWORD, true);
    await expect(page).toHaveURL(/\/account$/);
    await page.getByRole('link', { name: `${INSTITUTE} — শিক্ষার্থী প্যানেল` }).click();

    await expect(page).toHaveURL(new RegExp(`/student/${instituteId}$`, 'i'));
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('শিক্ষার্থী প্যানেল');
    await expect(page.getByText(GUARDIAN_NAME)).toBeVisible();
    expect(await violations(page)).toEqual([]);

    expect((await call(page, 'GET', `/api/v1/institutes/${instituteId}/memberships`)).status()).toBe(403);
    expect((await call(page, 'GET', `/api/v1/institutes/${instituteId}/student-applications`)).status()).toBe(403);
    expect((await data(await call(page, 'GET', '/api/v1/guardian/overview'))).children).toEqual([]);
});

test('an Institute Admin creates a student with a new guardian who must change the temporary password', async ({
    page,
}) => {
    await staffSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
    await page.goto(`/institute/${instituteId}/students/new`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('শিক্ষার্থী যুক্ত করুন');

    await page.locator('input[name="display_name"]').fill(CREATED_CHILD);
    await page.locator('input[name="with_guardian"]').check();
    await page.locator('input[name="guardian_display_name"]').fill(CREATED_GUARDIAN);
    await page.locator('select[name="guardian_relationship"]').selectOption('father');
    await page.locator('input[name="guardian_phone"]').fill(CREATED_GUARDIAN_PHONE);
    await page.locator('input[name="current_password"]').fill(HEAD_PASSWORD);
    expect(await violations(page)).toEqual([]);
    await page.getByRole('button', { name: 'অ্যাকাউন্ট তৈরি করুন' }).click();

    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText(CREATED_CHILD);
    const studentTemporary = ((await dialog.locator('code').textContent()) ?? '').trim();
    expect(studentTemporary).toMatch(/^[A-Za-z0-9]{16}$/);
    expect(await violations(page)).toEqual([]);
    await nothingStored(page, studentTemporary);
    await dialog.getByRole('checkbox').check();
    await dialog.getByRole('button', { name: 'বন্ধ করুন' }).click();

    await expect(dialog).toContainText(CREATED_GUARDIAN);
    const guardianTemporary = ((await dialog.locator('code').textContent()) ?? '').trim();
    expect(guardianTemporary).toMatch(/^[A-Za-z0-9]{16}$/);
    expect(guardianTemporary).not.toBe(studentTemporary);
    await expect(dialog.getByRole('button', { name: 'বন্ধ করুন' })).toBeDisabled();
    await dialog.getByRole('checkbox').check();
    await dialog.getByRole('button', { name: 'বন্ধ করুন' }).click();
    await expect(dialog).toBeHidden();

    await expect(page.getByText(`${CREATED_CHILD}-এর শিক্ষার্থী অ্যাকাউন্ট তৈরি হয়েছে।`)).toBeVisible();
    const content = await page.content();
    expect(content).not.toContain(studentTemporary);
    expect(content).not.toContain(guardianTemporary);
    await expect(page.locator('input[name="current_password"]')).toHaveValue('');

    await page.getByRole('link', { name: 'সদস্য ও ভূমিকা দেখুন' }).click();
    await expect(page.getByRole('button', { name: `নতুন অস্থায়ী পাসওয়ার্ড — ${CREATED_CHILD}` })).toBeVisible();
    await expect(page.getByRole('button', { name: /নতুন অস্থায়ী পাসওয়ার্ড/ })).toHaveCount(1);
    await expect(page.getByRole('link', { name: `আরেকজন অভিভাবক যুক্ত করুন — ${CHILD}` })).toBeVisible();
    await expect(page.getByRole('button', { name: /যাচাই করা অভিভাবক দেখুন \(১\)$/ })).toHaveCount(2);
    expect(await violations(page)).toEqual([]);

    const viewGuardians = page.getByRole('button', { name: `${CHILD}-এর যাচাই করা অভিভাবক দেখুন (১)` });
    await viewGuardians.click();
    const guardians = page.getByRole('dialog', { name: `যাচাই করা অভিভাবক — ${CHILD}` });
    await expect(guardians.getByRole('cell', { name: new RegExp(GUARDIAN_NAME) })).toBeVisible();
    await expect(guardians.getByText('প্রধান অভিভাবক', { exact: true })).toBeVisible();
    await expect(guardians.getByRole('cell', { name: 'মা', exact: true })).toBeVisible();
    await expect(guardians.getByText(/^\+880 19•• •••• \d\d$/)).toBeVisible();
    expect(await guardians.textContent()).not.toContain(GUARDIAN_PHONE.slice(1));
    expect(await guardians.textContent()).not.toContain(CREATED_GUARDIAN);
    expect(await violations(page)).toEqual([]);
    await page.screenshot({ path: 'storage/playwright/results/student-guardians-dialog.png' });
    await page.keyboard.press('Escape');
    await expect(guardians).toBeHidden();
    await expect(viewGuardians).toBeFocused();

    await learnerSignIn(page, CREATED_GUARDIAN_PHONE, guardianTemporary);
    await expect(page).toHaveURL(/\/account\/password$/);
    await page.locator('input[name="current_password"]').fill(guardianTemporary);
    await page.locator('input[name="password"]').fill(CREATED_GUARDIAN_PASSWORD);
    await page.locator('input[name="password_confirmation"]').fill(CREATED_GUARDIAN_PASSWORD);
    await page.getByRole('button', { name: 'পাসওয়ার্ড বদলান' }).click();
    await expect(page).toHaveURL(/\/account$/);

    await page.getByRole('link', { name: 'অভিভাবক প্যানেল' }).click();
    await page.getByRole('link', { name: CREATED_CHILD, exact: true }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('সন্তানের তথ্য');
    await expect(page.getByText('প্রথম লগইনে সন্তানকে অস্থায়ী পাসওয়ার্ড বদলাতে হবে।')).toBeVisible();
    expect(await violations(page)).toEqual([]);
});
