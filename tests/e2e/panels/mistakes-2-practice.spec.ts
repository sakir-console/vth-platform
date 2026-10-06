import { expect, type Locator, type Page, test } from '@playwright/test';

import { ADMIN_EMAIL, adminPassword, call, ORIGIN, runSuffix, staffSignIn, violations } from '../support/full-stack';
import {
    assertBundleIsolation,
    bn,
    learnerSignIn,
    ok,
    pdfjsFiles,
    pptxFiles,
    type RecordedRequest,
    recordRequests,
    rememberSession,
    watchLearnerResponses,
} from '../support/learning';
import {
    BANGLA,
    CLASS_3,
    createClassroom,
    createLinkedLesson,
    createPracticeSet,
    expectSettled,
    FEATURE_NAMES,
    firstLearnerSignIn,
    LEARNER_PASSWORD,
    learningHistory,
    MISCONCEPTIONS,
    type P5Classroom,
    type P5Content,
    type P5Curriculum,
    type P5Question,
    PRACTICE_QUESTIONS,
    publishBanglaCurriculum,
    requestKey,
    watchAssessmentResponses,
    watchGuardianWeekly,
} from '../support/mistakes';
import { capture, overflowProblems, writeIndex } from '../support/screenshots';

/**
 * Full-stack Phase 5 (2 of 3) against vth_platform_test: "remembers the
 * mistake, practises it, tells the family". For a fresh institute the
 * Global Admin turns learning, class insights and class checks on; a child
 * whose history (written by the guarded command through the real learner
 * Actions) shows M1 on two days in two questions is offered a five-minute
 * practice on the learn home, practises it (the remedy deck, linked
 * questions first, the result with the same-day review), sees the mistake
 * on the subject page as practised today, and the guardian reads the week
 * with the returning mistake and its home tip. No answer leaks in any
 * learner, assessment or guardian response. Screenshots 09–15.
 */
const PHASE = 5;
const INDEX_TITLE = 'Phase 5 — Mistakes, practice, class checks and insights';
const RUN = runSuffix();
const PASSWORD = adminPassword();
const STUDENT_ROLE = 'Student';

test.describe.configure({ mode: 'serial' });

let curriculum: P5Curriculum;
let lesson: P5Content;
let practice: P5Content;
let room: P5Classroom;
const flow: RecordedRequest[] = [];
const M1 = MISCONCEPTIONS.M1;

const studentName = (index: number) => `অনুশীলনের শিক্ষার্থী ${index + 1} ${RUN}`;
const learnBase = () => `/api/v1/institutes/${room.instituteId}/learning`;

async function shot(page: Page, name: string, title: string, role: string) {
    expect(await violations(page), `accessibility of "${name}"`).toEqual([]);
    await page.evaluate(() => window.scrollTo(0, 0));
    const measurements = await capture(page, { phase: PHASE, name, title, role });
    expect(overflowProblems(measurements), `horizontal overflow on "${name}"`).toEqual([]);
}

/** The practice question on screen, found by its legend among the practice set's prompts. */
async function shownQuestion(page: Page): Promise<P5Question> {
    const legend = ((await page.getByTestId('check-question').locator('legend').first().textContent()) ?? '')
        .replace(/\s+/g, ' ')
        .trim();
    const question = PRACTICE_QUESTIONS.find((entry) => entry.prompt === legend);
    expect(question, `a practice question with the legend "${legend}"`).toBeTruthy();

    return question!;
}

/** Answers the question on screen right through its game and waits for the server's answer. */
async function answerRight(page: Page, run: string, question: P5Question) {
    const box = page.getByTestId('check-question');
    const answered = page.waitForResponse(
        (response) =>
            response.url().endsWith(`/learning/runs/${run}/answers`) && response.request().method() === 'POST',
    );

    if (question.type === 'number') {
        await box.getByTestId('game-number').getByRole('textbox').fill(bn(question.answer));
    } else if (question.type === 'choice' || question.type === 'blank') {
        const text = question.options.find((option) => option.correct)!.text;
        await box.getByTestId(`game-${question.type}`).getByRole('radio', { name: text, exact: true }).check();
    }

    await box.getByTestId('check-submit').click();
    const response = await answered;
    expect(response.status()).toBe(200);
    const body = (await response.json()).data;
    expect(body.question.answer.correct).toBe(true);

    return body;
}

function practiceCard(page: Page): Locator {
    return page.getByTestId('learn-practice').getByTestId('practice-offer');
}

/** The leak watcher and request log of a learner page; `finish()` checks them and keeps the log. */
function watch(page: Page) {
    const log = recordRequests(page);
    const leaks = watchLearnerResponses(page);

    return {
        finish: async () => {
            const { checked, violations: leaked } = await leaks.settle();
            expect(leaked, 'no answer leaks in learner responses').toEqual([]);
            expect(checked, 'learner responses were checked').toBeGreaterThan(0);
            flow.push(...log);
        },
    };
}

test.beforeEach(async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
});

test.afterAll(() => {
    writeIndex(PHASE, INDEX_TITLE);
});

test.describe('Phase 5 mistakes, part 2: targeted practice and the guardian week (full stack)', () => {
    test('a published Bangla edition, the linked lesson, the practice set and a fresh classroom are prepared', async ({
        page,
    }) => {
        test.setTimeout(300_000);
        // The new student pages keep pdf.js and the Studio's PowerPoint importer out of the learner bundles.
        assertBundleIsolation();

        curriculum = await publishBanglaCurriculum(page, RUN);
        lesson = await createLinkedLesson(page, curriculum, RUN, { links: true });
        practice = await createPracticeSet(page, curriculum, RUN);
        room = await createClassroom(page, RUN, {
            prefix: { eiin: '3', head: '0151', instructor: '0152', other: '0153', guardian: '0154' },
            students: 1,
            guardianFor: 0,
            features: [],
            names: { institute: `অনুশীলনের পরীক্ষা বিদ্যালয় ${RUN}`, student: studentName },
        });
        expect(room.guardian).not.toBeNull();
    });

    test('the Global Admin turns learning, class insights and class checks on for the institute', async ({ page }) => {
        test.setTimeout(180_000);
        await staffSignIn(page, ADMIN_EMAIL, PASSWORD);
        await rememberSession(page, ADMIN_EMAIL);
        await page.goto(`/admin/institutes/${room.instituteId}`);
        const card = page.locator('section.panel-card').filter({ has: page.getByRole('heading', { name: 'সুবিধা' }) });
        await expect(card.locator('tbody tr')).toHaveCount(8);

        for (const key of ['learning', 'class_insights', 'assessments'] as const) {
            const name = FEATURE_NAMES[key];
            const row = card.locator('tbody tr').filter({ hasText: name });
            await expect(row.locator('.status-badge')).toHaveText('বন্ধ');
            await row.getByRole('button', { name: `${name} চালু করুন` }).click();
            const dialog = page.getByRole('dialog', { name: `${name} চালু করবেন?` });
            await expect(dialog).toBeVisible();
            await dialog.getByRole('button', { name: 'চালু করুন', exact: true }).click();
            await expect(dialog).toBeHidden();
            await expect(page.getByText(`${name} চালু হয়েছে।`)).toBeVisible();
            await expect(row.locator('.status-badge')).toHaveText('চালু');
        }

        const features = (await ok(
            await call(page, 'GET', `/api/v1/admin/institutes/${room.instituteId}/features`),
        )) as { key: string; enabled: boolean }[];
        expect(
            features.filter((feature) => ['learning', 'class_insights', 'assessments'].includes(feature.key)),
        ).toEqual(expect.arrayContaining([expect.objectContaining({ enabled: true })]));
        expect(
            features.filter(
                (feature) => ['learning', 'class_insights', 'assessments'].includes(feature.key) && !feature.enabled,
            ),
        ).toEqual([]);
        await card.scrollIntoViewIfNeeded();
        await shot(
            page,
            'admin-features-phase5',
            'The institute’s features with learning, class insights and class checks turned on',
            'Global Admin',
        );
    });

    test('M1 comes back on two days, so the learn home offers a five-minute practice', async ({ page }) => {
        test.setTimeout(240_000);
        const student = room.students[0]!;
        // Two lesson runs three days and one day ago hit M1 through two questions (two dates, two lineages).
        const written = learningHistory({
            student: student.userId,
            institute: room.instituteId,
            classSubject: room.classSubjectId,
            content: lesson.contentId,
            steps: [`3:hit:${curriculum.misconceptions.M1}`, `1:hit:${curriculum.misconceptions.M1}`],
        });
        expect(written).toContain('2 learning steps written.');

        await firstLearnerSignIn(page, student.username, student.temporaryPassword, true);
        const session = watch(page);
        const checks = watchAssessmentResponses(page);
        await learnerSignIn(page, student.username, LEARNER_PASSWORD, true);
        await page.getByRole('link', { name: `${room.instituteName} — শিক্ষার্থী প্যানেল` }).click();
        await expect(page).toHaveURL(new RegExp(`/student/${room.instituteId}$`));
        await page.getByTestId('workspace-learn').click();
        await expect(page).toHaveURL(new RegExp(`/student/${room.instituteId}/learn$`));
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('শেখা');

        const home = await ok(await call(page, 'GET', learnBase()));
        expect(home.practice_offers).toHaveLength(1);
        expect(home.practice_offers[0]).toMatchObject({
            class_subject_id: room.classSubjectId,
            estimated_minutes: 5,
            open_run_id: null,
            available: true,
            reason: null,
        });
        expect(home.practice_offers[0].misconception).toEqual({
            learning_misconception_id: curriculum.misconceptions.M1,
            learner_title: M1.learner,
            lang: 'bn',
        });

        await expect(page.getByTestId('learn-practice').getByRole('heading', { level: 2 })).toHaveText('একটু অনুশীলন');
        const card = practiceCard(page);
        await expect(card).toHaveCount(1);
        await expect(card).toHaveAttribute('data-available', 'true');
        await expect(card.locator('.practice-offer__minutes')).toHaveText('৫ মিনিটের অনুশীলন');
        await expect(card).toContainText(`চলো ‘${M1.learner}’ আরেকটু অনুশীলন করি`);
        // The child never sees the staff title of the mistake.
        await expect(page.locator('main')).not.toContainText(M1.title);
        // With class checks on, the learn home also counts the open checks (none yet).
        await expect(page.getByTestId('learn-checks')).toContainText('এখন কোনো যাচাই খোলা নেই।');
        await shot(page, 'student-home-practice-offer', 'Learn home: “৫ মিনিটের অনুশীলন” for M1', STUDENT_ROLE);

        await card.getByTestId('practice-offer-go').click();
        await expect(page).toHaveURL(/\/learn\/runs\/[0-9a-z]{26}$/i);
        const player = page.getByTestId('lesson-player');
        await expect(player).toHaveAttribute('data-stage', 'explaining');
        await expect(page.getByTestId('practice-header')).toHaveText(`৫ মিনিটের অনুশীলন · ${M1.learner}`);
        await expect(page.getByTestId('variant-heading')).toHaveText('পাঠের ব্যাখ্যা');
        const run = new URL(page.url()).pathname.split('/').pop()!;
        const state = await ok(await call(page, 'GET', `${learnBase()}/runs/${run}`));
        expect(state.kind).toBe('practice');
        expect(state.focus_misconception).toEqual({
            learning_misconception_id: curriculum.misconceptions.M1,
            learner_title: M1.learner,
            lang: 'bn',
        });
        expect(state.lesson.variants.map((variant: { variant: string }) => variant.variant)).toEqual(['primary']);
        // The page is titled as a practice, not a lesson.
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('অনুশীলন');
        // The child steps through the remedy deck: its first slide (the main explanation) is on screen.
        const slides = player.getByTestId('slide-player');
        await slides.getByTestId('slide-start-manual').click();
        await expect(slides).toHaveAttribute('data-mode', 'manual');
        await expect(slides).toHaveAttribute('data-slide', '1');
        await expect(slides).toContainText('‘ক্ষ’ হয় ‘ক’ আর ‘ষ’ মিলে; ‘ক্ত’ হয় ‘ক’ আর ‘ত’ মিলে।');
        await shot(
            page,
            'student-practice-remedy',
            'The practice run: the remedy deck under “৫ মিনিটের অনুশীলন · …”',
            STUDENT_ROLE,
        );

        const opened = page.waitForResponse(
            (response) => response.url().endsWith(`/runs/${run}/checks`) && response.request().method() === 'POST',
        );
        await page.getByTestId('show-me').click();
        const round = (await (await opened).json()).data.round;
        expect(round.questions).toHaveLength(4);
        await expect(player).toHaveAttribute('data-stage', 'checking');
        await expect(page.locator('.learn-round__counter')).toHaveText('প্রশ্ন ১ / ৪');
        // A question linked to M1 is drawn first.
        const first = await shownQuestion(page);
        const linked = (question: P5Question) =>
            question.type === 'number'
                ? (question.wrong ?? []).some((row) => row.misconception === 'M1')
                : 'options' in question && question.options.some((option) => option.misconception === 'M1');
        expect(linked(first), `the first practice question is linked to M1: ${first.prompt}`).toBe(true);
        await expect(page.getByTestId('check-question').getByTestId('check-submit')).toBeVisible();
        await shot(
            page,
            'student-practice-question',
            'A practice question (linked to M1) before answering',
            STUDENT_ROLE,
        );

        let last: any;

        for (let index = 0; index < 4; index++) {
            await expect(page.locator('.learn-round__counter')).toHaveText(`প্রশ্ন ${bn(index + 1)} / ৪`);
            last = await answerRight(page, run, await shownQuestion(page));

            if (index < 3) {
                await page.getByTestId('next-question').click();
                await expect(page.getByTestId('check-question').getByTestId('check-submit')).toBeVisible();
            }
        }

        expect(last.run.status).toBe('completed');
        expect(last.run.outcome).toBe('passed');
        expect(last.run.kind).toBe('practice');
        // A completed practice reveals its answers on the same day.
        expect(last.run.review).toHaveLength(4);
        expect(['foundation_offer', 'refresher_tomorrow', 'back_to_subject']).toContain(last.run.result.next.type);
        await expect(player).toHaveAttribute('data-stage', 'completed');
        const result = page.getByTestId('run-result');
        await expect(result.getByRole('heading', { level: 2 })).toHaveText('দারুণ! অনুশীলনটা ভালো হয়েছে');
        await expect(page.getByTestId('run-review')).toContainText(
            'উত্তরগুলো আজকের দিন শেষ হওয়া পর্যন্ত এখানে দেখা যাবে।',
        );
        await expect(page.getByTestId('run-review').locator('.run-review__item')).toHaveCount(4);
        const next = page.getByTestId('next-step');
        await expect(next).toHaveAttribute('data-next', last.run.result.next.type);
        await expect(next).not.toHaveAttribute('data-next', 'next_lesson');
        await shot(
            page,
            'student-practice-result',
            'The practice result with the same-day review and the next step',
            STUDENT_ROLE,
        );

        // The subject page lists the mistake, practised for today.
        await page.goto(`/student/${room.instituteId}/learn/subjects/${room.classSubjectId}`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`${BANGLA} — ${CLASS_3}`);
        const mistakes = page.getByTestId('mistake-list');
        await expect(mistakes.getByRole('heading', { level: 2 }).first()).toHaveText('যা একটু অনুশীলন করব');
        const recurring = mistakes.getByTestId('mistake-recurring');
        await expect(recurring).toHaveCount(1);
        await expect(recurring).toContainText(M1.learner);
        await expect(recurring.getByTestId('practice-offer')).toHaveAttribute('data-available', 'false');
        await expect(recurring.getByTestId('practice-offer-wait')).toHaveText(
            'আজকের অনুশীলন হয়ে গেছে — কাল আবার দেখব',
        );
        await expect(recurring.getByTestId('practice-offer-go')).toHaveCount(0);
        await expect(page.locator('main')).not.toContainText(M1.title);
        const subject = await ok(await call(page, 'GET', `${learnBase()}/class-subjects/${room.classSubjectId}`));
        expect(subject.mistakes).toHaveLength(1);
        expect(subject.mistakes[0].state).toBe('recurring');
        expect(subject.mistakes[0].offer).toMatchObject({ available: false, reason: 'practised_today' });
        await mistakes.scrollIntoViewIfNeeded();
        await shot(
            page,
            'student-subject-mistakes',
            'The subject page: “যা একটু অনুশীলন করব” with “আজকের অনুশীলন হয়ে গেছে”',
            STUDENT_ROLE,
        );

        // A second start on the same day is refused calmly (409 practised_today), never as an error.
        const again = await call(page, 'POST', `${learnBase()}/class-subjects/${room.classSubjectId}/practice-runs`, {
            request_key: requestKey(),
            learning_misconception_id: curriculum.misconceptions.M1,
        });
        expect(again.status()).toBe(409);
        expect(await again.json()).toMatchObject({ code: 'learning_practice.not_offered', reason: 'practised_today' });

        await session.finish();
        await expectSettled(checks, 'student assessment responses', true);
        const pdfjs = pdfjsFiles();
        const pptx = pptxFiles();
        expect(flow.filter((request) => [...pdfjs, ...pptx].some((file) => request.url.endsWith(file)))).toEqual([]);
        expect(
            flow.filter((request) => !/^(data|blob|about):/.test(request.url) && !request.url.startsWith(`${ORIGIN}/`)),
            'no request to another origin',
        ).toEqual([]);
    });

    test('the guardian reads the week: days, lessons, the practice and the returning mistake with its home tip', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        const guardian = room.guardian!;
        const student = room.students[0]!;
        await firstLearnerSignIn(page, guardian.phone, guardian.temporaryPassword, false);
        const weekly = watchGuardianWeekly(page);
        const session = watch(page);
        await learnerSignIn(page, guardian.phone, LEARNER_PASSWORD);
        await page.goto('/guardian');
        await page.getByRole('link', { name: student.name, exact: true }).first().click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('সন্তানের তথ্য');
        const card = page.getByTestId('weekly-summary-card');
        await expect(card.getByRole('heading', { level: 2 })).toHaveText('এই সপ্তাহের শেখা');
        await expect(card.getByTestId('weekly-week').first()).toHaveText('এই সপ্তাহ');
        await expect(card.getByTestId('weekly-week').first()).toHaveAttribute('aria-pressed', 'true');
        await expect(card.getByTestId('weekly-days').locator('li')).toHaveCount(7);
        await expect(card.getByTestId('weekly-days').locator('li[data-mark="studied"]').first()).toBeVisible();
        const lines = card.getByTestId('weekly-lines');
        await expect(lines).toContainText(/এই সপ্তাহে .+ [০-৯]+ দিন পড়েছে।/);
        await expect(lines).toContainText('১ বার ছোট অনুশীলন করেছে।');
        const returning = card.getByTestId('weekly-returning');
        await expect(returning).toHaveCount(1);
        await expect(returning).toContainText(`একটা ভুল বারবার হচ্ছে: ${M1.learner}।`);
        await expect(returning).toContainText(`বাসায় যা করতে পারেন: ${M1.guardianTip}`);
        await expect(card.getByTestId('weekly-staff-notice')).toHaveText(
            'আপনার সন্তানের শিক্ষক তার শ্রেণির শেখার চিত্র দেখতে পারেন; প্রতিটি দেখা লিপিবদ্ধ থাকে।',
        );
        // No percentages, no staff title, no teacher's tip.
        await expect(card).not.toContainText('%');
        await expect(card).not.toContainText(M1.title);
        await expect(card).not.toContainText(M1.teacherTip);

        const summary = await ok(await call(page, 'GET', `/api/v1/guardian/children/${student.userId}/weekly-summary`));
        expect(summary.practice_done).toBe(1);
        expect(summary.staff_insights).toBe(true);
        const bangla = (summary.subjects as { returning_mistakes: unknown[] }[]).flatMap(
            (subject) => subject.returning_mistakes,
        );
        expect(bangla).toEqual([{ learner_title: M1.learner, guardian_tip: M1.guardianTip, lang: 'bn' }]);
        await card.scrollIntoViewIfNeeded();
        await shot(
            page,
            'guardian-weekly-summary',
            'Guardian: the week, the practice, the returning mistake with the home tip and the staff notice',
            'Guardian',
        );

        await expectSettled(weekly, 'guardian weekly summaries', true);
        await session.finish();
    });
});
