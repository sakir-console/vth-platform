import { expect, type Locator, type Page, test } from '@playwright/test';

import { adminPassword, call, runSuffix, staffSignIn, violations } from '../support/full-stack';
import {
    AUTHOR_EMAIL,
    bn,
    learnerSignIn,
    ok,
    rememberSession,
    signIn,
    watchLearnerResponses,
} from '../support/learning';
import {
    answerAttemptByText,
    BANGLA,
    BANK_QUESTIONS,
    CLASS_3,
    createClassroom,
    createFoundationLesson,
    createLinkedLesson,
    createPracticeSet,
    createQuestionSet,
    expectSettled,
    firstLearnerSignIn,
    LEARNER_PASSWORD,
    learningHistory,
    MISCONCEPTIONS,
    type P5Classroom,
    type P5Content,
    type P5Curriculum,
    P5_CONCEPTS,
    type P5Question,
    P5_TOPIC_B,
    publishBanglaCurriculum,
    Q_A,
    Q_B,
    Q_C,
    Q_D,
    requestKey,
    rightText,
    STAFF_PASSWORD,
    watchAssessmentResponses,
    watchGuardianWeekly,
    wrongText,
} from '../support/mistakes';
import { expectLegendsInside, expectStackedOnPhone } from '../support/layout';
import { capture, overflowProblems, writeIndex } from '../support/screenshots';

/**
 * Full-stack Phase 5 (3 of 3) against vth_platform_test: class checks and
 * class insights. In a Class 3 section of twelve children (seven with a
 * learning history written by the guarded command), the instructor builds
 * an in-app check from the question bank and publishes it; the first child
 * answers in the browser (one answer at a time, confirmed, never marked),
 * four more through the API; the live results show which wrong letter and
 * which wrong number point at which mistake. A paper check is printed
 * (question paper and key), marked on the phone (one child absent, one
 * child's sheet entered through the form) and closed. The child sees only
 * how many were right. The instructor's class insights show who needs help,
 * where the class is stuck, the returning mistake with its names, in-tests
 * names and teacher tip, one child's page and the printable practice
 * sheet; the Institute Admin sees counts only, with small counts hidden
 * (the academic catalog offers Class 3 only, so the class of four children
 * of capture 37 is a second, small school's Class 3). Other staff and the
 * guardian are refused. Screenshots 16–39.
 */
const PHASE = 5;
const RUN = runSuffix();
const FIXTURE_PASSWORD = adminPassword();
const INSTRUCTOR = 'Instructor';
const STUDENT = 'Student';
const HEAD = 'Institute Admin';
// No run suffix: the children's names carry it, and a title must never contain a part of a child's name.
const IN_APP_TITLE = 'যুক্তবর্ণের ছোট যাচাই';
const PAPER_TITLE = 'যুক্তবর্ণের কাগজের যাচাই';
const FIRST_NAMES = ['অনু', 'বিথী', 'চয়ন', 'দীপা', 'ইমন', 'ফারহা', 'গৌতম', 'হাসি', 'ইরা', 'জয়', 'কেয়া', 'লিমা'];

test.describe.configure({ mode: 'serial' });

let curriculum: P5Curriculum;
let lessonB: P5Content;
let lessonA: P5Content;
let practice: P5Content;
let questionSet: P5Content;
let room: P5Classroom;
/** A second institute whose only class has four children: the suppressed class of capture 37. */
let small: P5Classroom;
/** The QS_B question ids, by bank letter. */
const questionIds: Record<'a' | 'b' | 'c' | 'd' | 'e', string> = { a: '', b: '', c: '', d: '', e: '' };
let inAppId = '';
let paperId = '';

const M1 = MISCONCEPTIONS.M1;
const M2 = MISCONCEPTIONS.M2;
const childName = (index: number) => `${FIRST_NAMES[index]} ${RUN}`;
const student = (number: number) => room.students[number - 1]!;
const teaching = (assignment = room.instructor.assignmentId) =>
    `/api/v1/institutes/${room.instituteId}/my-classes/${assignment}`;
const instructorPage = (path = '') => `/instructor/${room.instituteId}/classes/${room.instructor.assignmentId}${path}`;

/** Today and a later day as Asia/Dhaka `YYYY-MM-DD`. */
function dhakaDate(daysAhead = 0): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka' }).format(
        new Date(Date.now() + daysAhead * 86_400_000),
    );
}

async function shot(page: Page, name: string, title: string, role: string) {
    expect(await violations(page), `accessibility of "${name}"`).toEqual([]);
    await page.evaluate(() => window.scrollTo(0, 0));
    const measurements = await capture(page, { phase: PHASE, name, title, role });
    expect(overflowProblems(measurements), `horizontal overflow on "${name}"`).toEqual([]);
}

/** A print-media capture: the page as the printer receives it. */
async function printShot(page: Page, name: string, title: string) {
    await page.emulateMedia({ media: 'print' });

    try {
        await shot(page, name, title, INSTRUCTOR);
    } finally {
        await page.emulateMedia({ media: 'screen' });
    }
}

async function expectNoChildNames(locator: Locator, label: string) {
    const text = (await locator.textContent()) ?? '';
    const named = room.students.concat(small?.students ?? []).filter((child) => text.includes(child.name));
    expect(
        named.map((child) => child.roll),
        `${label} names no child`,
    ).toEqual([]);
}

function bankQuestionOf(legend: string): P5Question {
    const clean = legend.replace(/\s+/g, ' ').trim();
    const found = BANK_QUESTIONS.find((question) => {
        if (!question.prompt.includes('___')) {
            return clean === question.prompt;
        }

        const [before, after] = question.prompt.split('___') as [string, string];

        return clean.startsWith(before.trim()) && clean.endsWith(after.trim());
    });
    expect(found, `a bank question with the legend "${clean}"`).toBeTruthy();

    return found!;
}

/** S1's pinned in-app answers: Q_a right, Q_b an unlinked wrong option, Q_c 2, Q_d right (3 of 4). */
function s1Answer(question: P5Question): string | number {
    if (question === Q_B) {
        return wrongText(Q_B);
    }

    return question.type === 'number' ? question.answer : rightText(question);
}

async function confirmDialog(page: Page, title: string, button: string) {
    const dialog = page.getByRole('dialog', { name: title });
    await expect(dialog).toBeVisible();
    expect(await violations(page), `accessibility of the dialog "${title}"`).toEqual([]);
    await dialog.getByRole('button', { name: button, exact: true }).click();
    await expect(dialog).toBeHidden();
}

test.beforeEach(async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce', colorScheme: 'light' });
});

test.afterAll(() => {
    writeIndex(5, 'Phase 5 — Mistakes, practice, class checks and insights');
});

test.describe('Phase 5 mistakes, part 3: class checks on phones and paper, and class insights (full stack)', () => {
    test('the content, a twelve-child Class 3 with two sections, a four-child school and seven learning histories are prepared', async ({
        page,
    }) => {
        test.setTimeout(600_000);
        curriculum = await publishBanglaCurriculum(page, RUN);
        lessonB = await createLinkedLesson(page, curriculum, RUN, { links: true });
        lessonA = await createFoundationLesson(page, curriculum, RUN);
        practice = await createPracticeSet(page, curriculum, RUN);
        questionSet = await createQuestionSet(page, curriculum, RUN);
        await signIn(page, AUTHOR_EMAIL, FIXTURE_PASSWORD);
        const set = await ok(await call(page, 'GET', `/api/v1/admin/content-versions/${questionSet.versionId}`));
        const ids = (set.check_questions as { id: string }[]).map((question) => question.id);
        expect(ids).toHaveLength(5);
        [questionIds.a, questionIds.b, questionIds.c, questionIds.d, questionIds.e] = ids as [
            string,
            string,
            string,
            string,
            string,
        ];
        expect(practice.contentId).toBeTruthy();

        room = await createClassroom(page, RUN, {
            prefix: { eiin: '4', head: '0155', instructor: '0156', other: '0157', guardian: '0158' },
            students: 12,
            guardianFor: 0,
            features: ['assessments'],
            otherSection: true,
            names: {
                institute: `যাচাইয়ের পরীক্ষা বিদ্যালয় ${RUN}`,
                student: childName,
            },
        });

        // The catalog offers Class 3 only, so the small class (fewer than five children) is its own institute.
        small = await createClassroom(page, RUN, {
            prefix: { eiin: '5', head: '0159', instructor: '0149', other: '0148', guardian: '0147' },
            students: 4,
            guardianFor: null,
            signInInstructors: false,
            names: {
                institute: `ছোট পরীক্ষা বিদ্যালয় ${RUN}`,
                student: (index) => `ছোট শ্রেণির ${FIRST_NAMES[index]} ${RUN}`,
            },
        });

        const history = (number: number, content: string, steps: string[], switchOn: string[] = []) =>
            learningHistory({
                student: student(number).userId,
                institute: room.instituteId,
                classSubject: room.classSubjectId,
                content,
                steps,
                switchOn,
            });
        const m1 = curriculum.misconceptions.M1!;
        const m2 = curriculum.misconceptions.M2!;
        // S2: A struggling from two missed foundation lessons (learning and class insights switched on 10 days ago),
        // then M1 on two days in two questions.
        expect(history(2, lessonA.contentId, ['9:miss', '8:miss'], ['learning:10', 'class_insights:10'])).toContain(
            '2 learning steps written.',
        );
        expect(history(2, lessonB.contentId, [`3:hit:${m1}`, `1:hit:${m1}`])).toContain('2 learning steps written.');
        // S3: M1 twice, then four clean answers on two days (fading); S4: M2 once (seen).
        expect(history(3, lessonB.contentId, [`6:hit:${m1}`, `5:hit:${m1}`, '3:clean', '2:clean'])).toContain(
            '4 learning steps written.',
        );
        expect(history(4, lessonB.contentId, [`2:hit:${m2}`])).toContain('1 learning steps written.');

        for (const number of [5, 6, 7, 8]) {
            expect(history(number, lessonB.contentId, [`2:hit:${m1}`, `1:hit:${m1}`])).toContain(
                '2 learning steps written.',
            );
        }

        // The children who sign in change their first password (after their history).
        for (const number of [1, 2, 3, 4, 5]) {
            await firstLearnerSignIn(page, student(number).username, student(number).temporaryPassword, true);
        }

        await firstLearnerSignIn(page, room.guardian!.phone, room.guardian!.temporaryPassword, false);
    });

    test('the instructor builds and publishes an in-app check from the question bank', async ({ page }) => {
        test.setTimeout(240_000);
        await staffSignIn(page, room.instructor.phone, STAFF_PASSWORD);
        await rememberSession(page, room.instructor.phone);
        await page.getByRole('link', { name: `${room.instituteName} — শিক্ষক প্যানেল` }).click();
        // The instructor panel's own link; the sidebar has one too.
        await page.locator('#panel-main').getByRole('link', { name: 'আমার ক্লাস', exact: true }).click();
        await expect(page).toHaveURL(new RegExp(`/instructor/${room.instituteId}/classes$`));
        const card = page.locator('section.panel-card').filter({ has: page.getByRole('heading', { name: BANGLA }) });
        await expect(card).toHaveCount(1);
        await expect(card.getByTestId('class-insights-link')).toHaveText('শ্রেণির শেখার চিত্র');
        await expect(card.getByTestId('class-checks-link')).toHaveText('যাচাই');
        await expect(page.getByTestId('class-tool-paused')).toHaveCount(0);
        await shot(page, 'instructor-classes-links', 'My classes with the insights and checks links', INSTRUCTOR);

        await card.getByTestId('class-checks-link').click();
        await expect(page).toHaveURL(new RegExp(`${instructorPage('/assessments')}$`));
        await expect(page.getByTestId('assessments-empty')).toBeVisible();
        await page.getByTestId('assessment-create').click();
        const dialog = page.getByRole('dialog', { name: 'নতুন যাচাই' });
        await expect(dialog).toBeVisible();
        await expect(dialog).toContainText('শিক্ষার্থীর নাম লিখবেন না');
        // A title naming a child of the class is refused, without repeating the name.
        await dialog.getByTestId('assessment-title').fill(`${FIRST_NAMES[0]}-এর যাচাই`);
        await dialog.getByRole('button', { name: 'তৈরি করুন', exact: true }).click();
        await expect(dialog).toContainText('শিরোনামে কোনো শিক্ষার্থীর নাম দেওয়া যাবে না।');
        await dialog.getByTestId('assessment-title').fill(IN_APP_TITLE);
        // Editing the refused title clears the refusal: the banner and the field error both go.
        await expect(dialog).not.toContainText('শিরোনামে কোনো শিক্ষার্থীর নাম দেওয়া যাবে না।');
        await expect(dialog.locator('.panel-alert')).toHaveCount(0);
        await expect(dialog.getByTestId('assessment-title')).not.toHaveAttribute('aria-invalid', 'true');
        await dialog.getByTestId('delivery-in_app').check();
        await expect(dialog.getByTestId('delivery-choice')).toContainText('ফোনে');
        await expect(dialog.getByTestId('delivery-choice')).toContainText('ছাপানো কাগজে');
        await shot(
            page,
            'instructor-new-assessment-dialog',
            '“নতুন যাচাই”: the title with “শিক্ষার্থীর নাম লিখবেন না” and the two delivery cards',
            INSTRUCTOR,
        );
        const created = page.waitForResponse(
            (response) =>
                response.url().endsWith(`${teaching()}/assessments`) && response.request().method() === 'POST',
        );
        await dialog.getByRole('button', { name: 'তৈরি করুন', exact: true }).click();
        const body = (await (await created).json()).data;
        expect(body.status).toBe('draft');
        inAppId = body.id;
        await expect(page).toHaveURL(new RegExp(`${instructorPage(`/assessments/${inAppId}`)}$`));

        // Dates in Bengali digits, then the four bank questions Q_a … Q_d.
        await page.getByTestId('builder-opens-on').fill(bn(dhakaDate(0)));
        await page.getByTestId('builder-closes-on').fill(bn(dhakaDate(2)));
        const picker = page.getByTestId('question-picker');
        await expect(picker.getByTestId('bank-question').first()).toBeVisible();
        const qa = picker.locator(`[data-question-id="${questionIds.a}"]`);
        await expect(qa.getByTestId('correct-marker')).toHaveCount(1);
        await expect(qa.getByTestId('mistake-chip')).toContainText(M1.title);

        for (const id of [questionIds.a, questionIds.b, questionIds.c, questionIds.d]) {
            await picker.locator(`[data-question-id="${id}"]`).getByTestId('bank-add').click();
        }

        await expect(page.getByTestId('assessment-items').getByTestId('assessment-item')).toHaveCount(4);
        const saved = page.waitForResponse(
            (response) =>
                response.url().endsWith(`${teaching()}/assessments/${inAppId}`) &&
                response.request().method() === 'PUT',
        );
        await page.getByTestId('builder-save').click();
        const draft = (await (await saved).json()).data;
        expect(draft.opens_on).toBe(dhakaDate(0));
        expect(draft.closes_on).toBe(dhakaDate(2));
        expect(draft.items.map((item: { question: { question_id: string } }) => item.question.question_id)).toEqual([
            questionIds.a,
            questionIds.b,
            questionIds.c,
            questionIds.d,
        ]);
        expect(draft.problems).toEqual([]);
        await expect(page.getByText('খসড়া সংরক্ষণ হয়েছে।')).toBeVisible();
        // The bank filters are a card like the questions under it (no browser fieldset border), and at 1440 the
        // paper-only checkbox sits on the selects' line.
        const filters = picker.locator('fieldset.p-filters');
        await expect(filters).toHaveCSS('border-top-style', 'solid');
        await expect(filters).toHaveCSS('border-top-width', '1px');
        expect(
            parseFloat(await filters.evaluate((element) => getComputedStyle(element).borderTopLeftRadius)),
        ).toBeGreaterThan(4);
        await expect(filters).toHaveCSS('margin-left', '0px');
        const viewport = page.viewportSize();
        await page.setViewportSize({ width: 1440, height: 900 });
        const middle = async (target: Locator) => {
            const box = (await target.boundingBox())!;

            return box.y + box.height / 2;
        };
        const selectMiddle = await middle(filters.locator('select[name="type"]'));
        const checkMiddle = await middle(filters.getByTestId('paper-only'));
        expect(
            Math.abs(selectMiddle - checkMiddle),
            'the checkbox is centred on the selects’ line',
        ).toBeLessThanOrEqual(2);
        await page.setViewportSize(viewport!);
        await shot(
            page,
            'instructor-assessment-builder',
            'The in-app draft: bank filters, four chosen questions and the dates',
            INSTRUCTOR,
        );

        await page.getByTestId('builder-publish').click();
        await confirmDialog(page, 'যাচাইটি প্রকাশ করবেন?', 'প্রকাশ করুন');
        await expect(page.getByText('যাচাইটি প্রকাশিত হয়েছে।')).toBeVisible();
        await expect(page.getByTestId('assessment-phase')).toHaveText('খোলা');
        await expect(page.getByTestId('check-participation')).toContainText('শুরু করেনি: ১২ জন');
        await shot(
            page,
            'instructor-assessment-published',
            'The published check: open, nobody has answered yet',
            INSTRUCTOR,
        );
    });

    test('the first child answers in the browser: one question at a time, confirmed, never marked', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        const checks = watchAssessmentResponses(page);
        const learner = watchLearnerResponses(page);
        await learnerSignIn(page, student(1).username, LEARNER_PASSWORD, true);
        await page.getByRole('link', { name: `${room.instituteName} — শিক্ষার্থী প্যানেল` }).click();
        await page.getByTestId('workspace-checks').click();
        await expect(page).toHaveURL(new RegExp(`/student/${room.instituteId}/assessments$`));
        const open = page.getByTestId('checks-open');
        await expect(open.getByTestId('student-check')).toHaveCount(1);
        await expect(open.getByTestId('student-check')).toContainText(IN_APP_TITLE);
        await expect(open.getByTestId('student-check')).toContainText('৪টি প্রশ্ন');
        await expect(open.getByTestId('check-state')).toHaveText('এখনো শুরু করোনি');
        await shot(page, 'student-assessments-list', 'The child’s checks: one open check', STUDENT);

        await open.getByRole('link', { name: 'যাচাইটি খোলো' }).click();
        const intro = page.getByTestId('check-intro');
        await expect(intro.getByRole('heading', { level: 2 })).toHaveText(IN_APP_TITLE);
        await expect(intro).toContainText(`${BANGLA} · ৪টি প্রশ্ন`);
        await expect(intro).toContainText('একবার উত্তর দিলে আর বদলানো যাবে না; যাচাই শেষ হলে কয়টি ঠিক হলো দেখবে');
        await expect(intro.getByTestId('check-start')).toHaveText('শুরু করি');
        await shot(page, 'student-attempt-intro', 'The check’s intro with “শুরু করি”', STUDENT);

        await intro.getByTestId('check-start').click();
        const player = page.getByTestId('attempt-player');
        await expect(player.getByTestId('attempt-progress')).toHaveText('৪টি প্রশ্নের মধ্যে ০টির উত্তর দিয়েছ');

        for (let index = 0; index < 4; index++) {
            const form = player.getByTestId('attempt-question');
            await expect(form).toHaveAttribute('data-answered', 'false');
            const question = bankQuestionOf((await form.locator('legend').first().textContent()) ?? '');
            const answer = s1Answer(question);

            if (question.type === 'number') {
                await form.getByTestId('game-number').getByRole('textbox').fill(bn(answer));
            } else {
                await form
                    .getByTestId(`game-${question.type}`)
                    .getByRole('radio', { name: String(answer), exact: true })
                    .check();
            }

            await form.getByTestId('attempt-answer').click();
            await expect(form.getByTestId('attempt-confirm')).toContainText('উত্তর দেবে?');
            // Keyboard focus follows the flow instead of dropping to the page.
            await expect(form.getByTestId('attempt-confirm-yes')).toBeFocused();

            if (index === 0) {
                await shot(
                    page,
                    'student-attempt-question',
                    'A question with the confirm step, no correctness',
                    STUDENT,
                );
            }

            const sent = page.waitForResponse(
                (response) => response.url().endsWith('/attempt/answers') && response.request().method() === 'POST',
            );
            await form.getByTestId('attempt-confirm-yes').click();
            expect((await sent).status()).toBe(200);
            await expect(player.getByTestId('attempt-progress')).toHaveText(
                `৪টি প্রশ্নের মধ্যে ${bn(index + 1)}টির উত্তর দিয়েছ`,
            );
            await expect(form).toHaveAttribute('data-answered', 'true');
            // The child's choice stays; nothing says whether it was right.
            await expect(player).not.toContainText('সঠিক');
            await expect(player.locator('.learn-icon--check')).toHaveCount(0);

            if (index < 3) {
                await expect(player.getByTestId('attempt-next')).toBeFocused();
                await player.getByTestId('attempt-next').click();
            }
        }

        await player.getByTestId('attempt-hand-in').click();
        const handIn = page.getByRole('dialog', { name: 'জমা দেবে?' });
        await expect(handIn).toContainText('সব প্রশ্নের উত্তর দিয়েছ।');
        await handIn.getByRole('button', { name: 'জমা দিই', exact: true }).click();
        await expect(page.getByTestId('check-handed-in')).toHaveText('জমা হয়েছে! যাচাই শেষ হলে কয়টি ঠিক হলো দেখবে।');
        await shot(page, 'student-attempt-submitted', 'Handed in, waiting for the end', STUDENT);

        await expectSettled(checks, 'student assessment responses', true);
        const { violations: leaked } = await learner.settle();
        expect(leaked).toEqual([]);
    });

    test('four more children answer, and the live results tie wrong letters and numbers to mistakes', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        const right = (question: P5Question) => (question.type === 'number' ? question.answer : rightText(question));
        const plan: Record<number, Map<P5Question, string | number>> = {
            2: new Map([[Q_A, wrongText(Q_A, 'M1')]]),
            3: new Map(),
            4: new Map([[Q_D, wrongText(Q_D, 'M2')]]),
            5: new Map([[Q_C, 4]]),
        };

        for (const [number, changed] of Object.entries(plan)) {
            await signIn(page, student(Number(number)).username, LEARNER_PASSWORD, 'username');
            const answers = Object.fromEntries(
                [Q_A, Q_B, Q_C, Q_D].map((question) => [question.prompt, changed.get(question) ?? right(question)]),
            );
            await answerAttemptByText(page, room.instituteId, inAppId, answers);
        }

        // A replayed answer and an answer after submitting stay free of answers too.
        const late = await call(
            page,
            'POST',
            `/api/v1/institutes/${room.instituteId}/my-assessments/${inAppId}/attempt/submit`,
            {
                request_key: requestKey(),
            },
        );
        expect([200, 409]).toContain(late.status());

        await signIn(page, room.instructor.phone, STAFF_PASSWORD);
        const results = await ok(await call(page, 'GET', `${teaching()}/assessments/${inAppId}/results`));
        expect(results.participation.submitted).toBe(5);
        expect(results.participation.not_started).toBe(7);
        expect(results.children.map((row: { student: { display_name: string } }) => row.student.display_name)).toEqual(
            room.students.map((child) => child.name),
        );
        const [itemA, , itemC] = results.items as {
            letters: { letter: string; chosen: number; is_correct: boolean; misconception: { title: string } | null }[];
            wrong_numbers: { value: number; count: number; misconception: { title: string } | null }[];
        }[];
        expect(
            itemA!.letters.map((row) => [row.letter, row.chosen, row.is_correct, row.misconception?.title ?? null]),
        ).toEqual([
            ['A', 4, true, null],
            ['B', 1, false, M1.title],
            ['C', 0, false, null],
        ]);
        expect(itemC!.wrong_numbers).toEqual([
            expect.objectContaining({
                value: 4,
                count: 1,
                misconception: expect.objectContaining({ title: M1.title }),
            }),
        ]);
        const byTitle = (title: string) =>
            (results.misconceptions as { misconception: { title: string }; enrollment_ids: string[] }[]).find(
                (entry) => entry.misconception.title === title,
            )?.enrollment_ids;
        expect(byTitle(M1.title)).toEqual([student(2).enrollmentId, student(5).enrollmentId]);
        expect(byTitle(M2.title)).toEqual([student(4).enrollmentId]);

        await page.goto(instructorPage(`/assessments/${inAppId}`));
        await page.getByTestId('check-results').click();
        await expect(page).toHaveURL(new RegExp(`${instructorPage(`/assessments/${inAppId}/results`)}$`));
        await expect(page.getByTestId('results-participation')).toContainText('জমা দিয়েছে: ৫ জন');
        const distributions = page.getByTestId('letter-distribution');
        await expect(distributions).toHaveCount(4);
        await expect(distributions.first().getByTestId('letter-row').nth(1)).toContainText(M1.title);
        await expect(distributions.nth(2).getByTestId('wrong-number-row')).toContainText(M1.title);
        await expect(page.getByTestId('results-misconceptions')).toContainText(
            `২ জন: ${student(2).name}, ${student(5).name}`,
        );
        const rows = page.getByTestId('result-child');
        await expect(rows).toHaveCount(12);
        await expect(rows.first()).toContainText(student(1).name);
        await expect(rows.first()).toContainText('৪টির মধ্যে ৩টি');
        await shot(
            page,
            'instructor-results-in-app',
            'Live results: M1 beside W1′’s letter and behind the number 4, children in roll order',
            INSTRUCTOR,
        );

        // The instructor closes the in-app check, so the children's results can be shown today.
        await page.getByRole('link', { name: 'যাচাইয়ে ফিরুন' }).click();
        await page.getByTestId('check-close').click();
        await confirmDialog(page, 'যাচাইটি বন্ধ করবেন?', 'যাচাই বন্ধ করুন');
        await expect(page.getByText('যাচাইটি বন্ধ হয়েছে।')).toBeVisible();
        await expect(page.getByTestId('assessment-phase')).toHaveText('বন্ধ');
    });

    test('a paper check is printed, marked on the phone and closed', async ({ page }) => {
        test.setTimeout(300_000);
        await signIn(page, room.instructor.phone, STAFF_PASSWORD);
        const created = await ok(
            await call(page, 'POST', `${teaching()}/assessments`, {
                create_key: requestKey(),
                title: PAPER_TITLE,
                delivery: 'paper',
            }),
        );
        paperId = created.id;
        const saved = await ok(
            await call(page, 'PUT', `${teaching()}/assessments/${paperId}`, {
                version: created.version,
                title: PAPER_TITLE,
                delivery: 'paper',
                opens_on: dhakaDate(0),
                closes_on: dhakaDate(2),
                question_ids: [questionIds.a, questionIds.b, questionIds.c, questionIds.d],
            }),
        );
        expect(saved.problems).toEqual([]);
        const published = await ok(
            await call(page, 'POST', `${teaching()}/assessments/${paperId}/publish`, { version: saved.version }),
        );
        expect(published.status).toBe('published');

        await page.goto(instructorPage('/assessments'));
        const rows = page.getByTestId('assessment-row');
        await expect(rows).toHaveCount(2);
        // Newest first: the paper check, then the closed in-app check.
        await expect(rows.first()).toContainText(PAPER_TITLE);
        await expect(rows.first()).toContainText('ছাপানো কাগজে');
        await expect(rows.first().getByTestId('assessment-phase')).toHaveText('খোলা');
        await expect(rows.nth(1)).toContainText(IN_APP_TITLE);
        await expect(rows.nth(1).getByTestId('assessment-phase')).toHaveText('বন্ধ');
        await expect(rows.nth(1).getByTestId('assessment-participation')).toContainText('জমা দিয়েছে: ৫ জন');
        // On a phone each check is a card: the participation is on screen, not past a sideways scroll.
        await expectStackedOnPhone(page, page.locator('table.data-table'), [
            rows.first().getByTestId('assessment-participation'),
            rows.nth(1).getByTestId('assessment-participation'),
        ]);
        await shot(
            page,
            'instructor-assessments-list',
            'Both checks: the closed in-app check and the paper check',
            INSTRUCTOR,
        );

        await rows.first().getByRole('link', { name: PAPER_TITLE }).click();
        await page.getByTestId('check-print-questions').click();
        await expect(page).toHaveURL(new RegExp(`/assessments/${paperId}/print/questions$`));
        const sheet = page.getByTestId('print-sheet');
        await expect(sheet).toHaveAttribute('data-copy', 'questions');
        await expect(sheet.getByTestId('print-question')).toHaveCount(4);
        await expect(sheet).toContainText(Q_A.prompt);
        await expect(sheet.getByTestId('print-answer')).toHaveCount(0);
        await expectNoChildNames(page.locator('main'), 'the question paper');
        await printShot(page, 'instructor-print-questions', 'The paper check’s question paper (print media)');

        await page.goto(instructorPage(`/assessments/${paperId}/print/key`));
        await expect(page.getByTestId('print-sheet')).toHaveAttribute('data-copy', 'key');
        await expect(page.getByTestId('print-answer')).toHaveCount(4);
        await expectNoChildNames(page.locator('main'), 'the answer key');
        await printShot(page, 'instructor-print-key', 'The answer key (print media)');

        // S2's sheet and S3's absence are entered through the API (a first-party session request).
        const sheetPath = (number: number) =>
            `${teaching()}/assessments/${paperId}/paper-sheets/${student(number).enrollmentId}`;
        const s2 = await ok(await call(page, 'GET', sheetPath(2)));
        expect(s2.version).toBeNull();
        const itemOf = (position: number) =>
            (s2.items as { item_id: string; position: number }[]).find((item) => item.position === position)!.item_id;
        const letterOf = (question: P5Question, text: string) =>
            'ABCD'[(question as { options: { text: string }[] }).options.findIndex((option) => option.text === text)];
        await ok(
            await call(page, 'PUT', sheetPath(2), {
                version: null,
                absent: false,
                marks: [
                    { item_id: itemOf(1), option_letter: letterOf(Q_A, wrongText(Q_A, 'M1')) },
                    { item_id: itemOf(2), option_letter: letterOf(Q_B, rightText(Q_B)) },
                    { item_id: itemOf(3), number: 2 },
                    { item_id: itemOf(4), option_letter: letterOf(Q_D, rightText(Q_D)) },
                ],
            }),
        );
        await ok(await call(page, 'PUT', sheetPath(3), { version: null, absent: true }));

        await page.goto(instructorPage(`/assessments/${paperId}`));
        await page.getByTestId('check-marks').click();
        await expect(page).toHaveURL(new RegExp(`/assessments/${paperId}/marks$`));
        const roster = page.getByTestId('marks-child');
        await expect(roster).toHaveCount(12);
        await expect(roster.locator('th')).toHaveText(room.students.map((child) => child.name));
        await expect(roster.nth(1).locator('.status-badge')).toHaveText('তোলা হয়েছে');
        await expect(roster.nth(2).locator('.status-badge')).toHaveText('অনুপস্থিত');
        await expect(roster.nth(0).locator('.status-badge')).toHaveText('তোলা হয়নি');
        await expect(roster.nth(11).locator('.status-badge')).toHaveText('তোলা হয়নি');
        // On a phone each child is a card: "উত্তর তুলুন" and "সংশোধন" are wholly on screen.
        await expectStackedOnPhone(page, page.locator('table.data-table'), [
            roster.nth(0).getByRole('link'),
            roster.nth(1).getByRole('link'),
            roster.nth(2).locator('.status-badge'),
        ]);
        await shot(
            page,
            'instructor-paper-roster',
            'The roster: S2 entered, S3 absent, the rest not entered',
            INSTRUCTOR,
        );

        await page.getByRole('link', { name: `${student(1).name}-এর উত্তর তুলুন` }).click();
        await expect(page).toHaveURL(new RegExp(`/marks\\?enrollment=${student(1).enrollmentId}$`));
        const items = page.getByTestId('sheet-item');
        await expect(items).toHaveCount(4);
        await items
            .nth(0)
            .getByRole('radio', { name: `A: ${rightText(Q_A)}` })
            .check();
        await items
            .nth(1)
            .getByRole('radio', { name: `A: ${rightText(Q_B)}` })
            .check();
        await items.nth(2).getByTestId('sheet-number').fill('৪');
        await items.nth(3).getByTestId('sheet-letter-none').check();
        await expect(items.nth(3).getByTestId('sheet-letter-none')).toBeChecked();
        await expect(page.getByTestId('sheet-save-next')).toHaveText('সংরক্ষণ করে পরের জন');
        // Every question's legend, also the long one that wraps on a phone, stays inside its card.
        await expectLegendsInside(page, items);
        await shot(page, 'instructor-paper-sheet', 'S1’s sheet: letters, the number 4 and “উত্তর নেই”', INSTRUCTOR);
        const put = page.waitForResponse(
            (response) => response.url().endsWith(sheetPath(1)) && response.request().method() === 'PUT',
        );
        await page.getByTestId('sheet-save').click();
        const entered = (await (await put).json()).data;
        expect(entered.status).toBe('entered');
        expect(entered.result).toMatchObject({ correct: 2, total: 4 });
        await expect(page.getByTestId('sheet-status')).toHaveText(`${student(1).name}-এর উত্তর সংরক্ষণ হয়েছে।`);

        await page.goto(instructorPage(`/assessments/${paperId}`));
        await page.getByTestId('check-close').click();
        await confirmDialog(page, 'যাচাইটি বন্ধ করবেন?', 'যাচাই বন্ধ করুন');
        await expect(page.getByTestId('assessment-phase')).toHaveText('বন্ধ');
        await page.getByTestId('check-results').click();
        const distributions = page.getByTestId('letter-distribution');
        await expect(distributions).toHaveCount(4);
        await expect(distributions.first().getByTestId('letter-row').nth(1)).toContainText(M1.title);
        await expect(distributions.nth(2).getByTestId('wrong-number-row')).toContainText(M1.title);
        await expect(page.getByTestId('results-participation')).toContainText('তোলা হয়েছে: ২ জন');
        await expect(page.getByTestId('results-participation')).toContainText('অনুপস্থিত: ১ জন');
        const paper = await ok(await call(page, 'GET', `${teaching()}/assessments/${paperId}/results`));
        expect(
            (paper.misconceptions as { misconception: { title: string }; enrollment_ids: string[] }[]).find(
                (entry) => entry.misconception.title === M1.title,
            )?.enrollment_ids,
        ).toEqual([student(1).enrollmentId, student(2).enrollmentId]);
        await shot(
            page,
            'instructor-results-paper',
            'Paper results after closing: M1 behind W1′’s letter and behind the number 4',
            INSTRUCTOR,
        );
    });

    test('the first child sees only how many were right once the check ended', async ({ page }) => {
        const checks = watchAssessmentResponses(page);
        await signIn(page, student(1).username, LEARNER_PASSWORD, 'username');
        await page.goto(`/student/${room.instituteId}/assessments/${inAppId}`);
        const ended = page.getByTestId('check-ended');
        await expect(ended.getByTestId('check-result')).toHaveText('৪টির মধ্যে ৩টি ঠিক হয়েছে');
        for (const question of [Q_A, Q_B, Q_C]) {
            await expect(page.locator('main')).not.toContainText(question.prompt);
        }
        await expect(page.getByTestId('attempt-player')).toHaveCount(0);
        await expect(page.locator('main')).not.toContainText('সঠিক');
        await shot(page, 'student-attempt-ended', 'The child: “৪টির মধ্যে ৩টি ঠিক হয়েছে”, no question texts', STUDENT);
        await expectSettled(checks, 'the ended view', true);
    });

    test('class insights: who needs help, where the class is stuck, the returning mistake and one child', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        await signIn(page, room.instructor.phone, STAFF_PASSWORD);
        const insights = await ok(await call(page, 'GET', `${teaching()}/insights`));
        const nameOf = (id: string) => room.students.find((child) => child.enrollmentId === id)?.name ?? id;
        const names = (numbers: number[]) => numbers.map((number) => student(number).name);
        const conceptOf = (name: string) =>
            (insights.concepts as { concept: { name: string } }[]).find((entry) => entry.concept.name === name) as
                | {
                      struggling_ids: string[];
                      counts: Record<string, number>;
                      foundation_hint: { concept: { name: string }; students: number } | null;
                  }
                | undefined;
        const apiConceptB = conceptOf(P5_CONCEPTS.B);
        // One comparison, so a difference shows the whole picture at once.
        expect({
            dataSince: insights.data_since,
            roster: (insights.students as { student: { display_name: string } }[]).map(
                (row) => row.student.display_name,
            ),
            needsHelp: (insights.students as { needs_help: boolean; student: { display_name: string } }[])
                .filter((row) => row.needs_help)
                .map((row) => row.student.display_name),
            conceptB: apiConceptB && {
                struggling: apiConceptB.struggling_ids.map(nameOf),
                strugglingCount: apiConceptB.counts.struggling,
                hint: apiConceptB.foundation_hint && [
                    apiConceptB.foundation_hint.concept.name,
                    apiConceptB.foundation_hint.students,
                ],
            },
            mistakes: (
                insights.misconceptions as {
                    misconception: { title: string };
                    recurring_ids: string[];
                    seen_count: number;
                    fading_count: number;
                    in_tests_ids: string[];
                    practice_available: boolean;
                }[]
            ).map((entry) => ({
                title: entry.misconception.title,
                recurring: entry.recurring_ids.map(nameOf),
                seen: entry.seen_count,
                fading: entry.fading_count,
                inTests: entry.in_tests_ids.map(nameOf),
                practice: entry.practice_available,
            })),
        }).toEqual({
            dataSince: dhakaDate(-10),
            roster: room.students.map((child) => child.name),
            needsHelp: names([2, 5, 6, 7, 8]),
            conceptB: { struggling: names([2, 5, 6, 7, 8]), strugglingCount: 5, hint: [P5_CONCEPTS.A, 1] },
            mistakes: [
                {
                    title: M1.title,
                    recurring: names([2, 5, 6, 7, 8]),
                    seen: 0,
                    fading: 1,
                    inTests: names([1, 2, 5]),
                    practice: true,
                },
                { title: M2.title, recurring: [], seen: 1, fading: 0, inTests: names([4]), practice: false },
            ],
        });

        await page.goto(`/instructor/${room.instituteId}/classes`);
        await page.getByTestId('class-insights-link').click();
        await expect(page).toHaveURL(new RegExp(`${instructorPage('/insights')}$`));
        const notice = page.getByTestId('insights-notice');
        await expect(notice).toContainText(
            'এই তথ্য শুধু আপনার এই শ্রেণির জন্য। প্রতিটি শিশুকে আলাদাভাবে দেখানো হয়, রোল নম্বরের ক্রমে। আপনার প্রতিটি দেখা লিপিবদ্ধ থাকে।',
        );
        await expect(notice.getByTestId('data-since')).toContainText('তথ্য');
        const helped = page.getByTestId('needs-help-row');
        await expect(helped.locator('th')).toHaveText([2, 5, 6, 7, 8].map((number) => student(number).name));
        await expect(helped.first()).toContainText(P5_CONCEPTS.B);
        await expect(helped.first()).toContainText(M1.title);
        await expect(page.getByTestId('others-on-track')).toHaveText('আর ৭ জন ঠিকঠাক এগোচ্ছে');
        const conceptB = page
            .getByTestId('concept-insight')
            .filter({ has: page.getByRole('heading', { name: P5_CONCEPTS.B }) });
        await expect(conceptB).toContainText(P5_TOPIC_B);
        await expect(conceptB.getByTestId('foundation-hint')).toHaveText(`আগে দেখে নিন: ${P5_CONCEPTS.A} — ১ জন`);
        await expect(conceptB.getByTestId('state-counts')).toContainText('সাহায্য দরকার: ৫ জন');
        await shot(
            page,
            'instructor-class-insights',
            'Who is stuck and where: the notice, needs help, concept bars and a foundation hint',
            INSTRUCTOR,
        );

        const group = page.getByTestId('misconception-group').first();
        await expect(group.getByRole('heading', { level: 3 })).toHaveText(M1.title);
        await expect(group.getByTestId('misconception-counts')).toContainText('৫ জনের বারবার হচ্ছে');
        await expect(group.getByTestId('misconception-counts')).toContainText('১ জনের এখন আর হচ্ছে না');
        await group.getByTestId('misconception-names-toggle').click();
        await expect(group.getByTestId('misconception-names-toggle')).toHaveAttribute('aria-expanded', 'true');
        await expect(group.getByTestId('recurring-names').locator('li')).toHaveText(
            [2, 5, 6, 7, 8].map((number) => student(number).name),
        );
        await expect(group.getByTestId('in-tests')).toHaveText(
            `শ্রেণির যাচাইয়ে দেখা গেছে: ${[1, 2, 5].map((number) => student(number).name).join(', ')}`,
        );
        await expect(group.getByTestId('teacher-tip')).toContainText(M1.teacherTip);
        await expect(group.getByTestId('print-practice')).toHaveText('অনুশীলনের কাগজ ছাপুন');
        await group.scrollIntoViewIfNeeded();
        await shot(
            page,
            'instructor-class-mistakes',
            'M1 expanded: recurring names, fading and in-tests names, the teacher tip and the print button',
            INSTRUCTOR,
        );

        await helped
            .first()
            .getByRole('link', { name: student(2).name })
            .click();
        await expect(page).toHaveURL(new RegExp(`/insights/students/${student(2).enrollmentId}$`));
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`${student(2).name} — শেখার চিত্র`);
        await expect(page.getByTestId('student-roll')).toHaveText('রোল 2');
        await expect(page.getByTestId('student-mistake').first()).toContainText(M1.title);
        await expect(page.getByTestId('student-mistake').first()).toContainText('বারবার ফিরে আসছে');
        await expect(page.getByTestId('student-in-tests')).toContainText(M1.title);
        await expect(page.getByTestId('student-assessment-row')).toHaveCount(2);
        const child = await ok(await call(page, 'GET', `${teaching()}/insights/students/${student(2).enrollmentId}`));
        expect({
            concepts: (child.concepts as { concept: { name: string }; state: string }[]).map((row) => [
                row.concept.name,
                row.state,
            ]),
            mistakes: (
                child.misconceptions as { misconception: { title: string }; state: string; hit_dates: number }[]
            ).map((row) => [row.misconception.title, row.state, row.hit_dates]),
            inTests: (child.in_tests as { misconception: { title: string }; assessments: number }[]).map((row) => [
                row.misconception.title,
                row.assessments,
            ]),
            checks: (child.assessments as { title: string; status: string }[]).map((row) => [row.title, row.status]),
        }).toEqual({
            concepts: expect.arrayContaining([
                [P5_CONCEPTS.B, 'struggling'],
                [P5_CONCEPTS.A, 'struggling'],
            ]),
            mistakes: [[M1.title, 'recurring', 2]],
            inTests: [[M1.title, 2]],
            checks: [
                [PAPER_TITLE, 'entered'],
                [IN_APP_TITLE, 'submitted'],
            ],
        });
        // No stars, badges or streaks reach a teacher.
        expect(JSON.stringify(child)).not.toMatch(/"(stars?|badges?|streak[a-z_]*)"s*:/);
        await shot(page, 'instructor-student-insight', 'One child’s page (S2)', INSTRUCTOR);

        await page.goto(instructorPage('/insights'));
        await page.getByTestId('misconception-group').first().getByTestId('print-practice').click();
        await expect(page).toHaveURL(new RegExp(`/misconceptions/${curriculum.misconceptions.M1}/practice-sheet$`));
        await expect(page.getByTestId('print-button')).toHaveText('প্রিন্ট করুন');
        await expect(page.getByTestId('print-sheet').first()).toBeVisible();
        await expectNoChildNames(page.locator('main'), 'the practice sheet');
        await printShot(page, 'instructor-practice-sheet', 'The printable practice sheet (print media)');
    });

    test('the Institute Admin sees counts only, with small counts hidden', async ({ page }) => {
        test.setTimeout(180_000);
        await staffSignIn(page, room.head.phone, room.head.password);
        await rememberSession(page, room.head.phone);
        const overview = await ok(await call(page, 'GET', `/api/v1/institutes/${room.instituteId}/oversight/learning`));
        const classThree = overview.classes[0];
        const banglaRow = classThree.subjects.find(
            (entry: { subject: { key: string } }) => entry.subject.key === 'bangla',
        );
        expect({
            classes: overview.classes.length,
            enrolled: classThree.enrolled,
            suppressed: classThree.suppressed,
            active: banglaRow.active_7d,
            finished: banglaRow.finished_lesson_7d,
            struggling: banglaRow.struggling_concepts.map((entry: { concept: { name: string }; children: number }) => [
                entry.concept.name,
                entry.children,
            ]),
            recurring: banglaRow.recurring_misconceptions.map((entry: { title: string; children: number }) => [
                entry.title,
                entry.children,
            ]),
            checks: banglaRow.assessments,
        }).toEqual({
            classes: 1,
            enrolled: 12,
            suppressed: false,
            active: { value: 7, suppressed: false },
            finished: { value: 7, suppressed: false },
            struggling: [[P5_CONCEPTS.B, 5]],
            recurring: [[M1.title, 5]],
            checks: { published: 0, closed: 2 },
        });
        const oversight = await ok(
            await call(page, 'GET', `/api/v1/institutes/${room.instituteId}/oversight/assessments`),
        );
        const byTitle = (rows: [string, unknown][]) => [...rows].sort((a, b) => a[0].localeCompare(b[0]));
        expect(
            byTitle(
                (oversight as { title: string; participation: unknown }[]).map((row) => [row.title, row.participation]),
            ),
        ).toEqual(
            byTitle([
                [PAPER_TITLE, { value: null, suppressed: true }],
                [IN_APP_TITLE, { value: 5, suppressed: false }],
            ]),
        );
        // Counts only: no child's name or id anywhere in the Institute Admin's JSON.
        const adminJson = JSON.stringify([overview, oversight]);
        expect(
            room.students.filter((child) => adminJson.includes(child.name) || adminJson.includes(child.enrollmentId)),
        ).toEqual([]);
        await page.getByRole('link', { name: `${room.instituteName} — প্রতিষ্ঠানের প্যানেল` }).click();
        await page.getByRole('link', { name: 'শেখার সারাংশ', exact: true }).click();
        await expect(page).toHaveURL(new RegExp(`/institute/${room.instituteId}/learning-overview$`));
        await expect(page.getByTestId('overview-legend')).toContainText('৫ জনের কম');
        const classes = page.getByTestId('overview-class');
        const three = classes.filter({ has: page.getByRole('heading', { level: 2, name: CLASS_3 }) });
        await expect(three).toContainText('ভর্তি: ১২ জন শিক্ষার্থী');
        const bangla = three
            .getByTestId('overview-subject')
            .filter({ has: page.getByRole('heading', { level: 3, name: BANGLA }) });
        const facts = bangla.locator('dd');
        await expect(facts.nth(0)).toHaveText('৭ জন');
        await expect(facts.nth(1)).toHaveText('৭ জন');
        await expect(facts.nth(2)).toContainText(`${P5_CONCEPTS.B}: ৫ জন`);
        await expect(facts.nth(3)).toContainText(`${M1.title}: ৫ জন`);
        await three.getByTestId('overview-table-toggle').click();
        await expect(three.getByTestId('overview-table-toggle')).toHaveAttribute('aria-expanded', 'true');
        await expect(three.locator('table caption')).toBeVisible();
        await expectNoChildNames(page.locator('main'), 'the learning overview');
        await shot(
            page,
            'admin-learning-overview',
            'Class 3: exact counts, struggling and recurring, the table open',
            HEAD,
        );

        // A class of fewer than five children shows its enrolment only (the small institute's Class 3).
        await signIn(page, small.head.phone, small.head.password);
        await page.goto(`/institute/${small.instituteId}/learning-overview`);
        const smallClass = page.getByTestId('overview-class');
        await expect(smallClass).toHaveCount(1);
        await expect(smallClass.getByRole('heading', { level: 2 })).toHaveText(CLASS_3);
        await expect(smallClass.getByTestId('small-class')).toHaveText(
            '৪ জন শিক্ষার্থী — ছোট শ্রেণির সংখ্যা দেখানো হয় না',
        );
        await expect(smallClass.getByTestId('overview-subject')).toHaveCount(0);
        await expect(page.getByTestId('overview-legend')).toContainText('৫ জনের কম');
        await expectNoChildNames(page.locator('main'), 'the small class overview');
        await shot(
            page,
            'admin-learning-overview-suppressed',
            'A class of four children: the enrolment only, with the legend',
            HEAD,
        );

        await signIn(page, room.head.phone, room.head.password);
        await page.goto(`/institute/${room.instituteId}/learning-overview`);
        await page.getByRole('link', { name: 'শ্রেণির যাচাই', exact: true }).click();
        await expect(page).toHaveURL(new RegExp(`/institute/${room.instituteId}/assessments$`));
        const rows = page.getByTestId('oversight-row');
        const inApp = rows.filter({ hasText: IN_APP_TITLE });
        const paper = rows.filter({ hasText: PAPER_TITLE });
        await expect(inApp).toContainText('৫ জন');
        await expect(paper.getByTestId('count-hidden')).toHaveText('দেখানো হয় না');
        await expectNoChildNames(page.locator('main'), 'the checks oversight');
        // On a phone each check is a card: the participation column is on screen.
        await expectStackedOnPhone(page, page.locator('table.data-table'), [
            inApp.locator('td').last(),
            paper.getByTestId('count-hidden'),
        ]);
        await shot(
            page,
            'admin-assessments-oversight',
            'Checks: participation ৫ exact, the paper check’s hidden',
            HEAD,
        );

        // Child-level views stay closed to the Institute Admin.
        const refused = await call(page, 'GET', `${teaching()}/insights`);
        expect(refused.status()).toBe(403);
        expect((await refused.json()).code).toBe('auth.forbidden');
    });

    test('class insights read well in the dark theme with reduced motion', async ({ page }) => {
        await page.emulateMedia({ colorScheme: 'dark', reducedMotion: 'reduce' });
        await signIn(page, room.instructor.phone, STAFF_PASSWORD);
        await page.goto(instructorPage('/insights'));
        await expect(page.getByTestId('needs-help-row')).toHaveCount(5);
        expect(await page.evaluate(() => window.matchMedia('(prefers-color-scheme: dark)').matches)).toBe(true);
        await shot(
            page,
            'instructor-insights-dark',
            'Class insights in the dark theme with reduced motion',
            INSTRUCTOR,
        );
        await page.emulateMedia({ colorScheme: 'light' });
    });

    test('another section’s instructor and the guardian are refused the class views', async ({ page }) => {
        const weekly = watchGuardianWeekly(page);
        await signIn(page, room.guardian!.phone, LEARNER_PASSWORD, 'phone');
        expect((await call(page, 'GET', `${teaching()}/insights`)).status()).toBe(404);

        const other = room.other!;
        await signIn(page, other.instructor.phone, STAFF_PASSWORD);
        const notFound = async (path: string) => {
            const response = await call(page, 'GET', path);
            expect(response.status(), path).toBe(404);
            expect((await response.json()).code, path).toBe('resource.not_found');
        };
        await notFound(`${teaching()}/insights`);
        await notFound(`${teaching(other.instructor.assignmentId)}/assessments/${inAppId}`);
        await notFound(
            `${teaching(other.instructor.assignmentId)}/assessments/${paperId}/paper-sheets/${student(1).enrollmentId}`,
        );
        // Their own section has no checks of section ক.
        const own = await ok(await call(page, 'GET', `${teaching(other.instructor.assignmentId)}/assessments`));
        expect(own).toEqual([]);
        await expectSettled(weekly, 'guardian weekly summaries', false);
    });
});
