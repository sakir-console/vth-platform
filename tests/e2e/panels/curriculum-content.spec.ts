import { expect, type Locator, type Page, test } from '@playwright/test';

import { rangeGet } from '../support/content';
import {
    ADMIN_EMAIL,
    adminPassword,
    apiSignIn,
    call,
    changeFirstPassword,
    createApprovedInstitute,
    createInstructor,
    data,
    runSuffix,
    staffSignIn,
    violations,
} from '../support/full-stack';
import { expectRowActionReachableOnPhone } from '../support/layout';
import { pngImage, silentMp3 } from '../support/media';
import { capture, overflowProblems, resetPhase, writeIndex } from '../support/screenshots';

/**
 * Full-stack Phase 3 against vth_platform_test: content staff accounts, the
 * curriculum studio (outline, concepts, prerequisites, submit problems,
 * review and publication), the private media library, lesson authoring with
 * every block type and four ways of explaining, four-eyes review, the
 * institute's read-only lesson library and an instructor's own class, a new
 * curriculum version that outdates the lesson, a paused feature, and a
 * withdrawal. Accessibility (WCAG 2.1 A/AA) is checked on every new page, and
 * review screenshots are saved to storage/playwright/screenshots/phase-3.
 *
 * The flow is idempotent: every run builds a fresh institute and staff
 * account, and the shared Class 3 Mathematics curriculum simply gains new
 * versions. Only the edition, textbook title, lesson title, media labels and
 * staff email carry the run suffix; chapter, topic and concept names are
 * fixed, so assertions are scoped to this run's version or lesson page.
 */
const PHASE = 3;
const RUN = runSuffix();
const FIXTURE_PASSWORD = adminPassword();

const HEAD_PHONE = `0184${RUN}`;
const HEAD_PASSWORD = 'content head pass phrase';
const INSTRUCTOR_A_PHONE = `0194${RUN}`;
const INSTRUCTOR_B_PHONE = `0195${RUN}`;
const INSTRUCTOR_PASSWORD = 'content teacher pass phrase';
const INSTITUTE = `পাঠ পরীক্ষা বিদ্যালয় ${RUN}`;

const STAFF_EMAIL = `content.staff.${RUN}@test.vth.invalid`;
const STAFF_NAME = 'পরীক্ষামূলক কনটেন্ট লেখক';
const STAFF_PASSWORD = 'content author pass phrase';
const REVIEWER_EMAIL = 'content.reviewer@test.vth.invalid';
const DUAL_EMAIL = 'content.dual@test.vth.invalid';

const CLASS_3 = 'তৃতীয় শ্রেণি';
const MATHS = 'গণিত';
const OFFERING = `${MATHS} — ${CLASS_3}`;
const EDITION = `পরীক্ষা-${RUN}`;
const EDITION_NEXT = `পরীক্ষা-${RUN}-খ`;
const TEXTBOOK = `পরীক্ষামূলক গণিত ${RUN}`;
const CHAPTER = 'পরীক্ষামূলক অধ্যায় ৪';
const TOPIC_1 = 'পরীক্ষামূলক বিষয় ১';
const TOPIC_2 = 'পরীক্ষামূলক বিষয় ২';
const CONCEPTS = {
    timesTables: { key: 'test_times_tables', name: 'পরীক্ষামূলক নামতা' },
    multiplication: { key: 'test_multiplication', name: 'পরীক্ষামূলক গুণ' },
    division: { key: 'test_division', name: 'পরীক্ষামূলক ভাগ' },
} as const;
const LESSON = `পরীক্ষামূলক গুণের পাঠ ${RUN}`;
const IMAGE_LABEL = `পরীক্ষার ছবি ${RUN}`;
const AUDIO_LABEL = `পরীক্ষার অডিও ${RUN}`;
const REVIEW_MESSAGE = 'পাঠ্যবইয়ের মোট পৃষ্ঠার সংখ্যা যোগ করুন।';
const WITHDRAW_REASON = 'পরীক্ষা শেষে পাঠটি প্রত্যাহার করা হলো।';

const ADMIN_ROLE = 'Global Admin';
const AUTHOR_ROLE = 'Content author';
const REVIEWER_ROLE = 'Content reviewer';
const DUAL_ROLE = 'Author and reviewer';
const INSTITUTE_ROLE = 'Institute Admin';
const INSTRUCTOR_ROLE = 'Instructor';

test.describe.configure({ mode: 'serial' });

let instituteId = '';
let assignmentId = '';
let curriculumId = '';
let versionPath = '';
let versionNumber = 0;
let lessonVersionPath = '';
let contentId = '';
let classSubjectPath = '';

/**
 * Captures from the top of the page, so the sticky header is not drawn over
 * the content, and fails when the page scrolls horizontally at 1440 or 375 px.
 */
async function shot(page: Page, name: string, title: string, role: string) {
    await page.evaluate(() => window.scrollTo(0, 0));
    const measurements = await capture(page, { phase: PHASE, name, title, role });
    expect(overflowProblems(measurements), `horizontal overflow on "${name}"`).toEqual([]);
}

async function expectAccessible(page: Page) {
    expect(await violations(page)).toEqual([]);
}

/** Bengali digits, as the interface formats numbers in Bangla. */
function bn(value: number | string): string {
    return String(value).replace(/\d/g, (digit) => '০১২৩৪৫৬৭৮৯'[Number(digit)]);
}

function heading(page: Page): Locator {
    return page.getByRole('heading', { level: 1 });
}

function workflow(page: Page): Locator {
    return page.getByTestId('workflow-bar');
}

/**
 * The sticky save bar must not hide the field being edited: with the page
 * scrolled to the top, focusing a field below the fold scrolls it clear of the bar.
 */
async function expectFocusClearsSaveBar(page: Page, field: Locator) {
    await page.evaluate(() => window.scrollTo(0, 0));
    await field.focus();
    const fieldBox = await field.boundingBox();
    const barBox = await page.locator('.studio-savebar, .authoring-savebar').first().boundingBox();
    expect(fieldBox).not.toBeNull();
    expect(barBox).not.toBeNull();
    expect(fieldBox!.y + fieldBox!.height, 'the focused field ends above the save bar').toBeLessThanOrEqual(barBox!.y);
    await page.evaluate(() => window.scrollTo(0, 0));
}

/** At 375 px every prerequisite concept select keeps a usable width (not squeezed to one letter). */
async function expectUsablePrerequisitesOnPhone(page: Page) {
    const previous = page.viewportSize();
    await page.setViewportSize({ width: 375, height: 900 });

    try {
        const widths = await page
            .locator('[data-testid="prerequisite-table"] tbody select')
            .evaluateAll((selects) => selects.map((select) => select.getBoundingClientRect().width));
        expect(widths.length).toBeGreaterThan(0);

        for (const width of widths) {
            expect(width, 'prerequisite select width at 375 px').toBeGreaterThanOrEqual(200);
        }
    } finally {
        if (previous !== null) {
            await page.setViewportSize(previous);
        }
    }
}

/** Runs checks at one viewport width and restores the previous viewport. */
async function atWidth(page: Page, width: number, check: () => Promise<void>) {
    const previous = page.viewportSize();
    await page.setViewportSize({ width, height: 900 });

    try {
        await check();
    } finally {
        if (previous !== null) {
            await page.setViewportSize(previous);
        }
    }
}

/**
 * The page search keeps one layout: at 1440 px the button sits on the input's
 * row (vertically centred on it, not on the hint); at 375 px the input and the
 * button stack at the same full width.
 */
async function expectPageSearchLayout(page: Page) {
    const search = page.getByTestId('page-search');
    const input = search.locator('input[name="textbook_page"]');
    const button = search.getByRole('button', { name: 'পৃষ্ঠা খুঁজুন' });
    const hint = search.locator('.p-field__hint');
    // A hovered button lifts by 2 px (base.css); the pointer may still rest on it after the search.
    await page.mouse.move(0, 0);

    // Right after a resize or a hover the button may still be in its transition, so each layout is polled.
    await atWidth(page, 1440, () =>
        expect(async () => {
            const [field, submit, help] = [
                await input.boundingBox(),
                await button.boundingBox(),
                await hint.boundingBox(),
            ];
            expect(field && submit && help).toBeTruthy();
            expect(Math.abs(submit!.y + submit!.height / 2 - (field!.y + field!.height / 2))).toBeLessThanOrEqual(1);
            expect(submit!.x).toBeGreaterThan(field!.x + field!.width);
            expect(help!.y, 'the hint sits below the input row').toBeGreaterThanOrEqual(field!.y + field!.height);
        }).toPass({ timeout: 5_000 }),
    );
    await atWidth(page, 375, () =>
        expect(async () => {
            const [field, submit] = [await input.boundingBox(), await button.boundingBox()];
            expect(field && submit).toBeTruthy();
            expect(Math.abs(submit!.width - field!.width)).toBeLessThanOrEqual(1);
            expect(Math.abs(submit!.x - field!.x)).toBeLessThanOrEqual(1);
            expect(submit!.y).toBeGreaterThanOrEqual(field!.y + field!.height);
        }).toPass({ timeout: 5_000 }),
    );
}

/** Opens a workflow dialog, optionally fills its text, confirms, and waits for it to close. */
async function transition(page: Page, action: string, title: string, confirm: string, text?: string) {
    await workflow(page).locator(`button[data-action="${action}"]`).click();
    const dialog = page.getByRole('dialog', { name: title });
    await expect(dialog).toBeVisible();

    if (text !== undefined) {
        await dialog.locator('textarea[name="message"]').fill(text);
    }

    await expectAccessible(page);
    await dialog.getByRole('button', { name: confirm, exact: true }).click();
    await expect(dialog).toBeHidden();
}

async function submitForReview(page: Page) {
    await transition(page, 'submit', 'পর্যালোচনার জন্য জমা দেবেন?', 'পর্যালোচনার জন্য জমা দিন');
}

/** Selects the option whose visible text contains `text` (option labels also carry pages and numbers). */
async function selectContaining(select: Locator, text: string) {
    const value = await select.locator('option', { hasText: text }).first().getAttribute('value');
    expect(value, `an option containing ${text}`).not.toBeNull();
    await select.selectOption(value ?? '');
}

/** The Class 3 Mathematics offering of the curriculum catalog (by level and subject, never by subject alone). */
async function classThreeMaths(page: Page) {
    const offerings = await data(await call(page, 'GET', '/api/v1/admin/curricula'));

    return offerings.find(
        (offering: { level: { key: string }; subject: { key: string } }) =>
            offering.level.key === 'nctb_class_3' && offering.subject.key === 'mathematics',
    );
}

// ----- curriculum editor helpers -----

function chapters(page: Page): Locator {
    return page.locator('[data-testid="outline-editor"] fieldset.studio-row--chapter');
}

function conceptRows(page: Page): Locator {
    return page.locator('[data-testid="concept-editor"] fieldset.studio-row');
}

function prerequisiteRows(page: Page): Locator {
    return page.locator('[data-testid="prerequisite-table"] tbody tr');
}

/** The last button (Remove) of a row's first own action bar (Move up, Move down, Remove). */
function removeButtonOf(row: Locator): Locator {
    return row.locator('xpath=(./div[contains(@class, "p-actions")])[1]/button[last()]');
}

async function saveCurriculum(page: Page) {
    await page.getByTestId('curriculum-editor').getByTestId('save-document').click();
}

async function expectCurriculumSaved(page: Page) {
    await expect(page.getByText('পাঠ্যক্রমটি সংরক্ষণ করা হয়েছে।')).toBeVisible();
    await expect(page.getByText('সব পরিবর্তন সংরক্ষিত।')).toBeVisible();
}

async function addConcept(page: Page, key: string, name: string, role: 'taught' | 'foundation', level?: string) {
    await page.getByRole('button', { name: 'ধারণা যোগ করুন', exact: true }).click();
    const row = conceptRows(page).last();
    await row.locator('input[name="concept_key"]').fill(key);
    await row.locator('select[name="concept_role"]').selectOption(role);

    if (level !== undefined) {
        await row.locator('input[name="concept_level"]').fill(level);
    }

    await row.locator('input[name="concept_name_bn"]').fill(name);
}

async function linkConcept(topic: Locator, conceptName: string, relation: 'নতুন শেখায়' | 'অনুশীলন করায়') {
    await topic.getByRole('button', { name: 'ধারণা যুক্ত করুন', exact: true }).click();
    await topic.locator('select[name="topic_concept"]').last().selectOption({ label: conceptName });
    await topic.locator('select[name="topic_relation"]').last().selectOption({ label: relation });
}

async function addPrerequisite(page: Page, concept: string, requires: string) {
    await page.getByRole('button', { name: 'পূর্বশর্ত যোগ করুন', exact: true }).click();
    const row = prerequisiteRows(page).last();
    await row.locator('select[name="prerequisite_concept"]').selectOption({ label: concept });
    await row.locator('select[name="prerequisite_requires"]').selectOption({ label: requires });
}

// ----- lesson editor helpers -----

/** A way of explaining's block list (Phase 4 adds a slide-deck editor with the same `data-variant` beside it). */
function variantPanel(page: Page, variant: string): Locator {
    return page.locator(`[data-testid="lesson-editor"] .authoring-blocks[data-variant="${variant}"]`);
}

function field(page: Page, path: string): Locator {
    return page.locator(`[data-testid="lesson-editor"] [data-path="${path}"]`);
}

/** Adds a block of the given type to a way of explaining and returns its document path. */
async function addBlock(page: Page, variant: string, type: string): Promise<string> {
    const panel = variantPanel(page, variant);
    const index = await panel.locator('fieldset.authoring-block').count();
    await panel.locator('select[name="block_type"]').selectOption(type);
    await panel.locator('button[data-action="add-block"]').click();
    const path = `variants.${variant}.${index}`;
    await expect(field(page, path)).toBeVisible();

    return path;
}

async function chooseMedia(page: Page, button: Locator, label: string) {
    await button.click();
    const picker = page.getByTestId('media-picker');
    await expect(picker).toBeVisible();
    await picker.locator('input[type="search"]').fill(label);
    await picker.getByRole('button', { name: 'খুঁজুন', exact: true }).click();
    await picker.getByRole('button', { name: `${label} বেছে নিন` }).click();
    await expect(picker).toBeHidden();
}

async function saveLesson(page: Page) {
    await page.getByTestId('lesson-editor').getByTestId('save-document').click();
    await expect(page.getByText('পাঠটি সংরক্ষণ করা হয়েছে।')).toBeVisible();
    await expect(page.getByText('সব পরিবর্তন সংরক্ষিত।')).toBeVisible();
}

// ----- library helpers -----

function topicSection(page: Page, title: string): Locator {
    return page.locator('section.library-topic').filter({ has: page.getByRole('heading', { level: 3, name: title }) });
}

test.beforeEach(async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
});

test.afterAll(() => {
    writeIndex(PHASE, 'Phase 3 — Curriculum and content');
});

test.describe('Phase 3 curriculum and content (full stack)', () => {
    test('a fresh institute with Class 3 Mathematics taught by instructor A is prepared through the API', async ({
        page,
    }) => {
        resetPhase(PHASE);

        instituteId = await createApprovedInstitute(page, {
            headName: 'পাঠ পরীক্ষার প্রধান',
            headPhone: HEAD_PHONE,
            headPassword: HEAD_PASSWORD,
            instituteName: INSTITUTE,
            eiin: `7${RUN}`,
        });

        const instructorA = await createInstructor(page, instituteId, HEAD_PASSWORD, {
            displayName: `গণিত শিক্ষক ক ${RUN}`,
            phone: INSTRUCTOR_A_PHONE,
        });
        const instructorB = await createInstructor(page, instituteId, HEAD_PASSWORD, {
            displayName: `গণিত শিক্ষক খ ${RUN}`,
            phone: INSTRUCTOR_B_PHONE,
        });

        const base = `/api/v1/institutes/${instituteId}`;
        const year = new Date().getFullYear() + 1;
        const session = await data(
            await call(page, 'POST', `${base}/academic-sessions`, {
                name: `${RUN}-পাঠ`,
                starts_on: `${year}-01-01`,
                ends_on: `${year}-12-31`,
            }),
        );
        const catalog = await data(await call(page, 'GET', `${base}/academic-catalog`));
        const level = catalog.levels.find((entry: { key: string }) => entry.key === 'nctb_class_3');
        const sessionClass = await data(
            await call(page, 'POST', `${base}/academic-sessions/${session.id}/classes`, {
                academic_level_id: level.id,
            }),
        );
        const maths = sessionClass.subjects.find(
            (entry: { subject: { key: string } }) => entry.subject.key === 'mathematics',
        );
        expect(maths, 'Class 3 is added with its compulsory subjects, including Mathematics').toBeTruthy();
        const section = await data(
            await call(page, 'POST', `${base}/session-classes/${sessionClass.id}/sections`, { name: 'ক' }),
        );
        const assignment = await data(
            await call(page, 'POST', `${base}/instructor-assignments`, {
                membership_id: instructorA.membershipId,
                class_section_id: section.id,
                class_subject_id: maths.id,
            }),
        );
        assignmentId = assignment.id;
        const draft = await data(await call(page, 'GET', `${base}/academic-sessions/${session.id}`));
        await data(
            await call(page, 'POST', `${base}/academic-sessions/${session.id}/activate`, { version: draft.version }),
        );

        await apiSignIn(page, INSTRUCTOR_A_PHONE, instructorA.temporaryPassword);
        await changeFirstPassword(page, instructorA.temporaryPassword, INSTRUCTOR_PASSWORD);
        await apiSignIn(page, INSTRUCTOR_B_PHONE, instructorB.temporaryPassword);
        await changeFirstPassword(page, instructorB.temporaryPassword, INSTRUCTOR_PASSWORD);

        // An open Class 3 Mathematics version left by an earlier run is discarded, with a reason.
        await apiSignIn(page, REVIEWER_EMAIL, FIXTURE_PASSWORD);
        const offering = await classThreeMaths(page);
        expect(offering).toBeTruthy();
        const open = offering.curriculum?.open_version;

        if (open) {
            const stale = await data(await call(page, 'GET', `/api/v1/admin/curriculum-versions/${open.id}`));
            await data(
                await call(page, 'POST', `/api/v1/admin/curriculum-versions/${open.id}/discard`, {
                    version: stale.version,
                    reason: 'আগের পরীক্ষার খোলা সংস্করণ বাতিল করা হলো।',
                }),
            );
        }

        expect((await classThreeMaths(page)).curriculum?.open_version ?? null).toBeNull();
    });

    test('the Global Admin creates a content author whose temporary password must be changed', async ({ page }) => {
        await staffSignIn(page, ADMIN_EMAIL, FIXTURE_PASSWORD);
        await page.getByRole('link', { name: 'গ্লোবাল অ্যাডমিন প্যানেল' }).click();
        await page.getByRole('link', { name: 'কনটেন্ট টিম', exact: true }).click();
        await expect(page).toHaveURL(/\/admin\/content-staff$/);
        await expect(heading(page)).toHaveText('কনটেন্ট টিম');
        await expectAccessible(page);

        await page.getByRole('button', { name: 'নতুন সদস্য যোগ করুন' }).click();
        const form = page.getByTestId('content-staff-form');
        await form.locator('input[name="display_name"]').fill(STAFF_NAME);
        await form.locator('input[name="email"]').fill(STAFF_EMAIL);
        await form.getByRole('checkbox', { name: /কনটেন্ট লেখক/ }).check();
        await form.locator('input[name="current_password"]').fill(FIXTURE_PASSWORD);
        await expectAccessible(page);

        const created = page.waitForResponse(
            (response) =>
                response.url().endsWith('/api/v1/admin/content-staff') && response.request().method() === 'POST',
        );
        await form.getByRole('button', { name: 'অ্যাকাউন্ট তৈরি করুন' }).click();
        const response = await created;
        expect(response.status()).toBe(201);
        // The temporary password is read from the response, never from the page.
        const temporary = (await response.json()).data.credentials.temporary_password as string;
        expect(temporary.length).toBeGreaterThanOrEqual(12);

        const dialog = page.getByTestId('temporary-password-dialog');
        await expect(dialog).toContainText(STAFF_NAME);
        await expectAccessible(page);
        await dialog.getByRole('checkbox').check();
        await dialog.getByRole('button', { name: 'বন্ধ করুন' }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText(`${STAFF_NAME}-এর অ্যাকাউন্ট তৈরি হয়েছে।`, { exact: false })).toBeVisible();
        expect(await page.content()).not.toContain(temporary);

        // Newest first; the list shows the email only masked.
        const row = page.locator('tbody tr').first();
        await expect(row).toContainText(STAFF_NAME);
        await expect(row).toContainText('co•••@t•••.invalid');
        await expect(page.getByText(STAFF_EMAIL)).toHaveCount(0);
        await expect(row).toContainText('কনটেন্ট লেখক');
        await expect(row).toContainText('প্রথম লগইন বাকি');
        await expectAccessible(page);
        await shot(page, 'admin-content-staff', 'Content staff: the new author awaits first sign-in', ADMIN_ROLE);

        // The new account signs in with the temporary password and must replace it first.
        await apiSignIn(page, STAFF_EMAIL, temporary);
        const before = await data(await call(page, 'GET', '/api/v1/me'));
        expect(before.account.must_change_password).toBe(true);
        const blocked = await call(page, 'GET', '/api/v1/admin/curricula');
        expect(blocked.status()).toBe(403);
        expect((await blocked.json()).code).toBe('auth.password_change_required');

        await changeFirstPassword(page, temporary, STAFF_PASSWORD);
        const me = await data(await call(page, 'GET', '/api/v1/me'));
        expect(me.account.must_change_password).toBe(false);
        expect(me.contexts.some((context: { type: string }) => context.type === 'platform')).toBe(true);
        const keys = me.permissions
            .filter((entry: { scope: string }) => entry.scope === 'platform')
            .flatMap((entry: { keys: string[] }) => entry.keys);
        expect(keys).toEqual(expect.arrayContaining(['platform.curriculum.author', 'platform.content.author']));
        expect(keys).not.toContain('platform.curriculum.review');
        expect(keys).not.toContain('platform.content_staff.view');
    });

    test('the author builds a curriculum version, meets a prerequisite cycle and submit problems, then submits', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        await staffSignIn(page, STAFF_EMAIL, STAFF_PASSWORD);
        await page.getByRole('link', { name: 'পাঠ্যক্রম ও পাঠের প্যানেল' }).click();
        await expect(page).toHaveURL(/\/admin\/curricula$/);
        await expect(heading(page)).toHaveText('পাঠ্যক্রম');
        const row = page.getByRole('row').filter({ hasText: OFFERING });
        await expect(row).toBeVisible();
        // Content staff see only their own pages.
        await expect(page.getByRole('link', { name: 'কনটেন্ট টিম' })).toHaveCount(0);
        await expect(page.getByRole('link', { name: 'আবেদন পর্যালোচনা' })).toHaveCount(0);
        await expectAccessible(page);
        await shot(page, 'admin-curricula', 'Curricula: every class and subject of the catalog', AUTHOR_ROLE);

        const start = row.getByRole('button', { name: `${OFFERING}-এর পাঠ্যক্রম শুরু করুন` });

        if ((await start.count()) > 0) {
            await start.click();
        } else {
            await row.getByRole('link', { name: `${OFFERING}-এর পাঠ্যক্রম খুলুন` }).click();
        }

        await expect(heading(page)).toHaveText(OFFERING);
        curriculumId = new URL(page.url()).pathname.split('/').pop() ?? '';
        await expectAccessible(page);

        await page.getByRole('button', { name: 'নতুন সংস্করণ', exact: true }).click();
        const create = page.getByRole('dialog', { name: 'নতুন সংস্করণ' });
        await create.locator('input[name="textbook_edition"]').fill(EDITION);
        await create.locator('input[name="textbook_title_bn"]').fill(TEXTBOOK);
        await create.locator('input[name="textbook_title_en"]').fill('');
        await expectAccessible(page);
        await create.getByRole('button', { name: 'নতুন সংস্করণ', exact: true }).click();
        await expect(page).toHaveURL(/\/admin\/curriculum-versions\/[0-9a-z]{26}$/i);
        versionPath = new URL(page.url()).pathname;
        const created = await data(
            await call(page, 'GET', `/api/v1/admin/curriculum-versions/${versionPath.split('/').pop()}`),
        );
        versionNumber = created.version_number;
        expect(created.status).toBe('draft');
        await expect(heading(page)).toHaveText(`${OFFERING}: সংস্করণ ${bn(versionNumber)}`);
        await expect(page.getByTestId('curriculum-editor')).toBeVisible();

        // Remove whatever the new draft copied from the published version.
        while ((await chapters(page).count()) > 0) {
            await removeButtonOf(chapters(page).first()).click();
        }
        while ((await conceptRows(page).count()) > 0) {
            await removeButtonOf(conceptRows(page).first()).click();
        }
        await expect(page.getByText('এখনো কোনো অধ্যায় নেই।')).toBeVisible();
        await expect(page.getByText('এখনো কোনো ধারণা নেই।')).toBeVisible();
        await expect(prerequisiteRows(page)).toHaveCount(0);

        await page.locator('#curriculum-section-term').selectOption('chapter');
        await page.locator('input[name="page_count"]').fill('');
        await page.locator('input[name="textbook_title_en"]').fill('');

        await page.getByRole('button', { name: 'নতুন অধ্যায় যোগ করুন' }).click();
        const chapter = chapters(page).first();
        await chapter.locator('input[name="chapter_number"]').fill('৪');
        await chapter.locator('input[name="page_start"]').fill('২০');
        await chapter.locator('input[name="page_end"]').fill('৩৫');
        await chapter.locator('input[name="title_bn"]').fill(CHAPTER);

        await chapter.getByRole('button', { name: 'বিষয় যোগ করুন', exact: true }).click();
        await chapter.getByRole('button', { name: 'বিষয় যোগ করুন', exact: true }).click();
        const topics = chapter.locator('fieldset.studio-row--topic');
        const topic1 = topics.nth(0);
        const topic2 = topics.nth(1);
        await topic1.locator('input[name="topic_title_bn"]').fill(TOPIC_1);
        await topic1.locator('input[name="topic_page_start"]').fill('২৬');
        await topic1.locator('input[name="topic_page_end"]').fill('২৯');
        await topic1.getByRole('button', { name: 'প্রশ্ন যোগ করুন' }).click();
        await topic1.locator('input[name="exercise_page"]').fill('২৮');
        await topic1.locator('input[name="exercise_label"]').fill('৩');
        await topic2.locator('input[name="topic_title_bn"]').fill(TOPIC_2);
        await topic2.locator('input[name="topic_page_start"]').fill('৩০');
        await topic2.locator('input[name="topic_page_end"]').fill('৩৫');

        await addConcept(page, CONCEPTS.timesTables.key, CONCEPTS.timesTables.name, 'foundation', '২');
        await addConcept(page, CONCEPTS.multiplication.key, CONCEPTS.multiplication.name, 'taught');
        await addConcept(page, CONCEPTS.division.key, CONCEPTS.division.name, 'taught');
        await linkConcept(topic1, CONCEPTS.multiplication.name, 'নতুন শেখায়');
        await linkConcept(topic2, CONCEPTS.division.name, 'নতুন শেখায়');
        await addPrerequisite(page, CONCEPTS.division.name, CONCEPTS.multiplication.name);
        await addPrerequisite(page, CONCEPTS.multiplication.name, CONCEPTS.timesTables.name);

        // Transitions act on the saved document only.
        await expect(page.getByText('সংরক্ষণ না করা পরিবর্তন আছে।')).toBeVisible();
        await expect(workflow(page).locator('button[data-action="submit"]')).toBeDisabled();
        await expect(workflow(page)).toContainText('জমা দেওয়ার আগে পরিবর্তনগুলো সংরক্ষণ করুন।');
        await expectAccessible(page);

        await saveCurriculum(page);
        await expectCurriculumSaved(page);
        await expect(chapters(page)).toHaveCount(1);
        await expect(topics).toHaveCount(2);
        await expect(conceptRows(page)).toHaveCount(3);
        await expect(prerequisiteRows(page)).toHaveCount(2);
        // Page numbers typed in Bengali digits are kept as numbers.
        await expect(topic1.locator('input[name="exercise_page"]')).toHaveValue(/^(28|২৮)$/);
        await expect(page.getByTestId('problem-list')).toHaveCount(0);
        await expect(workflow(page).locator('button[data-action="submit"]')).toBeEnabled();
        await expectAccessible(page);
        await shot(
            page,
            'curriculum-outline-editor',
            'Curriculum editor: chapter 4, two topics, an exercise, three concepts and two prerequisites',
            AUTHOR_ROLE,
        );

        // A cycle is refused and named with the concept names.
        await addPrerequisite(page, CONCEPTS.timesTables.name, CONCEPTS.division.name);
        await saveCurriculum(page);
        const cycle = page.getByTestId('prerequisite-cycle');
        await expect(cycle).toContainText('পূর্বশর্তে চক্র');
        await expect(cycle).toContainText(CONCEPTS.division.name);
        await expect(cycle).toContainText(CONCEPTS.timesTables.name);
        await expect(
            page.getByText('পূর্বশর্তগুলো একটি চক্র তৈরি করেছে; কোনো ধারণা নিজের পূর্বশর্ত হতে পারে না।'),
        ).toBeVisible();
        await expectAccessible(page);
        await expectUsablePrerequisitesOnPhone(page);
        await expectFocusClearsSaveBar(page, conceptRows(page).last().locator('textarea').last());
        await shot(page, 'curriculum-prerequisite-cycle', 'A prerequisite cycle is refused at save', AUTHOR_ROLE);

        await page
            .getByRole('button', {
                name: `“${CONCEPTS.timesTables.name}”-এর পূর্বশর্ত “${CONCEPTS.division.name}” সরিয়ে দিন`,
            })
            .click();
        await saveCurriculum(page);
        await expectCurriculumSaved(page);
        await expect(prerequisiteRows(page)).toHaveCount(2);

        // Without a Bangla title for topic 2 the version cannot be submitted.
        await topic2.locator('input[name="topic_title_bn"]').fill('');
        await saveCurriculum(page);
        await expectCurriculumSaved(page);
        await submitForReview(page);
        await expect(page.getByText('জমা দেওয়ার আগে তালিকার সমস্যাগুলো ঠিক করুন।')).toBeVisible();
        const problems = page.getByTestId('problem-list');
        await expect(problems).toContainText('জমা দেওয়ার আগে ১টি সমস্যা ঠিক করুন');
        await expect(problems).toContainText('বিষয়ের বাংলা শিরোনাম নেই।');
        // The problem also marks its field, like a field error: invalid, red and described by the problem.
        const missingTitle = topic2.locator('input[name="topic_title_bn"]');
        await expect(missingTitle).toHaveAttribute('aria-invalid', 'true');
        await expect(missingTitle).toHaveAccessibleDescription(/বিষয়ের বাংলা শিরোনাম নেই।/);
        await expect(missingTitle.locator('xpath=ancestor::div[contains(@class, "p-field")][1]')).toHaveClass(
            /is-invalid/,
        );
        await expect(topic2.locator('input[name="topic_title_en"]')).not.toHaveAttribute('aria-invalid', 'true');
        await expect(workflow(page)).toContainText('খসড়া');
        await expectAccessible(page);
        await shot(page, 'curriculum-submit-problems', 'Submit refused: topic 2 has no Bangla title', AUTHOR_ROLE);

        await topic2.locator('input[name="topic_title_bn"]').fill(TOPIC_2);
        await saveCurriculum(page);
        await expectCurriculumSaved(page);
        await expect(page.getByTestId('problem-list')).toHaveCount(0);
        await expect(topic2.locator('input[name="topic_title_bn"]')).not.toHaveAttribute('aria-invalid', 'true');
        await submitForReview(page);
        await expect(page.getByText('সংস্করণটি পর্যালোচনার জন্য জমা দেওয়া হয়েছে।')).toBeVisible();
        await expect(workflow(page)).toContainText('পর্যালোচনায়');
        await expect(workflow(page)).toContainText(
            'এই সংস্করণটি আপনার লেখা, তাই অন্য একজন পর্যালোচক এটি পর্যালোচনা ও প্রকাশ করবেন।',
        );
        await expect(workflow(page).locator('button[data-action="publish"]')).toHaveCount(0);
        await expect(page.getByTestId('curriculum-editor')).toHaveCount(0);
        await expect(page.getByText(TOPIC_1, { exact: true }).first()).toBeVisible();
        await expectAccessible(page);
        await shot(page, 'curriculum-in-review-author', 'The author’s version in review (read-only)', AUTHOR_ROLE);
    });

    test('the reviewer requests changes, the author fixes them and the reviewer publishes', async ({ page }) => {
        await staffSignIn(page, REVIEWER_EMAIL, FIXTURE_PASSWORD);
        await page.getByRole('link', { name: 'পাঠ্যক্রম ও পাঠের প্যানেল' }).click();
        // /admin opens a reviewer's queue first.
        await expect(page).toHaveURL(/\/admin\/review$/);
        await expect(heading(page)).toHaveText('পর্যালোচনার তালিকা');
        await expect(page.getByRole('link', { name: 'পর্যালোচনার তালিকা', exact: true })).toBeVisible();
        const queued = page.getByTestId('review-curricula').getByRole('row').filter({ hasText: EDITION });
        await expect(queued).toContainText(OFFERING);
        await expect(queued).toContainText(STAFF_NAME);
        await expectAccessible(page);
        // A button-link in a table keeps the button's white label (not the table link colour).
        await expect(queued.getByRole('link', { name: `${OFFERING} পর্যালোচনা করুন` })).toHaveCSS(
            'color',
            'rgb(255, 255, 255)',
        );
        await shot(page, 'review-queue', 'Review queue: the submitted Class 3 Mathematics version', REVIEWER_ROLE);
        await expectRowActionReachableOnPhone(
            page,
            page.getByTestId('review-curricula').locator('.data-table-wrap'),
            queued.getByRole('link', { name: `${OFFERING} পর্যালোচনা করুন` }),
        );

        await queued.getByRole('link', { name: `${OFFERING} পর্যালোচনা করুন` }).click();
        await expect(page).toHaveURL(new RegExp(`${versionPath}$`));
        await expect(heading(page)).toHaveText(`${OFFERING}: সংস্করণ ${bn(versionNumber)}`);
        await expect(page.getByTestId('curriculum-editor')).toHaveCount(0);
        await expect(workflow(page).locator('button[data-action="submit"]')).toHaveCount(0);
        await expectAccessible(page);
        await transition(page, 'request_changes', 'পরিবর্তন চাইবেন?', 'পরিবর্তন চান', REVIEW_MESSAGE);
        await expect(page.getByText('পরিবর্তন চাওয়া হয়েছে; সংস্করণটি লেখকের কাছে ফিরে গেছে।')).toBeVisible();
        await expect(workflow(page)).toContainText('খসড়া');

        await apiSignIn(page, STAFF_EMAIL, STAFF_PASSWORD);
        await page.goto(versionPath);
        const message = page.getByTestId('review-message');
        await expect(message).toContainText('পর্যালোচক পরিবর্তন চেয়েছেন');
        await expect(message).toContainText(REVIEW_MESSAGE);
        await expect(page.getByTestId('curriculum-editor')).toBeVisible();
        await expectAccessible(page);
        await shot(
            page,
            'curriculum-changes-requested',
            'The author sees the reviewer’s requested changes',
            AUTHOR_ROLE,
        );

        await page.locator('input[name="page_count"]').fill('১২০');
        await saveCurriculum(page);
        await expectCurriculumSaved(page);
        await submitForReview(page);
        await expect(workflow(page)).toContainText('পর্যালোচনায়');

        await apiSignIn(page, REVIEWER_EMAIL, FIXTURE_PASSWORD);
        await page.goto(versionPath);
        const reviewed = await data(
            await call(page, 'GET', `/api/v1/admin/curriculum-versions/${versionPath.split('/').pop()}`),
        );
        await workflow(page).locator('button[data-action="publish"]').click();
        const publish = page.getByRole('dialog', { name: 'প্রকাশ করবেন?' });
        // The impact exists only when a version is already published (not on a clean database), and
        // its number depends on earlier runs' lessons: only its presence is checked here.
        await expect(publish.getByTestId('placement-impact')).toHaveCount(reviewed.placement_impact === null ? 0 : 1);
        await expectAccessible(page);
        await publish.getByRole('button', { name: 'প্রকাশ করুন', exact: true }).click();
        await expect(publish).toBeHidden();
        await expect(page.getByText('সংস্করণটি প্রকাশ করা হয়েছে।')).toBeVisible();
        await expect(workflow(page)).toContainText('প্রকাশিত');
        const history = page.getByRole('region', { name: 'ইতিহাস' });
        await expect(history).toContainText('প্রকাশিত');
        await expect(history).toContainText('পরিবর্তন চাওয়া হয়েছে');
        await expect(history).toContainText(REVIEW_MESSAGE);
        await expect(page.getByText(CHAPTER).first()).toBeVisible();
        await expectAccessible(page);
        await shot(page, 'curriculum-published', 'The published version with its history', REVIEWER_ROLE);

        const published = await data(
            await call(page, 'GET', `/api/v1/admin/curriculum-versions/${versionPath.split('/').pop()}`),
        );
        expect(published.status).toBe('published');
        expect(published.page_count).toBe(120);
        expect((await classThreeMaths(page)).curriculum.current_version.id).toBe(published.id);
    });

    test('the author-reviewer uploads an image and a recording to the private media library', async ({ page }) => {
        await staffSignIn(page, DUAL_EMAIL, FIXTURE_PASSWORD);
        await page.getByRole('link', { name: 'পাঠ্যক্রম ও পাঠের প্যানেল' }).click();
        await page.getByRole('link', { name: 'ছবি ও অডিও', exact: true }).click();
        await expect(heading(page)).toHaveText('ছবি ও অডিও');
        await expectAccessible(page);

        const upload = page.getByTestId('media-upload');
        const uploaded = async (name: string, mimeType: string, buffer: Buffer, label: string) => {
            await upload.locator('input[name="file"]').setInputFiles({ name, mimeType, buffer });
            await upload.locator('input[name="label"]').fill(label);
            const response = page.waitForResponse(
                (candidate) =>
                    candidate.url().endsWith('/api/v1/admin/media') && candidate.request().method() === 'POST',
            );
            await upload.getByRole('button', { name: 'আপলোড করুন', exact: true }).click();
            const answered = await response;
            expect(answered.status()).toBe(201);
            await expect(upload.getByText(`${label} আপলোড করা হয়েছে।`)).toBeVisible();

            return (await answered.json()).data;
        };

        const image = await uploaded('picture.png', 'image/png', pngImage(), IMAGE_LABEL);
        // Images are re-encoded as WebP; the size is kept.
        expect(image.width).toBe(64);
        expect(image.height).toBe(48);
        expect(image.mime_type).toBe('image/webp');
        const audio = await uploaded('narration.mp3', 'audio/mpeg', silentMp3(), AUDIO_LABEL);
        expect(audio.kind).toBe('audio');
        expect(audio.mime_type).toBe('audio/mpeg');

        const list = page.getByTestId('media-list');
        await expect(list.getByText(IMAGE_LABEL, { exact: true })).toBeVisible();
        await expect(list.getByText(AUDIO_LABEL, { exact: true })).toBeVisible();
        const preview = list.locator('li').filter({ hasText: IMAGE_LABEL }).locator('img');
        await expect.poll(() => preview.evaluate((element: HTMLImageElement) => element.naturalWidth)).toBe(64);
        await expectAccessible(page);
        // The file control speaks the interface language, not the browser's "Choose File / No file chosen".
        const fileControl = page.locator('.p-file');
        await expect(fileControl.locator('.p-file__button')).toHaveText('ফাইল বেছে নিন');
        await expect(fileControl.getByTestId('file-name')).toHaveText('কোনো ফাইল বেছে নেওয়া হয়নি');
        await expect(page.getByLabel('ফাইল', { exact: true })).toHaveAttribute('type', 'file');
        // File sizes read in Bangla: Bengali digits and a Bangla unit, never "KB".
        await expect(list.locator('li').filter({ hasText: IMAGE_LABEL })).toContainText(/[০-৯]+ কিলোবাইট/);
        await expect(list).not.toContainText(/\bKB\b|\bMB\b/);
        await shot(page, 'media-library', 'Media library: the uploaded image (WebP) and recording', DUAL_ROLE);
    });

    test('the author-reviewer writes a lesson in four ways of explaining and submits it', async ({ page }) => {
        test.setTimeout(240_000);
        await apiSignIn(page, DUAL_EMAIL, FIXTURE_PASSWORD);
        await page.goto('/admin/contents');
        await expect(heading(page)).toHaveText('পাঠ');
        await expectAccessible(page);
        await page.getByRole('link', { name: 'নতুন পাঠ', exact: true }).click();
        await expect(heading(page)).toHaveText('নতুন পাঠ');

        const form = page.getByTestId('new-lesson-form');
        await form.locator('select[name="level"]').selectOption({ label: CLASS_3 });
        await form.locator('select[name="subject"]').selectOption({ label: MATHS });
        const topicSelect = form.locator('select[name="curriculum_topic_id"]');
        await expect(topicSelect.locator('option', { hasText: TOPIC_1 })).toHaveCount(1);
        await selectContaining(topicSelect, TOPIC_1);
        await form.locator('select[name="curriculum_exercise_id"]').selectOption({ label: 'পৃষ্ঠা ২৮ · প্রশ্ন ৩' });
        await form.getByRole('checkbox', { name: new RegExp(CONCEPTS.multiplication.key) }).check();
        await form.locator('input[name="title.bn"]').fill(LESSON);
        await expectAccessible(page);
        await shot(page, 'lesson-new', 'New lesson: Class 3 Mathematics, topic 1, page 28 problem 3', DUAL_ROLE);

        await form.getByTestId('create-lesson').click();
        await expect(page).toHaveURL(/\/admin\/content-versions\/[0-9a-z]{26}$/i);
        lessonVersionPath = new URL(page.url()).pathname;
        await expect(heading(page)).toHaveText(`${LESSON}: সংস্করণ ১`);
        await expect(page.getByTestId('lesson-editor')).toBeVisible();

        // Primary explanation: every block type.
        const heading0 = await addBlock(page, 'primary', 'heading');
        await field(page, `${heading0}.translations.bn.text`).fill('গুণ মানে বারবার যোগ');

        const paragraph = await addBlock(page, 'primary', 'paragraph');
        await field(page, `${paragraph}.translations.bn.spans.0.text`).fill('৩ কে ৪ বার যোগ করলে পাই ');
        await field(page, `${paragraph}.translations.bn.spans`)
            .getByRole('button', { name: 'একটি অংশ যোগ করুন' })
            .click();
        await field(page, `${paragraph}.translations.bn.spans.1.text`).fill('৩ × ৪ = ১২');
        await field(page, `${paragraph}.translations.bn.spans.1.strong`).check();

        const steps = await addBlock(page, 'primary', 'steps');
        await field(page, `${steps}.translations.bn.items.0`).fill('প্রথম সংখ্যাটি লিখি।');
        await field(page, `${steps}.translations.bn.items`).getByRole('button', { name: 'একটি ধাপ যোগ করুন' }).click();
        await field(page, `${steps}.translations.bn.items.1`).fill('যতবার গুণ, ততবার যোগ করি।');

        const example = await addBlock(page, 'primary', 'example');
        await field(page, `${example}.translations.bn.problem`).fill('২ × ৫ কত?');
        await field(page, `${example}.translations.bn.steps`)
            .getByRole('button', { name: 'একটি ধাপ যোগ করুন' })
            .click();
        await field(page, `${example}.translations.bn.steps.0`).fill('২ + ২ + ২ + ২ + ২ = ১০');
        await field(page, `${example}.translations.bn.answer`).fill('১০');

        const image = await addBlock(page, 'primary', 'image');
        await chooseMedia(page, page.locator(`button[data-path="${image}.image_media_id"]`), IMAGE_LABEL);
        await expect(field(page, image)).toContainText(IMAGE_LABEL);
        await field(page, `${image}.translations.bn.alt`).fill('চার সারিতে তিনটি করে রঙিন বর্গ');

        const audio = await addBlock(page, 'primary', 'audio');
        await chooseMedia(
            page,
            page.locator(`button[data-path="${audio}.translations.bn.audio_media_id"]`),
            AUDIO_LABEL,
        );
        await field(page, `${audio}.translations.bn.transcript`).fill('তিন চারে বারো। গুণ হলো বারবার যোগ।');

        const callout = await addBlock(page, 'primary', 'callout');
        await expect(field(page, `${callout}.settings.tone`)).toHaveValue('tip');
        await field(page, `${callout}.translations.bn.text`).fill('গুণের ক্রম বদলালেও গুণফল একই থাকে।');

        // The other ways of explaining.
        const tabs = page.getByRole('tablist', { name: 'ব্যাখ্যার ধরন' });
        await tabs.getByRole('tab', { name: 'আরও সহজ কথায়' }).click();
        const simple = await addBlock(page, 'simpler_words', 'paragraph');
        await field(page, `${simple}.translations.bn.spans.0.text`).fill('একই সংখ্যা বারবার যোগ করাকেই গুণ বলে।');

        await tabs.getByRole('tab', { name: 'ছবি এঁকে' }).click();
        const drawing = await addBlock(page, 'drawing', 'image');
        await chooseMedia(page, page.locator(`button[data-path="${drawing}.image_media_id"]`), IMAGE_LABEL);
        await expect(field(page, `${drawing}.settings.decorative`)).not.toBeChecked();
        await field(page, `${drawing}.translations.bn.alt`).fill('তিনটি করে বর্গের চারটি সারি');

        await tabs.getByRole('tab', { name: 'ছোট ছোট ধাপে' }).click();
        const small = await addBlock(page, 'small_steps', 'steps');
        await field(page, `${small}.translations.bn.items.0`).fill('৩ লিখি।');
        await field(page, `${small}.translations.bn.items`).getByRole('button', { name: 'একটি ধাপ যোগ করুন' }).click();
        await field(page, `${small}.translations.bn.items.1`).fill('আরও তিনবার ৩ যোগ করি।');
        await expectAccessible(page);

        await saveLesson(page);
        await expect(page.getByTestId('problem-list')).toHaveCount(0);
        await tabs.getByRole('tab', { name: 'মূল ব্যাখ্যা' }).click();
        await expect(variantPanel(page, 'primary').locator('fieldset.authoring-block')).toHaveCount(7);
        await expect(page.getByText('৭টি ব্লক')).toBeVisible();
        await expectAccessible(page);
        await expectFocusClearsSaveBar(
            page,
            variantPanel(page, 'primary')
                .locator('fieldset.authoring-block')
                .last()
                .locator('textarea:visible, input:visible, select:visible')
                .last(),
        );
        await atWidth(page, 1440, async () => {
            // The Bangla title has room for a whole title.
            const title = page.locator('[data-testid="lesson-editor"] input[name="title.bn"]');
            await expect(title).toHaveValue(LESSON);
            expect((await title.boundingBox())!.width, 'Bangla title width at 1440 px').toBeGreaterThanOrEqual(380);
            expect(await title.evaluate((input: HTMLInputElement) => input.scrollWidth <= input.clientWidth)).toBe(
                true,
            );
            // A step's remove button keeps its own width, like the other remove buttons.
            const removeStep = variantPanel(page, 'primary').locator('.authoring-list__row > .btn').first();
            const row = removeStep.locator('xpath=..');
            expect((await removeStep.boundingBox())!.width).toBeLessThan((await row.boundingBox())!.width / 2);
        });
        await shot(
            page,
            'lesson-editor-primary',
            'Lesson editor: the primary explanation with seven blocks',
            DUAL_ROLE,
        );

        await tabs.getByRole('tab', { name: 'ছবি এঁকে' }).click();
        await expect(tabs.getByRole('tab', { name: 'ছবি এঁকে' })).toHaveAttribute('aria-selected', 'true');
        await expect(variantPanel(page, 'drawing')).toContainText(IMAGE_LABEL);
        await expectAccessible(page);
        await shot(page, 'lesson-editor-drawing', 'Lesson editor: the drawing explanation', DUAL_ROLE);

        // English is all-or-nothing.
        await page.locator('[data-testid="lesson-editor"] input[name="title.en"]').fill('Multiplication test lesson');
        await saveLesson(page);
        await submitForReview(page);
        await expect(page.getByText('জমা দেওয়ার আগে তালিকার সমস্যাগুলো ঠিক করুন।')).toBeVisible();
        await expect(page.getByTestId('problem-list')).toContainText(
            'ইংরেজি লেখা অসম্পূর্ণ: ইংরেজি দিলে প্রতিটি দরকারি লেখার ইংরেজি দিতে হবে।',
        );
        await expectAccessible(page);
        await shot(page, 'lesson-submit-problems', 'Submit refused: the English text is incomplete', DUAL_ROLE);

        await page.locator('[data-testid="lesson-editor"] input[name="title.en"]').fill('');
        await saveLesson(page);
        await expect(page.getByTestId('problem-list')).toHaveCount(0);
        await submitForReview(page);
        await expect(page.getByText('পাঠটি পর্যালোচনার জন্য জমা দেওয়া হয়েছে।')).toBeVisible();
        await expect(workflow(page)).toContainText('পর্যালোচনায়');
        // Four eyes: the author, although a reviewer, cannot review their own lesson.
        await expect(workflow(page)).toContainText(
            'এই সংস্করণটি আপনার লেখা, তাই অন্য একজন পর্যালোচক এটি পর্যালোচনা ও প্রকাশ করবেন।',
        );
        await expect(workflow(page).locator('button[data-action="publish"]')).toHaveCount(0);
        await expect(workflow(page).locator('button[data-action="request_changes"]')).toHaveCount(0);
        await expect(page.getByTestId('lesson-summary')).toContainText('৭টি ব্লক');
        await expectAccessible(page);
        await shot(page, 'lesson-in-review-own', 'Own lesson in review: no review actions (four eyes)', DUAL_ROLE);

        await page.goto('/admin/review');
        const own = page.getByTestId('review-lessons').getByRole('row').filter({ hasText: LESSON });
        await expect(own).toContainText('আপনার লেখা: অন্য একজন পর্যালোচক এটি পর্যালোচনা করবেন');
        await expect(own.getByRole('link')).toHaveCount(0);

        const version = await data(
            await call(page, 'GET', `/api/v1/admin/content-versions/${lessonVersionPath.split('/').pop()}`),
        );
        contentId = version.content_id;
        const refused = await call(page, 'POST', `/api/v1/admin/content-versions/${version.id}/publish`, {
            version: version.version,
        });
        expect(refused.status()).toBe(403);
        expect((await refused.json()).code).toBe('content_version.self_review_forbidden');
    });

    test('the reviewer previews every way of explaining and publishes the lesson', async ({ page }) => {
        await apiSignIn(page, REVIEWER_EMAIL, FIXTURE_PASSWORD);
        await page.goto('/admin/review');
        await page
            .getByTestId('review-lessons')
            .getByRole('link', { name: `${LESSON} পর্যালোচনা করুন` })
            .click();
        await expect(page).toHaveURL(new RegExp(`${lessonVersionPath}$`));
        await expect(page.getByTestId('lesson-editor')).toHaveCount(0);
        await expectAccessible(page);

        await page.getByTestId('preview-link').click();
        await expect(heading(page)).toHaveText(`প্রিভিউ: ${LESSON}`);
        const tabs = page.getByRole('tablist', { name: 'ব্যাখ্যার ধরন' });
        await expect(tabs.getByRole('tab')).toHaveText(['মূল ব্যাখ্যা', 'আরও সহজ কথায়', 'ছবি এঁকে', 'ছোট ছোট ধাপে']);
        const article = page.locator('article.lesson-article');
        await expect(article.getByRole('heading', { level: 2 })).toHaveText(LESSON);
        await expect(article.locator('strong', { hasText: '৩ × ৪ = ১২' })).toBeVisible();
        await expect(article).toContainText('পৃষ্ঠা ২৮ · প্রশ্ন ৩');
        await tabs.getByRole('tab', { name: 'আরও সহজ কথায়' }).click();
        await expect(page.getByText('একই সংখ্যা বারবার যোগ করাকেই গুণ বলে।')).toBeVisible();
        await tabs.getByRole('tab', { name: 'মূল ব্যাখ্যা' }).click();
        // The language choice sits inside its card's padding, like every other card.
        const localeGroup = page.getByTestId('preview-locale');
        const localeCard = await localeGroup.locator('xpath=..').boundingBox();
        const localeLegend = await localeGroup.locator('legend').boundingBox();
        const firstRadio = await localeGroup.getByRole('radio').first().boundingBox();
        expect(localeLegend!.y - localeCard!.y).toBeGreaterThanOrEqual(16);
        expect(localeLegend!.x - localeCard!.x).toBeGreaterThanOrEqual(16);
        expect(firstRadio!.x - localeCard!.x).toBeGreaterThanOrEqual(16);
        await expectAccessible(page);
        await shot(page, 'lesson-preview', 'Lesson preview with the four ways of explaining', REVIEWER_ROLE);

        await page.getByRole('link', { name: 'সংস্করণে ফিরে যান' }).click();
        await transition(page, 'publish', 'প্রকাশ করবেন?', 'প্রকাশ করুন');
        await expect(page.getByText('পাঠটি প্রকাশ করা হয়েছে।')).toBeVisible();
        await expect(workflow(page)).toContainText('প্রকাশিত');
        await expect(workflow(page).locator('button[data-action="withdraw"]')).toBeVisible();
        await expectAccessible(page);
        await shot(page, 'lesson-published', 'The published lesson version', REVIEWER_ROLE);

        await page.goto(`/admin/curricula/${curriculumId}`);
        const coverage = page.getByTestId('coverage-table');
        await expect(coverage).toContainText(`সংস্করণ ${bn(versionNumber)} (${EDITION})`);
        const topicRow = coverage.getByRole('row').filter({ has: page.getByRole('rowheader', { name: TOPIC_1 }) });
        await expect(topicRow).toContainText(LESSON);
        await expect(topicRow).toContainText('প্রকাশিত');
        await expect(
            coverage.getByRole('row').filter({ has: page.getByRole('rowheader', { name: TOPIC_2 }) }),
        ).toContainText('কোনো পাঠ নেই');
        // The concept table lists only lessons made for a concept on its own (spec §5.9): the topic lesson
        // that teaches this concept is under its topic, and the column says so.
        await expect(page.getByTestId('coverage-concepts-note')).toBeVisible();
        const conceptTable = coverage.locator('table').nth(1);
        await expect(conceptTable.locator('thead th').nth(1)).toHaveText('এই ধারণার জন্য আলাদা পাঠ');
        await expect(
            conceptTable
                .getByRole('row')
                .filter({ has: page.getByRole('rowheader', { name: CONCEPTS.multiplication.name }) }),
        ).toContainText('আলাদা পাঠ নেই');
        await expectAccessible(page);
        await shot(page, 'curriculum-coverage', 'Curriculum coverage: the lesson under topic 1', REVIEWER_ROLE);
    });

    test('the Institute Admin finds the lesson in the library, by page, with private media', async ({ page }) => {
        await staffSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        await page.getByRole('link', { name: `${INSTITUTE} — প্রতিষ্ঠানের প্যানেল` }).click();
        await page.getByRole('link', { name: 'পাঠের লাইব্রেরি', exact: true }).click();
        await expect(page).toHaveURL(new RegExp(`/institute/${instituteId}/library$`));
        await expect(heading(page)).toHaveText('পাঠের লাইব্রেরি');
        const row = page.getByRole('row').filter({ hasText: CLASS_3 }).filter({ hasText: MATHS });
        await expect(row).toContainText(TEXTBOOK);
        await expect(row).toContainText(`সংস্করণ: ${EDITION}`);
        await expect(row).toContainText('১টি পাঠ');
        await expectAccessible(page);
        await shot(page, 'library-subjects', 'Lesson library: the class subjects of the institute', INSTITUTE_ROLE);

        await row.getByRole('link', { name: MATHS, exact: true }).click();
        await expect(heading(page)).toHaveText(OFFERING);
        classSubjectPath = new URL(page.url()).pathname;
        await expect(page.getByRole('heading', { level: 2, name: `অধ্যায় ৪: ${CHAPTER}` })).toBeVisible();
        const topic1 = topicSection(page, TOPIC_1);
        await expect(topic1).toContainText('পৃষ্ঠা ২৬–২৯');
        await expect(topic1.getByRole('link', { name: LESSON })).toBeVisible();
        await expect(topicSection(page, TOPIC_2)).toContainText('এখানে এখনো কোনো প্রকাশিত পাঠ নেই।');
        await expectAccessible(page);
        await expectPageSearchLayout(page);
        await shot(page, 'library-curriculum', 'Class 3 Mathematics: chapter, topics and the lesson', INSTITUTE_ROLE);

        await page.getByTestId('page-search').locator('input[name="textbook_page"]').fill('২৮');
        await page.getByRole('button', { name: 'পৃষ্ঠা খুঁজুন' }).click();
        await expect(page).toHaveURL(/textbook_page=28$/);
        await expect(page.getByText('পৃষ্ঠা ২৮-এর বিষয়, প্রশ্ন ও পাঠ দেখানো হচ্ছে।')).toBeVisible();
        await expect(topicSection(page, TOPIC_1).getByRole('link', { name: LESSON })).toBeVisible();
        await expect(topicSection(page, TOPIC_2)).toHaveCount(0);
        await expectAccessible(page);
        await expectPageSearchLayout(page);
        await shot(page, 'library-page-28', 'Textbook page search: page 28', INSTITUTE_ROLE);

        await topicSection(page, TOPIC_1).getByRole('link', { name: LESSON }).click();
        await expect(heading(page)).toHaveText('পাঠ');
        const article = page.locator('article.lesson-article');
        await expect(article.getByRole('heading', { level: 2 })).toHaveText(LESSON);
        await expect(article).toContainText(TEXTBOOK);
        await expect(article).toContainText('পৃষ্ঠা ২৮ · প্রশ্ন ৩');
        await expect(article.locator('.lesson-chip', { hasText: CONCEPTS.multiplication.name })).toBeVisible();
        // Bangla steps are numbered with Bengali digits; the same list in English keeps 1. 2. 3.
        const steps = article.locator('.lesson-panel:not([hidden]) ol.lesson-steps').first();
        await expect(steps).toHaveCSS('list-style-type', 'bengali');
        await article.evaluate((element) => element.setAttribute('lang', 'en'));
        await expect(steps).toHaveCSS('list-style-type', 'decimal');
        await article.evaluate((element) => element.setAttribute('lang', 'bn'));
        const image = page.locator('.lesson-panel:not([hidden]) img.lesson-figure__image');
        await expect(image).toHaveAttribute('alt', 'চার সারিতে তিনটি করে রঙিন বর্গ');
        await image.scrollIntoViewIfNeeded();
        await expect.poll(() => image.evaluate((element: HTMLImageElement) => element.naturalWidth)).toBeGreaterThan(0);

        // The recording streams from the private library with a byte range and private caching.
        const source = (await page.locator('audio.lesson-audio__player').getAttribute('src')) ?? '';
        expect(source).toContain(`/api/v1/institutes/${instituteId}/content-library/`);
        const whole = await call(page, 'GET', source);
        expect(whole.status()).toBe(200);
        expect(whole.headers()['content-type']).toContain('audio/mpeg');
        const partial = await rangeGet(page, source, 'bytes=0-99');
        expect(partial.status()).toBe(206);
        expect((await partial.body()).length).toBe(100);
        const headers = partial.headers();
        expect(headers['cache-control']).toContain('private');
        expect(headers['cache-control']).toContain('no-cache');
        expect(headers.etag).toBeTruthy();
        expect(headers['x-content-type-options']).toBe('nosniff');
        await page.getByText('অডিওর লিখিত রূপ দেখুন').click();
        await expect(page.getByText('তিন চারে বারো। গুণ হলো বারবার যোগ।')).toBeVisible();
        await expectAccessible(page);
        await shot(page, 'library-lesson-primary', 'Library lesson: the primary explanation', INSTITUTE_ROLE);

        const tabs = page.getByRole('tablist', { name: 'ব্যাখ্যার ধরন' });
        await tabs.getByRole('tab', { name: 'ছবি এঁকে' }).click();
        const drawing = page.locator('.lesson-panel:not([hidden]) img.lesson-figure__image');
        await expect(drawing).toHaveAttribute('alt', 'তিনটি করে বর্গের চারটি সারি');
        await expectAccessible(page);
        await shot(page, 'library-lesson-drawing', 'Library lesson: the drawing explanation', INSTITUTE_ROLE);

        const previous = page.viewportSize();
        await page.setViewportSize({ width: 375, height: 812 });
        await tabs.getByRole('tab', { name: 'মূল ব্যাখ্যা' }).click();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375);
        if (previous !== null) {
            await page.setViewportSize(previous);
        }
    });

    test('instructor A reads the lesson from their class; instructor B cannot open that class', async ({ page }) => {
        await staffSignIn(page, INSTRUCTOR_A_PHONE, INSTRUCTOR_PASSWORD);
        await page.getByRole('link', { name: `${INSTITUTE} — শিক্ষক প্যানেল` }).click();
        await page.getByRole('link', { name: 'আমার ক্লাস', exact: true }).click();
        await expect(heading(page)).toHaveText('আমার ক্লাস');
        await page.getByRole('link', { name: `${MATHS}, শাখা ক-এর পাঠ্যক্রম` }).click();
        await expect(page).toHaveURL(new RegExp(`/instructor/${instituteId}/classes/${assignmentId}/curriculum$`));
        await expect(heading(page)).toHaveText(`${OFFERING}, শাখা ক`);
        await expect(topicSection(page, TOPIC_1).getByRole('link', { name: LESSON })).toBeVisible();
        await expectAccessible(page);
        await shot(
            page,
            'instructor-curriculum',
            'Instructor: the curriculum of Class 3 ক, Mathematics',
            INSTRUCTOR_ROLE,
        );

        await topicSection(page, TOPIC_1).getByRole('link', { name: LESSON }).click();
        await expect(page.locator('article.lesson-article').getByRole('heading', { level: 2 })).toHaveText(LESSON);
        await expect(page.getByRole('link', { name: 'পাঠ্যক্রমে ফিরুন' })).toBeVisible();
        await expectAccessible(page);
        await shot(page, 'instructor-lesson', 'Instructor: the lesson from their own class', INSTRUCTOR_ROLE);

        await apiSignIn(page, INSTRUCTOR_B_PHONE, INSTRUCTOR_PASSWORD);
        const denied = await call(
            page,
            'GET',
            `/api/v1/institutes/${instituteId}/my-classes/${assignmentId}/curriculum`,
        );
        expect(denied.status()).toBe(404);
    });

    test('the lesson reads well in the dark theme', async ({ page }) => {
        await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        await page.emulateMedia({ colorScheme: 'dark', reducedMotion: 'reduce' });
        await page.goto(`${classSubjectPath}/lessons/${contentId}`);
        await expect(page.locator('article.lesson-article').getByRole('heading', { level: 2 })).toHaveText(LESSON);
        expect(await page.evaluate(() => window.matchMedia('(prefers-color-scheme: dark)').matches)).toBe(true);
        // Native controls (the audio player) follow the dark theme.
        await expect(page.locator('article.lesson-article audio').first()).toHaveCSS('color-scheme', 'dark');
        // The concept chip keeps a visible fill in the dark theme.
        const chip = page.locator('article.lesson-article .lesson-chip').first();
        const chipFill = await chip.evaluate((element) => getComputedStyle(element).backgroundColor);
        const cardFill = await page
            .locator('article.lesson-article')
            .evaluate((element) => getComputedStyle(element).backgroundColor);
        expect(chipFill).toBe('rgb(35, 35, 54)');
        expect(chipFill).not.toBe(cardFill);
        await expectAccessible(page);
        await shot(page, 'library-lesson-dark', 'Library lesson in the dark theme', INSTITUTE_ROLE);
    });

    test('a new curriculum version outdates the lesson, which keeps its place by lineage', async ({ page }) => {
        test.setTimeout(180_000);
        await apiSignIn(page, STAFF_EMAIL, STAFF_PASSWORD);
        await page.goto(`/admin/curricula/${curriculumId}`);
        await page.getByRole('button', { name: 'নতুন সংস্করণ', exact: true }).click();
        const create = page.getByRole('dialog', { name: 'নতুন সংস্করণ' });
        await expect(create.locator('input[name="textbook_title_bn"]')).toHaveValue(TEXTBOOK);
        await create.locator('input[name="textbook_edition"]').fill(EDITION_NEXT);
        await create.getByRole('button', { name: 'নতুন সংস্করণ', exact: true }).click();
        await expect(page).toHaveURL(/\/admin\/curriculum-versions\/[0-9a-z]{26}$/i);
        const nextPath = new URL(page.url()).pathname;
        const next = await data(
            await call(page, 'GET', `/api/v1/admin/curriculum-versions/${nextPath.split('/').pop()}`),
        );
        expect(next.version_number).toBe(versionNumber + 1);
        await expect(heading(page)).toHaveText(`${OFFERING}: সংস্করণ ${bn(next.version_number)}`);

        // The copy keeps the outline; topic 1 now starts on page 27.
        const topic1 = chapters(page).first().locator('fieldset.studio-row--topic').first();
        await expect(topic1.locator('input[name="topic_title_bn"]')).toHaveValue(TOPIC_1);
        await topic1.locator('input[name="topic_page_start"]').fill('২৭');
        await saveCurriculum(page);
        await expectCurriculumSaved(page);
        await submitForReview(page);
        await expect(workflow(page)).toContainText('পর্যালোচনায়');

        await apiSignIn(page, REVIEWER_EMAIL, FIXTURE_PASSWORD);
        await page.goto(nextPath);
        await workflow(page).locator('button[data-action="publish"]').click();
        const publish = page.getByRole('dialog', { name: 'প্রকাশ করবেন?' });
        // Every topic keeps its lineage, so no published lesson loses its place.
        await expect(publish.getByTestId('placement-impact')).toHaveText(
            'এই সংস্করণ প্রকাশ করলে কোনো প্রকাশিত পাঠ তার জায়গা হারাবে না।',
        );
        await publish.getByRole('button', { name: 'প্রকাশ করুন', exact: true }).click();
        await expect(publish).toBeHidden();
        await expect(page.getByText('সংস্করণটি প্রকাশ করা হয়েছে।')).toBeVisible();

        await page.goto('/admin/contents');
        await page.locator('input[name="q"]').fill(LESSON);
        await page.getByRole('button', { name: 'খুঁজুন', exact: true }).click();
        const row = page.getByTestId('contents-table').getByRole('row').filter({ hasText: LESSON });
        await expect(row).toHaveCount(1);
        await expect(row.getByTestId('outdated')).toHaveText('পাঠ্যক্রমের পুরনো সংস্করণের জন্য লেখা');
        await expect(row).toContainText(TOPIC_1);
        await expectAccessible(page);
        await shot(
            page,
            'contents-outdated-after-v2',
            'Lessons: the lesson is outdated after the next curriculum version',
            REVIEWER_ROLE,
        );

        await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        await page.goto(classSubjectPath);
        await expect(page.getByText(`সংস্করণ: ${EDITION_NEXT}`)).toBeVisible();
        const placed = topicSection(page, TOPIC_1);
        await expect(placed).toContainText('পৃষ্ঠা ২৭–২৯');
        await expect(placed.getByRole('link', { name: LESSON })).toBeVisible();
    });

    test('a paused lesson library sends the Institute Admin to the account page with the feature named', async ({
        page,
    }) => {
        await apiSignIn(page, ADMIN_EMAIL, FIXTURE_PASSWORD);
        const featuresPath = `/api/v1/admin/institutes/${instituteId}/features`;
        // Phase 4's `learning` and Phase 5's `class_insights` and `assessments` start off (D-156, spec §4.1); the
        // page names a paused feature only when it is the one feature off, so those are turned on first.
        for (const key of ['learning', 'class_insights', 'assessments']) {
            const feature = (await data(await call(page, 'GET', featuresPath))).find(
                (entry: { key: string }) => entry.key === key,
            );

            if (feature !== undefined && !feature.enabled) {
                await data(
                    await call(page, 'PUT', `${featuresPath}/${key}`, {
                        enabled: true,
                        version: feature.version,
                        reason: 'ই-টু-ই পরীক্ষার জন্য চালু করা হলো',
                    }),
                );
            }
        }

        const library = (await data(await call(page, 'GET', featuresPath))).find(
            (feature: { key: string }) => feature.key === 'content_library',
        );
        expect(library.enabled).toBe(true);
        const paused = (
            await data(
                await call(page, 'PUT', `${featuresPath}/content_library`, {
                    enabled: false,
                    version: library.version,
                    reason: 'ই-টু-ই পরীক্ষার জন্য লাইব্রেরি সাময়িক বন্ধ',
                }),
            )
        ).find((feature: { key: string }) => feature.key === 'content_library');
        expect(paused.enabled).toBe(false);

        try {
            await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
            const refused = await call(page, 'GET', `/api/v1/institutes/${instituteId}/content-library`);
            expect(refused.status()).toBe(403);
            expect((await refused.json()).code).toBe('institute.feature_disabled');

            await page.goto(`/institute/${instituteId}/library`);
            await expect(page).toHaveURL(/\/account$/);
            await expect(
                page.getByText('এই প্রতিষ্ঠানে “পাঠের লাইব্রেরি” এখন বন্ধ, তাই পাতাটি আপাতত স্থগিত।'),
            ).toBeVisible();
            await expectAccessible(page);
            await shot(page, 'library-feature-paused', 'The lesson library paused for the institute', INSTITUTE_ROLE);
        } finally {
            await apiSignIn(page, ADMIN_EMAIL, FIXTURE_PASSWORD);
            await data(
                await call(page, 'PUT', `${featuresPath}/content_library`, {
                    enabled: true,
                    version: paused.version,
                }),
            );
        }

        await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        expect((await call(page, 'GET', `/api/v1/institutes/${instituteId}/content-library`)).status()).toBe(200);
    });

    test('a withdrawn lesson leaves the library at once', async ({ page }) => {
        await apiSignIn(page, REVIEWER_EMAIL, FIXTURE_PASSWORD);
        await page.goto(lessonVersionPath);
        await transition(page, 'withdraw', 'প্রত্যাহার করবেন?', 'প্রত্যাহার করুন', WITHDRAW_REASON);
        await expect(page.getByText('পাঠটি সব লাইব্রেরি থেকে প্রত্যাহার করা হয়েছে।')).toBeVisible();
        await expect(page.getByTestId('review-message')).toContainText(WITHDRAW_REASON);

        await apiSignIn(page, HEAD_PHONE, HEAD_PASSWORD);
        await page.goto(classSubjectPath);
        const topic1 = topicSection(page, TOPIC_1);
        await expect(topic1).toContainText('এখানে এখনো কোনো প্রকাশিত পাঠ নেই।');
        await expect(page.getByRole('link', { name: LESSON })).toHaveCount(0);
        expect(
            (
                await call(
                    page,
                    'GET',
                    `/api/v1/institutes/${instituteId}/content-library/class-subjects/${classSubjectPath.split('/').pop()}/lessons/${contentId}`,
                )
            ).status(),
        ).toBe(404);
        await expectAccessible(page);
        await shot(page, 'library-after-withdraw', 'The library after the lesson was withdrawn', INSTITUTE_ROLE);
    });
});
