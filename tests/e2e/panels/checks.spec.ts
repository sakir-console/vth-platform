import { expect, type Locator, type Page, test } from '@playwright/test';

import { adminPassword, call, runSuffix, violations } from '../support/full-stack';
import {
    AUTHOR_EMAIL,
    createLesson,
    ok,
    type P4Curriculum,
    publishCurriculum,
    REVIEWER_EMAIL,
    signIn,
    staffSession,
    transition,
} from '../support/learning';
import { capture, overflowProblems, resetPhase, writeIndex } from '../support/screenshots';

/**
 * Full-stack Phase 4 (1 of 3) against vth_platform_test: check questions and
 * mini-games in the Studio. The author adds a choice with a reason for each
 * wrong answer and a number with a hint, then a match (with a pair's review
 * note), an order and a fill-in-the-blank, all through the lesson editor;
 * the reviewer sees every question with its answer in the preview and
 * publishes. This file runs first in the panels project, so it clears the
 * phase-4 screenshots (01–03). Accessibility (WCAG 2.1 A/AA) is checked on
 * every captured state, and no page scrolls sideways at 375 px.
 */
const PHASE = 4;
const INDEX_TITLE = 'Phase 4 — Learning, gamified slides and rewards';
const RUN = runSuffix();
const PASSWORD = adminPassword();
const LESSON = `যাচাই-প্রশ্নের পাঠ ${RUN}`;
const AUTHOR_ROLE = 'Content author';
const REVIEWER_ROLE = 'Content reviewer';

const CHOICE = {
    prompt: '"I read a book." বাক্যে কে পড়ে?',
    explanation: 'I মানে আমি, তাই আমি বই পড়ি।',
    options: [
        { text: 'আমি', feedback: null },
        { text: 'বই', feedback: 'বই পড়া হয়; বাক্যের শুরুর শব্দটি দেখো।' },
        { text: 'সে', feedback: 'সে হলে she বা he লাগে; শুরুর শব্দটি আবার পড়ো।' },
    ],
};
const NUMBER = {
    prompt: '"We are friends." বাক্যে কয়টি শব্দ আছে?',
    explanation: 'We, are, friends: তিনটি শব্দ।',
    hint: 'প্রতিটি ফাঁকের পরে নতুন শব্দ শুরু হয়।',
    answer: '৩',
};
const MATCH = {
    prompt: 'রঙের ইংরেজি নামের সঙ্গে বাংলা নাম মেলাও',
    explanation: 'red লাল, blue নীল, green সবুজ।',
    hint: 'আকাশের রং, পাতার রং আর আগুনের রং মনে করো।',
    pairs: [
        { left: 'red', right: 'লাল', feedback: null },
        { left: 'blue', right: 'নীল', feedback: 'blue আকাশের রং।' },
        { left: 'green', right: 'সবুজ', feedback: null },
    ],
};
const ORDER = {
    prompt: 'শব্দগুলো সাজিয়ে "You are kind." বাক্যটি বানাও',
    explanation: 'কে (You), কেমন (are kind): You are kind.',
    hint: 'আগে কে, তারপর are, শেষে কেমন।',
    items: ['You', 'are', 'kind'],
};
const BLANK = {
    prompt: 'আমি স্কুলে একটি ___ নিয়ে যাই।',
    explanation: 'স্কুলে ব্যাগ নিয়ে যাওয়া যায়: আমি স্কুলে একটি ব্যাগ নিয়ে যাই।',
    tiles: [
        { text: 'ব্যাগ', feedback: null },
        { text: 'নদী', feedback: 'নদী কেউ বয়ে নিতে পারে না।' },
        { text: 'মেঘ', feedback: 'মেঘ আকাশে থাকে, হাতে নেওয়া যায় না।' },
    ],
};

test.describe.configure({ mode: 'serial' });

let curriculum: P4Curriculum;
let versionId = '';

/**
 * Captures from the top of the page and fails when it scrolls sideways at
 * 1440 or 375 px; axe (WCAG 2.1 A/AA) must find nothing first.
 */
async function shot(page: Page, name: string, title: string, role: string) {
    expect(await violations(page), `accessibility of "${name}"`).toEqual([]);
    await page.evaluate(() => window.scrollTo(0, 0));
    const measurements = await capture(page, { phase: PHASE, name, title, role });
    expect(overflowProblems(measurements), `horizontal overflow on "${name}"`).toEqual([]);
}

function editor(page: Page): Locator {
    return page.getByTestId('check-questions-editor');
}

function row(page: Page, position: number): Locator {
    return editor(page).locator(`[data-testid="check-question-row"][data-position="${position}"]`);
}

function field(page: Page, path: string): Locator {
    return page.locator(`[data-testid="lesson-editor"] [data-path="${path}"]`);
}

/** Adds a question of the given type and returns its document path (`check_questions.N`). */
async function addQuestion(page: Page, type: string): Promise<string> {
    const index = await editor(page).getByTestId('check-question-row').count();
    await editor(page).getByTestId('add-check-question').click();
    const added = row(page, index + 1);
    await expect(added).toBeVisible();

    if (type !== 'choice') {
        await added.getByTestId('check-type-select').selectOption(type);
    }

    await expect(added).toHaveAttribute('data-type', type);
    // A lesson with one concept tags every new question with it.
    await expect(field(page, `check_questions.${index}.learning_concept_id`)).toHaveValue(curriculum.concepts.C.id);

    return `check_questions.${index}`;
}

async function texts(page: Page, path: string, prompt: string, explanation: string, hint?: string) {
    await field(page, `${path}.translations.bn.prompt`).fill(prompt);
    await field(page, `${path}.translations.bn.explanation`).fill(explanation);

    if (hint !== undefined) {
        await field(page, `${path}.translations.bn.hint`).fill(hint);
    }
}

async function options(page: Page, path: string, entries: { text: string; feedback: string | null }[]) {
    for (const [index, entry] of entries.entries()) {
        await field(page, `${path}.options.${index}.translations.bn.text`).fill(entry.text);

        if (entry.feedback !== null) {
            await field(page, `${path}.options.${index}.translations.bn.feedback`).fill(entry.feedback);
        }
    }

    // The first entry is the right one.
    await page
        .locator(`[data-path="${path}"]`)
        .getByTestId('check-option-row')
        .first()
        .getByTestId('check-correct-radio')
        .check();
}

async function saveLesson(page: Page) {
    await page.getByTestId('lesson-editor').getByTestId('save-document').click();
    await expect(page.getByText('পাঠটি সংরক্ষণ করা হয়েছে।')).toBeVisible();
    await expect(page.getByText('সব পরিবর্তন সংরক্ষিত।')).toBeVisible();
}

async function openDraft(page: Page) {
    await staffSession(page, AUTHOR_EMAIL, PASSWORD);
    await page.goto(`/admin/content-versions/${versionId}`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(`${LESSON}: সংস্করণ ১`);
    await expect(editor(page)).toBeVisible();
}

test.beforeEach(async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
});

test.afterAll(() => {
    writeIndex(PHASE, INDEX_TITLE);
});

test.describe('Phase 4 check questions and mini-games (full stack)', () => {
    test('the Class 3 English curriculum and a lesson for concept C without questions are prepared', async ({
        page,
    }) => {
        resetPhase(PHASE);
        curriculum = await publishCurriculum(page, RUN);
        await signIn(page, AUTHOR_EMAIL, PASSWORD);
        versionId = await createLesson(page, {
            curriculumId: curriculum.curriculumId,
            anchor: 'topic',
            topicId: curriculum.topics.C,
            conceptIds: [curriculum.concepts.C.id],
            title: LESSON,
            blocks: { primary: 'default', simpler_words: 'default' },
        });
        const draft = await ok(await call(page, 'GET', `/api/v1/admin/content-versions/${versionId}`));
        expect(draft.status).toBe('draft');
        expect(draft.check_questions).toEqual([]);
    });

    test('the author adds a choice with a reason per wrong answer and a number with a hint', async ({ page }) => {
        await openDraft(page);
        await expect(editor(page)).toContainText('এই পাঠে এখনো কোনো যাচাই-প্রশ্ন নেই।');

        const choice = await addQuestion(page, 'choice');
        await texts(page, choice, CHOICE.prompt, CHOICE.explanation);
        await expect(row(page, 1).getByTestId('check-option-row')).toHaveCount(3);
        await options(page, choice, CHOICE.options);
        // A choice has no hint (D-152).
        await expect(field(page, `${choice}.translations.bn.hint`)).toHaveCount(0);

        const number = await addQuestion(page, 'number');
        await texts(page, number, NUMBER.prompt, NUMBER.explanation, NUMBER.hint);
        await field(page, `${number}.number_answer`).fill(NUMBER.answer);
        await expect(row(page, 2).getByTestId('check-option-row')).toHaveCount(0);

        await saveLesson(page);
        await expect(editor(page).getByTestId('check-question-row')).toHaveCount(2);
        await expect(row(page, 1)).toHaveAttribute('data-type', 'choice');
        await expect(row(page, 2)).toHaveAttribute('data-type', 'number');
        // A saved question keeps its type.
        await expect(row(page, 1).getByTestId('check-type-select')).toBeDisabled();
        await expect(row(page, 1).getByTestId('check-correct-radio').first()).toBeChecked();

        const saved = await ok(await call(page, 'GET', `/api/v1/admin/content-versions/${versionId}`));
        expect(saved.check_questions.map((question: { type: string }) => question.type)).toEqual(['choice', 'number']);
        expect(saved.check_questions[1].number_answer).toBe(3);
        expect(saved.check_questions[0].options.map((option: { is_correct: boolean }) => option.is_correct)).toEqual([
            true,
            false,
            false,
        ]);
        await editor(page).scrollIntoViewIfNeeded();
        await shot(
            page,
            'studio-check-questions',
            'Lesson editor: check questions with reasons for mistakes',
            AUTHOR_ROLE,
        );
    });

    test('the author adds match pairs, put in order and fill in the blank, and submits', async ({ page }) => {
        await openDraft(page);
        await expect(editor(page).getByTestId('check-question-row')).toHaveCount(2);

        const match = await addQuestion(page, 'match');
        await texts(page, match, MATCH.prompt, MATCH.explanation, MATCH.hint);
        const pairs = row(page, 3).getByTestId('check-item-row');
        await expect(pairs).toHaveCount(3);

        for (const [index, pair] of MATCH.pairs.entries()) {
            await field(page, `${match}.items.${index}.translations.bn.text`).fill(pair.left);
            await field(page, `${match}.items.${index}.translations.bn.match_text`).fill(pair.right);

            if (pair.feedback !== null) {
                await field(page, `${match}.items.${index}.translations.bn.feedback`).fill(pair.feedback);
            }
        }

        const order = await addQuestion(page, 'order');
        await texts(page, order, ORDER.prompt, ORDER.explanation, ORDER.hint);
        await expect(row(page, 4).getByTestId('check-item-row')).toHaveCount(3);

        for (const [index, item] of ORDER.items.entries()) {
            await field(page, `${order}.items.${index}.translations.bn.text`).fill(item);
        }

        // An order item has no right-hand text.
        await expect(field(page, `${order}.items.0.translations.bn.match_text`)).toHaveCount(0);

        const blank = await addQuestion(page, 'blank');
        await texts(page, blank, BLANK.prompt, BLANK.explanation);
        await expect(row(page, 5).getByTestId('blank-preview')).toContainText('আমি স্কুলে একটি [ফাঁকা ঘর] নিয়ে যাই।');
        await expect(row(page, 5).getByTestId('check-option-row')).toHaveCount(3);
        await options(page, blank, BLANK.tiles);

        await saveLesson(page);
        await expect(editor(page).getByTestId('check-question-row')).toHaveCount(5);
        expect(
            await editor(page)
                .getByTestId('check-question-row')
                .evaluateAll((rows) => rows.map((element) => element.getAttribute('data-type'))),
        ).toEqual(['choice', 'number', 'match', 'order', 'blank']);
        await row(page, 3).scrollIntoViewIfNeeded();
        await shot(
            page,
            'studio-check-games',
            'Lesson editor: match pairs, put in order and fill in the blank',
            AUTHOR_ROLE,
        );

        const saved = await ok(await call(page, 'GET', `/api/v1/admin/content-versions/${versionId}`));
        expect(saved.problems).toEqual([]);
        const matchItems = saved.check_questions[2].items.map(
            (item: { translations: { bn: { text: string; match_text: string; feedback: string | null } } }) =>
                item.translations.bn,
        );
        expect(matchItems).toEqual(
            MATCH.pairs.map((pair) => ({ text: pair.left, match_text: pair.right, feedback: pair.feedback })),
        );
        expect(
            saved.check_questions[3].items.map(
                (item: { translations: { bn: { text: string } } }) => item.translations.bn.text,
            ),
        ).toEqual(ORDER.items);
        const submitted = await transition(page, versionId, 'submit');
        expect(submitted.status).toBe('in_review');
    });

    test('the reviewer sees every question type with its answer in the preview and publishes', async ({ page }) => {
        await staffSession(page, REVIEWER_EMAIL, PASSWORD);
        await page.goto(`/admin/content-versions/${versionId}/preview`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`প্রিভিউ: ${LESSON}`);
        const preview = page.getByTestId('check-preview');
        const questions = preview.getByTestId('check-preview-question');
        await expect(questions).toHaveCount(5);
        expect(await questions.evaluateAll((items) => items.map((item) => item.getAttribute('data-type')))).toEqual([
            'choice',
            'number',
            'match',
            'order',
            'blank',
        ]);

        // The right option, with the reason of each wrong one.
        const choice = questions.nth(0);
        await expect(choice).toContainText(CHOICE.prompt);
        await expect(choice.locator('.check-preview__option.is-correct')).toHaveCount(1);
        await expect(choice.locator('.check-preview__option.is-correct')).toContainText(CHOICE.options[0]!.text);
        await expect(choice.locator('.check-preview__option.is-correct')).toContainText('সঠিক উত্তর');
        await expect(choice).toContainText(CHOICE.options[1]!.feedback!);
        // The number, in Bengali digits, with the hint.
        await expect(questions.nth(1)).toContainText(`উত্তর: ${NUMBER.answer}`);
        await expect(questions.nth(1)).toContainText(NUMBER.hint);
        // The correct pairs, with the pair's review note.
        const pairs = questions.nth(2).locator('.check-preview__pairs li');
        await expect(pairs).toHaveCount(3);
        await expect(pairs.nth(1)).toContainText('blue');
        await expect(pairs.nth(1)).toContainText('নীল');
        await expect(pairs.nth(1)).toContainText(MATCH.pairs[1]!.feedback!);
        // The note is its own labelled line under the pair, never run into the pair's text.
        const note = pairs.nth(1).getByTestId('check-preview-pair-note');
        await expect(note).toHaveText(`পর্যালোচনার টীকা: ${MATCH.pairs[1]!.feedback!}`);
        await expect(pairs.nth(1).locator('.check-preview__pair-line')).not.toContainText(MATCH.pairs[1]!.feedback!);
        const line = await pairs.nth(1).locator('.check-preview__pair-line').boundingBox();
        expect((await note.boundingBox())!.y, 'the note starts below the pair').toBeGreaterThanOrEqual(
            line!.y + line!.height - 0.5,
        );
        // The correct order: numbered cards, like the pairs above.
        const steps = questions.nth(3).getByTestId('check-preview-step');
        await expect(steps.locator('.check-preview__step-text')).toHaveText(ORDER.items);
        await expect(steps.locator('.check-preview__step-no')).toHaveText(
            ORDER.items.map((_, index) => '১২৩৪৫৬৭৮'[index]!),
        );
        // The sentence with the right tile in its gap.
        await expect(questions.nth(4).locator('.check-preview__gap')).toContainText(BLANK.tiles[0]!.text);
        await expect(page.getByTestId('review-checklist')).toContainText('প্রকাশের আগে মিলিয়ে দেখুন');
        await shot(
            page,
            'studio-preview-checks',
            'Preview: every question type with its answer for the reviewer',
            REVIEWER_ROLE,
        );

        await page.getByTestId('workflow-bar').locator('button[data-action="publish"]').click();
        const dialog = page.getByRole('dialog', { name: 'প্রকাশ করবেন?' });
        await expect(dialog).toBeVisible();
        expect(await violations(page)).toEqual([]);
        await dialog.getByRole('button', { name: 'প্রকাশ করুন', exact: true }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('পাঠটি প্রকাশ করা হয়েছে।')).toBeVisible();
        const published = await ok(await call(page, 'GET', `/api/v1/admin/content-versions/${versionId}`));
        expect(published.status).toBe('published');
        expect(published.check_questions).toHaveLength(5);
    });
});
