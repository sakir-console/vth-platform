import { readFileSync } from 'node:fs';

import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, test } from '@playwright/test';

import { mockAccount, mockAuthApi } from '../support/auth-mocks';
import { horizontalOverflow } from '../support/layout';

/**
 * The user guide with screenshots (/help, /help/<role>; owner request
 * 2026-10-08) on the built candidate: every guide in Bangla and English, its
 * headings and "On this page" links, its screenshots (desktop and phone),
 * accessibility, the phone layout, the links into Help from the sign-in
 * pages and the panel header, the server routes and the not-found page.
 */
const ROLES = ['start', 'guardian', 'student', 'instructor', 'institute-admin', 'content', 'global-admin'] as const;
const LOCALES = ['bn', 'en'] as const;

type Locale = (typeof LOCALES)[number];

interface Guide {
    title: string;
    intro: string;
    sections: { id: string; title: string; blocks: { type: string; id?: string }[] }[];
}

type Manifest = Record<Locale, Record<string, { w: number; h: number; phone?: { w: number; h: number } }>>;

const SHOTS = JSON.parse(readFileSync('resources/js/help/shots.json', 'utf8')) as Manifest;
const HELP = Object.fromEntries(
    LOCALES.map((locale) => [
        locale,
        (
            JSON.parse(readFileSync(`resources/js/i18n/locales/${locale}/help.json`, 'utf8')) as {
                help: { index: { title: string }; page: { onThisPage: string; otherGuides: string } };
            }
        ).help,
    ]),
) as Record<Locale, { index: { title: string }; page: { onThisPage: string; otherGuides: string } }>;

function guide(locale: Locale, role: string): Guide {
    return JSON.parse(readFileSync(`resources/js/i18n/help/${locale}/${role}.json`, 'utf8')) as Guide;
}

function shotIds(value: Guide): string[] {
    return value.sections.flatMap((section) =>
        section.blocks.filter((block) => block.type === 'shot').map((block) => String(block.id)),
    );
}

const SUFFIX: Record<Locale, string> = { bn: ' — ভিটিএইচ', en: ' — VTH' };
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

/**
 * All WCAG 2.1 A/AA rules on the whole page except colour contrast, which is
 * checked on the guide itself only: the public header and footer around it
 * are the approved homepage design, whose contrast the a11y spec compares
 * with the reference (same split as tests/e2e/a11y/a11y.spec.ts).
 */
async function violations(page: Page) {
    const results = await new AxeBuilder({ page }).withTags(TAGS).disableRules(['color-contrast']).analyze();
    const contrast = await new AxeBuilder({ page }).withRules(['color-contrast']).include('.help').analyze();

    return [...results.violations, ...contrast.violations].map((violation) => ({
        id: violation.id,
        targets: violation.nodes.slice(0, 6).map((node) => node.target.join(' ')),
    }));
}

async function useLocale(page: Page, locale: Locale): Promise<void> {
    await page.addInitScript((selected) => {
        try {
            window.localStorage.setItem('vth-locale', selected);
        } catch {
            // Storage blocked: the page stays in Bangla, and the assertions say so.
        }
    }, locale);
}

/** Brings every lazy screenshot into view and waits until each one has decoded pixels. */
async function expectImagesLoaded(page: Page, count: number): Promise<void> {
    const images = page.locator('.help-shot img');
    await expect(images).toHaveCount(count);

    for (let index = 0; index < count; index += 1) {
        const image = images.nth(index);
        await image.scrollIntoViewIfNeeded();
        await expect
            .poll(() => image.evaluate((element: HTMLImageElement) => element.complete && element.naturalWidth > 0), {
                message: `screenshot ${index + 1} of ${count} loads`,
            })
            .toBe(true);
    }
}

test.beforeEach(async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
});

test.describe('the help index', () => {
    for (const locale of LOCALES) {
        test(`lists every guide in ${locale}`, async ({ page }) => {
            await useLocale(page, locale);
            await page.setViewportSize({ width: 1280, height: 900 });
            await page.goto('/help');

            await expect(page.locator('html')).toHaveAttribute('lang', locale);
            await expect(page.getByRole('heading', { level: 1 })).toHaveText(HELP[locale].index.title);
            await expect(page).toHaveTitle(
                locale === 'bn' ? 'সাহায্য ও নির্দেশিকা — ভিটিএইচ' : 'Help and user guide — VTH',
            );

            const cards = page.locator('.help-roles--cards .help-role');
            await expect(cards).toHaveCount(ROLES.length);
            expect(await cards.evaluateAll((items) => items.map((item) => item.getAttribute('data-role')))).toEqual([
                ...ROLES,
            ]);

            for (const role of ROLES) {
                await expect(page.locator(`.help-role[data-role="${role}"] a`)).toHaveAttribute(
                    'href',
                    `/help/${role}`,
                );
            }

            expect(await violations(page)).toEqual([]);

            await page.locator('.help-role[data-role="guardian"] a').click();
            await expect(page).toHaveURL(/\/help\/guardian$/);
            await expect(page.getByRole('heading', { level: 1 })).toHaveText(guide(locale, 'guardian').title);
            // In-app navigation starts keyboard users at the guide's title.
            await expect(page.getByRole('heading', { level: 1 })).toBeFocused();

            await page.setViewportSize({ width: 375, height: 812 });
            await page.goto('/help');
            await expect(cards).toHaveCount(ROLES.length);
            const report = await horizontalOverflow(page);
            expect(report.overflow, report.offenders.join(', ')).toBeLessThanOrEqual(0);
        });
    }
});

test.describe('each guide', () => {
    for (const role of ROLES) {
        for (const locale of LOCALES) {
            test(`${role} in ${locale}: headings, links, screenshots, accessibility and the phone layout`, async ({
                page,
            }) => {
                const content = guide(locale, role);
                const shots = shotIds(content);

                await useLocale(page, locale);
                await page.setViewportSize({ width: 1280, height: 900 });
                await page.goto(`/help/${role}`);

                await expect(page.locator('html')).toHaveAttribute('lang', locale);
                await expect(page.getByRole('heading', { level: 1 })).toHaveText(content.title);
                await expect(page.locator('.help-head__intro')).toHaveText(content.intro);
                await expect(page).toHaveTitle(`${content.title}${SUFFIX[locale]}`);
                // The guide is in the requested language, not the Bangla fallback.
                await expect(page.locator('#help-title')).not.toHaveAttribute('lang', /.+/);

                // Every section is an h2 with its id, in order.
                const headings = page.locator('.help-section > h2');
                await expect(headings).toHaveText(content.sections.map((section) => section.title));
                expect(await headings.evaluateAll((items) => items.map((item) => item.id))).toEqual(
                    content.sections.map((section) => section.id),
                );

                // "On this page" links every section.
                const toc = page.getByRole('navigation', { name: HELP[locale].page.onThisPage });
                const links = toc.getByRole('link');
                await expect(links).toHaveText(content.sections.map((section) => section.title));
                expect(await links.evaluateAll((items) => items.map((item) => item.getAttribute('href')))).toEqual(
                    content.sections.map((section) => `#${section.id}`),
                );

                // Its last link goes to the last section; the guide's title stays the document title.
                const last = content.sections[content.sections.length - 1]!;
                await links.last().click();
                await expect(page).toHaveURL(new RegExp(`/help/${role}#${last.id}$`));
                await expect(page.locator(`[id="${last.id}"]`)).toBeInViewport();
                await expect(page).toHaveTitle(`${content.title}${SUFFIX[locale]}`);

                // The other guides are linked under the last section.
                const more = page.getByRole('navigation', { name: HELP[locale].page.otherGuides });
                await expect(more.locator('.help-role')).toHaveCount(ROLES.length - 1);
                await expect(more.locator(`.help-role[data-role="${role}"]`)).toHaveCount(0);
                await expect(more.locator('a[href="/help"]')).toHaveCount(1);

                // Every screenshot the guide shows, with its alt text and size, from this language's folder.
                const figures = page.locator('.help-shot');
                expect(
                    await figures.evaluateAll((items) => items.map((item) => item.getAttribute('data-shot'))),
                ).toEqual(shots);

                for (const [index, id] of shots.entries()) {
                    const image = figures.nth(index).locator('img');
                    await expect(image).toHaveAttribute('src', `/help-shots/${locale}/${id}.webp`);
                    await expect(image).toHaveAttribute('width', String(SHOTS[locale][id]!.w));
                    await expect(image).toHaveAttribute('alt', /.{10,}/);
                }

                await expectImagesLoaded(page, shots.length);
                expect(await violations(page)).toEqual([]);

                // On a phone: no sideways scrolling, and the phone captures replace the desktop ones.
                await page.setViewportSize({ width: 375, height: 812 });
                await page.goto(`/help/${role}`);
                await expect(page.getByRole('heading', { level: 1 })).toHaveText(content.title);
                await expectImagesLoaded(page, shots.length);

                const report = await horizontalOverflow(page);
                expect(report.overflow, report.offenders.join(', ')).toBeLessThanOrEqual(0);

                for (const [index, id] of shots.entries()) {
                    const expected = SHOTS[locale][id]!.phone === undefined ? `${id}.webp` : `${id}.phone.webp`;
                    expect(
                        await figures
                            .nth(index)
                            .locator('img')
                            .evaluate((element: HTMLImageElement) => element.currentSrc),
                    ).toMatch(new RegExp(`/help-shots/${locale}/${expected.replace(/\./g, '\\.')}$`));
                }
            });
        }
    }

    test('an address with a section opens at that section', async ({ page }) => {
        const content = guide('bn', 'guardian');
        const section = content.sections[content.sections.length - 2]!;

        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto(`/help/guardian#${section.id}`);

        await expect(page.locator(`[id="${section.id}"]`)).toBeInViewport();
    });

    test('switching the language swaps the guide in place', async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto('/help/student');
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(guide('bn', 'student').title);

        await page.getByRole('button', { name: 'Switch to English' }).first().click();

        await expect(page.locator('html')).toHaveAttribute('lang', 'en');
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(guide('en', 'student').title);
        await expect(page).toHaveTitle(`${guide('en', 'student').title} — VTH`);
        await expect(page.locator('.help-shot img').first()).toHaveAttribute(
            'src',
            `/help-shots/en/${shotIds(guide('en', 'student'))[0]}.webp`,
        );
    });

    test('a guide in the dark theme has no accessibility violations', async ({ page }) => {
        await page.emulateMedia({ reducedMotion: 'reduce', colorScheme: 'dark' });
        await page.addInitScript(() => localStorage.setItem('vth-theme', 'dark'));
        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto('/help/institute-admin');
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(guide('bn', 'institute-admin').title);

        expect(await violations(page)).toEqual([]);

        await page.goto('/help');
        await expect(page.locator('.help-roles--cards .help-role')).toHaveCount(ROLES.length);
        expect(await violations(page)).toEqual([]);
    });

    test('an unknown role is the not-found page', async ({ page }) => {
        const response = await page.goto('/help/teacher');

        expect(response?.status()).toBe(404);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('পাতাটি পাওয়া যায়নি');
        await expect(page).toHaveTitle('পাতাটি পাওয়া যায়নি — ভিটিএইচ');
    });

    test('the server serves the help routes with their own title, not indexed', async ({ request }) => {
        for (const path of ['/help', ...ROLES.map((role) => `/help/${role}`)]) {
            const response = await request.get(path);
            expect(response.status(), path).toBe(200);

            const html = await response.text();
            expect(html).toContain('<title>সাহায্য ও নির্দেশিকা — ভিটিএইচ</title>');
            expect(html).toContain('<meta name="robots" content="noindex">');
        }

        expect((await request.get('/help/teacher')).status()).toBe(404);
    });
});

test.describe('links into Help', () => {
    for (const path of ['/login', '/staff/login']) {
        test(`“সহায়তা নিন” on ${path} opens the guides`, async ({ page }) => {
            await mockAuthApi(page);
            await page.goto(path);

            const link = page.getByRole('link', { name: 'সহায়তা নিন' });
            await expect(link).toHaveAttribute('href', '/help');
            await link.click();

            await expect(page).toHaveURL(/\/help$/);
            await expect(page.getByRole('heading', { level: 1 })).toHaveText(HELP.bn.index.title);
        });
    }

    test('the signed-in panel header links to Help on desktop and on a phone', async ({ page }) => {
        const instituteId = '01JABCDEFGHJKMNPQRSTVWXYZA';
        const account = {
            ...mockAccount(),
            contexts: [
                {
                    type: 'institute',
                    key: `institute:${instituteId}`,
                    institute_id: instituteId,
                    membership_id: '01JABCDEFGHJKMNPQRSTVWXYZM',
                    institute_name: 'মধুমতি আদর্শ প্রাথমিক বিদ্যালয়',
                    institute_name_en: null,
                    roles: ['institute_admin'],
                    disabled_features: [],
                    paused_permissions: [],
                },
            ],
            permissions: [
                {
                    scope: 'institute',
                    institute_id: instituteId,
                    keys: ['institute.profile.view', 'institute.instructor_accounts.create'],
                },
            ],
        } as unknown as ReturnType<typeof mockAccount>;
        await mockAuthApi(page, { account, signedIn: true });

        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto(`/institute/${instituteId}/instructors/new`);

        const help = page.locator('.panel-header').getByRole('link', { name: 'সাহায্য', exact: true });
        await expect(help).toBeVisible();
        await expect(help).toHaveAttribute('href', '/help');

        await page.setViewportSize({ width: 375, height: 812 });
        await expect(help).toBeVisible();
        await expect(help).toBeInViewport();

        await help.click();
        await expect(page).toHaveURL(/\/help$/);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(HELP.bn.index.title);
    });
});
