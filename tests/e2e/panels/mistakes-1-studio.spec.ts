import { expect, type Locator, type Page, test } from '@playwright/test';

import { adminPassword, call, runSuffix, staffSignIn, violations } from '../support/full-stack';
import { AUTHOR_EMAIL, bn, ok, rememberSession, REVIEWER_EMAIL, signIn, staffSession } from '../support/learning';
import {
    BANGLA,
    CLASS_3,
    createLinkedLesson,
    createPracticeSet,
    createQuestionSet,
    draftBanglaCurriculum,
    MISCONCEPTIONS,
    type P5Content,
    type P5Curriculum,
    P5_CONCEPTS,
    publishContent,
    submitAndPublishCurriculum,
} from '../support/mistakes';
import { expectStackedOnPhone, expectWordsWhole } from '../support/layout';
import { capture, overflowProblems, resetPhase, writeIndex } from '../support/screenshots';

/**
 * Full-stack Phase 5 (1 of 3) against vth_platform_test: the Studio side of
 * "remembers the mistake". A content author writes the misconception
 * catalogue of a new Class 3 Bangla edition in the curriculum editor (M1 and
 * M2 under concept B, M3 under C), a reviewer sees it read-only before
 * publishing, the author links a wrong option and a wrong number of a lesson
 * question to M1, the new-content page offers practice sets and question
 * sets, a practice set targets M1 and a question set holds the bank
 * questions without explanations; the reviewer previews the practice set
 * with its mistake chips and the catalogue counts the links. Screenshots
 * 01–08 (phase 5 starts here).
 */
const PHASE = 5;
const INDEX_TITLE = 'Phase 5 — Mistakes, practice, class checks and insights';
const RUN = runSuffix();
const PASSWORD = adminPassword();
const AUTHOR_ROLE = 'Content author';
const REVIEWER_ROLE = 'Content reviewer';

test.describe.configure({ mode: 'serial' });

let curriculum: P5Curriculum;
let lesson: P5Content;
let practice: P5Content;
let questionSet: P5Content;

async function shot(page: Page, name: string, title: string, role: string) {
    expect(await violations(page), `accessibility of "${name}"`).toEqual([]);
    await page.evaluate(() => window.scrollTo(0, 0));
    const measurements = await capture(page, { phase: PHASE, name, title, role });
    expect(overflowProblems(measurements), `horizontal overflow on "${name}"`).toEqual([]);
}

function editor(page: Page): Locator {
    return page.getByTestId('misconception-editor');
}

async function addMisconception(page: Page, letter: 'M1' | 'M2' | 'M3') {
    const entry = MISCONCEPTIONS[letter];
    const rows = editor(page).getByTestId('misconception-row');
    const before = await rows.count();
    await editor(page).locator('[data-action="add-misconception"]').click();
    await expect(rows).toHaveCount(before + 1);
    const row = rows.last();
    await row.locator('input[name="misconception_key"]').fill(curriculum.keys[letter]);
    await row.getByTestId('misconception-concept').selectOption({ label: P5_CONCEPTS[entry.concept] });
    await row.locator('input[name="misconception_title_bn"]').fill(entry.title);
    await row.locator('input[name="misconception_learner_title_bn"]').fill(entry.learner);
    await row.locator('textarea[name="misconception_teacher_tip_bn"]').fill(entry.teacherTip);
    await row.locator('textarea[name="misconception_guardian_tip_bn"]').fill(entry.guardianTip);
}

async function saveContentEditor(page: Page) {
    await page.getByTestId('lesson-editor').getByTestId('save-document').click();
    await expect(page.getByText('পাঠটি সংরক্ষণ করা হয়েছে।')).toBeVisible();
    await expect(page.getByText('সব পরিবর্তন সংরক্ষিত।')).toBeVisible();
}

test.afterAll(() => {
    writeIndex(PHASE, INDEX_TITLE);
});

test.beforeEach(async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
});

test.describe('Phase 5 mistakes, part 1: the misconception catalogue and linked content in the Studio (full stack)', () => {
    test('the author writes the misconception catalogue of a new Bangla edition and the reviewer sees it', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        resetPhase(PHASE);

        curriculum = await draftBanglaCurriculum(page, RUN, { misconceptions: false });
        expect(curriculum.misconceptions).toEqual({});

        // The content author signs in through the staff sign-in page.
        await staffSignIn(page, AUTHOR_EMAIL, PASSWORD);
        await rememberSession(page, AUTHOR_EMAIL);
        await page.goto(`/admin/curriculum-versions/${curriculum.versionId}`);
        await expect(page.getByTestId('curriculum-editor')).toBeVisible();
        await expect(editor(page).getByRole('heading', { level: 2 })).toHaveText('ভুলের ধরন');
        await expect(editor(page)).toContainText('এখনো কোনো ভুলের ধরন নেই।');

        await addMisconception(page, 'M1');
        await addMisconception(page, 'M2');
        await addMisconception(page, 'M3');
        const rows = editor(page).getByTestId('misconception-row');
        await expect(rows).toHaveCount(3);
        // The child-facing name carries the hint and every text its length counter.
        const learnerHint = rows.first().locator('[data-field="learner_title"]').first();
        await expect(learnerHint).toContainText('শিশুর জন্য নাম: যে দক্ষতা অনুশীলন করবে, শিশুকে কোনো তকমা নয়।');
        await expect(learnerHint).toContainText(`৮০টির মধ্যে ${bn(MISCONCEPTIONS.M1.learner.length)}টি অক্ষর।`);
        await expect(rows.first().locator('legend')).toHaveText(`${MISCONCEPTIONS.M1.title} (১/৩)`);

        await page.getByTestId('curriculum-editor').getByTestId('save-document').click();
        await expect(page.getByText('পাঠ্যক্রমটি সংরক্ষণ করা হয়েছে।')).toBeVisible();
        await expect(page.getByText('সব পরিবর্তন সংরক্ষিত।')).toBeVisible();

        const saved = await ok(await call(page, 'GET', `/api/v1/admin/curriculum-versions/${curriculum.versionId}`));
        expect(
            (saved.misconceptions as { key: string; concept: string; position: number }[]).map((row) => [
                row.key,
                row.concept,
                row.position,
            ]),
        ).toEqual([
            [curriculum.keys.M1, curriculum.keys.B, 1],
            [curriculum.keys.M2, curriculum.keys.B, 2],
            [curriculum.keys.M3, curriculum.keys.C, 3],
        ]);
        expect(saved.misconceptions[0].learner_title).toEqual({ bn: MISCONCEPTIONS.M1.learner, en: null });
        expect(saved.misconceptions[2].guardian_tip).toEqual({ bn: MISCONCEPTIONS.M3.guardianTip, en: null });
        expect(
            (saved.problems as { code: string }[]).filter((problem) => problem.code.startsWith('misconception')),
        ).toEqual([]);

        // Back at the top with the three rows saved: the catalogue editor (capture 01).
        await page.reload();
        await expect(rows).toHaveCount(3);
        await expect(rows.nth(1).getByTestId('misconception-concept').locator('option:checked')).toHaveText(
            P5_CONCEPTS.B,
        );
        await expect(rows.nth(2).getByTestId('misconception-concept').locator('option:checked')).toHaveText(
            P5_CONCEPTS.C,
        );
        await shot(
            page,
            'studio-misconception-editor',
            'Curriculum draft: the misconception catalogue (M1, M2 under B; M3 under C)',
            AUTHOR_ROLE,
        );

        curriculum = await submitAndPublishCurriculum(page, curriculum, {
            beforePublish: async () => {
                await staffSignIn(page, REVIEWER_EMAIL, PASSWORD);
                await rememberSession(page, REVIEWER_EMAIL);
                await page.goto(`/admin/curriculum-versions/${curriculum.versionId}`);
                const view = page.getByTestId('misconception-view');
                await expect(view).toBeVisible();
                // The reviewer reads the catalogue; nothing is editable.
                await expect(page.getByTestId('misconception-editor')).toHaveCount(0);
                const items = view.getByTestId('misconception-view-row');
                await expect(items).toHaveCount(3);
                await expect(items.first()).toContainText(MISCONCEPTIONS.M1.title);
                await expect(items.first()).toContainText(MISCONCEPTIONS.M1.learner);
                await expect(items.first()).toContainText(MISCONCEPTIONS.M1.guardianTip);
                await expect(items.nth(2)).toContainText(P5_CONCEPTS.C);
                await shot(
                    page,
                    'studio-misconception-review',
                    'The catalogue read-only in the version under review',
                    REVIEWER_ROLE,
                );
            },
        });
        expect(Object.keys(curriculum.misconceptions).sort()).toEqual(['M1', 'M2', 'M3']);
    });

    test('the author links a wrong option and a wrong number of a lesson question to M1', async ({ page }) => {
        test.setTimeout(180_000);
        lesson = await createLinkedLesson(page, curriculum, RUN, { links: false, publish: false });
        await staffSession(page, AUTHOR_EMAIL, PASSWORD);
        await page.goto(`/admin/content-versions/${lesson.versionId}`);
        await expect(page.getByTestId('lesson-editor')).toBeVisible();

        const choice = page.locator('[data-path="check_questions.0"]');
        const links = choice.getByTestId('misconception-links');
        await expect(links).toContainText('শুধু ভুল উত্তরের পাশে ভুল ধারণা বেছে নেওয়া যায়; সঠিক উত্তরে নয়।');
        // Only the two wrong options have a select, "None" by default; the question's concept comes first.
        const selects = links.getByTestId('misconception-select');
        await expect(selects).toHaveCount(2);
        await expect(selects.first()).toHaveValue('');
        await expect(selects.first().locator('option')).toHaveText([
            'কোনোটি নয়',
            MISCONCEPTIONS.M1.title,
            MISCONCEPTIONS.M2.title,
            MISCONCEPTIONS.M3.title,
        ]);
        await expect(links.getByTestId('misconception-option-link').first()).toHaveAttribute('data-position', '2');
        await selects.first().selectOption({ label: MISCONCEPTIONS.M1.title });

        const number = page.locator('[data-path="check_questions.1.wrong_numbers"]');
        await expect(number.getByTestId('wrong-number-row')).toHaveCount(0);
        await number.locator('[data-action="add-wrong-number"]').click();
        const row = number.getByTestId('wrong-number-row').first();
        await row.getByRole('textbox').fill('৪');
        await row.getByTestId('wrong-number-select').selectOption({ label: MISCONCEPTIONS.M1.title });
        await saveContentEditor(page);

        const saved = await ok(await call(page, 'GET', `/api/v1/admin/content-versions/${lesson.versionId}`));
        const [q1, q2, q3] = saved.check_questions as {
            options: { learning_misconception_id: string | null; is_correct: boolean }[];
            wrong_numbers: { value: number; learning_misconception_id: string }[];
        }[];
        expect(q1!.options.map((option) => option.learning_misconception_id)).toEqual([
            null,
            curriculum.misconceptions.M1,
            null,
        ]);
        expect(q2!.wrong_numbers).toEqual([{ value: 4, learning_misconception_id: curriculum.misconceptions.M1 }]);
        expect(q3!.options.every((option) => option.learning_misconception_id === null)).toBe(true);
        expect((saved.available_misconceptions as unknown[]).length).toBe(3);

        await page.reload();
        await expect(selects.first()).toHaveValue(curriculum.misconceptions.M1!);
        await expect(row.getByRole('textbox')).toHaveValue(/^(৪|4)$/);
        await choice.scrollIntoViewIfNeeded();
        await shot(
            page,
            'studio-wrong-answer-links',
            'Lesson editor: W1 → M1 and the wrong number 4 → M1',
            AUTHOR_ROLE,
        );

        lesson.contentId = await publishContent(page, lesson.versionId);
    });

    test('the new-content page offers practice sets and question sets beside lessons and refreshers', async ({
        page,
    }) => {
        await staffSession(page, AUTHOR_EMAIL, PASSWORD);
        await page.goto('/admin/contents/new');
        const form = page.getByTestId('new-lesson-form');
        await form.locator('select[name="level"]').selectOption({ label: CLASS_3 });
        await form.locator('select[name="subject"]').selectOption({ label: BANGLA });
        const kinds = form.locator('input[name="kind"]');
        await expect(kinds).toHaveCount(4);
        for (const label of ['পাঠ', 'ঝালাই', 'অনুশীলন-সেট', 'প্রশ্ন-সংকলন']) {
            await expect(form.getByRole('radio', { name: label, exact: true })).toBeVisible();
        }
        await form.getByRole('radio', { name: 'অনুশীলন-সেট', exact: true }).check();
        await expect(form.getByRole('radio', { name: 'অনুশীলন-সেট', exact: true })).toBeChecked();
        await shot(
            page,
            'studio-new-content-kinds',
            'New content: practice set and question set beside lesson and refresher',
            AUTHOR_ROLE,
        );
    });

    test('a practice set targets M1 and a question set holds bank questions without explanations', async ({ page }) => {
        test.setTimeout(180_000);
        practice = await createPracticeSet(page, curriculum, RUN, { publish: false });
        await staffSession(page, AUTHOR_EMAIL, PASSWORD);
        await page.goto(`/admin/content-versions/${practice.versionId}`);
        await expect(page.getByTestId('lesson-editor')).toBeVisible();
        await expect(page.getByTestId('practice-target-select')).toHaveValue(curriculum.misconceptions.M1!);
        await expect(page.getByTestId('practice-target-learner')).toHaveText(
            `শিশু দেখবে: ${MISCONCEPTIONS.M1.learner}`,
        );
        await expect(page.getByText('অনুশীলন-সেটে শুধু মূল ব্যাখ্যা থাকে, সর্বোচ্চ ১২টি স্লাইড।')).toBeVisible();
        await expect(page.getByTestId('check-question-row')).toHaveCount(4);
        const linked = page.getByTestId('lesson-editor').getByTestId('misconception-select');
        const values = await linked.evaluateAll((selects) =>
            selects.map((select) => (select as HTMLSelectElement).value),
        );
        expect(values.filter((value) => value === curriculum.misconceptions.M1)).toHaveLength(2);
        await expect(page.getByTestId('wrong-number-select')).toHaveValue(curriculum.misconceptions.M1!);
        await shot(
            page,
            'studio-practice-set',
            'Practice set (draft): target M1, the main explanation only, four questions',
            AUTHOR_ROLE,
        );

        questionSet = await createQuestionSet(page, curriculum, RUN, { publish: false });
        await staffSession(page, AUTHOR_EMAIL, PASSWORD);
        await page.goto(`/admin/content-versions/${questionSet.versionId}`);
        await expect(page.getByTestId('lesson-editor')).toBeVisible();
        await expect(page.getByTestId('question-set-note')).toContainText(
            'প্রশ্ন-সংকলনে কোনো ব্যাখ্যা বা সময় থাকে না',
        );
        // No ways of explaining, no slides and no minutes: only the place, the concepts and the questions.
        await expect(page.locator('[data-testid="lesson-editor"] .authoring-blocks')).toHaveCount(0);
        await expect(page.locator('[data-testid="lesson-editor"] [data-path="estimated_minutes"]')).toHaveCount(0);
        await expect(page.getByTestId('check-question-row')).toHaveCount(5);
        await expect(
            page.locator('[data-path="check_questions.0"]').getByTestId('misconception-select').first(),
        ).toHaveValue(curriculum.misconceptions.M1!);
        await expect(page.locator('[data-path="check_questions.2"]').getByTestId('wrong-number-select')).toHaveValue(
            curriculum.misconceptions.M1!,
        );
        await shot(
            page,
            'studio-question-set',
            'Question set (draft): questions only, links on a choice and a number question',
            AUTHOR_ROLE,
        );

        practice.contentId = await publishContent(page, practice.versionId);
        questionSet.contentId = await publishContent(page, questionSet.versionId);
    });

    test('the reviewer previews the practice set with its mistake chips and the catalogue counts the links', async ({
        page,
    }) => {
        await staffSession(page, REVIEWER_EMAIL, PASSWORD);
        await page.goto(`/admin/content-versions/${practice.versionId}/preview`);
        const preview = page.getByTestId('check-preview');
        await expect(preview).toBeVisible();
        const target = page.getByTestId('practice-target-preview');
        await expect(target).toContainText('অনুশীলনের লক্ষ্য');
        await expect(target).toContainText(MISCONCEPTIONS.M1.title);
        await expect(target).toContainText(MISCONCEPTIONS.M1.learner);
        await expect(preview.getByTestId('misconception-chip')).toHaveCount(2);
        await expect(preview.getByTestId('misconception-chip').first()).toContainText(MISCONCEPTIONS.M1.title);
        await expect(preview.getByTestId('wrong-number-chip')).toHaveCount(1);
        await expect(preview.getByTestId('wrong-number-chip')).toContainText(MISCONCEPTIONS.M1.title);
        await shot(
            page,
            'studio-preview-links',
            'Preview with answers, mistake chips and the practice target',
            REVIEWER_ROLE,
        );

        await signIn(page, AUTHOR_EMAIL, PASSWORD);
        await page.goto(`/admin/curricula/${curriculum.curriculumId}`);
        await page.getByTestId('misconception-catalogue-link').click();
        await expect(page).toHaveURL(new RegExp(`/admin/curricula/${curriculum.curriculumId}/misconceptions$`));
        const catalogue = page.getByTestId('misconception-catalogue');
        const rows = catalogue.getByTestId('catalogue-row');
        await expect(rows).toHaveCount(3);
        const cells = (row: Locator) => row.locator('td');
        // M1: two lesson questions (W1 and 4), two bank questions (Q_a, Q_c), one practice set.
        await expect(cells(rows.nth(0))).toHaveText([P5_CONCEPTS.B, '২', '২', '১', 'নেই']);
        await expect(rows.nth(0).locator('th')).toContainText(`শিশু দেখে: ${MISCONCEPTIONS.M1.learner}`);
        // M2: one bank tile and no practice set; M3: nothing linked yet.
        await expect(cells(rows.nth(1)).nth(2)).toHaveText('১');
        await expect(rows.nth(1).getByTestId('catalogue-warning')).toHaveText([
            '⚠ এখনো অনুশীলন-সেট নেই',
            '⚠ লিঙ্ক করা প্রশ্ন কম',
        ]);
        await expect(rows.nth(2).getByTestId('catalogue-warning').first()).toContainText('এখনো অনুশীলন-সেট নেই');
        await expect(page.getByTestId('new-practice-set')).toBeVisible();
        await expect(page.getByTestId('new-question-set')).toBeVisible();
        // The names and keys keep their words whole at both widths; on a phone each row is a card with every count.
        await expectWordsWhole(page, rows.locator('th'));
        await expectStackedOnPhone(page, catalogue.locator('table.data-table'), [
            rows.nth(0).locator('th'),
            cells(rows.nth(0)).nth(3),
            cells(rows.nth(2)).last(),
        ]);
        await shot(
            page,
            'studio-misconception-catalogue',
            'The catalogue with usage counts and “এখনো অনুশীলন-সেট নেই” on M3',
            AUTHOR_ROLE,
        );
    });
});
