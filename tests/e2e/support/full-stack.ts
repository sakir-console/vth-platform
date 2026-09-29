import { readFileSync } from 'node:fs';

import AxeBuilder from '@axe-core/playwright';
import { type APIResponse, expect, type Page } from '@playwright/test';

/**
 * Shared helpers for full-stack specs against vth_platform_test (the
 * 'panels' project): first-party API calls from the browser context,
 * sign-in, accessibility checks and fresh institutes and accounts built
 * through the real API. Based on the proven code of the onboarding specs.
 */
export const ORIGIN = 'http://127.0.0.1:8010';
export const BROWSER = { Accept: 'application/json', Referer: `${ORIGIN}/account`, Origin: ORIGIN };
export const ADMIN_EMAIL = 'global.admin@test.vth.invalid';
export const PDF = '%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n';

/** The test-only Global Admin's password from the fixture (never printed). */
export function adminPassword(): string {
    return (JSON.parse(readFileSync('tests/Fixtures/auth-test-accounts.json', 'utf8')) as { password: string })
        .password;
}

/** Seven digits that make phones, EIINs and names unique per run. */
export function runSuffix(): string {
    return String(Date.now()).slice(-7);
}

export type LoginMode = 'phone_or_email' | 'phone' | 'username';
type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
/** Multipart fields: files, and (Phase 4, for the media label) plain text values. */
type Multipart = Record<string, string | { name: string; mimeType: string; buffer: Buffer }>;

/** WCAG 2.1 A/AA violations on the current page (an empty list passes). */
export async function violations(page: Page) {
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();

    return results.violations.map((violation) => ({
        id: violation.id,
        targets: violation.nodes.slice(0, 6).map((node) => node.target.join(' ')),
    }));
}

/** A first-party browser request with the session cookie and the XSRF header, as the SPA sends it. */
export async function call(
    page: Page,
    method: Method,
    path: string,
    body?: Record<string, unknown>,
    multipart?: Multipart,
): Promise<APIResponse> {
    if (method !== 'GET') {
        await page.request.get('/sanctum/csrf-cookie', { headers: BROWSER });
    }

    const token = (await page.context().cookies()).find((cookie) => cookie.name === 'XSRF-TOKEN');
    const headers = { ...BROWSER, ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token.value) } : {}) };

    switch (method) {
        case 'GET':
            return page.request.get(path, { headers });
        case 'PUT':
            return page.request.put(path, { headers, data: body });
        case 'PATCH':
            return page.request.patch(path, { headers, data: body });
        case 'DELETE':
            return page.request.delete(path, { headers, data: body });
        default:
            return multipart
                ? page.request.post(path, { headers, multipart })
                : page.request.post(path, { headers, data: body });
    }
}

/** The `data` of a successful response; fails the test with the URL and status otherwise. */
export async function data(response: APIResponse) {
    expect(response.ok(), `${response.url()} answered ${response.status()}`).toBeTruthy();

    return (await response.json()).data;
}

/** Signs in through the API (no page navigation); the cookies are shared with the page. */
export async function apiSignIn(page: Page, identifier: string, password: string, mode: LoginMode = 'phone_or_email') {
    await page.context().clearCookies();
    const response = await call(page, 'POST', '/api/v1/auth/session', { identifier, password, login_mode: mode });
    expect(response.status(), `sign-in as ${mode} answered ${response.status()}`).toBe(204);
}

/** Signs in through the real staff sign-in page. */
export async function staffSignIn(page: Page, identifier: string, password: string) {
    await page.context().clearCookies();
    await page.goto('/staff/login');
    await page.locator('input[name="identifier"]').fill(identifier);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole('button', { name: 'লগইন', exact: true }).click();
    await expect(page).toHaveURL(/\/account$/);
}

/** Completes the forced first password change of the signed-in account through the API. */
export async function changeFirstPassword(page: Page, temporary: string, password: string) {
    await data(
        await call(page, 'PUT', '/api/v1/me/password', {
            current_password: temporary,
            password,
            password_confirmation: password,
        }),
    );
}

export interface InstituteSetup {
    headName: string;
    headPhone: string;
    headPassword: string;
    instituteName: string;
    eiin: string;
}

/**
 * Registers an institute with its head, uploads a document, submits, has the
 * test Global Admin approve it and confirms the setup as the new Institute
 * Admin. Leaves the Institute Admin signed in and returns the institute id.
 */
export async function createApprovedInstitute(page: Page, setup: InstituteSetup): Promise<string> {
    await page.context().clearCookies();
    const registered = await data(
        await call(page, 'POST', '/api/v1/institute-applications/registrations', {
            display_name: setup.headName,
            phone: setup.headPhone,
            password: setup.headPassword,
            password_confirmation: setup.headPassword,
            institute_name: setup.instituteName,
            institute_type: 'government_primary',
            has_eiin: true,
            eiin: setup.eiin,
            address_line: 'পরীক্ষা সড়ক',
            division: 'dhaka',
            district: 'gazipur',
            contact_phone: '02-9123456',
            head_name: setup.headName,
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

    await apiSignIn(page, ADMIN_EMAIL, adminPassword());
    const review = await data(await call(page, 'GET', `/api/v1/admin/institute-applications/${applicationId}`));
    const approved = await data(
        await call(page, 'POST', `/api/v1/admin/institute-applications/${applicationId}/approve`, {
            version: review.version,
        }),
    );
    const instituteId = approved.institute.id as string;

    await apiSignIn(page, setup.headPhone, setup.headPassword);
    await data(await call(page, 'POST', `/api/v1/institutes/${instituteId}/setup/complete`));

    return instituteId;
}

export interface CreatedAccount {
    membershipId: string;
    temporaryPassword: string;
}

/** An Institute Admin (signed in) creates an instructor account with a one-time temporary password. */
export async function createInstructor(
    page: Page,
    instituteId: string,
    adminPassword: string,
    instructor: { displayName: string; phone: string },
): Promise<CreatedAccount> {
    const created = await data(
        await call(page, 'POST', `/api/v1/institutes/${instituteId}/instructors`, {
            current_password: adminPassword,
            display_name: instructor.displayName,
            phone: instructor.phone,
            designation: 'সহকারী শিক্ষক',
        }),
    );

    return { membershipId: created.membership.id, temporaryPassword: created.credentials.temporary_password };
}

export interface CreatedStudent extends CreatedAccount {
    username: string;
    guardian: { state: string; temporaryPassword: string | null } | null;
}

export interface GuardianInput {
    displayName: string;
    phone: string;
    relationship: string;
}

/**
 * An Institute Admin (signed in) creates a student account, optionally with a
 * new guardian whose link is verified by the institute at creation.
 */
export async function createStudent(
    page: Page,
    instituteId: string,
    adminPassword: string,
    displayName: string,
    guardian?: GuardianInput,
): Promise<CreatedStudent> {
    const created = await data(
        await call(page, 'POST', `/api/v1/institutes/${instituteId}/students`, {
            current_password: adminPassword,
            display_name: displayName,
            ...(guardian
                ? {
                      guardian: {
                          display_name: guardian.displayName,
                          phone: guardian.phone,
                          relationship: guardian.relationship,
                      },
                  }
                : {}),
        }),
    );

    return {
        membershipId: created.membership.id,
        username: created.username,
        temporaryPassword: created.credentials.temporary_password,
        guardian:
            created.guardian === null
                ? null
                : {
                      state: created.guardian.state,
                      temporaryPassword: created.guardian.credentials?.temporary_password ?? null,
                  },
    };
}

/** An Institute Admin (signed in) adds a guardian to an existing student; the link is verified at creation. */
export async function createGuardianForStudent(
    page: Page,
    instituteId: string,
    studentMembershipId: string,
    adminPassword: string,
    guardian: GuardianInput,
): Promise<{ state: string; temporaryPassword: string | null }> {
    const created = await data(
        await call(page, 'POST', `/api/v1/institutes/${instituteId}/memberships/${studentMembershipId}/guardians`, {
            current_password: adminPassword,
            guardian: {
                display_name: guardian.displayName,
                phone: guardian.phone,
                relationship: guardian.relationship,
            },
        }),
    );

    return { state: created.state, temporaryPassword: created.credentials?.temporary_password ?? null };
}
