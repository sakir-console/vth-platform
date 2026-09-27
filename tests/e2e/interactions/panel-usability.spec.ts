import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, test } from '@playwright/test';

import { mockAccount, mockAuthApi } from '../support/auth-mocks';

/**
 * Panel usability with a mocked API (no database): the header and section
 * navigation on small screens, keyboard-scrollable tables, focus after
 * navigation, switching institutes while an earlier answer is still on its
 * way, refusal states and sign-out destinations.
 */
const INSTITUTE_A = '01JABCDEFGHJKMNPQRSTVWXYZA';
const INSTITUTE_B = '01JABCDEFGHJKMNPQRSTVWXYZB';
const INSTITUTE_C = '01JABCDEFGHJKMNPQRSTVWXYZC';
const NAME_A = 'রূপনগর সরকারি প্রাথমিক বিদ্যালয়';
const NAME_B = 'মিরপুর আদর্শ বিদ্যালয়';

const ADMIN_KEYS = [
    'institute.profile.view',
    'institute.memberships.view',
    'institute.application_history.view',
    'institute.instructor_applications.view',
    'institute.instructor_accounts.create',
    'institute.student_applications.view',
    'institute.guardian_links.view',
    'institute.student_accounts.create',
    'institute.instructor_workspace.view',
];

function institute(id: string, name: string, roles: string[], extra: Record<string, unknown> = {}) {
    return {
        type: 'institute',
        key: `institute:${id}`,
        institute_id: id,
        membership_id: `${id.slice(0, -1)}M`,
        institute_name: name,
        institute_name_en: null,
        roles,
        disabled_features: [],
        paused_permissions: [],
        ...extra,
    };
}

/** An account holding every kind of workspace: the heaviest header. */
function multiRoleAccount() {
    return {
        ...mockAccount(),
        contexts: [
            { type: 'platform', key: 'platform' },
            institute(INSTITUTE_A, NAME_A, ['institute_admin', 'instructor']),
            institute(INSTITUTE_B, NAME_B, ['institute_admin'], {
                disabled_features: ['instructor_onboarding'],
                paused_permissions: ['institute.instructor_applications.view'],
            }),
            institute(INSTITUTE_C, 'পল্লবী শিশু বিদ্যালয়', ['student']),
            { type: 'guardian', key: 'guardian' },
        ],
        permissions: [
            // A Global Admin: the workspace link keeps its Global Admin label and /admin opens the review queue.
            { scope: 'platform', keys: ['platform.institute_applications.view', 'platform.institutes.view'] },
            { scope: 'institute', institute_id: INSTITUTE_A, keys: ADMIN_KEYS },
            {
                scope: 'institute',
                institute_id: INSTITUTE_B,
                keys: ADMIN_KEYS.filter((key) => key !== 'institute.instructor_applications.view'),
            },
            { scope: 'institute', institute_id: INSTITUTE_C, keys: ['institute.student_workspace.view'] },
        ],
        applicant: { applications: 1, open_applications: 0, max_open_applications: 3, can_create_application: true },
        instructor_applicant: { applications: 1, open_applications: 0, max_open_applications: 3, can_apply: true },
    } as unknown as ReturnType<typeof mockAccount>;
}

function instituteView(id: string, name: string) {
    return {
        id,
        name,
        name_en: null,
        eiin: '012345',
        eiin_verification: 'not_verified',
        type: 'government_primary',
        address: {
            address_line: 'পরীক্ষা সড়ক',
            division: 'dhaka',
            district: 'dhaka',
            upazila: null,
            union_name: null,
        },
        contact: { phone: '+88029123456', email: null },
        head: { name: 'প্রধান শিক্ষক', designation: 'প্রধান শিক্ষক' },
        status: 'active',
        approved_at: '2026-09-16T05:00:00Z',
        setup_completed_at: '2026-09-16T05:00:00Z',
        created_at: '2026-09-16T05:00:00Z',
        membership: {
            id: `${id.slice(0, -1)}M`,
            status: 'active',
            roles: ['institute_admin'],
            activated_at: '2026-09-16T05:00:00Z',
            user: { id: '01JMOCKACCOUNT0000000000000', display_name: 'রহিম' },
            permissions: ADMIN_KEYS,
        },
        setup: { approved: true, profile_confirmed: true, complete: true },
        has_source_application: false,
        features: [
            { key: 'instructor_onboarding', enabled: true },
            { key: 'student_onboarding', enabled: true },
            { key: 'guardian_links', enabled: true },
        ],
    };
}

async function signedIn(page: Page) {
    await page.emulateMedia({ reducedMotion: 'reduce' });

    return mockAuthApi(page, { account: multiRoleAccount(), signedIn: true });
}

async function violations(page: Page) {
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();

    return results.violations.map((violation) => ({
        id: violation.id,
        targets: violation.nodes.slice(0, 6).map((node) => node.target.join(' ')),
    }));
}

test.describe('panels on a 375px screen', () => {
    test.use({ viewport: { width: 375, height: 812 } });

    test('workspaces sit behind a labelled disclosure and section links take one scrollable row', async ({ page }) => {
        await signedIn(page);
        await page.goto(`/institute/${INSTITUTE_A}/instructors/new`);
        await expect(page.getByRole('heading', { level: 1 })).toBeVisible();

        const toggle = page.getByRole('button', { name: /কাজের জায়গা/ });
        const workspaces = page.getByRole('navigation', { name: 'আপনার কাজের জায়গা' });
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');
        await expect(workspaces).toBeHidden();

        // Before this change the header was 390px and the content started at 685px.
        const sizes = await page.evaluate(() => ({
            header: document.querySelector('.panel-header')!.getBoundingClientRect().height,
            sectionNav: document.querySelector('.panel-nav')!.getBoundingClientRect().height,
            mainTop: document.querySelector('#panel-main')!.getBoundingClientRect().top,
            overflow: document.documentElement.scrollWidth > window.innerWidth,
        }));
        expect(sizes.header).toBeLessThanOrEqual(160);
        expect(sizes.sectionNav).toBeLessThanOrEqual(90);
        expect(sizes.mainTop).toBeLessThan(330);
        expect(sizes.overflow).toBe(false);
        expect(await violations(page)).toEqual([]);

        await toggle.focus();
        await page.keyboard.press('Enter');
        await expect(toggle).toHaveAttribute('aria-expanded', 'true');
        await expect(workspaces.getByRole('link')).toHaveCount(8);
        expect(await violations(page)).toEqual([]);

        await workspaces.getByRole('link').first().focus();
        await page.keyboard.press('Escape');
        await expect(workspaces).toBeHidden();
        await expect(toggle).toBeFocused();
    });

    test('an overflowing table can be focused and scrolled with the keyboard', async ({ page }) => {
        await signedIn(page);
        await page.route(`**/api/v1/institutes/${INSTITUTE_A}/memberships`, (route) =>
            route.fulfill({
                json: {
                    data: Array.from({ length: 3 }, (_, index) => ({
                        id: `01JABCDEFGHJKMNPQRSTVWXYZ${index}`,
                        status: 'active',
                        roles: ['instructor', 'student'],
                        activated_at: '2026-09-18T04:00:00Z',
                        user: {
                            id: `01JABCDEFGHJKMNPQRSTVWXY${index}U`,
                            display_name: 'অনেক লম্বা নামের একজন শিক্ষক সদস্য',
                        },
                        temporary_password_reissuable: true,
                    })),
                },
            }),
        );
        await page.goto(`/institute/${INSTITUTE_A}/members`);

        const region = page.locator('.data-table-wrap');
        await expect(region).toHaveAttribute('role', 'region');
        await expect(region).toHaveAttribute('tabindex', '0');
        await expect(region).toHaveAttribute('aria-label', /.+/);

        await region.focus();
        await page.keyboard.press('ArrowRight');
        await page.keyboard.press('ArrowRight');
        await expect.poll(() => region.evaluate((element) => element.scrollLeft)).toBeGreaterThan(0);
        expect(await violations(page)).toEqual([]);
    });
});

test.describe('panel navigation and states', () => {
    test('focus moves to the new page after navigation, and the header shows all workspaces on desktop', async ({
        page,
    }) => {
        await signedIn(page);
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(`/institute/${INSTITUTE_A}/instructors/new`);
        await expect(page.getByRole('button', { name: /কাজের জায়গা/ })).toBeHidden();
        await expect(page.getByRole('navigation', { name: 'আপনার কাজের জায়গা' }).getByRole('link')).toHaveCount(8);
        await expect(page.getByRole('link', { name: `${NAME_A} — প্রতিষ্ঠান` })).toBeVisible();

        await page.route(`**/api/v1/institutes/${INSTITUTE_A}/application`, (route) =>
            route.fulfill({ status: 404, json: { message: '', code: 'resource.not_found' } }),
        );
        await page.locator(`.panel-nav a[href$="/application"]`).click();
        await expect(page).toHaveURL(/\/application$/);
        await expect(page.locator('#panel-main')).toBeFocused();
        const title = await page
            .locator('#panel-main')
            .evaluate((main) => document.getElementById(main.getAttribute('aria-labelledby') ?? '')?.textContent);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(title ?? '');
    });

    test('switching from institute A to B never shows A, even when A answers last', async ({ page }) => {
        await signedIn(page);
        let answerA: () => void = () => undefined;
        const aAnswered = new Promise<void>((done) => {
            answerA = done;
        });
        await page.route(`**/api/v1/institutes/${INSTITUTE_A}`, async (route) => {
            await aAnswered;
            await route.fulfill({ json: { data: instituteView(INSTITUTE_A, NAME_A) } }).catch(() => undefined);
        });
        await page.route(`**/api/v1/institutes/${INSTITUTE_B}`, (route) =>
            route.fulfill({ json: { data: instituteView(INSTITUTE_B, NAME_B) } }),
        );
        await page.setViewportSize({ width: 1440, height: 900 });

        await page.goto(`/institute/${INSTITUTE_A}`);
        await expect(page.getByRole('status').filter({ hasText: 'লোড হচ্ছে' })).toBeVisible();
        await page.getByRole('link', { name: `${NAME_B} — প্রতিষ্ঠান` }).click();

        await expect(page).toHaveURL(new RegExp(`/institute/${INSTITUTE_B}$`, 'i'));
        await expect(page.getByRole('heading', { level: 2, name: NAME_B })).toBeVisible();
        answerA();
        await page.waitForTimeout(500);
        // Institute A appears only in the header's workspace label, never in the page.
        await expect(page.locator('#panel-main').getByText(NAME_A)).toHaveCount(0);
        await expect(page.getByRole('heading', { level: 2, name: NAME_B })).toBeVisible();
    });

    test('a refused page explains why and offers the account; the notice clears once left', async ({ page }) => {
        await signedIn(page);
        await page.route(`**/api/v1/institutes/${INSTITUTE_B}/memberships`, (route) =>
            route.fulfill({
                status: 403,
                json: { message: '', code: 'institute.feature_disabled', feature: 'guardian_links' },
            }),
        );
        await page.goto(`/institute/${INSTITUTE_B}/members`);
        await expect(
            page.getByText('ভিটিএইচ এই প্রতিষ্ঠানে “অভিভাবক সংযোগ” এখন বন্ধ রেখেছে।', { exact: false }),
        ).toBeVisible();
        await expect(page.getByRole('button', { name: 'আবার চেষ্টা করুন' })).toHaveCount(0);
        expect(await violations(page)).toEqual([]);
        await page.getByRole('link', { name: 'আমার অ্যাকাউন্টে যান' }).click();
        await expect(page).toHaveURL(/\/account$/);

        await page.goto(`/institute/${INSTITUTE_B}/instructor-applications`);
        await expect(page).toHaveURL(/\/account$/);
        await expect(page.getByText('পাতাটি খোলা যায়নি')).toBeVisible();
        await expect(
            page.getByText('এই প্রতিষ্ঠানে “শিক্ষক যুক্ত করা” এখন বন্ধ, তাই পাতাটি আপাতত স্থগিত।'),
        ).toBeVisible();
        expect(await violations(page)).toEqual([]);

        await page.getByRole('link', { name: 'গ্লোবাল অ্যাডমিন প্যানেল' }).click();
        // The link opens /admin, which sends a Global Admin to the first page they may open.
        await expect(page).toHaveURL(/\/admin\/applications$/);
        await page.getByRole('link', { name: 'আমার অ্যাকাউন্ট' }).click();
        await expect(page).toHaveURL(/\/account$/);
        await expect(page.getByText('পাতাটি খোলা যায়নি')).toHaveCount(0);
    });

    test('a multi-role account signs out to the sign-in page of the workspace in use', async ({ page }) => {
        await signedIn(page);
        await page.goto('/guardian/links/new');
        await page.getByRole('button', { name: 'লগআউট' }).click();
        await expect(page).toHaveURL(/\/login$/);

        await signedIn(page);
        await page.goto(`/institute/${INSTITUTE_A}/instructors/new`);
        await page.getByRole('button', { name: 'লগআউট' }).click();
        await expect(page).toHaveURL(/\/staff\/login$/);
    });
});
