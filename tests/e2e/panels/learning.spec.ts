import { expect, type Locator, type Page, type Response, test } from '@playwright/test';

import {
    adminPassword,
    call,
    changeFirstPassword,
    createApprovedInstitute,
    createStudent,
    ORIGIN,
    runSuffix,
    violations,
} from '../support/full-stack';
import {
    answerByLabel,
    ANSWERS,
    assertBundleIsolation,
    assertNoLeak,
    AUTHOR_EMAIL,
    bn,
    createLesson,
    currentPrompt,
    currentQuestion,
    enableLearning,
    feedbackFor,
    heading as headingBlock,
    learnerSignIn,
    lottieFile,
    markStep,
    ok,
    type P4Curriculum,
    paragraph,
    pdfjsFiles,
    publishCurriculum,
    questionInput,
    type RecordedRequest,
    recordRequests,
    rememberSession,
    REVIEWER_EMAIL,
    SEEDED,
    signIn,
    transition,
    TOPIC_B_TITLE,
    TOPIC_C_TITLE,
    uploadMedia,
    watchLearnerResponses,
} from '../support/learning';
import { expectLottieContained } from '../support/layout';
import { pngImage, silentMp3 } from '../support/media';
import { capture, overflowProblems, writeIndex } from '../support/screenshots';
import { lottieJson } from '../support/slides';

/**
 * Full-stack Phase 4 (3 of 3) against vth_platform_test: the learner's
 * gamified lessons, the foundation walk and rewards, for a fresh institute
 * where the Global Admin turned learning on. A Class 3 student signs in by
 * username, opens English, finds lesson C by its textbook page and plays its
 * pre-made deck by hand and by itself (narration, captions, a Lottie that
 * holds the slide for its whole length), asks for simpler explanations until
 * help appears, and plays the check round as mini-games: a gentle mistake
 * without the answer, a simpler explanation after it, keyboard-only match
 * pairs with a star, a blank; the round is explained again, round two is not
 * yet passed, and the result offers an earlier step. The guardian sees the
 * week in plain words. The walk probes B and A, teaches A and B and fixes C,
 * with stars and a badge; progress, rewards, the paused feature and the dark
 * theme with reduced motion follow. No answer leaks in any learner or
 * guardian response, no pdf.js reaches a learner, and Lottie data comes only
 * from the run's own media route. Screenshots 16–38.
 */
const PHASE = 4;
const INDEX_TITLE = 'Phase 4 — Learning, gamified slides and rewards';
const RUN = runSuffix();
const PASSWORD = adminPassword();

const HEAD_PHONE = `0176${RUN}`;
const HEAD_PASSWORD = 'learning head pass phrase';
const GUARDIAN_PHONE = `0177${RUN}`;
const GUARDIAN_NAME = `শেখার অভিভাবক ${RUN}`;
const GUARDIAN_PASSWORD = 'learning guardian pass phrase';
const STUDENT_NAME = `শেখার শিক্ষার্থী ${RUN}`;
const STUDENT_PASSWORD = 'learning student pass phrase';
const INSTITUTE = `শেখার পরীক্ষা বিদ্যালয় ${RUN}`;

const LESSON_A = `অক্ষর চেনার পাঠ ${RUN}`;
const LESSON_B = `ছোট শব্দের পাঠ ${RUN}`;
const LESSON_C = `সহজ বাক্যের পাঠ ${RUN}`;
const REFRESHER_C = `সহজ বাক্যের ঝালাই ${RUN}`;
const SLIDE_1 = {
    alt: 'একটি ছেলে থালা থেকে ভাত খাচ্ছে, পাশে লেখা I eat rice.',
    caption: 'I eat rice.',
    transcript: 'ছবিতে একটি ছেলে ভাত খাচ্ছে। ইংরেজিতে বলি: I eat rice. প্রথমে কে, তারপর কী করে, শেষে কী।',
};
const SLIDE_2_ALT = 'একটি নীল বল এক এক করে তিনটি শব্দের কার্ডের ওপর দিয়ে গড়িয়ে যায়';
const SLIDE_3_ALT = 'তিনটি কার্ডে You, drink, milk লেখা';
const SIMPLER = {
    heading: 'বাক্য কী?',
    first: 'বাক্য মানে কয়েকটি শব্দ, যা মিলে একটি কথা বলে।',
    second: 'I eat rice মানে আমি ভাত খাই।',
};

const STUDENT_ROLE = 'Student';
const GUARDIAN_ROLE = 'Guardian';
const ENGLISH = 'ইংরেজি';
const CLASS_3 = 'তৃতীয় শ্রেণি';

test.describe.configure({ mode: 'serial' });

let curriculum: P4Curriculum;
let instituteId = '';
let classSubjectId = '';
let studentUsername = '';
const contents = { A: '', B: '', C: '' };
let lottieMediaId = '';
let runC = '';
let remediationId = '';
/** Every request of the learner and guardian pages, in flow order. */
const flow: RecordedRequest[] = [];

const learnBase = () => `/api/v1/institutes/${instituteId}/learning`;
const L10 = () =>
    new RegExp(`^${ORIGIN}/api/v1/institutes/${instituteId}/learning/runs/[0-9a-z]{26}/media/[0-9a-z]{26}$`, 'i');

async function shot(page: Page, name: string, title: string, role: string) {
    expect(await violations(page), `accessibility of "${name}"`).toEqual([]);
    await page.evaluate(() => window.scrollTo(0, 0));
    const measurements = await capture(page, { phase: PHASE, name, title, role });
    expect(overflowProblems(measurements), `horizontal overflow on "${name}"`).toEqual([]);
}

/** Recursively leaves out `last_activity_at`, the one field a replay may change. */
function withoutActivity(value: unknown): unknown {
    if (Array.isArray(value)) {
        return value.map(withoutActivity);
    }

    if (typeof value === 'object' && value !== null) {
        return Object.fromEntries(
            Object.entries(value)
                .filter(([key]) => key !== 'last_activity_at')
                .map(([key, child]) => [key, withoutActivity(child)]),
        );
    }

    return value;
}

interface Session {
    log: RecordedRequest[];
    finish: () => Promise<void>;
}

/**
 * Starts the request log and the leak watcher of a learner or guardian page.
 * `finish()` checks every learner JSON body for leaks and the log for pdf.js,
 * other origins and media outside the run's own route, then adds it to the
 * whole flow's log.
 */
function watch(page: Page): Session {
    const log = recordRequests(page);
    const leaks = watchLearnerResponses(page);
    const pdfjs = pdfjsFiles();

    return {
        log,
        finish: async () => {
            const { checked, violations: leaked } = await leaks.settle();
            expect(leaked, 'no answer leaks in learner or guardian responses').toEqual([]);
            expect(checked, 'learner responses were checked').toBeGreaterThan(0);
            expect(log.filter((request) => pdfjs.some((file) => request.url.endsWith(file)))).toEqual([]);
            expect(
                log.filter(
                    (request) => !/^(data|blob|about):/.test(request.url) && !request.url.startsWith(`${ORIGIN}/`),
                ),
                'no request to another origin',
            ).toEqual([]);
            expect(
                log
                    .filter((request) => /\/media\//.test(request.url) && !L10().test(request.url))
                    .map((request) => request.url),
                'media only through the run media route (L10)',
            ).toEqual([]);
            flow.push(...log);
        },
    };
}

function player(page: Page): Locator {
    return page.getByTestId('slide-player');
}

function lessonPlayer(page: Page): Locator {
    return page.getByTestId('lesson-player');
}

function isAnswer(response: Response, run: string): boolean {
    return response.url().endsWith(`/learning/runs/${run}/answers`) && response.request().method() === 'POST';
}

function runIdOf(page: Page): string {
    const match = /\/learn\/runs\/([0-9a-z]{26})$/i.exec(new URL(page.url()).pathname);
    expect(match, `a run page: ${page.url()}`).toBeTruthy();

    return match![1]!;
}

/** Waits for the run page after a launcher or a walk start. */
async function onRunPage(page: Page): Promise<string> {
    await expect(page).toHaveURL(/\/learn\/runs\/[0-9a-z]{26}$/i);
    await expect(lessonPlayer(page)).toBeVisible();

    return runIdOf(page);
}

/** Answers the question on screen through its game and waits for the server's answer. */
async function answer(page: Page, run: string, mode: 'right' | 'wrong'): Promise<any> {
    const prompt = await currentPrompt(page);
    const response = page.waitForResponse((candidate) => isAnswer(candidate, run));
    await answerByLabel(page, prompt, mode);
    const answered = await response;
    expect(answered.status()).toBe(200);
    const body = (await answered.json()).data;
    expect(body.question.answer.correct).toBe(mode === 'right');

    return body;
}

async function nextQuestion(page: Page) {
    await page.getByTestId('next-question').click();
    await expect(currentQuestion(page).getByTestId('check-submit')).toBeVisible();
}

/** Plays a whole open round, right or wrong, one question after another; returns the last answer. */
async function playRound(page: Page, run: string, mode: 'right' | 'wrong', count: number) {
    let last: any;

    for (let index = 0; index < count; index++) {
        await expect(page.locator('.learn-round__counter')).toHaveText(`প্রশ্ন ${bn(index + 1)} / ${bn(count)}`);
        last = await answer(page, run, mode);

        if (index < count - 1) {
            await nextQuestion(page);
        }
    }

    return last;
}

async function openWalkStep(page: Page, lead: string) {
    await expect(page).toHaveURL(new RegExp(`/learn/remediations/${remediationId}$`));
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('আগের ধাপে ফিরে দেখা');
    await expect(page.locator('.learn-card__lead').first()).toHaveText(lead);
    await page.getByTestId('remediation-start').click();

    return onRunPage(page);
}

async function backToWalk(page: Page) {
    const next = page.getByTestId('next-step');
    await expect(next).toHaveAttribute('data-next', 'continue_remediation');
    await next.getByRole('link', { name: 'আগের ধাপে ফিরে যাও' }).click();
}

test.beforeEach(async ({ page }) => {
    // The slide player's animations are part of this flow; reduced motion is emulated only for step 32.
    await page.emulateMedia({ reducedMotion: 'no-preference' });
});

test.afterAll(() => {
    writeIndex(PHASE, INDEX_TITLE);
});

test.describe('Phase 4 learning, gamified slides and rewards (full stack)', () => {
    test('the English curriculum, four reviewed lessons and a fresh institute with learning on are prepared', async ({
        page,
    }) => {
        test.setTimeout(300_000);
        // The learner bundles never reach pdf.js, and the light Lottie player is loaded lazily only.
        assertBundleIsolation();

        curriculum = await publishCurriculum(page, RUN);
        const { A, B, C } = curriculum.concepts;
        await signIn(page, AUTHOR_EMAIL, PASSWORD);
        const png = (width: number, height: number) => ({
            name: 'picture.png',
            bytes: pngImage(width, height),
            mime: 'image/png',
        });
        const drawing = await uploadMedia(page, png(96, 64), `অক্ষরের কার্ড ${RUN}`);
        const picture1 = await uploadMedia(page, png(160, 120), `ভাত খাওয়ার ছবি ${RUN}`);
        const picture3 = await uploadMedia(page, png(120, 90), `দুধের কার্ড ${RUN}`);
        const narration = await uploadMedia(
            page,
            { name: 'narration.mp3', bytes: silentMp3(1200), mime: 'audio/mpeg' },
            `বাক্যের বর্ণনা ${RUN}`,
        );
        lottieMediaId = await uploadMedia(
            page,
            { name: 'rolling-ball.json', bytes: Buffer.from(lottieJson({ frames: 150 })), mime: 'application/json' },
            `গড়িয়ে চলা বল ${RUN}`,
        );

        const versions = {
            A: await createLesson(page, {
                curriculumId: curriculum.curriculumId,
                anchor: 'concept',
                conceptIds: [A.id],
                title: LESSON_A,
                blocks: { primary: 'default', drawing: 'default' },
                drawingImage: drawing,
                questions: SEEDED.A.map((question) => questionInput(question, A.id)),
            }),
            B: await createLesson(page, {
                curriculumId: curriculum.curriculumId,
                anchor: 'topic',
                topicId: curriculum.topics.B,
                conceptIds: [B.id],
                title: LESSON_B,
                blocks: { primary: 'default' },
                questions: SEEDED.B.map((question) => questionInput(question, B.id)),
            }),
            C: await createLesson(page, {
                curriculumId: curriculum.curriculumId,
                anchor: 'topic',
                topicId: curriculum.topics.C,
                conceptIds: [C.id],
                title: LESSON_C,
                slides: {
                    primary: [
                        {
                            type: 'image',
                            visual: picture1,
                            alt: SLIDE_1.alt,
                            caption: SLIDE_1.caption,
                            narration,
                            transcript: SLIDE_1.transcript,
                            hold: 20,
                        },
                        { type: 'lottie', visual: lottieMediaId, alt: SLIDE_2_ALT, hold: 4, stillFrame: 'last' },
                        { type: 'image', visual: picture3, alt: SLIDE_3_ALT, hold: 6 },
                    ],
                },
                blocks: {
                    simpler_words: [headingBlock(SIMPLER.heading), paragraph(SIMPLER.first), paragraph(SIMPLER.second)],
                    real_life: 'default',
                    small_steps: 'default',
                },
                questions: SEEDED.C.map((question) => questionInput(question, C.id)),
            }),
            refresher: await createLesson(page, {
                curriculumId: curriculum.curriculumId,
                kind: 'refresher',
                anchor: 'concept',
                conceptIds: [C.id],
                title: REFRESHER_C,
                blocks: { primary: 'default' },
                questions: SEEDED.refresherC.map((question) => questionInput(question, C.id)),
            }),
        };

        for (const id of Object.values(versions)) {
            expect((await transition(page, id, 'submit')).status).toBe('in_review');
        }

        await signIn(page, REVIEWER_EMAIL, PASSWORD);

        for (const [letter, id] of Object.entries(versions)) {
            const published = await transition(page, id, 'publish');
            expect(published.status).toBe('published');

            if (letter !== 'refresher') {
                contents[letter as 'A' | 'B' | 'C'] = published.content_id;
            }
        }

        instituteId = await createApprovedInstitute(page, {
            headName: 'শেখার পরীক্ষার প্রধান',
            headPhone: HEAD_PHONE,
            headPassword: HEAD_PASSWORD,
            instituteName: INSTITUTE,
            eiin: `6${RUN}`,
        });
        const base = `/api/v1/institutes/${instituteId}`;
        const year = new Date().getFullYear() + 1;
        const session = await ok(
            await call(page, 'POST', `${base}/academic-sessions`, {
                name: `${RUN}-শেখা`,
                starts_on: `${year}-01-01`,
                ends_on: `${year}-12-31`,
            }),
        );
        const catalog = await ok(await call(page, 'GET', `${base}/academic-catalog`));
        const level = catalog.levels.find((entry: { key: string }) => entry.key === 'nctb_class_3');
        const sessionClass = await ok(
            await call(page, 'POST', `${base}/academic-sessions/${session.id}/classes`, {
                academic_level_id: level.id,
            }),
        );
        const english = sessionClass.subjects.find(
            (entry: { subject: { key: string } }) => entry.subject.key === 'english',
        );
        expect(english, 'Class 3 is added with its compulsory subjects, including English').toBeTruthy();
        classSubjectId = english.id;
        const section = await ok(
            await call(page, 'POST', `${base}/session-classes/${sessionClass.id}/sections`, { name: 'ক' }),
        );
        const student = await createStudent(page, instituteId, HEAD_PASSWORD, STUDENT_NAME, {
            displayName: GUARDIAN_NAME,
            phone: GUARDIAN_PHONE,
            relationship: 'mother',
        });
        studentUsername = student.username;
        expect(student.guardian?.state).toBe('created');
        await ok(
            await call(page, 'POST', `${base}/enrollments`, {
                membership_id: student.membershipId,
                class_section_id: section.id,
            }),
        );
        const draft = await ok(await call(page, 'GET', `${base}/academic-sessions/${session.id}`));
        await ok(
            await call(page, 'POST', `${base}/academic-sessions/${session.id}/activate`, { version: draft.version }),
        );

        // Learning starts off (D-156): the Global Admin turns it on for this institute.
        await enableLearning(page, instituteId, true);

        await signIn(page, studentUsername, student.temporaryPassword, 'username');
        await changeFirstPassword(page, student.temporaryPassword, STUDENT_PASSWORD);
        await rememberSession(page, studentUsername);
        await signIn(page, GUARDIAN_PHONE, student.guardian?.temporaryPassword ?? '', 'phone');
        await changeFirstPassword(page, student.guardian?.temporaryPassword ?? '', GUARDIAN_PASSWORD);
        await rememberSession(page, GUARDIAN_PHONE);
    });

    test('the student finds lesson C by its page and plays its slides by hand and by themselves', async ({ page }) => {
        test.setTimeout(300_000);
        const session = watch(page);
        const log = session.log;
        const lottieChunk = lottieFile();
        const lottieRequests = () => log.filter((request) => request.url.endsWith(lottieChunk));
        const lottieData = () => log.filter((request) => request.url.endsWith(`/media/${lottieMediaId}`));

        markStep('10');
        await learnerSignIn(page, studentUsername, STUDENT_PASSWORD, true);
        await page.getByRole('link', { name: `${INSTITUTE} — শিক্ষার্থী প্যানেল` }).click();
        await expect(page).toHaveURL(new RegExp(`/student/${instituteId}$`));
        const workspace = page
            .locator('section')
            .filter({ has: page.getByRole('heading', { name: 'শেখা ও অগ্রগতি' }) });
        await expect(workspace).toContainText('তোমার শ্রেণির পাঠগুলো স্লাইডে দেখো');
        await workspace.getByTestId('workspace-learn').click();
        await expect(page).toHaveURL(new RegExp(`/student/${instituteId}/learn$`));
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('শেখা');
        await expect(page.getByTestId('reward-summary')).toContainText('মোট ০টি তারা');
        // A first-time child is invited to a first day, never to “start again”.
        await expect(page.getByTestId('reward-summary')).toContainText('আজ তোমার প্রথম শেখার দিন হোক!');
        await expect(page.getByTestId('reward-summary')).not.toContainText('নতুন করে শুরু');
        const englishCard = page
            .locator('section.learn-subject')
            .filter({ has: page.getByRole('heading', { level: 3, name: ENGLISH, exact: true }) });
        await expect(englishCard).toContainText(curriculum.textbookTitle);
        // Placed lessons only (the refresher is not a lesson), the same count as on the progress page.
        await expect(englishCard).toContainText('৩টি পাঠের ০টি শেষ');
        // A subject without placed lessons says so the same way whether or not it has a textbook.
        await expect(page.locator('section.learn-subject').filter({ hasText: '০টি পাঠের' })).toHaveCount(0);
        await expect(page.getByText(`${CLASS_3}, শাখা ক`, { exact: false })).toBeVisible();
        await shot(page, 'student-learn-home', 'Learn: the subjects of this year’s class', STUDENT_ROLE);

        markStep('11');
        await englishCard.getByRole('link', { name: 'বিষয়টি খোলো' }).click();
        await expect(page).toHaveURL(new RegExp(`/learn/subjects/${classSubjectId}$`));
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`${ENGLISH} — ${CLASS_3}`);
        const search = page.getByTestId('page-search');
        await search.locator('input[name="textbook_page"]').fill('১৭');
        await search.getByRole('button', { name: 'পৃষ্ঠা খুঁজুন' }).click();
        await expect(page).toHaveURL(/textbook_page=17$/);
        await expect(page.getByText('পৃষ্ঠা ১৭-এর বিষয়, প্রশ্ন ও পাঠ দেখানো হচ্ছে।')).toBeVisible();
        const topicC = page
            .locator('section.library-topic')
            .filter({ has: page.getByRole('heading', { level: 3, name: TOPIC_C_TITLE }) });
        await expect(topicC.getByRole('link', { name: LESSON_C })).toBeVisible();
        await expect(topicC.locator('.library-status')).toHaveText('নতুন');
        await expect(page.locator('section.library-topic').filter({ hasText: TOPIC_B_TITLE })).toHaveCount(0);
        await shot(page, 'student-subject-page-search', 'Class 3 English, page ১৭', STUDENT_ROLE);

        markStep('12');
        await topicC.getByRole('link', { name: LESSON_C }).click();
        runC = await onRunPage(page);
        await expect(lessonPlayer(page)).toHaveAttribute('data-stage', 'explaining');
        await expect(page.getByTestId('variant-heading')).toHaveText('পাঠের ব্যাখ্যা');
        await expect(player(page)).toHaveAttribute('data-state', 'choosing');
        await expect(player(page)).toContainText('কীভাবে দেখতে চাও?');
        const run = await ok(await call(page, 'GET', `${learnBase()}/runs/${runC}`));
        assertNoLeak(run, 'L6');
        expect(run.lesson.document_sha256).toBeNull();
        expect(run.lesson.variants.map((variant: { variant: string }) => variant.variant)).toEqual(['primary']);
        const deck = run.lesson.variants[0].deck;
        expect(deck.source).toBe('slides');
        expect(deck.slides.map((slide: { kind: string; hold_ms: number }) => [slide.kind, slide.hold_ms])).toEqual([
            ['image', 20000],
            ['lottie', 5000],
            ['image', 6000],
        ]);
        expect(deck.slides[1].visual).toMatchObject({
            kind: 'lottie',
            mime_type: 'application/json',
            duration_ms: 5000,
        });

        await player(page).getByTestId('slide-start-manual').click();
        await expect(player(page)).toHaveAttribute('data-mode', 'manual');
        await expect(player(page)).toHaveAttribute('data-state', 'paused');
        await expect(player(page)).toHaveAttribute('data-slide', '1');
        // A narrated slide keeps its transcript on screen before the narration plays.
        await expect(player(page).getByTestId('slide-caption')).toHaveText(SLIDE_1.transcript);
        await expect(player(page).getByTestId('slide-narration')).toHaveAttribute('data-narration', 'idle');
        await expect(player(page).locator('.slide-figure__caption')).toHaveText(SLIDE_1.caption);
        await expect(player(page).locator('.slide-figure__image')).toHaveAttribute('alt', SLIDE_1.alt);
        const previous = player(page).getByTestId('slide-previous');
        await expect(previous).toHaveAttribute('aria-disabled', 'true');
        await previous.focus();
        await expect(previous).toBeFocused();
        await expect
            .poll(() =>
                player(page)
                    .locator('.slide-figure__image')
                    .evaluate((img: HTMLImageElement) => img.naturalWidth),
            )
            .toBe(160);
        expect(lottieRequests(), 'no lottie chunk before autoplay or a Lottie slide').toEqual([]);
        expect(lottieData()).toEqual([]);
        await shot(page, 'lesson-player-primary', 'A lesson as slides: the child moves on with “Next”', STUDENT_ROLE);

        markStep('13');
        const toggle = player(page).getByTestId('slide-autoplay-toggle');
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-pressed', 'true');
        await expect(player(page)).toHaveAttribute('data-mode', 'autoplay');
        await expect(player(page)).toHaveAttribute('data-state', 'playing');
        await expect(player(page).getByTestId('slide-narration')).toHaveAttribute('data-narration', 'playing');
        await expect(player(page).getByTestId('slide-caption')).toHaveText(SLIDE_1.transcript);
        // Autoplay looks one slide ahead: the lottie chunk and slide 2's data are fetched now, from L10.
        await expect.poll(() => lottieRequests().length).toBeGreaterThan(0);
        await expect.poll(() => lottieData().length).toBeGreaterThan(0);
        expect(lottieData().every((request) => L10().test(request.url))).toBe(true);
        await expect(player(page)).toHaveAttribute('data-slide', '1');
        await shot(
            page,
            'slide-player-autoplay',
            'Slides that play by themselves, with narration and captions',
            STUDENT_ROLE,
        );
        await expect(player(page)).toHaveAttribute('data-slide', '1');

        // The Lottie slide holds for the animation's whole length, then moves on by itself (D-180).
        const t0 = Date.now();
        await player(page).getByTestId('slide-next').click();
        await expect(player(page)).toHaveAttribute('data-slide', '2');
        const animation = player(page).getByTestId('slide-lottie');
        await expect(animation).not.toHaveAttribute('data-animation', 'loading', { timeout: 10_000 });
        await expect(animation).toHaveAttribute('data-animation', 'playing');
        const playPause = player(page).getByTestId('slide-play-pause');
        await playPause.click();
        await expect(player(page)).toHaveAttribute('data-state', 'paused');
        await expect(animation).toHaveAttribute('data-animation', 'paused');
        await playPause.click();
        await expect(player(page)).toHaveAttribute('data-state', 'playing');
        const wait = t0 + 3_000 - Date.now();

        if (wait > 0) {
            await page.waitForTimeout(wait);
        }

        expect(await player(page).getAttribute('data-slide'), 'still on slide 2 three seconds after Next').toBe('2');
        await expect(player(page)).toHaveAttribute('data-slide', '3', { timeout: 10_000 });
        await playPause.click();
        await expect(player(page)).toHaveAttribute('data-state', 'paused');

        markStep('14');
        const confusion = page.waitForResponse(
            (response) => response.url().endsWith(`/runs/${runC}/confusions`) && response.request().method() === 'POST',
        );
        await page.getByTestId('explain-again').click();
        const simpler = (await (await confusion).json()).data;
        expect(simpler.variant.variant).toBe('simpler_words');
        expect(simpler.variant.deck.source).toBe('blocks');
        await expect(page.locator('.variant-notice')).toHaveText('এবার অন্যভাবে বলি');
        await expect(page.getByTestId('variant-heading')).toHaveText('আরও সহজ কথায়');
        await expect(page.getByTestId('variant-heading')).toBeFocused();
        await expect(player(page)).toHaveAttribute('data-source', 'blocks');
        await expect(player(page)).toHaveAttribute('data-mode', 'autoplay');
        await player(page).getByTestId('slide-autoplay-toggle').click();
        await expect(player(page).getByTestId('slide-autoplay-toggle')).toHaveAttribute('aria-pressed', 'false');
        await expect(player(page)).toHaveAttribute('data-mode', 'manual');
        await expect(player(page)).toHaveAttribute('data-slide', '1');
        await expect(player(page).locator('.slide-group')).toContainText(SIMPLER.first);
        await shot(page, 'lesson-explain-again', '“I didn’t understand”: the simpler-words slides', STUDENT_ROLE);

        markStep('15');
        for (const [variant, title] of [
            ['real_life', 'জীবনের উদাহরণে'],
            ['small_steps', 'ছোট ছোট ধাপে'],
        ] as const) {
            const again = page.waitForResponse(
                (response) =>
                    response.url().endsWith(`/runs/${runC}/confusions`) && response.request().method() === 'POST',
            );
            await page.getByTestId('explain-again').click();
            expect((await (await again).json()).data.run.current_variant).toBe(variant);
            await expect(page.getByTestId('variant-heading')).toHaveText(title);
            await expect(player(page)).toHaveAttribute('data-mode', 'manual');
        }

        const help = page.getByTestId('help-card');
        await expect(help).toContainText('বড় কাউকে বা শিক্ষককে জিজ্ঞেস করো — তাঁরা সাহায্য করতে চান');
        await expect(page.getByTestId('explain-again')).toBeVisible();
        await expect(page.getByTestId('show-me')).toBeVisible();
        const state = await ok(await call(page, 'GET', `${learnBase()}/runs/${runC}`));
        expect(state.all_variants_seen).toBe(true);
        expect(state.help).toEqual({ kind: 'ask_adult' });
        await shot(
            page,
            'lesson-all-explanations-help',
            'Every explanation seen: help alongside the button',
            STUDENT_ROLE,
        );
        // The run's media stream privately: a picture, the Lottie data as JSON and the narration.
        for (const [medium, type] of [
            [deck.slides[0].visual, 'image/webp'],
            [deck.slides[1].visual, 'application/json'],
            [deck.slides[0].narration, 'audio/mpeg'],
        ] as const) {
            expect(`${ORIGIN}${medium.url}`).toMatch(L10());
            const streamed = await call(page, 'GET', medium.url);
            expect(streamed.status()).toBe(200);
            expect(streamed.headers()['content-type']).toContain(type);
            expect(streamed.headers()['cache-control']).toContain('private');
        }

        await session.finish();
    });

    test('round one: a gentle mistake, a simpler explanation, keyboard pairs with a star, a blank, explained again', async ({
        page,
    }) => {
        test.setTimeout(300_000);
        await page.addInitScript(() => {
            const counter = window as unknown as { __pointerdowns: number };
            counter.__pointerdowns = 0;
            window.addEventListener('pointerdown', () => (counter.__pointerdowns += 1), true);
        });
        const session = watch(page);
        await signIn(page, studentUsername, STUDENT_PASSWORD, 'username');
        await page.goto(`/student/${instituteId}/learn/runs/${runC}`);
        await expect(lessonPlayer(page)).toHaveAttribute('data-stage', 'explaining');
        await expect(page.getByTestId('variant-heading')).toHaveText('ছোট ছোট ধাপে');
        await player(page).getByTestId('slide-start-manual').click();

        markStep('16');
        const opened = page.waitForResponse(
            (response) => response.url().endsWith(`/runs/${runC}/checks`) && response.request().method() === 'POST',
        );
        await page.getByTestId('show-me').click();
        expect((await (await opened).json()).data.round.number).toBe(1);
        await expect(lessonPlayer(page)).toHaveAttribute('data-stage', 'checking');
        await expect(page.locator('.learn-round__counter')).toHaveText('প্রশ্ন ১ / ৩');
        await expect(currentQuestion(page)).toHaveAttribute('data-type', 'choice');
        await expect(currentQuestion(page).getByTestId('game-choice')).toBeVisible();
        expect(await currentPrompt(page)).toBe(SEEDED.C[0]!.prompt);
        await shot(
            page,
            'check-question',
            '“Got it? Then show me”: tap the right answer, question 1 of 3',
            STUDENT_ROLE,
        );

        markStep('17');
        const choicePrompt = await currentPrompt(page);
        const sentWrong = page.waitForRequest(
            (request) => request.url().endsWith(`/runs/${runC}/answers`) && request.method() === 'POST',
        );
        const answeredWrong = page.waitForResponse((response) => isAnswer(response, runC));
        const wrongChoice = (await answerByLabel(page, choicePrompt, 'wrong')) as string;
        const request = await sentWrong;
        const original = await answeredWrong;
        expect(original.status()).toBe(200);
        expect(original.headers()['idempotent-replayed']).toBe('false');
        const originalBody = await original.json();
        expect(originalBody.data.question.answer).toMatchObject({
            correct: false,
            feedback: feedbackFor(choicePrompt, wrongChoice),
        });
        const feedback = page.getByTestId('answer-feedback');
        await expect(feedback).toContainText('এখনো হয়নি — চলো কারণটা দেখি');
        await expect(feedback).toContainText(feedbackFor(choicePrompt, wrongChoice)!);
        await expect(feedback).toBeFocused();
        // Nothing on the page names or marks the right answer.
        await expect(lessonPlayer(page)).not.toContainText('সঠিক উত্তর');
        await expect(lessonPlayer(page).locator('.learn-icon--check')).toHaveCount(0);
        await expect(page.getByTestId('celebration')).toHaveCount(0);
        await shot(page, 'check-feedback-gentle', 'A mistake with its simple reason, without the answer', STUDENT_ROLE);

        // The same request again is a replay: 200, marked, and the same body.
        const path = new URL(request.url()).pathname;
        const replay = await call(page, 'POST', path, request.postDataJSON() as Record<string, unknown>);
        expect(replay.status()).toBe(200);
        expect(replay.headers()['idempotent-replayed']).toBe('true');
        const replayBody = await replay.json();
        assertNoLeak(replayBody, 'the L9 replay');
        expect(withoutActivity(replayBody)).toEqual(withoutActivity(originalBody));

        markStep('18');
        const simplerAfter = page.waitForResponse(
            (response) => response.url().endsWith(`/runs/${runC}/confusions`) && response.request().method() === 'POST',
        );
        await page.getByTestId('simpler-after-mistake').click();
        const whileChecking = (await (await simplerAfter).json()).data;
        expect(whileChecking.run.status).toBe('checking');
        expect(whileChecking.variant.variant).toBe('simpler_words');
        await expect(lessonPlayer(page)).toHaveAttribute('data-stage', 'checking');
        await expect(lessonPlayer(page)).toHaveAttribute('data-substage', 'explain');
        await expect(page.getByTestId('variant-heading')).toHaveText('আরও সহজ কথায়');
        await expect(page.getByTestId('variant-heading')).toBeFocused();
        await expect(player(page)).toHaveAttribute('data-slide', '1');
        await expect(player(page)).toHaveAttribute('data-mode', 'manual');
        await shot(
            page,
            'wrong-answer-simpler',
            'After a mistake: a simpler explanation, then back to the questions',
            STUDENT_ROLE,
        );
        await page.getByTestId('back-to-questions').click();
        await expect(lessonPlayer(page)).not.toHaveAttribute('data-substage', 'explain');

        markStep('19');
        await expect(page.locator('.learn-round__counter')).toHaveText('প্রশ্ন ২ / ৩');
        await expect(currentQuestion(page)).toHaveAttribute('data-type', 'match');
        await page.evaluate(() => ((window as unknown as { __pointerdowns: number }).__pointerdowns = 0));
        const matchPrompt = await currentPrompt(page);
        const rights = ANSWERS.get(matchPrompt) as readonly string[];
        const groups = currentQuestion(page).locator('fieldset.learn-match__group');
        await expect(groups).toHaveCount(rights.length);
        const checkedTexts = () =>
            groups.evaluateAll((sets) =>
                sets.map(
                    (set) =>
                        set
                            .querySelector('input:checked')
                            ?.closest('label')
                            ?.querySelector('.learn-tile__text')
                            ?.textContent?.trim() ?? null,
                ),
            );

        // Keyboard only: focus a group's first choice, Space, then arrows to the right text.
        for (const [index, target] of rights.entries()) {
            const radios = groups.nth(index).getByRole('radio');
            const labels = (await groups.nth(index).locator('.learn-tile__text').allTextContents()).map((text) =>
                text.trim(),
            );
            const steps = labels.indexOf(target);
            expect(steps).toBeGreaterThanOrEqual(0);
            const before = await checkedTexts();
            await radios.first().focus();
            await page.keyboard.press('Space');

            for (let step = 0; step < steps; step++) {
                await page.keyboard.press('ArrowDown');
            }

            await expect(groups.nth(index).getByRole('radio', { name: target, exact: true })).toBeChecked();
            const after = await checkedTexts();
            // Arrowing through one group leaves every other group's choice as it was.
            expect(after.filter((_, position) => position !== index)).toEqual(
                before.filter((_, position) => position !== index),
            );
        }

        const lastPair = (SEEDED.C[1] as { pairs: { left: string; right: string }[] }).pairs.at(-1)!;
        await expect(currentQuestion(page).locator('p[aria-live="polite"]')).toHaveText(
            `${lastPair.left} — ${lastPair.right}`,
        );
        await shot(page, 'game-match-pairs', 'Match the pairs', STUDENT_ROLE);

        markStep('20');
        const submitMatch = currentQuestion(page).getByTestId('check-submit');
        const sentMatch = page.waitForRequest(
            (candidate) => candidate.url().endsWith(`/runs/${runC}/answers`) && candidate.method() === 'POST',
        );
        const answeredMatch = page.waitForResponse((response) => isAnswer(response, runC));
        await submitMatch.focus();
        expect(await page.evaluate(() => (window as unknown as { __pointerdowns: number }).__pointerdowns)).toBe(0);
        await page.keyboard.press('Enter');
        const matchRequest = await sentMatch;
        const matchBody = await (await answeredMatch).json();
        expect(await page.evaluate(() => (window as unknown as { __pointerdowns: number }).__pointerdowns)).toBe(0);
        expect(matchBody.data.question.answer.correct).toBe(true);
        expect(matchBody.data.rewards).toEqual({
            stars: 1,
            awards: [{ reason: 'correct_answer', amount: 1 }],
            badges: [],
        });
        const celebration = page.getByTestId('celebration');
        await expect(celebration).toContainText('ঠিক হয়েছে!');
        await expect(celebration).toContainText('+১ তারা!');
        await shot(page, 'answer-celebration', 'A right answer: a star and a small celebration', STUDENT_ROLE);

        const matchReplay = await call(
            page,
            'POST',
            new URL(matchRequest.url()).pathname,
            matchRequest.postDataJSON() as Record<string, unknown>,
        );
        expect(matchReplay.status()).toBe(200);
        expect(matchReplay.headers()['idempotent-replayed']).toBe('true');
        const matchReplayBody = await matchReplay.json();
        expect(withoutActivity(matchReplayBody)).toEqual(withoutActivity(matchBody));
        expect(matchReplayBody.data.rewards).toEqual(matchBody.data.rewards);
        expect((await ok(await call(page, 'GET', `${learnBase()}/rewards`))).stars.total).toBe(1);

        markStep('21');
        await nextQuestion(page);
        await expect(page.locator('.learn-round__counter')).toHaveText('প্রশ্ন ৩ / ৩');
        await expect(currentQuestion(page)).toHaveAttribute('data-type', 'blank');
        const blankPrompt = await currentPrompt(page);
        const wrongTile = (await answerByLabel(page, blankPrompt, 'wrong', { submit: false })) as string;
        await expect(currentQuestion(page).getByTestId('blank-slot')).toContainText(wrongTile);
        await shot(page, 'game-fill-blank', 'Fill in the blank', STUDENT_ROLE);
        const closing = page.waitForResponse((response) => isAnswer(response, runC));
        await currentQuestion(page).getByTestId('check-submit').click();
        const closed = (await (await closing).json()).data;
        expect(closed.question.answer.correct).toBe(false);
        // Round one closes with 1 of 3 right: not passed, so the run explains again another way.
        expect(closed.run.status).toBe('explaining');
        expect(closed.run.rounds_used).toBe(1);
        expect(closed.run.current_variant).toBe('real_life');
        expect(closed.variant.variant).toBe('real_life');

        markStep('22');
        await expect(lessonPlayer(page)).toHaveAttribute('data-stage', 'explaining');
        await expect(page.locator('.variant-notice')).toHaveText('চলো, আরেকভাবে বুঝি');
        await expect(page.getByTestId('variant-heading')).toHaveText('জীবনের উদাহরণে');
        await expect(page.getByTestId('variant-heading')).toBeFocused();
        await expect(page.getByTestId('answer-feedback')).toContainText(feedbackFor(blankPrompt, wrongTile)!);
        await expect(player(page)).toHaveAttribute('data-mode', 'manual');
        await expect(player(page)).toHaveAttribute('data-slide', '1');
        await shot(page, 'round-explained-again', 'Not yet: explained again another way', STUDENT_ROLE);
        await session.finish();
    });

    test('round two is not yet passed: the review, one star and an offer to go back a step', async ({ page }) => {
        test.setTimeout(240_000);
        const session = watch(page);
        await signIn(page, studentUsername, STUDENT_PASSWORD, 'username');
        await page.goto(`/student/${instituteId}/learn/runs/${runC}`);
        await expect(page.getByTestId('variant-heading')).toHaveText('জীবনের উদাহরণে');

        markStep('23');
        await page.getByTestId('show-me').click();
        await expect(lessonPlayer(page)).toHaveAttribute('data-stage', 'checking');
        await expect(page.locator('.learn-round__counter')).toHaveText('প্রশ্ন ১ / ৩');
        await expect(currentQuestion(page)).toHaveAttribute('data-type', 'order');
        const orderPrompt = await currentPrompt(page);
        const game = currentQuestion(page).getByTestId('game-order');
        const arranged = (await answerByLabel(page, orderPrompt, 'wrong', { submit: false })) as string[];
        const cards = game.getByTestId('order-card');
        // "Later" and "earlier" move a card; a move that cannot act stays focusable and does nothing.
        await cards.first().locator('[data-move="later"]').click();
        await expect(cards.nth(1).locator('.learn-order__text')).toHaveText(arranged[0]!);
        await cards.nth(1).locator('[data-move="earlier"]').click();
        await expect(cards.locator('.learn-order__text')).toHaveText(arranged);
        await expect(cards.first().locator('[data-move="earlier"]')).toHaveAttribute('aria-disabled', 'true');
        await cards.first().locator('[data-move="earlier"]').focus();
        await expect(cards.first().locator('[data-move="earlier"]')).toBeFocused();
        await shot(page, 'game-put-in-order', 'Put in order', STUDENT_ROLE);
        const orderAnswered = page.waitForResponse((response) => isAnswer(response, runC));
        await currentQuestion(page).getByTestId('check-submit').click();
        const orderBody = (await (await orderAnswered).json()).data;
        expect(orderBody.question.answer).toMatchObject({ correct: false, feedback: feedbackFor(orderPrompt) });
        await expect(page.getByTestId('answer-feedback')).toContainText(feedbackFor(orderPrompt)!);

        markStep('24');
        await nextQuestion(page);
        await expect(currentQuestion(page)).toHaveAttribute('data-type', 'number');
        await answer(page, runC, 'wrong');
        await expect(page.getByTestId('answer-feedback')).toContainText(feedbackFor(await currentPrompt(page))!);
        await nextQuestion(page);
        await expect(currentQuestion(page)).toHaveAttribute('data-type', 'choice');
        const last = await answer(page, runC, 'wrong');
        expect(last.run.status).toBe('completed');
        expect(last.run.outcome).toBe('not_yet');
        expect(last.run.result.rewards).toEqual({
            stars: 1,
            awards: [{ reason: 'correct_answer', amount: 1 }],
            badges: [],
        });
        expect(last.run.result.next).toMatchObject({ type: 'foundation_offer' });
        expect(last.run.result.next.concept.learning_concept_id).toBe(curriculum.concepts.C.id);
        expect(last.run.review).toHaveLength(6);
        expect(last.run.review_withheld).toBe(0);

        await expect(lessonPlayer(page)).toHaveAttribute('data-stage', 'completed');
        const result = page.getByTestId('run-result');
        await expect(result.getByRole('heading', { level: 2 })).toHaveText(
            'এখনো পুরোটা হয়নি — আরেকটু অনুশীলন করলেই হবে',
        );
        await expect(result.getByRole('heading', { level: 2 })).toBeFocused();
        // The last question's feedback gives way to the result; its reason is in the answer review below.
        await expect(page.getByTestId('answer-feedback')).toHaveCount(0);
        await expect(page.getByTestId('celebration')).toHaveCount(0);
        await expect(result.locator('.learn-concept').filter({ hasText: curriculum.concepts.C.name })).toContainText(
            'আরেকটু সাহায্য লাগবে',
        );
        await expect(page.getByTestId('run-rewards')).toContainText('+১ তারা!');
        await expect(page.getByTestId('run-rewards')).toContainText('প্রশ্নের ঠিক উত্তর: +১');
        const review = page.getByTestId('run-review');
        await expect(review).toContainText('উত্তরগুলো আজকের দিন শেষ হওয়া পর্যন্ত এখানে দেখা যাবে।');
        const orderReview = review.locator('.run-review__item[data-type="order"]');
        // Every type shows the child's answer first, then the right one.
        await expect(orderReview.locator('.run-review__orders .run-review__label')).toHaveText([
            'তোমার উত্তর',
            'সঠিক উত্তর',
        ]);
        await expect(orderReview.locator('[data-answer="given"] .run-review__order li')).toHaveText(arranged);
        await expect(orderReview.locator('[data-answer="right"] .run-review__order li')).toHaveText(
            ANSWERS.get(orderPrompt) as string[],
        );
        for (const item of await review.locator('.run-review__item').all()) {
            await expect(item.locator('[data-answer]').first()).toHaveAttribute('data-answer', 'given');
        }
        const next = page.getByTestId('next-step');
        await expect(next).toHaveAttribute('data-next', 'foundation_offer');
        await expect(next).toContainText(
            `চলো দেখি “${curriculum.concepts.C.name}”-এর আগের কোন ধাপটা ঝালিয়ে নিলে সহজ হবে`,
        );
        await shot(
            page,
            'run-result-foundation-offer',
            'Round 2 not yet: the review and an offer to go back a step',
            STUDENT_ROLE,
        );
        await session.finish();
    });

    test('learner routes refuse the Institute Admin (403) and are not found for the guardian (404)', async ({
        page,
    }) => {
        await signIn(page, HEAD_PHONE, HEAD_PASSWORD);

        for (const path of [learnBase(), `${learnBase()}/rewards`]) {
            const refused = await call(page, 'GET', path);
            expect(refused.status(), path).toBe(403);
            expect((await refused.json()).code).toBe('auth.forbidden');
        }

        await signIn(page, GUARDIAN_PHONE, GUARDIAN_PASSWORD, 'phone');

        for (const path of [learnBase(), `${learnBase()}/rewards`]) {
            expect((await call(page, 'GET', path)).status(), path).toBe(404);
        }
    });

    test('the guardian sees this week in simple words', async ({ page }) => {
        const session = watch(page);
        markStep('25');
        await learnerSignIn(page, GUARDIAN_PHONE, GUARDIAN_PASSWORD);
        await page.goto('/guardian');
        await page.getByRole('link', { name: STUDENT_NAME, exact: true }).first().click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('সন্তানের তথ্য');
        const card = page.getByTestId('child-learning-card');
        await expect(card).toContainText('গত ৭ দিনের ১ দিন শিখেছে');
        await expect(card).toContainText('এই সপ্তাহে ১টি তারা পেয়েছে');
        await expect(card.locator('p').filter({ hasText: 'আরেকটু সাহায্য লাগবে:' })).toContainText(
            curriculum.concepts.C.name,
        );
        await expect(card.getByTestId('child-learning-paused')).toHaveCount(0);
        await expect(card.getByTestId('child-learning-not-here')).toHaveCount(0);
        await expect(card).not.toContainText('%');
        await shot(page, 'guardian-child-learning', 'Guardian: this week, in simple words', GUARDIAN_ROLE);
        await session.finish();
    });

    test('the foundation walk probes B and A, teaches A and B and fixes C', async ({ page }) => {
        test.setTimeout(420_000);
        const session = watch(page);
        const { A, B, C } = curriculum.concepts;
        await signIn(page, studentUsername, STUDENT_PASSWORD, 'username');

        markStep('26');
        await page.goto(`/student/${instituteId}/learn/runs/${runC}`);
        await page.getByTestId('next-step').getByRole('button', { name: 'আগের ধাপে চলো' }).click();
        await expect(page).toHaveURL(/\/learn\/remediations\/[0-9a-z]{26}$/i);
        remediationId = new URL(page.url()).pathname.split('/').pop() ?? '';
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('আগের ধাপে ফিরে দেখা');
        await expect(page.locator('#walk-root')).toHaveText(`${C.name} সহজ করতে আগের ধাপগুলো দেখি`);
        const path = page.getByTestId('remediation-path');
        // First the earlier step to check, then the idea it helps with.
        await expect(path.locator('li')).toHaveText([`আগে ${B.name}`, `তারপর ${C.name}`]);
        await expect(path.locator('[aria-current="step"]')).toContainText(B.name);
        await expect(page.locator('.learn-card__lead').first()).toHaveText(`${B.name} নিয়ে দুটি ছোট প্রশ্ন`);
        await shot(page, 'remediation-path', 'Going back: first the earlier steps', STUDENT_ROLE);

        markStep('27');
        await page.getByTestId('remediation-start').click();
        const probeB = await onRunPage(page);
        await expect(lessonPlayer(page)).toHaveAttribute('data-stage', 'checking');
        await expect(page.locator('.lesson-player__heading')).toHaveText(`চলো দেখি ${B.name} কতটা মনে আছে`);
        await expect(page.locator('.lesson-player__banner')).toHaveText(`আগের ধাপে ফিরে দেখা · এখন: ${B.name}`);
        await answer(page, probeB, 'wrong');
        // A probe teaches through the walk: no simpler explanation, no lesson link.
        await expect(page.getByTestId('simpler-after-mistake')).toHaveCount(0);
        await expect(page.getByTestId('lesson-again')).toHaveCount(0);
        await nextQuestion(page);
        const probeBDone = await answer(page, probeB, 'wrong');
        expect(probeBDone.run.status).toBe('completed');
        expect(probeBDone.run.review).toEqual([]);
        await backToWalk(page);

        const probeA = await openWalkStep(page, `${A.name} নিয়ে দুটি ছোট প্রশ্ন`);
        await expect(currentQuestion(page)).toHaveAttribute('data-type', 'number');
        const numberPrompt = await currentPrompt(page);
        const typed = bn((ANSWERS.get(numberPrompt) as number) + 2);
        await answer(page, probeA, 'wrong');
        await expect(currentQuestion(page).getByRole('textbox')).toHaveValue(typed);
        await expect(page.getByTestId('answer-feedback')).toContainText(feedbackFor(numberPrompt)!);
        await shot(
            page,
            'remediation-probe-number',
            'Two short questions about an earlier step (Bengali digits)',
            STUDENT_ROLE,
        );
        await nextQuestion(page);
        await answer(page, probeA, 'wrong');
        await backToWalk(page);

        markStep('28');
        // Learn A: one "I didn't understand" shows the drawing deck, whose picture comes through L10.
        const learnA = await openWalkStep(page, `${A.name} পাঠটা দেখি`);
        await expect(lessonPlayer(page)).toHaveAttribute('data-stage', 'explaining');
        await player(page).getByTestId('slide-start-manual').click();
        await page.getByTestId('explain-again').click();
        await expect(page.getByTestId('variant-heading')).toHaveText('ছবি এঁকে');
        const picture = player(page).locator('img').first();
        await picture.scrollIntoViewIfNeeded();
        await expect(picture).toHaveAttribute('src', new RegExp(`/learning/runs/${learnA}/media/[0-9a-z]{26}$`, 'i'));
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
        await page.getByTestId('show-me').click();
        const learnADone = await playRound(page, learnA, 'right', 2);
        expect(learnADone.run.outcome).toBe('passed');
        await expect(page.getByTestId('run-rewards')).toContainText('নতুন ব্যাজ: প্রথম পাঠ শেষ');
        await backToWalk(page);

        const learnB = await openWalkStep(page, `${B.name} পাঠটা দেখি`);
        await page.getByTestId('show-me').click();
        expect((await playRound(page, learnB, 'right', 2)).run.outcome).toBe('passed');
        await backToWalk(page);

        const relearn = await openWalkStep(page, `এবার ${C.name} আবার দেখি`);
        // The relearn is the root itself: the banner names it as what the walk is on now, not as an earlier step.
        await expect(page.locator('.lesson-player__banner')).toHaveText(`আগের ধাপে ফিরে দেখা · এখন: ${C.name}`);
        await page.getByTestId('show-me').click();
        const fixed = await playRound(page, relearn, 'right', 3);
        expect(fixed.run.outcome).toBe('passed');
        expect(fixed.run.result.next).toMatchObject({ type: 'refresher_tomorrow' });
        expect(fixed.run.result.rewards.awards).toEqual([
            { reason: 'lesson_finished', amount: 3 },
            { reason: 'foundation_fixed', amount: 3 },
        ]);
        expect(fixed.run.result.rewards.badges.map((badge: { key: string }) => badge.key)).toEqual([
            'foundation_fixed',
        ]);
        // No per-question line ("no star for this question") is left above the result's stars.
        await expect(page.getByTestId('celebration')).toHaveCount(0);
        await expect(lessonPlayer(page)).not.toContainText('এবার এই প্রশ্নে তারা নেই');
        // The walk changed no state (D-164): the unchanged idea says its dots grow after tomorrow's refresher.
        const rootRow = page.getByTestId('run-result').locator('.learn-concept').filter({ hasText: C.name });
        await expect(page.getByTestId('run-result').getByRole('heading', { level: 2 })).toHaveText(
            'দারুণ! তুমি পাঠটা বুঝে গেছ',
        );
        await expect(rootRow).toContainText('আরেকটু সাহায্য লাগবে');
        await expect(rootRow.getByTestId('dots-after-refresher')).toHaveText('কালকের ছোট ঝালাইটা ঠিক হলে দাগ বাড়বে');
        const rewards = page.getByTestId('run-rewards');
        await expect(rewards).toContainText('+৬ তারা!');
        await expect(rewards).toContainText('পাঠ শেষ: +৩');
        await expect(rewards).toContainText('আগের ধাপ ঠিক করা: +৩');
        await expect(rewards).toContainText('নতুন ব্যাজ: আগের ধাপ ঠিক করেছি');
        const next = page.getByTestId('next-step');
        await expect(next).toHaveAttribute('data-next', 'refresher_tomorrow');
        await expect(next).toContainText('তারিখে একটা ছোট ঝালাই হবে।');
        await shot(
            page,
            'remediation-resolved',
            'The earlier steps are fixed: stars, a badge, and tomorrow’s refresher',
            STUDENT_ROLE,
        );

        const walk = await ok(await call(page, 'GET', `${learnBase()}/remediations/${remediationId}`));
        expect(walk).toMatchObject({ status: 'resolved', resolution: 'foundation_fixed' });
        expect(walk.steps.map((step: { outcome: string }) => step.outcome)).toEqual([
            'probe_failed',
            'probe_failed',
            'learn_passed',
            'learn_passed',
            'root_passed',
        ]);
        await page.goto(`/student/${instituteId}/learn/remediations/${remediationId}`);
        await expect(page.getByTestId('remediation-resolution')).toHaveText('দারুণ! আগের ধাপগুলো ঠিক হয়ে গেছে।');
        await session.finish();
    });

    test('progress and rewards: three lessons, 13 stars, two badges and a day studied', async ({ page }) => {
        const session = watch(page);
        const { A, B, C } = curriculum.concepts;
        await signIn(page, studentUsername, STUDENT_PASSWORD, 'username');

        markStep('29');
        await page.goto(`/student/${instituteId}/learn/progress`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('আমার অগ্রগতি');
        const english = page
            .getByTestId('progress-subject')
            .filter({ has: page.getByRole('heading', { level: 2, name: ENGLISH, exact: true }) });
        await expect(english).toContainText('৩টি পাঠের ৩টি শেষ');
        const concept = (name: string) => english.locator('.learn-concept').filter({ hasText: name });
        await expect(concept(C.name)).toContainText('আরেকটু সাহায্য লাগবে');
        await expect(concept(B.name)).toContainText('শিখছি');
        await expect(concept(A.name)).toContainText('শিখছি');
        await expect(concept(A.name)).toContainText('২য় শ্রেণির ধাপ');

        for (const name of [A.name, B.name, C.name]) {
            await expect(concept(name)).toContainText('ঝালাই আগামীকাল');
        }

        // "Learning" and "needs a little help" share one dot but differ in shape: the latter's open dots are dotted rings.
        const openDot = (state: string) =>
            page
                .locator('.learn-legend .concept-state[data-state="' + state + '"] .concept-state__dot:not(.is-filled)')
                .first()
                .evaluate((dot) => getComputedStyle(dot).strokeDasharray);
        expect(await openDot('learning')).toBe('none');
        expect(await openDot('struggling')).not.toBe('none');
        await shot(page, 'student-progress', 'My progress: ideas and tomorrow’s refresher', STUDENT_ROLE);

        markStep('30');
        await page.goto(`/student/${instituteId}/learn/rewards`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('আমার তারা ও ব্যাজ');
        const stars = page.getByTestId('star-total');
        await expect(stars.locator('.star-total__number')).toHaveText('১৩');
        await expect(stars).toContainText('এই সপ্তাহে ১৩টি তারা');
        await expect(stars).toContainText('আগের ধাপ ঠিক করা');
        const earned = page.getByTestId('badge-grid').getByTestId('badge-earned');
        expect(
            (await earned.evaluateAll((items) => items.map((item) => item.getAttribute('data-badge')))).sort(),
        ).toEqual(['first_lesson', 'foundation_fixed']);
        const streak = page.getByTestId('streak-strip');
        await expect(streak).toContainText('টানা ১ দিন শিখেছ');
        await expect(streak).toContainText('আজ শিখেছ');
        await expect(streak.locator('[aria-current="date"]')).toHaveAttribute('data-mark', 'studied');
        await expect(page.locator('main')).not.toContainText(GUARDIAN_NAME);
        const own = await ok(await call(page, 'GET', `${learnBase()}/rewards`));
        expect(own.stars.total).toBe(13);
        expect(own.streak).toMatchObject({ current: 1, studied_today: true });
        await shot(page, 'student-rewards', 'My stars, badges and days in a row', STUDENT_ROLE);
        await session.finish();
    });

    test('lessons paused by the school are explained on the account page', async ({ page }) => {
        // Phase 5's `class_insights` and `assessments` stay off as they are by default (O-11): the account page
        // names the feature of the refused page itself, whatever else is off.
        await enableLearning(page, instituteId, false);

        try {
            const session = watch(page);
            markStep('31');
            await signIn(page, studentUsername, STUDENT_PASSWORD, 'username');
            const refused = await call(page, 'GET', learnBase());
            expect(refused.status()).toBe(403);
            expect((await refused.json()).code).toBe('institute.feature_disabled');
            await page.goto(`/student/${instituteId}/learn`);
            await expect(page).toHaveURL(/\/account$/);
            await expect(
                page.getByText('এই প্রতিষ্ঠানে “শেখা ও অগ্রগতি” এখন বন্ধ, তাই পাতাটি আপাতত স্থগিত।'),
            ).toBeVisible();
            await shot(
                page,
                'learning-paused-notice',
                'Lessons paused by the school: explained on the account page',
                STUDENT_ROLE,
            );
            await page.goto(`/student/${instituteId}`);
            await expect(
                page.getByText('তোমার প্রতিষ্ঠান এখন শেখার অংশটি বন্ধ রেখেছে। চালু হলে এখানে দেখা যাবে।'),
            ).toBeVisible();
            await expect(page.getByTestId('workspace-learn')).toHaveCount(0);

            await signIn(page, GUARDIAN_PHONE, GUARDIAN_PASSWORD, 'phone');
            await page.goto('/guardian');
            await page.getByRole('link', { name: STUDENT_NAME, exact: true }).first().click();
            const card = page.getByTestId('child-learning-card');
            await expect(card.getByTestId('child-learning-paused')).toHaveText(
                'প্রতিষ্ঠান এখন শেখার অংশটি বন্ধ রেখেছে।',
            );
            // Paused changes no figure.
            await expect(card).toContainText('এই সপ্তাহে ১৩টি তারা পেয়েছে');
            expect(await violations(page)).toEqual([]);
            await session.finish();
        } finally {
            await enableLearning(page, instituteId, true);
        }
    });

    test('the slide player in the dark theme with reduced motion shows the animation’s still picture', async ({
        page,
    }) => {
        const session = watch(page);
        markStep('32');
        await page.emulateMedia({ colorScheme: 'dark', reducedMotion: 'reduce' });
        await signIn(page, studentUsername, STUDENT_PASSWORD, 'username');
        await page.goto(`/student/${instituteId}/learn/subjects/${classSubjectId}`);
        const topicC = page
            .locator('section.library-topic')
            .filter({ has: page.getByRole('heading', { level: 3, name: TOPIC_C_TITLE }) });
        await expect(topicC.locator('.library-status')).toHaveText('শেষ হয়েছে');
        await topicC.getByRole('link', { name: LESSON_C }).click();
        const fresh = await onRunPage(page);
        expect(fresh).not.toBe(runC);
        expect(await page.evaluate(() => window.matchMedia('(prefers-color-scheme: dark)').matches)).toBe(true);
        await player(page).getByTestId('slide-start-manual').click();
        await player(page).getByTestId('slide-next').click();
        await expect(player(page)).toHaveAttribute('data-slide', '2');
        const animation = player(page).getByTestId('slide-lottie');
        await expect(animation).not.toHaveAttribute('data-animation', 'loading', { timeout: 10_000 });
        await expect(animation).toHaveAttribute('data-animation', 'still');
        await expect(animation.getByRole('button', { name: 'ছবি চালু' })).toBeVisible();
        await expect(player(page)).toHaveAttribute('data-state', 'paused');
        // The stage stays a square inside the player, with the animation contained in it, at 1440 and 375 px.
        await expectLottieContained(page, animation, player(page), { square: true });
        await shot(page, 'lesson-player-dark', 'The slide player in the dark theme, with reduced motion', STUDENT_ROLE);
        await page.emulateMedia({ colorScheme: 'light' });
        await session.finish();
    });

    test('the whole learner flow fetched the lottie chunk first at step 13 and never pdf.js', () => {
        const chunk = lottieFile();
        const first = flow.find((request) => request.url.endsWith(chunk));
        expect(first?.step, 'the lottie chunk was first requested during step 13').toBe('13');
        const pdfjs = pdfjsFiles();
        expect(flow.filter((request) => pdfjs.some((file) => request.url.endsWith(file)))).toEqual([]);
        expect(
            flow
                .filter((request) => request.url.endsWith(`/media/${lottieMediaId}`))
                .every((request) => L10().test(request.url)),
        ).toBe(true);
    });
});
