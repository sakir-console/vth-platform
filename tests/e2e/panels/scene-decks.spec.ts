import { readFileSync } from 'node:fs';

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
    AUTHOR_EMAIL,
    bn,
    createLesson,
    enableLearning,
    heading,
    ok,
    type P4Curriculum,
    paragraph,
    publishCurriculum,
    readSentBodies,
    recordRequests,
    rememberSession,
    REVIEWER_EMAIL,
    sceneImporterFiles,
    signIn,
    staffSession,
    watchSentBodies,
    assertBundleIsolation,
} from '../support/learning';
import { capture, overflowProblems, writeIndex } from '../support/screenshots';
import { deflatedCopy, zipEntries } from '../support/slides';

/**
 * Full-stack interactive PowerPoint decks (owner decision O-16, docs/interactive-slides.md) against
 * vth_platform_test, from the Studio's one button to a child's game.
 *
 * The author chooses tests/Fixtures/pptx/robot-mission-scene.pptx (six slides: a Start button, a question with
 * wrong answers that show "try again" for 1.5 s, a right answer, Next and Bonus, a hidden bonus slide reached by a
 * link, a menu, and a last slide that ends the game). The .pptx is opened and drawn in the browser; only pictures
 * and the lesson's JSON go up. Before a file is chosen no importer chunk is loaded; files that cannot be used are
 * refused with their reason (and nothing is sent); a PowerPoint whose colours are CSS `url(…)` layers makes the
 * Studio fetch nothing, not even a request the page policy blocks. The saved scene survives a reload; the
 * reviewer plays it in the preview and publishes it; a Class 3 student plays it in a real browser: a wrong answer
 * shows "try again", a right answer goes on, the animations really run (Web Animations) and stop when paused or
 * with reduced motion, the keyboard alone plays it, Continue asks once, a phone held upright is told to turn
 * it, and nothing about the game is sent to the server. Axe scans of the Studio screen and the player.
 *
 * The scene stands alone in its way of explaining and every other way of the lesson is taken in decks.spec.ts,
 * so this file has a lesson, an institute and a student of its own.
 */
const PHASE = 4;
const INDEX_TITLE = 'Phase 4 — Learning, gamified slides and rewards';
const RUN = runSuffix();
const PASSWORD = adminPassword();
const LESSON = `রোবট মিশনের খেলা ${RUN}`;
const MEDIA_URL = `${ORIGIN}/api/v1/admin/media`;
const AUTHOR_ROLE = 'Content author';
const REVIEWER_ROLE = 'Content reviewer';
const STUDENT_ROLE = 'Student';

const ROBOT = 'tests/Fixtures/pptx/robot-mission-scene.pptx';
const EDGE = 'tests/Fixtures/pptx/scene-edge-cases.pptx';
const PAYLOADS = 'tests/Fixtures/pptx/colour-payloads.pptx';

/**
 * The player holds back a POINTER tap on a button that jumps for 350 ms after a slide appears (SCENE_SETTLE_MS,
 * D-247), so a double tap meant for the slide before cannot skip the question the child has just reached. The window
 * starts again when the slide's base picture arrives (a picture the browser did not already hold: `markShown`), and a
 * finger does nothing at all until the picture is here (`data-picture`, see `pictureHere`). A test that plays by mouse
 * waits for the picture and then this out before every tap that jumps; Enter and Space (a click with no pointer) are
 * never held.
 */
const SETTLE_WAIT_MS = 450;
/** What the fake-renderer parity test pins for the robot deck (SceneConverterParityTest): the real one must agree. */
const ROBOT_SCENE = JSON.parse(readFileSync('tests/Fixtures/scene/robot-mission.scene.json', 'utf8')) as {
    start: string;
    slides: {
        key: string;
        alt: string;
        layers: { key: string; media: string }[];
        hotspots: { key: string; label: string; x: number; y: number; w: number; h: number }[];
        animations: {
            layer: string;
            effect: { kind: string; dur: number; repeat: number | 'indefinite'; autoRev?: boolean };
        }[];
    }[];
};

/**
 * The edge-case deck (nine slides): a slide with no link at all (a tap anywhere goes on), a menu, a dead end, an answer
 * that reveals a Next, a slide that shakes, and a question of one small wrong answer on a slide that can also be
 * tapped anywhere to go on. What the fake-renderer parity test pins for it (SceneConverterParityTest).
 */
const EDGE_SCENE = JSON.parse(readFileSync('tests/Fixtures/scene/edge-cases.scene.json', 'utf8')) as {
    start: string;
    slides: { key: string; alt: string; hotspots: { key: string; label: string }[] }[];
};

/** What the page says while a PowerPoint file is still being prepared (studio.waitForImport, authoring.editor.saveWaitsForImport). */
const WAITS = {
    save: 'একটি PowerPoint ফাইল এখনো তৈরি হচ্ছে। তৈরি হয়ে গেলে সংরক্ষণ করতে পারবেন।',
    workflow:
        'একটি PowerPoint ফাইল এখনো তৈরি হচ্ছে। এগোনোর আগে সেটি তৈরি হওয়া পর্যন্ত অপেক্ষা করুন, অথবা থামিয়ে দিন।',
};

const SCENE = {
    lede: 'আপনার PowerPoint (.pptx) ফাইলটি বেছে নিন, সর্বোচ্চ ৩০ এমবি। এটি এখানেই ইন্টারঅ্যাকটিভ স্লাইড হয়ে যাবে, আর কিছু লিখতে হবে না। সর্বোচ্চ ৪০টি স্লাইড নেওয়া যায়। ফাইলের ভেতরের রেকর্ড করা বর্ণনা, স্লাইড বদলের ট্রানজিশন (Morph-সহ) ও ভিডিও এখনো আসে না।',
    choose: 'PowerPoint ফাইল বেছে নিন',
    replace: 'ফাইল বদলান',
    legacy: 'এটি পুরোনো .ppt ফাইল বা পাসওয়ার্ড দেওয়া প্রেজেন্টেশন। PowerPoint-এ খুলে পাসওয়ার্ড ছাড়া .pptx হিসেবে সংরক্ষণ (Save as) করে আবার বেছে নিন।',
    notPptx: 'একটি PowerPoint (.pptx) ফাইল বেছে নিন।',
    macro: 'এই ফাইলে ম্যাক্রো (নিজে নিজে চলা ছোট প্রোগ্রাম) থাকতে পারে (.pptm)। ম্যাক্রো ছাড়া সাধারণ .pptx হিসেবে সংরক্ষণ করে আবার বেছে নিন।',
    tooLarge:
        'এই PowerPoint ফাইলটি অনেক বড়: ফাইল সর্বোচ্চ ৩০ এমবি হতে পারে, আর স্লাইডের বোতাম ও নড়াচড়ার তথ্যও একটি সীমার বেশি হতে পারে না। PowerPoint-এ ছবি ছোট করে বা কিছু স্লাইড ও অ্যানিমেশন কমিয়ে ফাইলটি আবার বেছে নিন।',
};

test.describe.configure({ mode: 'serial' });

let curriculum: P4Curriculum;
let versionId = '';

function field(page: Page, path: string): Locator {
    return page.locator(`[data-testid="lesson-editor"] [data-path="${path}"]`);
}

function deck(page: Page, variant: string): Locator {
    return page.locator(`[data-testid="slide-deck-editor"][data-variant="${variant}"]`);
}

async function openDraft(page: Page) {
    await staffSession(page, AUTHOR_EMAIL, PASSWORD);
    await page.goto(`/admin/content-versions/${versionId}`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(`${LESSON}: সংস্করণ ১`);
}

/** Opens a way of explaining in the editor and switches it to ready-made slides; an empty deck offers the scene button. */
async function premade(page: Page, tab: string, variant: string): Promise<Locator> {
    await page.getByRole('tablist', { name: 'ব্যাখ্যার ধরন' }).getByRole('tab', { name: tab }).click();
    const editor = deck(page, variant);
    await expect(editor).toBeVisible();

    if ((await editor.getAttribute('data-source')) !== 'slides') {
        await editor.getByTestId('slide-source').getByRole('radio', { name: 'তৈরি স্লাইড' }).check();
    }

    await expect(editor).toHaveAttribute('data-source', 'slides');

    return editor;
}

async function saveLesson(page: Page) {
    await page.getByTestId('lesson-editor').getByTestId('save-document').click();
    await expect(page.getByText('পাঠটি সংরক্ষণ করা হয়েছে।')).toBeVisible();
    await expect(page.getByText('সব পরিবর্তন সংরক্ষিত।')).toBeVisible();
}

async function detail(page: Page) {
    return ok(await call(page, 'GET', `/api/v1/admin/content-versions/${versionId}`));
}

async function shot(page: Page, name: string, title: string, role: string) {
    expect(await violations(page), `accessibility of "${name}"`).toEqual([]);
    await page.evaluate(() => window.scrollTo(0, 0));
    const measurements = await capture(page, { phase: PHASE, name, title, role });
    expect(overflowProblems(measurements), `horizontal overflow on "${name}"`).toEqual([]);
}

/**
 * Records, from now on, every change of the scene importer's state, status line, progress bar and announcement
 * (MutationObservers: exact, without polling gaps). `importerLog` reads the record. Install before the page loads.
 */
async function watchImporter(page: Page): Promise<void> {
    await page.addInitScript(() => {
        const seen = {
            states: [] as string[],
            status: [] as string[],
            bars: [] as string[],
            spoken: [] as string[],
            gate: [] as string[],
        };
        (window as unknown as { vthImporter: typeof seen }).vthImporter = seen;
        const last = (list: string[]) => list[list.length - 1];
        const read = () => {
            // Every way of explaining has its importer in the page: the one at work, else the first.
            const all = [...document.querySelectorAll('[data-testid="scene-importer"]')];
            const importer = all.find((item) => item.getAttribute('data-state') !== 'idle') ?? all[0] ?? null;

            if (importer === null) {
                return;
            }

            const state = importer.getAttribute('data-state') ?? '';
            const status = importer.querySelector('[data-testid="scene-status"]')?.textContent?.trim() ?? '';
            const spoken = importer.querySelector('[data-testid="scene-announce"]')?.textContent?.trim() ?? '';
            const bar = importer.querySelector('progress');

            if (state !== '' && last(seen.states) !== state) {
                seen.states.push(state);
            }

            if (status !== '' && last(seen.status) !== status) {
                seen.status.push(status);
            }

            if (spoken !== '' && last(seen.spoken) !== spoken) {
                seen.spoken.push(spoken);
            }

            if (bar !== null) {
                const value = `${bar.getAttribute('value') ?? 'none'}/${bar.getAttribute('max') ?? 'none'}`;

                if (last(seen.bars) !== value) {
                    seen.bars.push(value);
                }
            }

            // What the page around the importer says at the same moment: Save, the reason it waits, the workflow.
            const save = document.querySelector<HTMLButtonElement>('[data-testid="save-document"]');
            const submit = document.querySelector<HTMLButtonElement>(
                '[data-testid="workflow-bar"] button[data-action="submit"]',
            );
            const waits = document.querySelector('[data-testid="save-waits"]') !== null;
            const row = `${state}|save:${save?.disabled ?? 'none'}|waits:${waits}|submit:${submit?.disabled ?? 'none'}`;

            if (last(seen.gate) !== row) {
                seen.gate.push(row);
            }
        };
        new MutationObserver(read).observe(document, {
            subtree: true,
            childList: true,
            attributes: true,
            characterData: true,
        });
    });
}

async function importerLog(page: Page) {
    return page.evaluate(
        () =>
            (
                window as unknown as {
                    vthImporter?: {
                        states: string[];
                        status: string[];
                        bars: string[];
                        spoken: string[];
                        gate: string[];
                    };
                }
            ).vthImporter ?? { states: [], status: [], bars: [], spoken: [], gate: [] },
    );
}

const ZIP_HEAD = [0x50, 0x4b, 0x03, 0x04]; // PK\3\4: a .pptx is a ZIP

/** The speaker notes of the robot deck (slides 1 and 6): for the teacher, they may hold answers, and are never kept. */
const SPEAKER_NOTES = ['স্বাগতম! Start বোতামে চাপ দিয়ে মিশন শুরু করো।', 'শিক্ষার্থীদের অভিনন্দন জানাও।'];

const STUDENT = {
    institute: `রোবট খেলার বিদ্যালয় ${RUN}`,
    headName: 'রোবট খেলার প্রধান',
    headPhone: `0177${RUN}`,
    headPassword: 'scene learning head pass phrase',
    name: `রোবট খেলা শিক্ষার্থী ${RUN}`,
    password: 'scene learning student pass phrase',
};

/** A second student, who plays the edge-case deck from a run of her own (the first student's run stays the robot's). */
const EDGE_STUDENT = {
    name: `রোবট খেলা দ্বিতীয় শিক্ষার্থী ${RUN}`,
    password: 'scene learning second student pass phrase',
};

let instituteId = '';
let classSubjectId = '';
let studentUsername = '';
let edgeUsername = '';
/** The student's run of the lesson, opened by the first student test and continued by the later ones. */
let runId = '';
/** The second student's run, in which the edge-case deck is on show. */
let edgeRunId = '';

interface DeliveredMediaView {
    id: string;
    url: string;
    mime_type: string;
    width: number | null;
    height: number | null;
}

/** A scene as the run delivers it (DeliveredScene): the plain data of docs/interactive-slides.md and its pictures. */
interface DeliveredSceneSlide {
    kind: string;
    alt: string;
    scene: {
        v: number;
        size: { w: number; h: number };
        start: string;
        media: Record<string, DeliveredMediaView>;
        slides: {
            key: string;
            alt: string;
            base: string;
            layers: { key: string; media: string; hidden: boolean; label: string | null }[];
            hotspots: { key: string; label: string }[];
        }[];
    };
}

const runMediaUrl = (run: string) =>
    new RegExp(`^/api/v1/institutes/${instituteId}/learning/runs/${run}/media/[0-9a-z]{26}$`, 'i');

/** Every answer of any run's media route the page receives, with its headers. */
function mediaResponses(page: Page): Response[] {
    const responses: Response[] = [];
    page.on('response', (response) => {
        if (/\/learning\/runs\/[0-9a-z]{26}\/media\/[0-9a-z]{26}$/i.test(new URL(response.url()).pathname)) {
            responses.push(response);
        }
    });

    return responses;
}

/** The page's answer for one medium's URL, which must be a private, unsniffed stream of its type. */
async function expectPrivateStream(responses: Response[], url: string, type: string): Promise<void> {
    await expect
        .poll(() => responses.filter((response) => response.url() === `${ORIGIN}${url}`).length)
        .toBeGreaterThan(0);
    const response = responses.find((candidate) => candidate.url() === `${ORIGIN}${url}`)!;
    const headers = await response.allHeaders();
    expect([200, 206], `${url} answered ${response.status()}`).toContain(response.status());
    expect(headers['content-type']).toBe(type);
    expect(headers['cache-control']).toContain('private');
    expect(headers['x-content-type-options']).toBe('nosniff');
}

/** The student's "I didn't understand": waits for the confusion's answer and returns its `data`. */
async function explainAgain(page: Page, run: string) {
    const confusion = page.waitForResponse(
        (response) => response.url().endsWith(`/runs/${run}/confusions`) && response.request().method() === 'POST',
    );
    await page.getByTestId('explain-again').click();
    const answer = await confusion;
    expect(answer.status()).toBe(200);

    return (await answer.json()).data;
}

/** The run as the student's own page reads it, with its raw text for leak checks. */
async function readRun(page: Page, run: string): Promise<{ text: string; data: Record<string, any> }> {
    const answer = await page.evaluate(async (url) => {
        const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });

        return { status: response.status, text: await response.text() };
    }, `/api/v1/institutes/${instituteId}/learning/runs/${run}`);
    expect(answer.status, answer.text.slice(0, 500)).toBe(200);

    return { text: answer.text, data: (JSON.parse(answer.text) as { data: Record<string, any> }).data };
}

/**
 * The student opens the lesson (the open run is resumed) and, if the game is not on screen, asks "I didn't
 * understand" until it is. Returns the game and a log of the page's requests from now on.
 */
async function openGame(page: Page): Promise<{ game: Locator; log: ReturnType<typeof recordRequests> }> {
    await signIn(page, studentUsername, STUDENT.password, 'username');
    await page.goto(`/student/${instituteId}/learn/subjects/${classSubjectId}`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('ইংরেজি — তৃতীয় শ্রেণি');
    const log = recordRequests(page);
    await page.getByRole('link', { name: LESSON }).click();
    await expect(page).toHaveURL(new RegExp(`/learn/runs/${runId}$`));
    const player = page.getByTestId('slide-player');
    const game = player.getByTestId('scene-slide');
    await expect(game.or(player.getByTestId('slide-start-manual'))).toBeVisible();

    if (!(await game.isVisible())) {
        await player.getByTestId('slide-start-manual').click();
        await explainAgain(page, runId);
    }

    await expect(game).toBeVisible();
    await expect(game.getByTestId('scene-base')).toBeVisible();

    return { game, log };
}

/**
 * The second student opens the lesson (her run is her own: the first student's stays on the robot game) and asks
 * "I didn't understand" until the edge-case deck, the next way of explaining after the robot game, is on show.
 */
async function openEdgeGame(page: Page): Promise<{ game: Locator; log: ReturnType<typeof recordRequests> }> {
    await signIn(page, edgeUsername, EDGE_STUDENT.password, 'username');
    await page.goto(`/student/${instituteId}/learn/subjects/${classSubjectId}`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('ইংরেজি — তৃতীয় শ্রেণি');
    const log = recordRequests(page);
    await page.getByRole('link', { name: LESSON }).click();
    await expect(page).toHaveURL(/\/learn\/runs\/[0-9a-z]{26}$/i);
    edgeRunId = new URL(page.url()).pathname.split('/').pop()!;
    const player = page.getByTestId('slide-player');
    const game = player.getByTestId('scene-slide');
    const heading = page.getByTestId('variant-heading');
    await expect(game.or(player.getByTestId('slide-start-manual'))).toBeVisible();

    for (let attempt = 0; attempt < 3 && (await heading.textContent()) !== 'ছবি এঁকে'; attempt++) {
        if (await player.getByTestId('slide-start-manual').isVisible()) {
            await player.getByTestId('slide-start-manual').click();
        }

        await explainAgain(page, edgeRunId);
    }

    await expect(heading).toHaveText('ছবি এঁকে');
    await expect(game).toBeVisible();
    await expect(game.getByTestId('scene-base')).toBeVisible();

    return { game, log };
}

/** A tap area of the scene on show, by its name. */
const spot = (game: Locator, name: string): Locator =>
    game.getByTestId('scene-stage').getByRole('button', { name, exact: true });

/**
 * The slide on show has its base picture (`data-picture` on the stage). Until it has, a finger or a mouse does nothing
 * on the slide (P3-1: the child cannot see what a tap would do), and when it arrives the settle time starts again, so a
 * test that plays by mouse waits for the picture before it touches the slide.
 */
async function pictureHere(game: Locator): Promise<void> {
    await expect(game.getByTestId('scene-stage')).toHaveAttribute('data-picture', 'loaded');
}

/**
 * A pointer tap on a button that jumps to another slide, as a child's finger does it: the slide's picture must be
 * here (`pictureHere`) and the settle time after the last slide change (SETTLE_WAIT_MS, see above) is waited out, or
 * the player would rightly ignore the tap. A button that only shows or hides something answers at once once the
 * picture is here and needs no `tap` (use `pictureHere` and `spot(...).click()`).
 */
async function tap(page: Page, game: Locator, name: string): Promise<void> {
    await pictureHere(game);
    await page.waitForTimeout(SETTLE_WAIT_MS);
    await spot(game, name).click();
}

/** What the run delivers of the scene (the lesson's variants seen so far): the path of each slide's base picture, by key. */
async function basePictures(page: Page, run: string): Promise<Record<string, string>> {
    const data = await ok(await call(page, 'GET', `/api/v1/institutes/${instituteId}/learning/runs/${run}`));
    const variants = (data.lesson?.variants ?? []) as { deck?: { slides?: DeliveredSceneSlide[] } }[];
    const shown = variants.flatMap((entry) => entry.deck?.slides ?? []).find((slide) => slide.kind === 'scene');
    expect(shown, 'the run has delivered the game').toBeTruthy();
    const scene = shown!.scene;

    return Object.fromEntries(
        scene.slides.map((slide) => [slide.key, new URL(scene.media[slide.base]!.url, ORIGIN).pathname]),
    );
}

type PictureMode = 'hold' | 'fail' | 'pass';

/**
 * Decides what the page gets for one of the run's pictures (the path from `basePictures`): `hold` keeps its request
 * on the way (it is fetched at once and handed over on `pass()`, so the picture then arrives within a few ms),
 * `fail` breaks the connection, `pass` lets it through. Every other picture goes through. `state.asked` counts the
 * page's requests for it.
 */
async function gatePicture(page: Page, path: string, mode: PictureMode) {
    const state = { mode, asked: 0 };
    let dropped = false;
    let open = () => {};
    const opened = new Promise<void>((resolve) => (open = resolve));
    await page.route(/\/learning\/runs\/[0-9a-z]{26}\/media\/[0-9a-z]{26}(\?try=\d+)?$/i, async (route) => {
        try {
            if (new URL(route.request().url()).pathname !== path) {
                await route.continue();

                return;
            }

            state.asked++;

            if (state.mode === 'fail') {
                await route.abort('failed');
            } else if (state.mode === 'hold') {
                const answer = await route.fetch();
                await opened;

                if (dropped) {
                    await route.abort('failed');
                } else {
                    await route.fulfill({ response: answer });
                }
            } else {
                await route.continue();
            }
        } catch {
            // The page went away while the request was held.
        }
    });

    return {
        state,
        pass: () => {
            state.mode = 'pass';
            open();
        },
        fail: () => {
            state.mode = 'fail';
        },
        /** Requests made from now on go through; a request already held stays held until `pass()`. */
        letNewOnesThrough: () => {
            state.mode = 'pass';
        },
        /** The requests held end as a connection that finally dropped (the page gets an error); later ones go through. */
        dropHeld: () => {
            dropped = true;
            state.mode = 'pass';
            open();
        },
    };
}

/** The page coordinates of a point of the scene (scene pixels; the stage keeps its 16:9 shape), the stage in view. */
async function scenePoint(game: Locator, x: number, y: number): Promise<{ x: number; y: number; scale: number }> {
    const stage = game.getByTestId('scene-stage');
    await stage.scrollIntoViewIfNeeded();

    return stage.evaluate(
        (element, point) => {
            const box = element.getBoundingClientRect();
            // The scene is drawn inside the stage's border: the same arithmetic as the player's own.
            const scale = element.clientWidth / point.width;

            return {
                x: box.left + element.clientLeft + point.x * scale,
                y: box.top + element.clientTop + point.y * scale,
                scale,
            };
        },
        { x, y, width: 1280 },
    );
}

/** The aria-label of the element that has focus, "" when it has none. */
async function focusedLabel(page: Page): Promise<string> {
    return page.evaluate(() => document.activeElement?.getAttribute('aria-label') ?? '');
}

/** Presses Tab (or Shift+Tab) until the control named `label` has focus; fails when ten presses do not reach it. */
async function tabTo(page: Page, label: string, key: 'Tab' | 'Shift+Tab' = 'Tab'): Promise<void> {
    for (let attempt = 0; attempt < 10; attempt++) {
        await page.keyboard.press(key);

        if ((await focusedLabel(page)) === label) {
            return;
        }
    }

    throw new Error(`${label} was not reached with ${key}; the focus is on "${await focusedLabel(page)}"`);
}

/** The centre of a control, in page coordinates (the page does not scroll in the tests that use this). */
async function centreOf(control: Locator): Promise<{ x: number; y: number }> {
    const box = (await control.boundingBox())!;

    return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
}

/** How a slide's picture came, as the page saw it: one entry for each change of the slide or of `data-picture`. */
type PictureState = { slide: string; picture: string; at: number };

/**
 * Records, from now on, every change of the slide on show and of its picture's state with the time it was seen (a
 * MutationObserver: exact, no polling gaps). `pictureStates` reads the record.
 */
async function watchPicture(page: Page): Promise<void> {
    await page.evaluate(() => {
        const seen: PictureState[] = [];
        (window as unknown as { vthPictures: PictureState[] }).vthPictures = seen;
        const look = () => {
            const slide = document.querySelector('[data-scene-slide]')?.getAttribute('data-scene-slide') ?? '';
            const picture = document.querySelector('[data-testid="scene-stage"]')?.getAttribute('data-picture') ?? '';
            const last = seen[seen.length - 1];

            if (last === undefined || last.slide !== slide || last.picture !== picture) {
                seen.push({ slide, picture, at: performance.now() });
            }
        };
        new MutationObserver(look).observe(document.body, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ['data-picture', 'data-scene-slide'],
        });
        look();
    });
}

async function pictureStates(page: Page): Promise<PictureState[]> {
    return page.evaluate(() => (window as unknown as { vthPictures: PictureState[] }).vthPictures);
}

/** Records how often the live region tells `sentence` (each time it comes in after being away is one telling). */
async function watchTold(page: Page, sentence: string): Promise<void> {
    await page.evaluate((words) => {
        const told = { count: 0, inside: false, texts: [] as string[] };
        (window as unknown as { vthTold: typeof told }).vthTold = told;
        const region = document.querySelector('[data-testid="scene-live"]')!;
        new MutationObserver(() => {
            const text = region.textContent ?? '';
            const has = text.includes(words);

            if (text !== '') {
                told.texts.push(`${Math.round(performance.now())}: ${text}`);
            }

            if (has && !told.inside) {
                told.count++;
            }

            told.inside = has;
        }).observe(region, { subtree: true, childList: true, characterData: true });
    }, sentence);
}

async function timesTold(page: Page): Promise<{ count: number; texts: string[] }> {
    return page.evaluate(() => (window as unknown as { vthTold: { count: number; texts: string[] } }).vthTold);
}

type Arrival = { loadedAt: number | null; clicks: number[]; focus: string | null };

/**
 * Records, from now on, when the slide's picture first arrives (`data-picture` becomes `loaded`), the time of every
 * click on the page, and what had focus one frame after the arrival (its test id, "" when it has none). Install it
 * before the picture is let through; `untilArrived` waits for the arrival and that frame.
 */
async function watchArrival(page: Page): Promise<void> {
    await page.evaluate(() => {
        const arrival: Arrival = { loadedAt: null, clicks: [], focus: null };
        (window as unknown as { vthArrival: Arrival }).vthArrival = arrival;
        new MutationObserver(() => {
            const shown = document.querySelector('[data-testid="scene-stage"]');

            if (arrival.loadedAt === null && shown?.getAttribute('data-picture') === 'loaded') {
                arrival.loadedAt = performance.now();
                requestAnimationFrame(() => {
                    arrival.focus = document.activeElement?.getAttribute('data-testid') ?? '';
                });
            }
        }).observe(document.body, { subtree: true, attributes: true, attributeFilter: ['data-picture'] });
        document.addEventListener('click', () => arrival.clicks.push(performance.now()), true);
    });
}

async function untilArrived(page: Page): Promise<void> {
    await page.waitForFunction(
        () => {
            const arrival = (window as unknown as { vthArrival: Arrival }).vthArrival;

            return arrival.loadedAt !== null && arrival.focus !== null;
        },
        undefined,
        { polling: 'raf' },
    );
}

async function arrivalOf(page: Page): Promise<Arrival> {
    return page.evaluate(() => (window as unknown as { vthArrival: Arrival }).vthArrival);
}

/** What has focus: enough to tell a tap area, or anything inert, from a control a keyboard may land on. */
async function focusedControl(page: Page) {
    return page.evaluate(() => {
        const element = document.activeElement as HTMLElement | null;

        if (element === null || element === document.body) {
            return {
                testid: '',
                label: '',
                hotspot: false,
                inert: false,
                focusVisible: false,
                ringStyle: '',
                onTop: false,
            };
        }

        const style = getComputedStyle(element);
        const box = element.getBoundingClientRect();
        const top = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);

        return {
            testid: element.getAttribute('data-testid') ?? '',
            label: element.getAttribute('aria-label') ?? element.textContent?.trim() ?? '',
            hotspot: element.hasAttribute('data-hotspot'),
            inert: element.closest('[inert]') !== null,
            focusVisible: element.matches(':focus-visible'),
            ringStyle: `${style.outlineStyle} ${style.outlineWidth}`,
            onTop: top !== null && element.contains(top),
        };
    });
}

/** Presses Tab (or Shift+Tab) `presses` times and says what had focus after each press. */
async function tabWalk(page: Page, key: 'Tab' | 'Shift+Tab', presses: number) {
    const walk: Awaited<ReturnType<typeof focusedControl>>[] = [];

    for (let press = 0; press < presses; press++) {
        await page.keyboard.press(key);
        walk.push(await focusedControl(page));
    }

    return walk;
}

/**
 * Whether the focus ring of `control` is really drawn, on all four sides, in what the stage shows: a screenshot of
 * the stage is read back pixel by pixel (a canvas in the page) and each side of the control must have a pixel of the
 * outline colour the browser reports, where the outline is (outside the control, by its width and offset).
 */
async function ringIsDrawn(page: Page, stage: Locator, control: Locator): Promise<boolean> {
    const picture = (await stage.screenshot()).toString('base64');
    const ring = await control.evaluate((element) => {
        const frame = element.closest('[data-testid="scene-stage"]')!.getBoundingClientRect();
        const box = element.getBoundingClientRect();
        const style = getComputedStyle(element);

        return {
            x: box.left - frame.left,
            y: box.top - frame.top,
            width: box.width,
            height: box.height,
            colour: style.outlineColor,
            thickness: parseFloat(style.outlineWidth),
            offset: parseFloat(style.outlineOffset),
        };
    });

    return page.evaluate(
        async ({ picture, ring }) => {
            const image = new Image();
            image.src = `data:image/png;base64,${picture}`;
            await image.decode();
            const canvas = document.createElement('canvas');
            canvas.width = image.width;
            canvas.height = image.height;
            const context = canvas.getContext('2d')!;
            context.drawImage(image, 0, 0);
            const wanted = (ring.colour.match(/\d+(\.\d+)?/g) ?? []).slice(0, 3).map(Number);
            const near = (x: number, y: number) => {
                const [r, g, b] = context.getImageData(Math.round(x), Math.round(y), 1, 1).data;

                return (
                    Math.abs(r! - wanted[0]!) < 12 && Math.abs(g! - wanted[1]!) < 12 && Math.abs(b! - wanted[2]!) < 12
                );
            };
            // The middle of the ring on each side, and a pixel either way along the line across it.
            const middle = ring.offset + ring.thickness / 2;
            const centreX = ring.x + ring.width / 2;
            const centreY = ring.y + ring.height / 2;
            const across = [-1, 0, 1];

            return [
                across.some((step) => near(ring.x - middle + step, centreY)),
                across.some((step) => near(ring.x + ring.width + middle + step, centreY)),
                across.some((step) => near(centreX, ring.y - middle + step)),
                across.some((step) => near(centreX, ring.y + ring.height + middle + step)),
            ].every(Boolean);
        },
        { picture, ring },
    );
}

/**
 * Waits until the page has stopped scrolling. The page scrolls smoothly (`scroll-behavior: smooth`), also when focus
 * moves to a control that is not wholly in view, so a position read right after a Tab is the position of a scroll in
 * progress: read the places to tap after this.
 */
async function pageIsStill(page: Page): Promise<void> {
    await page.evaluate(
        () =>
            new Promise<void>((resolve) => {
                let last = window.scrollY;
                let still = 0;
                const look = () => {
                    still = window.scrollY === last ? still + 1 : 0;
                    last = window.scrollY;

                    if (still >= 12) {
                        resolve();
                    } else {
                        requestAnimationFrame(look);
                    }
                };
                requestAnimationFrame(look);
            }),
    );
}

/** What a finger at this point of the page meets: the key of the tap area, else the test id or the tag of the element. */
async function meetsAt(page: Page, at: { x: number; y: number }): Promise<string> {
    return page.evaluate(({ x, y }) => {
        const element = document.elementFromPoint(x, y);

        return (
            element?.getAttribute('data-hotspot') ??
            element?.getAttribute('data-testid') ??
            element?.tagName ??
            '(nothing)'
        );
    }, at);
}

/** A point of `control` that is not under `avoid` (with a margin), the way a finger could press the control. */
function pointAwayFrom(
    control: { x: number; y: number; width: number; height: number },
    avoid: { x: number; y: number; width: number; height: number },
): { x: number; y: number } {
    const points = [0.5, 0.2, 0.8].flatMap((fx) =>
        [0.5, 0.2, 0.8].map((fy) => ({ x: control.x + control.width * fx, y: control.y + control.height * fy })),
    );
    const found = points.find(
        (at) =>
            at.x < avoid.x - 6 ||
            at.x > avoid.x + avoid.width + 6 ||
            at.y < avoid.y - 6 ||
            at.y > avoid.y + avoid.height + 6,
    );
    expect(found, 'a point of the control that is not under the Try again button').toBeTruthy();

    return found!;
}

/** Every Web Animation on a picture layer of the stage, as the browser holds it. */
async function stageAnimations(page: Page) {
    return page.evaluate(() =>
        document.getAnimations().flatMap((animation) => {
            const effect = animation.effect as KeyframeEffect | null;
            const target = effect?.target as HTMLElement | null;
            const layer = target?.getAttribute?.('data-layer') ?? null;

            if (effect === null || layer === null) {
                return [];
            }

            const timing = effect.getComputedTiming();
            const keyframes = effect.getKeyframes().map((frame) => ({
                offset: frame.offset,
                opacity: (frame.opacity as string | undefined) ?? null,
                transform: (frame.transform as string | undefined) ?? null,
            }));
            const kind = keyframes.some((frame) => frame.opacity !== null)
                ? 'fade'
                : (keyframes[0]?.transform ?? '').startsWith('rotate')
                  ? 'rotate'
                  : 'scale';

            return [
                {
                    layer,
                    kind,
                    state: animation.playState,
                    time: Number(animation.currentTime ?? 0),
                    duration: Number(timing.duration),
                    iterations: Number.isFinite(timing.iterations) ? (timing.iterations as number) : 'indefinite',
                    composite: effect.composite,
                    keyframes,
                },
            ];
        }),
    );
}

/** Records, from now on, when each picture layer of the stage is shown and hidden (exact page time). */
async function watchLayers(page: Page): Promise<void> {
    await page.evaluate(() => {
        const entries: { layer: string; shown: boolean; at: number }[] = [];
        (window as unknown as { vthLayers: typeof entries }).vthLayers = entries;
        const state = new Map<string, boolean>();
        const read = () => {
            for (const element of document.querySelectorAll<HTMLElement>('img.scene__layer[data-layer]')) {
                const key = element.getAttribute('data-layer')!;
                const shown = getComputedStyle(element).display !== 'none';

                if (state.get(key) !== shown) {
                    state.set(key, shown);
                    entries.push({ layer: key, shown, at: performance.now() });
                }
            }
        };
        read();
        new MutationObserver(read).observe(document.body, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ['style'],
        });
    });
}

async function layerLog(page: Page) {
    return page.evaluate(
        () => (window as unknown as { vthLayers?: { layer: string; shown: boolean; at: number }[] }).vthLayers ?? [],
    );
}

/** The game is fun practice: from `from` on, the page sent no write and called no endpoint but its pictures. */
function expectNothingSent(log: { url: string; method: string }[], from: number): void {
    const after = log.slice(from);
    expect(
        after.filter((request) => request.method !== 'GET').map((request) => `${request.method} ${request.url}`),
        'no write while playing',
    ).toEqual([]);
    expect(
        after
            .filter(
                (request) => request.url.includes('/api/') && !/\/media\/[0-9a-z]{26}(\?try=\d+)?$/i.test(request.url),
            )
            .map((request) => request.url),
        'no call to the server while playing but for its pictures',
    ).toEqual([]);
}

test.afterAll(() => {
    writeIndex(PHASE, INDEX_TITLE);
});

test.describe('Interactive PowerPoint decks in the Studio and the player (full stack)', () => {
    test('the student bundle carries nothing of the PowerPoint converter', () => {
        assertBundleIsolation();
    });

    test('a lesson with a short explanation is prepared for a PowerPoint game', async ({ page }) => {
        curriculum = await publishCurriculum(page, RUN);
        await signIn(page, AUTHOR_EMAIL, PASSWORD);
        versionId = await createLesson(page, {
            curriculumId: curriculum.curriculumId,
            anchor: 'topic',
            topicId: curriculum.topics.C,
            conceptIds: [curriculum.concepts.C.id],
            title: LESSON,
            blocks: {
                primary: [heading('রোবট বানাই'), paragraph('প্রতিটি রোবটে একটি ব্যাটারি লাগে।')],
            },
        });
        const draft = await detail(page);
        expect(draft.variants.primary).toHaveLength(2);
        expect(Object.values(draft.slides as Record<string, unknown[]>).every((list) => list.length === 0)).toBe(true);
    });

    test('files the one button cannot use are refused with their reason: nothing is loaded, sent or added', async ({
        page,
    }) => {
        test.setTimeout(120_000);
        const log = recordRequests(page);
        await watchSentBodies(page);
        const chunks = sceneImporterFiles();
        const loaded = () => log.filter((request) => chunks.some((file) => request.url.endsWith(file)));
        await openDraft(page);
        const editor = await premade(page, 'ছবি এঁকে', 'drawing');
        await expect(editor.getByTestId('slide-row')).toHaveCount(0);
        const start = editor.getByTestId('scene-start');
        const pick = start.getByTestId('scene-pick');
        const input = start.getByTestId('scene-file');
        const error = start.getByTestId('scene-error');

        // The empty deck offers the one button, with the file's rules; the other formats are folded away.
        await expect(pick).toHaveText(SCENE.choose);
        await expect(start.getByTestId('scene-lede')).toHaveText(SCENE.lede);
        await expect(editor.getByTestId('other-formats')).not.toHaveAttribute('open', '');
        await expect(editor.getByTestId('slide-import-images')).toBeHidden();
        expect(loaded(), 'no PowerPoint importer chunk before a file is chosen').toEqual([]);

        const firstRequest = log.length;
        const legacy = Buffer.concat([
            Buffer.from([0xd0, 0xcf, 0x11, 0xe0, 0xa1, 0xb1, 0x1a, 0xe1]), // the OLE compound file signature
            Buffer.alloc(4088),
        ]);

        // By their names: refused at once, and the importer's code is not even loaded.
        for (const [name, type, message] of [
            ['old-lesson.ppt', 'application/vnd.ms-powerpoint', SCENE.legacy],
            ['old-show.pps', 'application/vnd.ms-powerpoint', SCENE.legacy],
            ['lesson.key', 'application/octet-stream', SCENE.notPptx],
            ['macro-lesson.pptm', 'application/vnd.ms-powerpoint.presentation.macroEnabled.12', SCENE.macro],
            ['notes.pdf', 'application/pdf', SCENE.notPptx],
        ] as const) {
            await input.setInputFiles({ name, mimeType: type, buffer: legacy });
            await expect(error, name).toHaveText(message);
            await expect(error).toHaveAttribute('role', 'alert');
            await expect(pick).toHaveAttribute('aria-invalid', 'true');
            await expect(pick).toBeFocused();
            await expect(start.getByTestId('scene-importer')).toHaveAttribute('data-state', 'idle');
            await expect(editor.getByTestId('slide-row')).toHaveCount(0);
        }

        // Too big (31 MB), refused by its size alone.
        await input.setInputFiles({
            name: 'huge.pptx',
            mimeType: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            buffer: Buffer.alloc(31 * 1024 * 1024),
        });
        await expect(error).toHaveText(SCENE.tooLarge);
        expect(loaded(), 'no importer chunk for files refused by name or size').toEqual([]);

        // The same legacy file renamed .pptx: the importer loads now and recognises it by its content.
        await input.setInputFiles({
            name: 'old-lesson.pptx',
            mimeType: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            buffer: legacy,
        });
        await expect(error).toHaveText(SCENE.legacy, { timeout: 30_000 });
        expect(loaded().length, 'the importer was loaded to read the file').toBeGreaterThan(0);
        expect(loaded().every((request) => request.url.startsWith(`${ORIGIN}/build/`))).toBe(true);
        await expect(pick).toHaveAttribute('aria-invalid', 'true');
        await expect(editor.getByTestId('slide-row')).toHaveCount(0);
        await expect(start).toBeVisible();

        // Not a PowerPoint at all, under a .pptx name.
        await input.setInputFiles({
            name: 'not-a-deck.pptx',
            mimeType: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            buffer: Buffer.from('this is plain text, not a ZIP package'.repeat(20)),
        });
        await expect(error).toHaveText('এই PowerPoint ফাইলটি পড়া যাচ্ছে না।', { timeout: 30_000 });
        await expect(editor.getByTestId('slide-row')).toHaveCount(0);

        // Nothing was sent anywhere, and the lesson is as it was.
        expect(
            log.slice(firstRequest).filter((request) => request.method !== 'GET'),
            'no upload or other write',
        ).toEqual([]);
        expect((await readSentBodies(page)).filter((entry) => entry.method !== 'GET')).toEqual([]);
        expect(
            log
                .slice(firstRequest)
                .filter((request) => /^https?:/.test(request.url) && !request.url.startsWith(`${ORIGIN}/`)),
        ).toEqual([]);
        expect((await detail(page)).slides.drawing).toHaveLength(0);
    });

    test('colours in a PowerPoint that are CSS make the Studio fetch nothing, not even a request the page policy blocks', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        // Any request the page's Content-Security-Policy blocks never reaches the network, so its violations
        // are collected too: the importer must not even try.
        await page.addInitScript(() => {
            const violations: string[] = [];
            (window as unknown as { vthViolations: string[] }).vthViolations = violations;
            window.addEventListener(
                'securitypolicyviolation',
                (event) => violations.push(`${event.effectiveDirective} ${event.blockedURI}`),
                true,
            );
        });
        const log = recordRequests(page);
        await watchSentBodies(page);
        await openDraft(page);
        const policy = await page.evaluate(async () =>
            (await fetch(location.href, { credentials: 'same-origin' })).headers.get('content-security-policy'),
        );
        expect(policy).toContain("img-src 'self' blob: data:");
        expect(policy).toContain("connect-src 'self' blob: data:");
        const editor = await premade(page, 'ছবি এঁকে', 'drawing');
        await expect(editor.getByTestId('slide-row')).toHaveCount(0);

        const firstRequest = log.length;
        await editor.getByTestId('scene-file').setInputFiles(PAYLOADS);
        // The three slides become one scene row (the file is converted, its pictures stored, the row added).
        const row = editor.getByTestId('slide-row');
        await expect(row).toHaveCount(1, { timeout: 120_000 });
        await expect(row).toHaveAttribute('data-type', 'scene');
        await expect(row.getByTestId('scene-strip-slide')).toHaveCount(3);

        for (const thumbnail of await row.getByTestId('scene-strip-slide').locator('img').all()) {
            await expect.poll(() => thumbnail.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
        }

        // Slide background, text run, shape and theme colours each carried `url(http://payload.invalid/…)`.
        const elsewhere = log
            .slice(firstRequest)
            .filter((request) => /^https?:/.test(request.url) && !request.url.startsWith(`${ORIGIN}/`));
        expect(elsewhere.map((request) => request.url)).toEqual([]);
        expect(await page.evaluate(() => (window as unknown as { vthViolations: string[] }).vthViolations)).toEqual([]);
        // Only pictures went up (this file's colours are CSS, not pictures): no write but the media library's.
        expect(
            log
                .slice(firstRequest)
                .filter((request) => request.method !== 'GET')
                .filter((request) => request.url !== MEDIA_URL),
        ).toEqual([]);

        // Nothing is kept: the author removes the slides again (a dialog asks first), and the deck is empty.
        await row.locator('[data-action="remove-slide"]').click();
        const dialog = page.getByRole('dialog', { name: 'PowerPoint-এর স্লাইডগুলো সরাবেন?' });
        await expect(dialog).toBeVisible();
        await dialog.getByRole('button', { name: 'স্লাইডগুলো সরান', exact: true }).click();
        await expect(dialog).toBeHidden();
        await expect(row).toHaveCount(0);
        await expect(editor.getByTestId('scene-start')).toBeVisible();
        expect((await detail(page)).slides.drawing).toHaveLength(0);
    });

    test('the author turns a PowerPoint game into interactive slides with one button, and only pictures leave the browser', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        await watchImporter(page);
        await watchSentBodies(page);
        const log = recordRequests(page);
        const chunks = sceneImporterFiles();
        const loaded = () => log.filter((request) => chunks.some((file) => request.url.endsWith(file)));
        await openDraft(page);
        const editor = await premade(page, 'আরও সহজ কথায়', 'simpler_words');
        await expect(editor.getByTestId('slide-row')).toHaveCount(0);
        await expect(editor.getByTestId('scene-pick')).toHaveText(SCENE.choose);
        expect(loaded(), 'no PowerPoint importer chunk before a file is chosen').toEqual([]);

        const firstRequest = log.length;
        await editor.getByTestId('scene-file').setInputFiles(ROBOT);
        const row = editor.getByTestId('slide-row');
        await expect(row).toHaveCount(1, { timeout: 150_000 });
        await expect(row).toHaveAttribute('data-type', 'scene');
        await expect(editor.getByTestId('slide-announcement')).toHaveText('৬টি স্লাইডসহ PowerPoint ফাইল যোগ হয়েছে।');

        // The importer said where it was: opening, converting each slide, uploading each picture, with a bar.
        const progress = await importerLog(page);
        expect(progress.states).toEqual(expect.arrayContaining(['reading', 'converting', 'uploading']));
        expect(progress.status.filter((line) => line.startsWith('স্লাইড '))).toEqual(
            expect.arrayContaining([
                `স্লাইড ${bn(1)} / ${bn(6)} তৈরি হচ্ছে…`,
                `স্লাইড ${bn(6)} / ${bn(6)} তৈরি হচ্ছে…`,
            ]),
        );
        expect(progress.status.some((line) => line.startsWith('ছবি আপলোড হচ্ছে '))).toBe(true);
        expect(progress.bars.length, 'a progress bar was shown').toBeGreaterThan(1);
        // Twelve distinct pictures (the bases and the moving or hidden parts of six slides) go up one by one, each
        // step on the bar, and the announcement for a screen reader is spoken for the phases, not for every picture.
        expect(progress.status).toContain(`ছবি আপলোড হচ্ছে ${bn(0)} / ${bn(12)}…`);
        expect(progress.status).toContain(`ছবি আপলোড হচ্ছে ${bn(12)} / ${bn(12)}…`);
        expect(progress.bars).toEqual(expect.arrayContaining(['1/6', '6/6', '0/12', '12/12']));
        expect(progress.spoken.length, 'announced less often than the status line changes').toBeLessThan(
            progress.status.length,
        );

        // The strip: one thumbnail per slide, the tap areas and moving parts of each, the hidden slide marked.
        const strip = row.getByTestId('scene-strip-slide');
        await expect(strip).toHaveCount(ROBOT_SCENE.slides.length);

        for (const thumbnail of await strip.locator('img').all()) {
            await expect.poll(() => thumbnail.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
        }

        for (const [index, slide] of ROBOT_SCENE.slides.entries()) {
            const item = strip.nth(index);
            const taps = slide.hotspots.filter((spot) => spot.key !== 'hnext').length;
            const moving = slide.animations.length;
            await expect(item, slide.key).toHaveAttribute('data-slide', String(index + 1));

            if (taps > 0) {
                await expect(item.getByTestId('scene-clickable')).toHaveText(`ট্যাপ করার জায়গা: ${bn(taps)}`);
            } else {
                await expect(item.getByTestId('scene-clickable')).toHaveCount(0);
            }

            if (moving > 0) {
                await expect(item.getByTestId('scene-animated')).toHaveText(`নড়াচড়া: ${bn(moving)}`);
            } else {
                await expect(item.getByTestId('scene-animated')).toHaveCount(0);
            }

            await expect(item.getByTestId('scene-hidden')).toHaveCount(index === 3 ? 1 : 0);
        }

        // The text a screen reader says for each slide is listed for the author and the reviewer.
        const alts = row.getByTestId('scene-alt');
        await expect(alts).toHaveCount(ROBOT_SCENE.slides.length);
        expect(await alts.allTextContents()).toEqual(
            ROBOT_SCENE.slides.map((slide) => `স্লাইড ${bn(Number(slide.key.slice(1)))}: ${slide.alt}`),
        );
        // What a child who cannot see is told never holds the speaker notes (they are for the teacher).
        for (const note of SPEAKER_NOTES) {
            expect((await alts.allTextContents()).join(' ')).not.toContain(note);
        }

        // What the converter left out or changed, in words (worst first).
        const notes = row.getByTestId('scene-notes');
        await expect(notes).toBeVisible();
        const noteLines = await row.getByTestId('scene-note').evaluateAll((items) =>
            items.map((item) => ({
                level: item.getAttribute('data-level'),
                code: item.getAttribute('data-code'),
                text: item.textContent?.replace(/\s+/g, ' ').trim(),
            })),
        );
        // Worst first: what was left out, what to check, what to know; one line for each kind, with the slides.
        const levels = noteLines.map((note) => note.level);
        const order = ['unsupported', 'warning', 'info'];
        expect(levels).toEqual([...levels].sort((a, b) => order.indexOf(a!) - order.indexOf(b!)));
        const noted = (code: string) => noteLines.find((note) => note.code === code);
        expect([noted('animation_unsupported')?.level, noted('animation_unsupported')?.text]).toEqual([
            'unsupported',
            expect.stringContaining('বাদ গেছে স্লাইড ৬: '),
        ]);
        expect([noted('link_external_ignored')?.level, noted('link_external_ignored')?.text]).toEqual([
            'warning',
            expect.stringContaining('দেখে নিন স্লাইড ৫: '),
        ]);
        expect([noted('hidden_slide_kept')?.level, noted('hidden_slide_kept')?.text]).toEqual([
            'info',
            expect.stringContaining('জেনে রাখুন স্লাইড ৪: '),
        ]);
        expect([noted('transition_ignored')?.level, noted('transition_ignored')?.text]).toEqual([
            'info',
            expect.stringContaining('জেনে রাখুন স্লাইড ৩: '),
        ]);
        // No note is the converter's technical English; each is worded in Bangla for the author, with the names of
        // the shapes as the author knows them (PowerPoint's Selection Pane).
        expect(noted('animation_unsupported')?.text).toContain('Rectangle: Rounded Corners 3');
        expect(noteLines.every((note) => /[ঀ-৿]/.test(note.text ?? ''))).toBe(true);
        expect(noteLines.some((note) => /\bundefined\b|\[object|\{\{/.test(note.text ?? ''))).toBe(false);

        await row.scrollIntoViewIfNeeded();
        await shot(
            page,
            'studio-scene-import',
            'Studio: a PowerPoint game converted to interactive slides, with the converter notes',
            AUTHOR_ROLE,
        );

        await saveLesson(page);
        const saved = await detail(page);
        const rows = saved.slides.simpler_words as {
            type: string;
            hold_seconds: number | null;
            loop: boolean;
            still_frame: string | null;
            translations: {
                bn: { visual_media_id: string; alt: string; caption: string | null; scene: Record<string, unknown> };
                en: unknown;
            };
        }[];
        expect(rows).toHaveLength(1);
        expect(rows[0]).toMatchObject({ type: 'scene', hold_seconds: null, loop: false, still_frame: null });
        const scene = rows[0]!.translations.bn.scene as {
            v: number;
            size: { w: number; h: number };
            start: string;
            slides: { key: string; base: string; layers: { media: string }[] }[];
        };
        expect([scene.v, scene.size, scene.start]).toEqual([1, { w: 1280, h: 720 }, 's1']);
        expect(scene.slides.map((slide) => slide.key)).toEqual(ROBOT_SCENE.slides.map((slide) => slide.key));
        // The row's picture is the start slide's base picture, its description the start slide's.
        expect(rows[0]!.translations.bn.visual_media_id).toBe(scene.slides[0]!.base);
        expect(rows[0]!.translations.bn.caption).toBeNull();
        expect(rows[0]!.translations.bn.alt.length).toBeGreaterThan(0);
        expect(saved.variants.simpler_words).toEqual([]);
        const pictures = new Set(scene.slides.flatMap((slide) => [slide.base, ...slide.layers.map((l) => l.media)]));

        // The pictures went up as ordinary pictures, one per distinct picture; the .pptx itself never left.
        const uploads = log
            .slice(firstRequest)
            .filter((request) => request.method === 'POST' && request.url === MEDIA_URL);
        expect(uploads, 'one upload for each distinct picture').toHaveLength(pictures.size);
        const sent = await readSentBodies(page);
        const pictureUploads = sent.filter((entry) => entry.method === 'POST' && entry.url === MEDIA_URL);
        expect(pictureUploads).toHaveLength(pictures.size);

        for (const upload of pictureUploads) {
            const files = upload.parts.filter((part) => part.name === 'file');
            expect(files).toHaveLength(1);
            const head = files[0]!.head ?? [];
            const png = [0x89, 0x50, 0x4e, 0x47].every((byte, index) => head[index] === byte);
            const jpeg = [0xff, 0xd8, 0xff].every((byte, index) => head[index] === byte);
            expect(png || jpeg, `${files[0]!.fileName} is a PNG or a JPEG`).toBe(true);
            expect(['image/png', 'image/jpeg']).toContain(files[0]!.type);
        }

        // The lesson itself went up as JSON.
        const document = sent.filter((entry) => entry.method === 'PUT' && entry.url.endsWith('/document'));
        expect(document.length).toBeGreaterThan(0);
        expect(document.every((entry) => (entry.contentType ?? '').includes('application/json'))).toBe(true);

        const isZip = (head: number[] | null | undefined) =>
            head !== null && head !== undefined && ZIP_HEAD.every((byte, index) => head[index] === byte);
        expect(
            log.filter(
                (request) =>
                    (request.contentType ?? '').includes('presentationml') ||
                    (request.contentType ?? '').includes('zip') ||
                    (request.body !== null && request.body.subarray(0, 4).equals(Buffer.from(ZIP_HEAD))),
            ),
            'no request carries the .pptx',
        ).toEqual([]);
        expect(
            sent.filter(
                (entry) =>
                    isZip(entry.bodyHead) ||
                    entry.parts.some((part) => (part.type ?? '').includes('zip') || isZip(part.head)),
            ),
        ).toEqual([]);

        // The converter and the renderer came from the application's own origin, now; nothing in the file is
        // fetched and no other origin is asked.
        expect(loaded().length, 'the importer chunks were fetched').toBeGreaterThanOrEqual(3);
        expect(loaded().every((request) => request.url.startsWith(`${ORIGIN}/build/`))).toBe(true);
        expect(
            log
                .slice(firstRequest)
                .filter((request) => /^https?:/.test(request.url) && !request.url.startsWith(`${ORIGIN}/`))
                .map((request) => request.url),
        ).toEqual([]);
    });

    test('the saved scene is there after a reload; a deflated copy of the file replaces it only until the page is left', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        await watchImporter(page);
        await openDraft(page);
        const editor = await premade(page, 'আরও সহজ কথায়', 'simpler_words');
        const row = editor.getByTestId('slide-row');
        await expect(row).toHaveCount(1);
        await expect(row).toHaveAttribute('data-type', 'scene');
        const strip = row.getByTestId('scene-strip-slide');
        await expect(strip).toHaveCount(ROBOT_SCENE.slides.length);

        for (const thumbnail of await strip.locator('img').all()) {
            await expect.poll(() => thumbnail.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
        }

        // Only what was saved comes back: no converter notes, the button now replaces, and no other slide can join.
        await expect(row.getByTestId('scene-notes')).toHaveCount(0);
        await expect(row.getByTestId('scene-pick')).toHaveText(SCENE.replace);
        await expect(editor.getByTestId('scene-alone')).toBeVisible();
        await expect(editor.getByTestId('other-formats')).toHaveCount(0);
        await expect(editor.getByTestId('scene-start')).toHaveCount(0);
        const alts = row.getByTestId('scene-alt');
        const before = await alts.allTextContents();
        expect(before).toHaveLength(ROBOT_SCENE.slides.length);
        const stored = (await detail(page)).slides.simpler_words[0].translations.bn.scene;

        // The same deck as PowerPoint writes a file, every part deflated: choosing it replaces the slides.
        const original = readFileSync(ROBOT);
        const deflated = deflatedCopy(original);
        expect(zipEntries(original).every((entry) => entry.method === 0)).toBe(true);
        expect(zipEntries(deflated).every((entry) => entry.method === 8)).toBe(true);
        expect(deflated.length).toBeLessThan(original.length);
        await row.getByTestId('scene-file').setInputFiles({
            name: 'robot-mission-deflated.pptx',
            mimeType: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            buffer: deflated,
        });
        await expect(editor.getByTestId('slide-announcement')).toContainText('PowerPoint ফাইল বদলানো হয়েছে', {
            timeout: 150_000,
        });
        await expect(row.getByTestId('scene-notes')).toBeVisible();
        await expect(strip).toHaveCount(ROBOT_SCENE.slides.length);
        expect(await alts.allTextContents(), 'the deflated file says the same words').toEqual(before);
        expect((await importerLog(page)).states).toEqual(expect.arrayContaining(['converting', 'uploading']));

        // Not saved: the author leaves, and the lesson still holds the scene that was saved.
        await openDraft(page);
        expect((await detail(page)).slides.simpler_words[0].translations.bn.scene).toEqual(stored);
    });

    test('a second PowerPoint is prepared while Save and the workflow wait for it, and what the converter did is told in words', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        await watchImporter(page);
        const log = recordRequests(page);
        await openDraft(page);
        const editor = await premade(page, 'ছবি এঁকে', 'drawing');
        await expect(editor.getByTestId('slide-row')).toHaveCount(0);
        const save = page.getByTestId('lesson-editor').getByTestId('save-document');
        const submit = page.getByTestId('workflow-bar').locator('button[data-action="submit"]');
        const importer = editor.getByTestId('scene-importer');
        await expect(save).toBeEnabled();
        await expect(submit).toBeEnabled();
        const documentWrites = () =>
            log.filter((request) => request.method === 'PUT' && request.url.endsWith('/document')).length;
        const writesBefore = documentWrites();
        // A slow connection: every picture takes a moment to store, so that the work lasts long enough to look at.
        await page.route(MEDIA_URL, async (route) => {
            if (route.request().method() === 'POST') {
                await new Promise((resolve) => setTimeout(resolve, 700));
            }

            await route.continue();
        });

        await editor.getByTestId('scene-file').setInputFiles(EDGE);

        // While the file is read, converted and its pictures stored, saving would replace the draft under it: Save
        // and the workflow wait, with the reason in words, and a save forced from outside does nothing.
        await expect(importer).toHaveAttribute('data-state', /^(reading|converting|uploading)$/);
        await expect(save).toBeDisabled();
        await expect(page.getByTestId('save-waits')).toHaveText(WAITS.save);
        await expect(submit).toBeDisabled();
        await expect(page.getByTestId('workflow-bar')).toContainText(WAITS.workflow);
        const forced = await page.evaluate(() => {
            const state = document
                .querySelector(
                    '[data-testid="slide-deck-editor"][data-variant="drawing"] [data-testid="scene-importer"]',
                )
                ?.getAttribute('data-state');
            (document.querySelector('[data-testid="lesson-editor"]') as HTMLFormElement).requestSubmit();

            return state;
        });
        expect(
            ['reading', 'converting', 'uploading'],
            'the file was still being prepared when Save was forced',
        ).toContain(forced);

        const row = editor.getByTestId('slide-row');
        await expect(row).toHaveCount(1, { timeout: 150_000 });
        await expect(row).toHaveAttribute('data-type', 'scene');
        await expect(importer).toHaveAttribute('data-state', 'idle');
        await expect(save).toBeEnabled();
        await expect(page.getByTestId('save-waits')).toHaveCount(0);
        await expect(submit).toBeDisabled(); // the draft has an unsaved change now: save first
        expect(documentWrites(), 'nothing was saved while the file was prepared').toBe(writesBefore);

        // The page said so at every moment the importer worked, and not before or after: from the moment the file
        // was being read until it was in the row, Save, its reason and the workflow were as above.
        const record = await importerLog(page);
        const working = record.gate.filter((line) => !line.startsWith('idle|'));
        expect(working.length, `moments with an importer at work: ${record.gate.join(' ; ')}`).toBeGreaterThan(0);

        for (const line of working) {
            expect(line, 'Save, its reason and the workflow wait for as long as the importer works').toMatch(
                /\|save:true\|waits:true\|submit:true$/,
            );
        }

        expect(record.states).toEqual(expect.arrayContaining(['reading', 'converting', 'uploading']));
        expect(record.gate[record.gate.length - 1]).toMatch(/^idle\|save:false\|waits:false\|submit:/);

        // The strip: the tap areas (the whole-slide "next" button is no tap area of the author's) and moving parts.
        const strip = row.getByTestId('scene-strip-slide');
        await expect(strip).toHaveCount(EDGE_SCENE.slides.length);

        for (const [index, slide] of EDGE_SCENE.slides.entries()) {
            const taps = slide.hotspots.filter((hotspot) => hotspot.key !== 'hnext').length;

            if (taps > 0) {
                await expect(strip.nth(index).getByTestId('scene-clickable'), slide.key).toHaveText(
                    `ট্যাপ করার জায়গা: ${bn(taps)}`,
                );
            } else {
                await expect(strip.nth(index).getByTestId('scene-clickable'), slide.key).toHaveCount(0);
            }
        }

        // The words a child who cannot see is told, slide by slide, as the converter pins them.
        expect(await row.getByTestId('scene-alt').allTextContents()).toEqual(
            EDGE_SCENE.slides.map((slide) => `স্লাইড ${bn(Number(slide.key.slice(1)))}: ${slide.alt}`),
        );

        // What the converter left out, changed or could not give the child, in words, worst first: a link that runs a
        // program or does something this player cannot, an animation that is left out, a slide a child cannot leave.
        const lines = await row.getByTestId('scene-note').evaluateAll((items) =>
            items.map((item) => ({
                level: item.getAttribute('data-level'),
                code: item.getAttribute('data-code'),
                text: item.textContent?.replace(/\s+/g, ' ').trim() ?? '',
            })),
        );
        const order = ['unsupported', 'warning', 'info'];
        expect(lines.map((line) => line.level)).toEqual(
            [...lines.map((line) => line.level)].sort((a, b) => order.indexOf(a!) - order.indexOf(b!)),
        );
        const note = (code: string) => lines.find((line) => line.code === code);
        for (const [code, level, words] of [
            ['animation_unsupported', 'unsupported', 'বাদ গেছে স্লাইড ৮: '],
            ['link_program_ignored', 'unsupported', 'বাদ গেছে স্লাইড ৯: '],
            ['link_action_unknown', 'unsupported', 'বাদ গেছে স্লাইড ৯: '],
            ['slide_no_way_forward', 'warning', 'দেখে নিন স্লাইড ৫: '],
            ['link_external_ignored', 'warning', 'দেখে নিন স্লাইড ৯: '],
            ['text_cleaned', 'info', 'জেনে রাখুন স্লাইড ২: '],
            ['transition_ignored', 'info', 'জেনে রাখুন স্লাইড ৫: '],
        ] as const) {
            expect([note(code)?.level, note(code)?.text], code).toEqual([level, expect.stringContaining(words)]);
        }

        // The slide a child could not leave says so to the author plainly; the names are the author's own.
        expect(note('slide_no_way_forward')?.text).toContain('শিশু এখানে আটকে যাবে');
        expect(note('link_program_ignored')?.text).toContain('Run program');
        expect(lines.every((line) => /[ঀ-৿]/.test(line.text))).toBe(true);
        expect(lines.some((line) => /\bundefined\b|\[object|\{\{/.test(line.text))).toBe(false);

        // Saved with the first deck: two scenes in two ways of explaining, each one the whole of its way.
        await saveLesson(page);
        const saved = await detail(page);
        expect(saved.slides.simpler_words).toHaveLength(1);
        expect(saved.slides.drawing).toHaveLength(1);
        expect(saved.slides.drawing[0].type).toBe('scene');
        expect(saved.slides.drawing[0].translations.bn.scene.slides.map((slide: { key: string }) => slide.key)).toEqual(
            EDGE_SCENE.slides.map((slide) => slide.key),
        );
        await expect(save).toBeEnabled();
    });

    test('the author submits the lesson for review from the Studio workflow bar', async ({ page }) => {
        await openDraft(page);
        const workflow = page.getByTestId('workflow-bar');
        await expect(workflow).toContainText('খসড়া');
        await workflow.locator('button[data-action="submit"]').click();
        const dialog = page.getByRole('dialog', { name: 'পর্যালোচনার জন্য জমা দেবেন?' });
        await expect(dialog).toBeVisible();
        await dialog.getByRole('button', { name: 'পর্যালোচনার জন্য জমা দিন', exact: true }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('পাঠটি পর্যালোচনার জন্য জমা দেওয়া হয়েছে।')).toBeVisible();
        await expect(workflow).toContainText('পর্যালোচনায়');
        expect((await detail(page)).status).toBe('in_review');
    });

    test('the reviewer plays the game in the preview, reads what a child who cannot see it hears, and publishes it', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await staffSession(page, REVIEWER_EMAIL, PASSWORD);
        await page.goto(`/admin/content-versions/${versionId}/preview`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`প্রিভিউ: ${LESSON}`);
        await page.getByTestId('preview-as-slides').click();
        const section = page.getByTestId('preview-slides');
        await section.getByRole('tab', { name: 'আরও সহজ কথায়' }).click();
        await expect(section.getByRole('tab', { name: 'আরও সহজ কথায়' })).toHaveAttribute('aria-selected', 'true');
        const player = section.getByTestId('slide-player');
        await expect(player).toHaveAttribute('data-source', 'slides');
        // A game has no start card and no choice of "by itself": it is there to be played at once.
        await expect(player.getByTestId('slide-start-manual')).toHaveCount(0);
        await expect(player.getByTestId('slide-start-autoplay')).toHaveCount(0);
        const scene = player.getByTestId('scene-slide');
        await expect(scene).toBeVisible();
        await expect(scene).toHaveAttribute('data-scene-slide', 's1');
        await expect(player.getByTestId('scene-position')).toHaveText(`স্লাইড ${bn(1)} / ${bn(6)}`);

        // The reviewer plays exactly what a child plays: Start, a wrong answer, the right one (each once its picture is
        // here, as for a child).
        await pictureHere(scene);
        await page.waitForTimeout(SETTLE_WAIT_MS);
        await player.getByRole('button', { name: 'Start', exact: true }).click();
        await expect(scene).toHaveAttribute('data-scene-slide', 's2');
        await pictureHere(scene);
        await player.getByRole('button', { name: '৭৬৮', exact: true }).click();
        await expect(scene.locator('[data-layer="l15"]')).toBeVisible();
        await expect(scene.locator('[data-layer="l15"]')).toBeHidden({ timeout: 5_000 });
        await pictureHere(scene);
        await page.waitForTimeout(SETTLE_WAIT_MS);
        await player.getByRole('button', { name: '৭৭৮', exact: true }).click();
        await expect(scene).toHaveAttribute('data-scene-slide', 's3');

        // Under the player: the slides and the words a child who cannot see them is told, to be read.
        const reading = section.getByTestId('scene-deck');
        await expect(reading.getByTestId('scene-strip-slide')).toHaveCount(ROBOT_SCENE.slides.length);
        await expect(reading.getByTestId('scene-alt')).toHaveCount(ROBOT_SCENE.slides.length);
        await expect(reading.getByTestId('scene-alts').getByRole('heading')).toHaveText(
            'দৃষ্টিহীন শিশুদের জন্য পড়ে শোনানো লেখা',
        );
        await expect(page.getByTestId('review-checklist')).toBeVisible();
        await reading.scrollIntoViewIfNeeded();
        await shot(
            page,
            'studio-preview-scene',
            'Preview: the reviewer plays a PowerPoint game before publishing',
            REVIEWER_ROLE,
        );

        await page.getByTestId('workflow-bar').locator('button[data-action="publish"]').click();
        const dialog = page.getByRole('dialog', { name: 'প্রকাশ করবেন?' });
        await expect(dialog).toBeVisible();
        expect(await violations(page)).toEqual([]);
        await dialog.getByRole('button', { name: 'প্রকাশ করুন', exact: true }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('পাঠটি প্রকাশ করা হয়েছে।')).toBeVisible();
        expect((await detail(page)).status).toBe('published');
    });

    test('a fresh institute with learning on enrols a Class 3 student', async ({ page }) => {
        test.setTimeout(180_000);
        instituteId = await createApprovedInstitute(page, {
            headName: STUDENT.headName,
            headPhone: STUDENT.headPhone,
            headPassword: STUDENT.headPassword,
            instituteName: STUDENT.institute,
            eiin: `8${RUN}`,
        });
        const base = `/api/v1/institutes/${instituteId}`;
        const year = new Date().getFullYear() + 1;
        const session = await ok(
            await call(page, 'POST', `${base}/academic-sessions`, {
                name: `${RUN}-খেলা`,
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
        const student = await createStudent(page, instituteId, STUDENT.headPassword, STUDENT.name);
        studentUsername = student.username;
        await ok(
            await call(page, 'POST', `${base}/enrollments`, {
                membership_id: student.membershipId,
                class_section_id: section.id,
            }),
        );
        // A second student, for the edge-case deck: her run is her own, the first student's run stays the robot's.
        const second = await createStudent(page, instituteId, STUDENT.headPassword, EDGE_STUDENT.name);
        edgeUsername = second.username;
        await ok(
            await call(page, 'POST', `${base}/enrollments`, {
                membership_id: second.membershipId,
                class_section_id: section.id,
            }),
        );
        const draft = await ok(await call(page, 'GET', `${base}/academic-sessions/${session.id}`));
        await ok(
            await call(page, 'POST', `${base}/academic-sessions/${session.id}/activate`, { version: draft.version }),
        );
        await enableLearning(page, instituteId, true);
        await signIn(page, studentUsername, student.temporaryPassword, 'username');
        await changeFirstPassword(page, student.temporaryPassword, STUDENT.password);
        await rememberSession(page, studentUsername);
        await signIn(page, edgeUsername, second.temporaryPassword, 'username');
        await changeFirstPassword(page, second.temporaryPassword, EDGE_STUDENT.password);
        await rememberSession(page, edgeUsername);
    });

    test('"I didn\'t understand" brings the game: no start card, plain data, pictures streamed privately, no speaker notes', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const streams = mediaResponses(page);
        const log = recordRequests(page);
        const chunks = sceneImporterFiles();
        await signIn(page, studentUsername, STUDENT.password, 'username');
        await page.goto(`/student/${instituteId}/learn/subjects/${classSubjectId}`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('ইংরেজি — তৃতীয় শ্রেণি');
        const start = page.waitForResponse(
            (response) =>
                response.request().method() === 'POST' &&
                /\/class-subjects\/[0-9a-z]{26}\/lessons\/[0-9a-z]{26}\/runs$/i.test(new URL(response.url()).pathname),
        );
        await page.getByRole('link', { name: LESSON }).click();
        expect((await start).status(), 'a new run is started').toBe(201);
        await expect(page).toHaveURL(/\/learn\/runs\/[0-9a-z]{26}$/i);
        runId = new URL(page.url()).pathname.split('/').pop()!;
        const player = page.getByTestId('slide-player');
        await expect(page.getByTestId('lesson-player')).toHaveAttribute('data-stage', 'explaining');
        await expect(page.getByTestId('variant-heading')).toHaveText('পাঠের ব্যাখ্যা');
        await player.getByTestId('slide-start-manual').click();

        const firstAfter = log.length;
        const brought = await explainAgain(page, runId);
        expect(brought.run.current_variant).toBe('simpler_words');
        expect(brought.variant.deck.source).toBe('slides');
        const slides = brought.variant.deck.slides as DeliveredSceneSlide[];
        // The scene is the whole deck: one slide of kind "scene".
        expect(slides).toHaveLength(1);
        expect(slides[0]!.kind).toBe('scene');
        const scene = slides[0]!.scene;
        expect([scene.v, scene.size, scene.start]).toEqual([1, { w: 1280, h: 720 }, 's1']);
        expect(scene.slides.map((slide) => slide.key)).toEqual(ROBOT_SCENE.slides.map((slide) => slide.key));
        expect(slides[0]!.alt).toBe(scene.slides[0]!.alt);

        // Every picture the scene names is a medium of this run's own route, a WebP; nothing else is named.
        const named = new Set(scene.slides.flatMap((slide) => [slide.base, ...slide.layers.map((l) => l.media)]));
        expect([...named].sort()).toEqual(Object.keys(scene.media).sort());

        for (const medium of Object.values(scene.media)) {
            expect(medium.url).toMatch(runMediaUrl(runId));
            expect(medium.mime_type).toBe('image/webp');
        }

        // The run as the page reads it holds no word of the speaker notes (they may hold the answers).
        const run = await readRun(page, runId);

        for (const note of SPEAKER_NOTES) {
            expect(run.text).not.toContain(note);
            expect(JSON.stringify(brought)).not.toContain(note);
        }

        // On screen: no start card and no choice of "by itself"; the game is there to be played.
        await expect(page.getByTestId('variant-heading')).toHaveText('আরও সহজ কথায়');
        const game = player.getByTestId('scene-slide');
        await expect(game).toBeVisible();
        await expect(game).toHaveAttribute('data-scene-slide', 's1');
        await expect(player.getByTestId('slide-start-manual')).toHaveCount(0);
        await expect(player.getByTestId('slide-start-autoplay')).toHaveCount(0);
        await expect(player.getByTestId('slide-next')).toHaveCount(0);
        await expect(player.getByTestId('slide-play-pause')).toHaveCount(0);
        await expect(player.getByTestId('scene-position')).toHaveText(`স্লাইড ${bn(1)} / ${bn(6)}`);
        const base = game.getByTestId('scene-base');
        await expect(base).toHaveAttribute('src', scene.media[scene.slides[0]!.base]!.url);
        await expect.poll(() => base.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
        // The stage is named by the slide's text; the tools are one group: Pause animations, full screen, Continue.
        await expect(game.getByTestId('scene-stage')).toHaveAttribute('aria-label', scene.slides[0]!.alt);
        const tools = game.getByTestId('scene-tools');
        await expect(tools).toHaveAttribute('role', 'group');
        await expect(tools).toHaveAttribute('aria-label', 'ইন্টারঅ্যাকটিভ স্লাইডের নিয়ন্ত্রণ');
        await expect(tools.getByTestId('scene-animations-toggle')).toHaveText('নড়াচড়া থামানো');
        await expect(tools.getByTestId('scene-animations-toggle')).toHaveAttribute('aria-pressed', 'false');
        await expect(tools.getByTestId('scene-fullscreen')).toHaveText('পুরো পর্দা');
        await expect(tools.getByTestId('slide-continue')).toHaveText('এগিয়ে যাওয়া');

        // Tap areas are real buttons named by their labels; the whole-slide "next" of a slide without a way on is
        // not on the first slide, and no button is named by a shape name from the file.
        await expect(game.getByTestId('scene-stage').getByRole('button')).toHaveCount(
            ROBOT_SCENE.slides[0]!.hotspots.length,
        );
        await expect(game.getByRole('button', { name: 'Start', exact: true })).toBeVisible();

        // Pictures of the slides one tap away are loaded ahead, without being shown.
        await expect.poll(() => game.locator('img.slide-lookahead').count()).toBeGreaterThan(0);
        await expect(game.locator('img.slide-lookahead').first()).toBeHidden();

        // The pictures of this slide and of the slide one tap away came from this run's own route, privately; the
        // others are fetched only when the child can reach them (low data), and every one is on this route.
        for (const slide of scene.slides.slice(0, 2)) {
            for (const picture of new Set([slide.base, ...slide.layers.map((layer) => layer.media)])) {
                await expectPrivateStream(streams, scene.media[picture]!.url, 'image/webp');
            }
        }

        // Nothing of the converter reaches a student page.
        expect(log.filter((request) => chunks.some((file) => request.url.endsWith(file)))).toEqual([]);
        expect(
            log
                .filter((request) => !/^(data|blob|about):/.test(request.url) && !request.url.startsWith(`${ORIGIN}/`))
                .map((request) => request.url),
        ).toEqual([]);
        expect(
            log
                .slice(firstAfter)
                .filter((request) => request.method !== 'GET')
                .map((request) => request.url.replace(ORIGIN, '')),
            'the only write is the lesson\'s own "I didn\'t understand"; showing the game wrote nothing',
        ).toEqual([`/api/v1/institutes/${instituteId}/learning/runs/${runId}/confusions`]);

        await game.getByTestId('scene-stage').scrollIntoViewIfNeeded();
        await shot(
            page,
            'student-plays-scene',
            'A student plays a PowerPoint game: the first slide with its Start button',
            STUDENT_ROLE,
        );
    });

    test('a slow connection sees a calm "loading" text over the slide until its picture has come, and none for a picture it already holds', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        // The run's pictures stay on their way until the test lets them through: a slow phone.
        let letThrough = () => {};
        const slow = new Promise<void>((resolve) => (letThrough = resolve));
        let asked = 0;
        await page.route(/\/learning\/runs\/[0-9a-z]{26}\/media\/[0-9a-z]{26}(\?try=\d+)?$/i, async (route) => {
            asked++;
            await slow;
            await route.continue();
        });
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        const loading = game.getByTestId('scene-loading');
        const stage = game.getByTestId('scene-stage');
        const base = game.getByTestId('scene-base');

        // After a moment (200 ms) the slide says it is coming: a calm status in the language of the lesson.
        await expect(loading).toBeVisible({ timeout: 10_000 });
        expect(asked, 'the pictures were asked for and are still on their way').toBeGreaterThan(0);
        await expect(loading).toHaveAttribute('role', 'status');
        await expect(loading).toHaveAttribute('aria-busy', 'true');
        await expect(loading).toHaveAttribute('lang', 'bn');
        await expect(loading).toHaveText('স্লাইড আসছে…');
        expect(await base.evaluate((img: HTMLImageElement) => img.naturalWidth), 'the picture is not there yet').toBe(
            0,
        );
        // The note itself takes no taps (they go through it to the slide, whose board ignores a finger until the picture
        // is here: see the tests below), and the slide does not move under it.
        expect(await loading.evaluate((element) => getComputedStyle(element).pointerEvents)).toBe('none');
        const sizeWhileLoading = await stage.evaluate((element) => [element.clientWidth, element.clientHeight]);
        expect(sizeWhileLoading[0]).toBeGreaterThan(0);
        // Its bar pulses quietly; for a child who asked for no motion the bar is still and the words stay.
        const bar = loading.locator('.scene__loading-bar');
        await expect.poll(() => bar.evaluate((element) => element.getAnimations().length)).toBeGreaterThan(0);
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await expect.poll(() => bar.evaluate((element) => element.getAnimations().length)).toBe(0);
        await expect(loading).toHaveText('স্লাইড আসছে…');

        // The pictures come: the placeholder goes, the slide has its picture, nothing moved.
        letThrough();
        await expect(loading).toHaveCount(0, { timeout: 60_000 });
        await expect.poll(() => base.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
        expect(await stage.evaluate((element) => [element.clientWidth, element.clientHeight])).toEqual(
            sizeWhileLoading,
        );

        // The pictures of the slide one tap away were loaded ahead: when the child gets there nothing is drawn.
        await expect
            .poll(() =>
                game
                    .locator('img.slide-lookahead')
                    .evaluateAll((all) => all.length > 0 && all.every((img) => (img as HTMLImageElement).complete)),
            )
            .toBe(true);
        await page.evaluate(() => {
            const seen = { count: 0 };
            (window as unknown as { vthLoading: typeof seen }).vthLoading = seen;
            new MutationObserver(() => {
                if (document.querySelector('[data-testid="scene-loading"]') !== null) {
                    seen.count++;
                }
            }).observe(document.body, { subtree: true, childList: true });
        });
        await tap(page, game, 'Start');
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await page.waitForTimeout(800);
        expect(
            await page.evaluate(() => (window as unknown as { vthLoading: { count: number } }).vthLoading.count),
            'a picture the browser already holds shows no placeholder',
        ).toBe(0);
        expectNothingSent(log, sentBefore);
    });

    test('a wrong answer shows "try again" for 1.5 s, a right one goes on, and nothing is sent to the server', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        const live = game.getByTestId('scene-live');

        // Slide 1: Start. A new slide is said by its place in the scene.
        await tap(page, game, 'Start');
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await expect(live).toHaveText(`স্লাইড ${bn(2)} / ${bn(6)}`);
        await expect(game.getByTestId('scene-stage')).toHaveAttribute('aria-label', ROBOT_SCENE.slides[1]!.alt);
        // The tap areas of the question, in reading order; the "try again" boxes are not there yet.
        await expect(game.getByTestId('scene-stage').getByRole('button')).toHaveText(['', '', '']);
        const labels = await game
            .getByTestId('scene-stage')
            .getByRole('button')
            .evaluateAll((all) => all.map((button) => button.getAttribute('aria-label')));
        expect([...labels].sort()).toEqual(['৭৬৮', '৭৭৮', '৮৭৮']);
        const tryAgain = game.locator('[data-layer="l15"]');
        const tryAgainToo = game.locator('[data-layer="l23"]');
        await expect(tryAgain).toBeHidden();
        await expect(tryAgainToo).toBeHidden();
        await watchLayers(page);
        await pictureHere(game);

        // A WRONG answer: the "try again" note appears at once, is said aloud, and goes by itself after 1.5 s.
        await spot(game, '৭৬৮').click();
        await expect(tryAgain).toBeVisible();
        await expect(live).toContainText('আবার চেস্টা করো');
        // A second tap while it shows is ignored (PowerPoint's "restart when not active"): it is not given 1.5 s more.
        await page.waitForTimeout(500);
        await spot(game, '৭৬৮').click();
        await expect(tryAgain).toBeHidden({ timeout: 5_000 });
        const wrong = (await layerLog(page)).filter((entry) => entry.layer === 'l15');
        const shownAt = wrong.find((entry) => entry.shown)!.at;
        const hiddenAt = wrong.find((entry) => !entry.shown && entry.at > shownAt)!.at;
        expect(hiddenAt - shownAt, 'it stayed 1.5 s from the first tap').toBeGreaterThanOrEqual(1_450);
        expect(hiddenAt - shownAt, 'and the second tap did not give it more time').toBeLessThan(1_800);
        await expect(game).toHaveAttribute('data-scene-slide', 's2');

        // The other wrong answer shows its own copy of the note, lower down.
        await spot(game, '৮৭৮').click();
        await expect(tryAgainToo).toBeVisible();
        await expect(tryAgainToo).toBeHidden({ timeout: 5_000 });
        await expect(game).toHaveAttribute('data-scene-slide', 's2');

        // A hidden page freezes the note's time and a page that is back goes on with what was left.
        await spot(game, '৭৬৮').click();
        await expect(tryAgain).toBeVisible();
        await page.evaluate(() => {
            Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => 'hidden' });
            document.dispatchEvent(new Event('visibilitychange'));
        });
        await page.waitForTimeout(2_200);
        await expect(tryAgain, 'a hidden page does not run the note out').toBeVisible();
        await page.evaluate(() => {
            delete (document as unknown as Record<string, unknown>).visibilityState;
            document.dispatchEvent(new Event('visibilitychange'));
        });
        await expect(tryAgain).toBeHidden({ timeout: 5_000 });

        // The RIGHT answer goes on to slide 3, which brings Next and a Bonus.
        await tap(page, game, '৭৭৮');
        await expect(game).toHaveAttribute('data-scene-slide', 's3');
        await expect(live).toHaveText(`স্লাইড ${bn(3)} / ${bn(6)}`);
        await expect(game.getByTestId('scene-stage')).toHaveAttribute('aria-label', ROBOT_SCENE.slides[2]!.alt);
        await expect(spot(game, 'Next')).toBeVisible();
        await expect(spot(game, 'বোনাস')).toBeVisible();

        // Fun practice: no answer, star or other record of the game was sent.
        expectNothingSent(log, sentBefore);
    });

    test('a double tap on Next lands on the next slide and does not skip it; a tap a moment later, Enter and a screen reader are not held back', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        // Every slide the game shows, in order (page time).
        await page.evaluate(() => {
            const seen: string[] = [];
            (window as unknown as { vthSlides: string[] }).vthSlides = seen;
            const read = () => {
                const key = document.querySelector('[data-testid="scene-slide"]')?.getAttribute('data-scene-slide');

                if (key && seen[seen.length - 1] !== key) {
                    seen.push(key);
                }
            };
            read();
            new MutationObserver(read).observe(document.body, {
                subtree: true,
                childList: true,
                attributes: true,
                attributeFilter: ['data-scene-slide'],
            });
        });
        const visited = () => page.evaluate(() => (window as unknown as { vthSlides: string[] }).vthSlides);

        await tap(page, game, 'Start');
        await tap(page, game, '৭৭৮');
        await expect(game).toHaveAttribute('data-scene-slide', 's3');

        // Slide 3's Next and slide 5's "from the start" share a strip of the picture: a finger that taps Next twice
        // meets, the second time, a button of the slide it has just reached.
        const next = ROBOT_SCENE.slides[2]!.hotspots.find((hotspot) => hotspot.label === 'Next')!;
        const fromStart = ROBOT_SCENE.slides[4]!.hotspots.find((hotspot) => hotspot.label === 'প্রথম থেকে')!;
        const left = Math.max(next.x, fromStart.x);
        const right = Math.min(next.x + next.w, fromStart.x + fromStart.w);
        const top = Math.max(next.y, fromStart.y);
        const bottom = Math.min(next.y + next.h, fromStart.y + fromStart.h);
        expect(right - left, 'the two buttons share a strip').toBeGreaterThan(40);
        expect(bottom - top, 'the two buttons share a strip').toBeGreaterThan(10);
        const finger = await scenePoint(game, (left + right) / 2, (top + bottom) / 2);
        await pictureHere(game);
        await page.waitForTimeout(SETTLE_WAIT_MS);
        await page.mouse.dblclick(finger.x, finger.y);
        await page.waitForTimeout(SETTLE_WAIT_MS + 300);
        expect(await visited(), 'the second tap of a double tap did not skip slide 5').toEqual([
            's1',
            's2',
            's3',
            's5',
        ]);
        await expect(game).toHaveAttribute('data-scene-slide', 's5');

        // A deliberate tap on the same spot once the slide has settled is taken: it is "from the start". (The slide's
        // picture may have come late: the settle time starts again from its arrival.)
        await pictureHere(game);
        await page.waitForTimeout(SETTLE_WAIT_MS);
        await page.mouse.click(finger.x, finger.y);
        await expect(game).toHaveAttribute('data-scene-slide', 's1');
        expect(await visited()).toEqual(['s1', 's2', 's3', 's5', 's1']);

        // A click with no pointer (Enter, Space, a screen reader: HTMLElement.click() makes the same event) is never
        // held back: two jumps within two frames of each other both happen.
        const start = ROBOT_SCENE.slides[0]!.hotspots.find((hotspot) => hotspot.label === 'Start')!.key;
        const right778 = ROBOT_SCENE.slides[1]!.hotspots.find((hotspot) => hotspot.label === '৭৭৮')!.key;
        const quick = await game.evaluate(
            async (figure, keys) => {
                const frames = () =>
                    new Promise<void>((resolve) => requestAnimationFrame(() => requestAnimationFrame(() => resolve())));
                const press = async (key: string) => {
                    (figure.querySelector('[data-hotspot="' + key + '"]') as HTMLElement).click();
                    await frames();

                    return figure.getAttribute('data-scene-slide');
                };

                return [await press(keys[0]!), await press(keys[1]!)];
            },
            [start, right778],
        );
        expect(quick, 'Enter or a screen reader is answered at once').toEqual(['s2', 's3']);
        expectNothingSent(log, sentBefore);
    });

    test('the animations really run: looping effects loop, finite ones end, Pause stops them all and a hidden page freezes them', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        await expect(game).toHaveAttribute('data-scene-slide', 's1');
        const effects = ROBOT_SCENE.slides[0]!.animations;
        await expect.poll(async () => (await stageAnimations(page)).length).toBe(effects.length);
        const running = await stageAnimations(page);

        // What the browser was given for each effect of slide 1 (the fade and the grow of the Pulse, the Teeter).
        const expected = effects
            .map((item) => {
                const effect = item.effect;
                const cycle = Math.max(effect.repeat === 'indefinite' || effect.repeat > 1 ? 400 : 1, effect.dur);

                return {
                    layer: item.layer,
                    kind: effect.kind,
                    duration: effect.kind === 'scale' && effect.autoRev ? cycle * 2 : cycle,
                    iterations: effect.repeat,
                    composite: effect.kind === 'fade' ? 'replace' : 'add',
                };
            })
            .sort((a, b) => `${a.layer}${a.kind}`.localeCompare(`${b.layer}${b.kind}`));
        expect(
            running
                .map((item) => ({
                    layer: item.layer,
                    kind: item.kind,
                    duration: item.duration,
                    iterations: item.iterations,
                    composite: item.composite,
                }))
                .sort((a, b) => `${a.layer}${a.kind}`.localeCompare(`${b.layer}${b.kind}`)),
        ).toEqual(expected);
        expect(running.every((item) => item.state === 'running')).toBe(true);

        // The fade keeps the keyframes the file gave; the Teeter swings out, across and home to its resting angle.
        const fade = running.find((item) => item.layer === 'l11' && item.kind === 'fade')!;
        expect(fade.iterations).toBe('indefinite');
        expect(fade.keyframes.map((frame) => [frame.offset, frame.opacity])).toEqual([
            [0, '1'],
            [0.2, '0.5'],
            [0.8, '0.5'],
            [1, '1'],
        ]);
        const teeter = running.find((item) => item.kind === 'rotate')!;
        expect(teeter.layer).toBe('l13');
        expect(teeter.keyframes.length).toBeGreaterThan(3);
        expect(teeter.keyframes[0]!.transform).toBe('rotate(0deg)');
        expect(teeter.keyframes[teeter.keyframes.length - 1]!.transform).toBe('rotate(0deg)');
        expect(teeter.iterations).toBe(3);
        // Nothing shakes faster than 0.4 s a cycle.
        expect(running.every((item) => item.duration >= 400)).toBe(true);

        // They move: the clock of a looping effect goes on.
        const first = (await stageAnimations(page)).find((item) => item.layer === 'l11' && item.kind === 'scale')!;
        await page.waitForTimeout(400);
        const second = (await stageAnimations(page)).find((item) => item.layer === 'l11' && item.kind === 'scale')!;
        expect(second.time).toBeGreaterThan(first.time + 200);

        // Pause animations stops every one of them where it is, and says so.
        const toggle = game.getByTestId('scene-animations-toggle');
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-pressed', 'true');
        await expect
            .poll(async () => (await stageAnimations(page)).every((item) => item.state === 'paused'))
            .toBe(true);
        const held = await stageAnimations(page);
        await page.waitForTimeout(600);
        const still = await stageAnimations(page);
        expect(
            still.map((item) => item.time),
            'a paused effect keeps its place',
        ).toEqual(held.map((item) => item.time));
        // The game goes on while paused: a tap still works, and the effects stay with the slide they belong to.
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-pressed', 'false');
        await expect
            .poll(async () => (await stageAnimations(page)).some((item) => item.state === 'running'))
            .toBe(true);
        const resumed = await stageAnimations(page);
        expect(
            resumed.find((item) => item.layer === 'l11' && item.kind === 'scale')!.time,
            'it goes on from where it was, not from the start',
        ).toBeGreaterThanOrEqual(held.find((item) => item.layer === 'l11' && item.kind === 'scale')!.time);

        // A page that is hidden freezes them without touching the child's own switch; coming back thaws them.
        await page.evaluate(() => {
            Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => 'hidden' });
            document.dispatchEvent(new Event('visibilitychange'));
        });
        await expect
            .poll(async () => (await stageAnimations(page)).every((item) => item.state === 'paused'))
            .toBe(true);
        await expect(toggle).toHaveAttribute('aria-pressed', 'false');
        await page.evaluate(() => {
            delete (document as unknown as Record<string, unknown>).visibilityState;
            document.dispatchEvent(new Event('visibilitychange'));
        });
        await expect
            .poll(async () => (await stageAnimations(page)).some((item) => item.state === 'running'))
            .toBe(true);

        // The finite effects (the Teeter, three times; the Pulse of the picture, four times) end and stay at rest;
        // the Start button goes on pulsing for as long as the slide is shown.
        await expect
            .poll(async () => (await stageAnimations(page)).filter((item) => item.layer === 'l13')[0]?.state, {
                timeout: 15_000,
            })
            .toBe('finished');
        const later = await stageAnimations(page);
        expect(later.filter((item) => item.layer === 'l11').every((item) => item.state === 'running')).toBe(true);

        // Leaving the slide takes its effects away; they are not carried to the next one.
        await tap(page, game, 'Start');
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await expect.poll(async () => (await stageAnimations(page)).length).toBe(0);
        expectNothingSent(log, sentBefore);
    });

    test('with reduced motion nothing moves by itself, a child can ask for it, and the answers still show', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'reduce' });
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        expect(await page.evaluate(() => window.matchMedia('(prefers-reduced-motion: reduce)').matches)).toBe(true);
        await expect(game).toHaveAttribute('data-scene-slide', 's1');
        const toggle = game.getByTestId('scene-animations-toggle');
        await expect(toggle).toHaveAttribute('aria-pressed', 'true');
        await page.waitForTimeout(1_000);
        expect(await stageAnimations(page), 'no effect starts by itself').toEqual([]);

        // Asked for, they play; asked again, they pause where they are.
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-pressed', 'false');
        await expect
            .poll(async () => (await stageAnimations(page)).length)
            .toBe(ROBOT_SCENE.slides[0]!.animations.length);
        expect((await stageAnimations(page)).some((item) => item.state === 'running')).toBe(true);

        // Turning reduced motion on while they play stops them at once.
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await expect(toggle).toHaveAttribute('aria-pressed', 'true');
        await expect
            .poll(async () => (await stageAnimations(page)).every((item) => item.state === 'paused'))
            .toBe(true);

        // The feedback of an answer is not an animation: it still appears, and never waits longer than 2.5 s.
        await tap(page, game, 'Start');
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await watchLayers(page);
        await pictureHere(game);
        await spot(game, '৭৬৮').click();
        const note = game.locator('[data-layer="l15"]');
        await expect(note).toBeVisible();
        await expect(note).toBeHidden({ timeout: 4_000 });
        const wrong = (await layerLog(page)).filter((entry) => entry.layer === 'l15');
        const shownAt = wrong.find((entry) => entry.shown)!.at;
        const hiddenAt = wrong.find((entry) => !entry.shown && entry.at > shownAt)!.at;
        expect(hiddenAt - shownAt).toBeLessThanOrEqual(2_500);
        await tap(page, game, '৭৭৮');
        await expect(game).toHaveAttribute('data-scene-slide', 's3');
        expectNothingSent(log, sentBefore);
    });

    test('the keyboard alone plays the whole game: Tab, Enter and Space, a visible focus ring, focus kept in the game', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        await expect(game).toHaveAttribute('data-scene-slide', 's1');
        const stage = game.getByTestId('scene-stage');
        const tab = async (label: string, key: 'Tab' | 'Shift+Tab' = 'Tab') => {
            for (let attempt = 0; attempt < 10; attempt++) {
                await page.keyboard.press(key);

                if ((await focusedLabel(page)) === label) {
                    return;
                }
            }

            throw new Error(`${label} was not reached with ${key}; the focus is on "${await focusedLabel(page)}"`);
        };

        // Straight from the heading into the game: the first Tab lands on the Start button, with a ring.
        await page.getByTestId('variant-heading').focus();
        await page.keyboard.press('Tab');
        expect(await focusedLabel(page)).toBe('Start');
        const ring = await page.evaluate(() => {
            const style = getComputedStyle(document.activeElement!);

            return { outline: style.outlineStyle, width: style.outlineWidth, shadow: style.boxShadow };
        });
        expect(ring.outline).toBe('solid');
        expect(ring.width).toBe('3px');
        expect(ring.shadow).not.toBe('none');
        await page.keyboard.press('Enter');
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        // The button that had focus is gone: focus stays in the game, on the stage, which is named by the slide.
        await expect(stage).toBeFocused();

        // Space on a wrong answer shows "try again"; Enter on the right one goes on. Arrow keys do not leave.
        await tab('৭৬৮');
        await page.keyboard.press('Space');
        await expect(game.locator('[data-layer="l15"]')).toBeVisible();
        await expect(game.locator('[data-layer="l15"]')).toBeHidden({ timeout: 5_000 });
        await tab('৭৭৮', 'Shift+Tab');
        await page.keyboard.press('Enter');
        await expect(game).toHaveAttribute('data-scene-slide', 's3');
        await expect(stage).toBeFocused();

        for (const key of ['ArrowRight', 'ArrowLeft', 'ArrowDown', 'ArrowUp', 'PageDown', 'Home', 'End']) {
            await page.keyboard.press(key);
        }

        await expect(game).toHaveAttribute('data-scene-slide', 's3');
        await expect(game).toBeVisible();

        // Next, then "to the end" of the menu; the last slide shows its line a moment after it appears.
        await tab('Next');
        await page.keyboard.press('Enter');
        await expect(game).toHaveAttribute('data-scene-slide', 's5');
        await tab('শেষে যাও');
        await page.keyboard.press('Enter');
        await expect(game).toHaveAttribute('data-scene-slide', 's6');
        await expect(game.getByTestId('scene-live')).toContainText('তুমি ৩টি রোবট বানিয়েছ', { timeout: 5_000 });

        // The last slide's only button covers the slide; it ends the game without a question.
        await page.keyboard.press('Tab');
        expect(await focusedLabel(page)).toBe(ROBOT_SCENE.slides[5]!.hotspots[0]!.label);
        await page.keyboard.press('Enter');
        const player = page.getByTestId('slide-player');
        await expect(player.getByTestId('slide-end')).toBeVisible();
        await expect(player).toHaveAttribute('data-state', 'ended');
        await expect(player.getByTestId('scene-leave')).toHaveCount(0);

        // Replay from the end card by keyboard; Continue asks once ("No" first), and "Yes" leaves.
        await page.getByRole('button', { name: 'আবার শুরু', exact: true }).focus();
        await page.keyboard.press('Enter');
        const again = player.getByTestId('scene-slide');
        await expect(again).toHaveAttribute('data-scene-slide', 's1');

        for (let attempt = 0; attempt < 12; attempt++) {
            await page.keyboard.press('Tab');

            if ((await page.evaluate(() => document.activeElement?.getAttribute('data-testid'))) === 'slide-continue') {
                break;
            }
        }

        await expect(again.getByTestId('slide-continue')).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(again.getByTestId('scene-leave')).toBeVisible();
        await expect(again.getByTestId('scene-leave-no')).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(again.getByTestId('scene-leave')).toHaveCount(0);
        await expect(again.getByTestId('slide-continue')).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(again.getByTestId('scene-leave-no')).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(again.getByTestId('scene-leave-yes')).toBeFocused();
        await page.keyboard.press('Enter');
        await expect(player.getByTestId('slide-end')).toBeVisible();
        expectNothingSent(log, sentBefore);
    });

    test('Continue asks "Finish the game?" once before the last slide, never on the last one, and full screen keeps it', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        const player = page.getByTestId('slide-player');
        const continueButton = game.getByTestId('slide-continue');
        await expect(game).toHaveAttribute('data-scene-slide', 's1');

        // Continue on the first slide: a question with a "No" that is focused; "No" goes back, still on the slide.
        await continueButton.click();
        const question = game.getByTestId('scene-leave');
        await expect(question).toBeVisible();
        await expect(question).toContainText('খেলা শেষ করবে?');
        await expect(question.getByRole('button')).toHaveText(['না', 'হ্যাঁ']);
        await expect(game.getByTestId('scene-leave-no')).toBeFocused();
        await game.getByTestId('scene-leave-no').click();
        await expect(question).toHaveCount(0);
        await expect(continueButton).toBeFocused();
        await expect(game).toHaveAttribute('data-scene-slide', 's1');

        // A tap that takes the game to another slide withdraws the question.
        await continueButton.click();
        await expect(question).toBeVisible();
        await tap(page, game, 'Start');
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await expect(question).toHaveCount(0);

        // Full screen: the game fills the screen, its tools stay on it (Continue too), and it can be left.
        const fullscreen = game.getByTestId('scene-fullscreen');
        await expect(fullscreen).toHaveText('পুরো পর্দা');
        await fullscreen.click();
        await expect(game).toHaveAttribute('data-full', /^(native|expanded)$/);
        const mode = await game.getAttribute('data-full');
        await expect(fullscreen).toHaveText('পুরো পর্দা বন্ধ');

        if (mode === 'native') {
            expect(await page.evaluate(() => document.fullscreenElement?.getAttribute('data-testid'))).toBe(
                'scene-slide',
            );
        }

        const viewport = page.viewportSize()!;

        for (const control of [continueButton, game.getByTestId('scene-animations-toggle'), fullscreen]) {
            const box = (await control.boundingBox())!;
            expect(box.x).toBeGreaterThanOrEqual(0);
            expect(box.y).toBeGreaterThanOrEqual(0);
            expect(box.x + box.width).toBeLessThanOrEqual(viewport.width + 1);
            expect(box.y + box.height).toBeLessThanOrEqual(viewport.height + 1);
        }

        // The game is still played in full screen: a right answer goes on.
        await tap(page, game, '৭৭৮');
        await expect(game).toHaveAttribute('data-scene-slide', 's3');
        await fullscreen.click();
        await expect(game).not.toHaveAttribute('data-full', /.+/);
        await expect(fullscreen).toHaveText('পুরো পর্দা');

        // On the last slide Continue leaves at once, without a question.
        await tap(page, game, 'Next');
        await tap(page, game, 'শেষে যাও');
        await expect(game).toHaveAttribute('data-scene-slide', 's6');
        await continueButton.click();
        await expect(player.getByTestId('slide-end')).toBeVisible();
        await expect(player.getByTestId('scene-leave')).toHaveCount(0);

        // Replay brings the game back to its first slide.
        await player.getByRole('button', { name: 'আবার শুরু', exact: true }).click();
        await expect(player.getByTestId('scene-slide')).toHaveAttribute('data-scene-slide', 's1');
        expectNothingSent(log, sentBefore);
    });

    test('a phone held upright is told to turn it, nothing spills over the screen and a finger beside a small button reaches it', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        const hint = game.getByTestId('scene-rotate-hint');
        // A wide window: no hint.
        await expect(hint).toHaveCount(0);

        await page.setViewportSize({ width: 390, height: 844 });
        await expect(hint).toBeVisible();
        await expect(hint).toHaveText('স্লাইড বড় দেখতে ফোনটি পাশ করে ধরো, অথবা ‘পুরো পর্দা’ চাপো।');
        const horizontal = await page.evaluate(() => ({
            scroll: document.documentElement.scrollWidth,
            width: document.documentElement.clientWidth,
        }));
        expect(horizontal.scroll, 'no sideways scrolling on a phone').toBeLessThanOrEqual(horizontal.width);
        const stageBox = (await game.getByTestId('scene-stage').boundingBox())!;
        expect(stageBox.width).toBeLessThanOrEqual(390);
        expect(stageBox.width / stageBox.height).toBeCloseTo(16 / 9, 1);
        expect(await violations(page), 'accessibility of the game on a phone').toEqual([]);

        // The tools stay in reach.
        for (const control of [
            game.getByTestId('scene-animations-toggle'),
            game.getByTestId('scene-fullscreen'),
            game.getByTestId('slide-continue'),
        ]) {
            await control.scrollIntoViewIfNeeded();
            const box = (await control.boundingBox())!;
            expect(box.x).toBeGreaterThanOrEqual(0);
            expect(box.x + box.width).toBeLessThanOrEqual(391);
            expect(box.height).toBeGreaterThanOrEqual(24);
        }

        // On the question slide the small buttons are narrower than a finger; a tap just beside one reaches it.
        await game.getByTestId('scene-stage').scrollIntoViewIfNeeded();
        await tap(page, game, 'Start');
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        const wrongBox = (await spot(game, '৭৬৮').boundingBox())!;
        const reach = (44 - Math.min(wrongBox.width, 44)) / 2;
        expect(reach, 'on a phone this button is narrower than a finger').toBeGreaterThan(2);
        await pictureHere(game);
        await page.mouse.click(wrongBox.x - Math.min(reach - 1, 6), wrongBox.y + wrongBox.height / 2);
        await expect(game.locator('[data-layer="l15"]')).toBeVisible();
        await expect(game.locator('[data-layer="l15"]')).toBeHidden({ timeout: 5_000 });

        // Turned sideways: the hint goes.
        await page.setViewportSize({ width: 844, height: 390 });
        await expect(hint).toHaveCount(0);
        await page.setViewportSize({ width: 1280, height: 720 });
        expectNothingSent(log, sentBefore);
    });

    test('on a phone 360 px wide a tap beside a small answer stays on the question, and a tap out of its reach goes on', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await page.setViewportSize({ width: 360, height: 740 });
        const { game, log } = await openEdgeGame(page);
        const sentBefore = log.length;
        await expect(game).toHaveAttribute('data-scene-slide', EDGE_SCENE.start);
        const stage = game.getByTestId('scene-stage');
        /** A finger on the empty picture at a point of the scene, after the settle time. */
        const touch = async (x: number, y: number) => {
            await pictureHere(game);
            await page.waitForTimeout(SETTLE_WAIT_MS);
            const point = await scenePoint(game, x, y);
            await page.mouse.click(point.x, point.y);
        };

        // Slide 1 has only the whole-slide button (PowerPoint's click to advance): a tap anywhere goes on.
        await expect(stage.getByRole('button')).toHaveCount(1);
        await expect(spot(game, 'পরের স্লাইড')).toHaveCount(1);
        await touch(640, 360);
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await tap(page, game, 'শুরু');
        await expect(game).toHaveAttribute('data-scene-slide', 's3');
        await tap(page, game, 'গ');
        await expect(game).toHaveAttribute('data-scene-slide', 's6');
        // The answer shows the Next that PowerPoint reveals; before that Next is not there to be tapped.
        await expect(spot(game, 'Next')).toHaveCount(0);
        await pictureHere(game);
        await spot(game, '৮').click();
        await expect(spot(game, 'Next')).toBeVisible();
        await tap(page, game, 'Next');
        await expect(game).toHaveAttribute('data-scene-slide', 's7');
        await touch(100, 100);
        await expect(game).toHaveAttribute('data-scene-slide', 's8');

        // Slide 8: one small wrong answer on a slide that can also be tapped anywhere to go on.
        await expect(game.getByTestId('scene-loading')).toHaveCount(0, { timeout: 30_000 });
        expect(
            await stage
                .getByRole('button')
                .evaluateAll((all) => all.map((button) => button.getAttribute('data-hotspot'))),
            'the whole-slide button is read first, the answer after it',
        ).toEqual(['hnext', 'h4']);
        const covering = game.locator('[data-hotspot="hnext"]');
        expect(await covering.evaluate((element) => getComputedStyle(element).pointerEvents)).toBe('none');
        const answer = spot(game, '৭২৪');
        await answer.scrollIntoViewIfNeeded();
        const box = (await answer.boundingBox())!;
        expect(box.width, 'on this phone the answer is narrower than a finger').toBeLessThan(40);
        const reach = (44 - box.width) / 2;
        expect(await violations(page), 'accessibility of the question on a phone').toEqual([]);

        // A finger a little beside the answer, inside its 44 px reach, means the answer: the "try again" note shows
        // and the game stays on the question (the whole-slide button no longer takes this tap).
        await pictureHere(game);
        await page.waitForTimeout(SETTLE_WAIT_MS);
        await page.mouse.click(box.x - Math.min(5, reach - 2), box.y + box.height / 2);
        await expect(game.locator('[data-layer="l15"]')).toBeVisible();
        await page.waitForTimeout(SETTLE_WAIT_MS + 300);
        await expect(game).toHaveAttribute('data-scene-slide', 's8');

        // A finger out of every answer's reach is PowerPoint's click to advance: it goes on.
        await page.waitForTimeout(SETTLE_WAIT_MS);
        await page.mouse.click(box.x - (reach + 8), box.y + box.height / 2);
        await expect(game).toHaveAttribute('data-scene-slide', 's9');
        expectNothingSent(log, sentBefore);
        await page.setViewportSize({ width: 1280, height: 720 });
    });

    test('the game is read by a screen reader as words: a named stage, named buttons, a live region, no shape names', async ({
        page,
    }) => {
        test.setTimeout(120_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const { game } = await openGame(page);
        await expect(game).toHaveAttribute('data-scene-slide', 's1');
        const shapeName =
            /\b(rectangle|oval|textbox|text box|picture|group|freeform|rounded|placeholder|shape|image)\b\s*\d+/i;

        // Every slide, as a screen reader meets it: the stage's name, each button's name, the live region.
        const spoken: string[] = [];
        const nextTo: Record<string, string> = {
            s1: 'Start',
            s2: '৭৭৮',
            s3: 'Next',
            s5: 'শেষে যাও',
        };

        for (const key of ['s1', 's2', 's3', 's5', 's6']) {
            await expect(game).toHaveAttribute('data-scene-slide', key);
            const stage = game.getByTestId('scene-stage');
            await expect(stage).toHaveAttribute('role', 'group');
            const name = (await stage.getAttribute('aria-label'))!;
            const buttons = await stage
                .getByRole('button')
                .evaluateAll((all) =>
                    all.map((button) => button.getAttribute('aria-label') ?? button.textContent?.trim() ?? ''),
                );
            spoken.push(name, ...buttons);
            expect(name.trim().length, `${key} has a name`).toBeGreaterThan(0);
            buttons.forEach((label) =>
                expect(label.trim().length, `${key}: a button without a name`).toBeGreaterThan(0),
            );
            // The pictures are decoration: the stage's name and the buttons say everything.
            expect(
                await game
                    .locator('img.scene__base, img.scene__layer')
                    .evaluateAll((all) => all.map((img) => img.getAttribute('alt'))),
            ).toEqual(
                Array.from({ length: await game.locator('img.scene__base, img.scene__layer').count() }, () => ''),
            );

            if (nextTo[key] !== undefined) {
                await tap(page, game, nextTo[key]!);
            }
        }

        expect(
            spoken.filter((text) => shapeName.test(text)),
            'no shape name from the file is read out',
        ).toEqual([]);

        for (const note of SPEAKER_NOTES) {
            expect(spoken.join(' ')).not.toContain(note);
        }

        // The live region is a polite, atomic status that carries the language of the lesson for its words.
        const live = game.getByTestId('scene-live');
        await expect(live).toHaveAttribute('role', 'status');
        await expect(live).toHaveAttribute('aria-live', 'polite');
        await expect(live).toHaveAttribute('aria-atomic', 'true');
        // The tools keep the interface language and the words of the lesson keep its own.
        await expect(game.getByTestId('scene-tools')).toHaveAttribute('lang', 'bn');
        await shot(page, 'student-scene-last-slide', 'A student plays a PowerPoint game: the last slide', STUDENT_ROLE);
    });

    test('a finger does nothing on a slide whose picture is still on its way, the keyboard plays on, and a finger is held back a moment longer once the picture has come', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await signIn(page, studentUsername, STUDENT.password, 'username');
        // The question's picture (slide 2) stays on its way until the test lets it through: a slow phone.
        const gate = await gatePicture(page, (await basePictures(page, runId)).s2!, 'hold');
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        const stage = game.getByTestId('scene-stage');
        const note = game.locator('[data-layer="l15"]');
        const wrong = spot(game, '৭৬৮');
        const right = spot(game, '৭৭৮');
        await expect(game).toHaveAttribute('data-scene-slide', 's1');
        await tap(page, game, 'Start');
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await expect(stage).toHaveAttribute('data-picture', 'loading');
        await expect(game.getByTestId('scene-loading')).toBeVisible();
        expect(gate.state.asked, 'the picture was asked for and is still on its way').toBeGreaterThan(0);

        // A finger or a mouse: the wrong answer, the right one, twice quickly, and a tap a little beside the right one
        // (inside its reach). The child cannot see the question yet, so nothing happens: no note, no jump.
        const rightBox = (await right.boundingBox())!;
        await wrong.click({ timeout: 5_000 });
        await right.click({ timeout: 5_000 });
        await right.dblclick({ timeout: 5_000 });
        await page.mouse.click(rightBox.x - 3, rightBox.y + rightBox.height / 2);
        await page.waitForTimeout(SETTLE_WAIT_MS + 300);
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await expect(note).toBeHidden();
        await expect(stage).toHaveAttribute('data-picture', 'loading');
        await expect(game.getByTestId('scene-loading')).toBeVisible();

        // The keyboard is not held back: Tab reaches the answers under the note, and Space on a wrong one shows its note.
        await stage.focus();
        await tabTo(page, '৭৬৮');
        await page.keyboard.press('Space');
        await expect(note).toBeVisible();
        await expect(note).toBeHidden({ timeout: 5_000 });
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await expect(stage).toHaveAttribute('data-picture', 'loading');

        // The picture comes. From its arrival the settle time starts again, so a tap aimed inside it is still held back.
        await page.evaluate(() => {
            const arrival = { loadedAt: null as number | null, clicks: [] as number[] };
            (window as unknown as { vthArrival: typeof arrival }).vthArrival = arrival;
            new MutationObserver(() => {
                const shown = document.querySelector('[data-testid="scene-stage"]');

                if (arrival.loadedAt === null && shown?.getAttribute('data-picture') === 'loaded') {
                    arrival.loadedAt = performance.now();
                }
            }).observe(document.body, { subtree: true, attributes: true, attributeFilter: ['data-picture'] });
            document.addEventListener('click', () => arrival.clicks.push(performance.now()), true);
        });
        const at = await centreOf(right);
        gate.pass();
        await page.waitForFunction(
            () => (window as unknown as { vthArrival: { loadedAt: number | null } }).vthArrival.loadedAt !== null,
            undefined,
            { polling: 'raf' },
        );
        await page.mouse.click(at.x, at.y);
        const arrival = await page.evaluate(
            () => (window as unknown as { vthArrival: { loadedAt: number; clicks: number[] } }).vthArrival,
        );
        expect(arrival.clicks, 'one tap, after the picture came').toHaveLength(1);
        expect(
            arrival.clicks[0]! - arrival.loadedAt,
            'the tap was aimed inside the 350 ms after the picture',
        ).toBeLessThan(300);
        await page.waitForTimeout(150);
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await expect(stage).toHaveAttribute('data-picture', 'loaded');
        await expect(game.getByTestId('scene-loading')).toHaveCount(0);
        expect(
            await game.getByTestId('scene-base').evaluate((img: HTMLImageElement) => img.naturalWidth),
        ).toBeGreaterThan(0);

        // A deliberate tap once the slide has settled is taken: the right answer goes on.
        await page.waitForTimeout(SETTLE_WAIT_MS);
        await page.mouse.click(at.x, at.y);
        await expect(game).toHaveAttribute('data-scene-slide', 's3');
        expectNothingSent(log, sentBefore);
    });

    test('on the last slide a finger on a picture still on its way does not end the game, and Enter does at once', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await signIn(page, studentUsername, STUDENT.password, 'username');
        const gate = await gatePicture(page, (await basePictures(page, runId)).s6!, 'hold');
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        const player = page.getByTestId('slide-player');
        const stage = game.getByTestId('scene-stage');
        await tap(page, game, 'Start');
        await tap(page, game, '৭৭৮');
        await tap(page, game, 'Next');
        await tap(page, game, 'শেষে যাও');
        await expect(game).toHaveAttribute('data-scene-slide', 's6');
        await expect(stage).toHaveAttribute('data-picture', 'loading');
        await expect(game.getByTestId('scene-loading')).toBeVisible();
        expect(gate.state.asked, "the last slide's picture is still on its way").toBeGreaterThan(0);

        // The slide's one button covers it: a tap anywhere on the empty stage would end the game. The child sees only the
        // note, so the tap, and a double tap, do nothing.
        const empty = await scenePoint(game, 100, 100);
        await page.waitForTimeout(SETTLE_WAIT_MS);
        await page.mouse.click(empty.x, empty.y);
        await page.mouse.dblclick(empty.x, empty.y);
        await page.waitForTimeout(SETTLE_WAIT_MS + 300);
        await expect(player.getByTestId('slide-end')).toHaveCount(0);
        await expect(game).toHaveAttribute('data-scene-slide', 's6');
        await expect(stage).toHaveAttribute('data-picture', 'loading');

        // Enter on the covering button is deliberate and is not held back: the game ends at once, still without a question.
        await stage.focus();
        await page.keyboard.press('Tab');
        expect(await focusedLabel(page)).toBe(ROBOT_SCENE.slides[5]!.hotspots[0]!.label);
        await page.keyboard.press('Enter');
        await expect(player.getByTestId('slide-end')).toBeVisible();
        await expect(player).toHaveAttribute('data-state', 'ended');
        await expect(player.getByTestId('scene-leave')).toHaveCount(0);
        expectNothingSent(log, sentBefore);
    });

    test('a slide whose picture did not come says so with a "Try again" button, a finger does nothing meanwhile, and asking again brings the slide', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await signIn(page, studentUsername, STUDENT.password, 'username');
        // The question's picture (slide 2) cannot be fetched until the test lets it: a connection that dropped.
        const gate = await gatePicture(page, (await basePictures(page, runId)).s2!, 'fail');
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        const stage = game.getByTestId('scene-stage');
        const failed = game.getByTestId('scene-failed');
        const retry = failed.getByTestId('scene-retry');
        const note = game.locator('[data-layer="l15"]');
        const sentence = 'স্লাইডটা আসতে পারেনি।';
        // How often the live region says it (it must be once, politely).
        await page.evaluate((words) => {
            const told = { count: 0, inside: false, texts: [] as string[] };
            (window as unknown as { vthTold: typeof told }).vthTold = told;
            const region = document.querySelector('[data-testid="scene-live"]')!;
            new MutationObserver(() => {
                const has = (region.textContent ?? '').includes(words);

                if ((region.textContent ?? '') !== '') {
                    told.texts.push(`${Math.round(performance.now())}: ${region.textContent}`);
                }

                if (has && !told.inside) {
                    told.count++;
                }

                told.inside = has;
            }).observe(region, { subtree: true, childList: true, characterData: true });
        }, sentence);
        await expect(game).toHaveAttribute('data-scene-slide', 's1');
        await tap(page, game, 'Start');
        await expect(game).toHaveAttribute('data-scene-slide', 's2');

        // A calm sentence and a way to ask again, in the place of the picture; the slide's size does not change.
        await expect(stage).toHaveAttribute('data-picture', 'failed');
        await expect(failed).toBeVisible();
        await expect(failed).toHaveAttribute('lang', 'bn');
        await expect(failed.locator('p')).toHaveText(sentence);
        await expect(retry).toHaveText('আবার চেষ্টা করো');
        await expect(game.getByTestId('scene-loading')).toHaveCount(0);
        await expect(game.getByTestId('scene-live')).toContainText(sentence);
        expect(gate.state.asked, 'the picture was asked for').toBeGreaterThan(0);
        expect(await game.getByTestId('scene-base').evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(0);
        const stageBox = (await stage.boundingBox())!;
        const failedBox = (await failed.boundingBox())!;
        const border = await stage.evaluate((element) => element.clientLeft);
        expect(
            Math.abs(failedBox.width - (stageBox.width - 2 * border)),
            'the note is as wide as the stage',
        ).toBeLessThan(2);
        expect(Math.abs(failedBox.height - (stageBox.height - 2 * border)), 'and as high').toBeLessThan(2);

        // A finger on the answers meets the note, not the buttons under it, and nothing happens. (A point of each answer
        // away from "Try again", which a tap would press.)
        const retryBox = (await retry.boundingBox())!;
        const awayFromRetry = async (control: Locator) => {
            const box = (await control.boundingBox())!;
            const points = [0.5, 0.2, 0.8].flatMap((fx) =>
                [0.5, 0.2, 0.8].map((fy) => ({ x: box.x + box.width * fx, y: box.y + box.height * fy })),
            );
            const found = points.find(
                (at) =>
                    at.x < retryBox.x - 6 ||
                    at.x > retryBox.x + retryBox.width + 6 ||
                    at.y < retryBox.y - 6 ||
                    at.y > retryBox.y + retryBox.height + 6,
            );
            expect(found, 'a point of the answer that is not under the Try again button').toBeTruthy();

            return found!;
        };
        const rightAt = await awayFromRetry(spot(game, '৭৭৮'));
        const wrongAt = await awayFromRetry(spot(game, '৭৬৮'));

        for (const at of [rightAt, wrongAt]) {
            expect(
                await page.evaluate(
                    ({ x, y }) => document.elementFromPoint(x, y)?.closest('[data-testid="scene-failed"]') !== null,
                    at,
                ),
                'the note is what a finger meets',
            ).toBe(true);
        }

        await page.mouse.click(wrongAt.x, wrongAt.y);
        await page.mouse.click(rightAt.x, rightAt.y);
        await page.mouse.dblclick(rightAt.x, rightAt.y);
        // Even a pointer click that did reach the buttons under the note (here sent to them directly) does nothing.
        await spot(game, '৭৭৮').dispatchEvent('click', { detail: 1, bubbles: true });
        await spot(game, '৭৬৮').dispatchEvent('click', { detail: 1, bubbles: true });
        await page.waitForTimeout(SETTLE_WAIT_MS + 300);
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await expect(note).toBeHidden();
        await expect(stage).toHaveAttribute('data-picture', 'failed');
        await expect(failed).toBeVisible();

        // "Try again" asks for the picture again (this time the connection holds), and the slide comes.
        const asked = gate.state.asked;
        gate.pass();
        await retry.click();
        await expect(stage).toHaveAttribute('data-picture', 'loaded');
        await expect(failed).toHaveCount(0);
        expect(gate.state.asked, 'Try again asked for the picture again').toBeGreaterThan(asked);
        await expect
            .poll(() => game.getByTestId('scene-base').evaluate((img: HTMLImageElement) => img.naturalWidth))
            .toBeGreaterThan(0);
        await expect(stage).toBeFocused();
        const told = await page.evaluate(
            () => (window as unknown as { vthTold: { count: number; texts: string[] } }).vthTold,
        );
        expect(told.count, `the lost picture was told once: ${JSON.stringify(told.texts)}`).toBe(1);

        // The slide plays: a finger is taken again (after the settle time that starts when the picture comes).
        await tap(page, game, '৭৭৮');
        await expect(game).toHaveAttribute('data-scene-slide', 's3');
        expectNothingSent(log, sentBefore);
    });

    test('a picture that hangs is called lost after ten seconds: the note and "Try again" come, a finger and Tab leave the tap areas alone, and the picture that arrives late brings the slide back', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await signIn(page, studentUsername, STUDENT.password, 'username');
        // The question's picture (slide 2) is asked for and never answered until the test lets it: a link that hangs
        // (no picture and no error).
        const gate = await gatePicture(page, (await basePictures(page, runId)).s2!, 'hold');
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        const stage = game.getByTestId('scene-stage');
        const failed = game.getByTestId('scene-failed');
        const retry = failed.getByTestId('scene-retry');
        const note = game.locator('[data-layer="l15"]');
        const right = spot(game, '৭৭৮');
        const wrong = spot(game, '৭৬৮');
        const sentence = 'স্লাইডটা আসতে পারেনি।';
        await watchPicture(page);
        await watchTold(page, sentence);
        await expect(game).toHaveAttribute('data-scene-slide', 's1');
        await tap(page, game, 'Start');
        await expect(game).toHaveAttribute('data-scene-slide', 's2');

        // On its way: the placeholder, no note yet, the picture asked for.
        await expect(stage).toHaveAttribute('data-picture', 'loading');
        await expect(game.getByTestId('scene-loading')).toBeVisible();
        await expect(failed).toHaveCount(0);
        expect(gate.state.asked, 'the picture was asked for and is still on its way').toBeGreaterThan(0);

        // Ten seconds with no picture and no error: the same note and "Try again" as for a connection that dropped.
        await expect(stage).toHaveAttribute('data-picture', 'failed', { timeout: 25_000 });
        const slide2 = (await pictureStates(page)).filter((state) => state.slide === 's2');
        const began = slide2.find((state) => state.picture === 'loading');
        const lost = slide2.find((state) => state.picture === 'failed');
        expect(began, 'the slide was seen on its way').toBeTruthy();
        expect(lost, 'and then lost').toBeTruthy();
        expect(
            slide2.some((state) => state.picture === 'loaded'),
            'it never arrived meanwhile',
        ).toBe(false);
        test.info().annotations.push({
            type: 'stall',
            description: `the picture was called lost ${Math.round(lost!.at - began!.at)} ms after the slide appeared`,
        });
        // The stall time is a constant of the player (10 s): not sooner, and not much later.
        expect(lost!.at - began!.at, 'the picture was called lost after ten seconds').toBeGreaterThan(9_500);
        expect(lost!.at - began!.at, 'and not much later').toBeLessThan(13_000);
        await expect(failed).toBeVisible();
        await expect(failed).toHaveAttribute('lang', 'bn');
        await expect(failed.locator('p')).toHaveText(sentence);
        await expect(retry).toHaveText('আবার চেষ্টা করো');
        await expect(game.getByTestId('scene-loading')).toHaveCount(0);
        await expect(game.getByTestId('scene-live')).toContainText(sentence);
        expect(await game.getByTestId('scene-base').evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(0);
        expect((await timesTold(page)).count, 'the lost picture was told once').toBe(1);
        // The stall asks for nothing again and does not cancel anything: only "Try again" makes a new request.
        const askedAtStall = gate.state.asked;

        // The tap areas are out of reach for the keyboard and for assistive technology while the note is up.
        const areas = ROBOT_SCENE.slides[1]!.hotspots.length;
        expect(areas, 'the question has its answers').toBeGreaterThan(1);
        expect(
            await game.locator('[data-hotspot]').evaluateAll((all) => all.map((one) => (one as HTMLElement).inert)),
            'every tap area is inert while the picture is lost',
        ).toEqual(Array(areas).fill(true));

        // A finger on the answers meets the note, not the buttons under it, and nothing happens.
        const retryBox = (await retry.boundingBox())!;
        const rightAt = pointAwayFrom((await right.boundingBox())!, retryBox);
        const wrongAt = pointAwayFrom((await wrong.boundingBox())!, retryBox);

        for (const at of [rightAt, wrongAt]) {
            expect(
                await page.evaluate(
                    ({ x, y }) => document.elementFromPoint(x, y)?.closest('[data-testid="scene-failed"]') !== null,
                    at,
                ),
                'the note is what a finger meets',
            ).toBe(true);
        }

        await page.mouse.click(wrongAt.x, wrongAt.y);
        await page.mouse.click(rightAt.x, rightAt.y);
        await page.mouse.dblclick(rightAt.x, rightAt.y);
        await right.dispatchEvent('click', { detail: 1, bubbles: true });
        await wrong.dispatchEvent('click', { detail: 1, bubbles: true });
        await page.waitForTimeout(SETTLE_WAIT_MS + 300);
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await expect(note).toBeHidden();
        await expect(stage).toHaveAttribute('data-picture', 'failed');
        await expect(failed).toBeVisible();

        // Tab: the slide, then "Try again" with its ring drawn, then the player's controls: never a tap area under the note.
        await stage.focus();
        await page.keyboard.press('Tab');
        await expect(retry).toBeFocused();
        const onRetry = await focusedControl(page);
        expect(onRetry.hotspot || onRetry.inert, 'Tab from the slide lands on Try again, not on a tap area').toBe(
            false,
        );
        expect(onRetry.focusVisible, 'the keyboard focus is shown on Try again').toBe(true);
        expect(onRetry.ringStyle, 'Try again has a ring').toMatch(/^solid [1-9]/);
        expect(onRetry.onTop, 'nothing covers Try again').toBe(true);
        expect(await ringIsDrawn(page, stage, retry), 'the ring is drawn round Try again, on every side').toBe(true);
        const forward = await tabWalk(page, 'Tab', 4);
        expect(forward[0]!.testid, 'after Try again comes the first control of the player').toBe(
            'scene-animations-toggle',
        );
        const backward = await tabWalk(page, 'Shift+Tab', 5);
        expect(
            backward.map((one) => one.testid),
            'and Shift+Tab comes back through Try again',
        ).toContain('scene-retry');

        for (const one of [...forward, ...backward]) {
            expect(one.hotspot || one.inert, `Tab landed on a tap area: ${JSON.stringify(one)}`).toBe(false);
        }

        await expect(stage).toHaveAttribute('data-picture', 'failed');
        await stage.focus();
        await page.keyboard.press('Tab');
        await expect(retry).toBeFocused();

        // The picture that was left on its way arrives at last (the request was never cancelled): the note goes, focus
        // does not fall to the page, and the slide is whole. A tap aimed inside the 350 ms after it is still held back.
        await pageIsStill(page);
        const at = await centreOf(right);
        const rightKey = (await right.getAttribute('data-hotspot'))!;
        await watchArrival(page);
        gate.pass();
        await untilArrived(page);
        const metBefore = await meetsAt(page, at);
        await page.mouse.click(at.x, at.y);
        const arrival = await arrivalOf(page);
        expect(metBefore, 'the tap is aimed at the right answer').toBe(rightKey);
        expect(arrival.focus, 'the focus that was on Try again moved to the slide, not to the page').toBe(
            'scene-stage',
        );
        expect(arrival.clicks, 'one tap, after the picture came').toHaveLength(1);
        expect(
            arrival.clicks[0]! - arrival.loadedAt!,
            'the tap was aimed inside the 350 ms after the picture',
        ).toBeLessThan(300);
        await page.waitForTimeout(150);
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await expect(stage).toHaveAttribute('data-picture', 'loaded');
        await expect(failed).toHaveCount(0);
        await expect(game.getByTestId('scene-loading')).toHaveCount(0);
        expect(
            await game.getByTestId('scene-base').evaluate((img: HTMLImageElement) => img.naturalWidth),
            'the same request brought the picture',
        ).toBeGreaterThan(0);
        expect(gate.state.asked, 'nothing asked for the picture again').toBe(askedAtStall);
        expect(
            await game.locator('[data-hotspot]').evaluateAll((all) => all.map((one) => (one as HTMLElement).inert)),
            'the tap areas are in reach again',
        ).toEqual(Array(areas).fill(false));

        // A deliberate tap once the slide has settled is taken: the right answer goes on.
        await page.waitForTimeout(SETTLE_WAIT_MS);
        await pageIsStill(page);
        const again = await centreOf(right);
        expect(await meetsAt(page, again), 'the tap meets the right answer').toBe(rightKey);
        await page.mouse.click(again.x, again.y);
        const last = await arrivalOf(page);
        const trail = JSON.stringify({
            movedBy: [Math.round(again.x - at.x), Math.round(again.y - at.y)],
            tapsAfterArrival: last.clicks.map((time) => Math.round(time - last.loadedAt!)),
            pictures: (await pictureStates(page)).map((state) => [
                state.slide,
                state.picture,
                Math.round(state.at - last.loadedAt!),
            ]),
        });
        await expect(game, `the right answer was taken: ${trail}`).toHaveAttribute('data-scene-slide', 's3');
        expect((await timesTold(page)).count, 'the loss was told once, and the arrival is not a second loss').toBe(1);
        expectNothingSent(log, sentBefore);
    });

    test('a picture that hangs on the last slide is lost too: the whole-slide button is out of reach, the dropped connection changes nothing, and "Try again" then brings the slide, a tap right after it held back', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await signIn(page, studentUsername, STUDENT.password, 'username');
        // The last slide's picture is asked for and never answered: its one button covers the whole slide.
        const gate = await gatePicture(page, (await basePictures(page, runId)).s6!, 'hold');
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        const player = page.getByTestId('slide-player');
        const stage = game.getByTestId('scene-stage');
        const failed = game.getByTestId('scene-failed');
        const retry = failed.getByTestId('scene-retry');
        const sentence = 'স্লাইডটা আসতে পারেনি।';
        await watchTold(page, sentence);
        await tap(page, game, 'Start');
        await tap(page, game, '৭৭৮');
        await tap(page, game, 'Next');
        await tap(page, game, 'শেষে যাও');
        await expect(game).toHaveAttribute('data-scene-slide', 's6');
        await expect(stage).toHaveAttribute('data-picture', 'loading');
        expect(gate.state.asked, "the last slide's picture was asked for and is still on its way").toBeGreaterThan(0);

        await expect(stage).toHaveAttribute('data-picture', 'failed', { timeout: 25_000 });
        await expect(failed).toBeVisible();
        await expect(retry).toHaveText('আবার চেষ্টা করো');
        const askedAtStall = gate.state.asked;

        // The button that covers the slide is inert, a tap anywhere does not end the game, and Tab never reaches it.
        const button = game.locator(`[data-hotspot]`);
        await expect(button).toHaveCount(ROBOT_SCENE.slides[5]!.hotspots.length);
        expect(await button.evaluateAll((all) => all.map((one) => (one as HTMLElement).inert))).toEqual(
            Array(ROBOT_SCENE.slides[5]!.hotspots.length).fill(true),
        );
        const empty = await scenePoint(game, 100, 100);
        await page.mouse.click(empty.x, empty.y);
        await page.mouse.dblclick(empty.x, empty.y);
        await button.first().dispatchEvent('click', { detail: 1, bubbles: true });
        await page.waitForTimeout(SETTLE_WAIT_MS + 300);
        await expect(player.getByTestId('slide-end')).toHaveCount(0);
        await expect(game).toHaveAttribute('data-scene-slide', 's6');
        await expect(stage).toHaveAttribute('data-picture', 'failed');

        await stage.focus();
        await page.keyboard.press('Tab');
        await expect(retry).toBeFocused();
        const walk = [
            await focusedControl(page),
            ...(await tabWalk(page, 'Tab', 4)),
            ...(await tabWalk(page, 'Shift+Tab', 5)),
        ];
        expect(walk[0]!.focusVisible, 'the keyboard focus is shown on Try again').toBe(true);

        for (const one of walk) {
            expect(one.hotspot || one.inert, `Tab landed on the button under the note: ${JSON.stringify(one)}`).toBe(
                false,
            );
        }

        // The connection that hung is dropped at last (the browser gives up on it): an error after the stall changes
        // nothing, the note stays, and it is not told a second time.
        expect((await timesTold(page)).count, 'the lost picture was told once').toBe(1);
        gate.dropHeld();
        await page.waitForTimeout(600);
        await expect(stage).toHaveAttribute('data-picture', 'failed');
        await expect(failed).toBeVisible();
        expect((await timesTold(page)).count, 'and not told again when the dropped connection reports its error').toBe(
            1,
        );

        // "Try again" asks for the picture again (this time the connection holds), and the slide comes.
        await stage.focus();
        await page.keyboard.press('Tab');
        await expect(retry).toBeFocused();
        await pageIsStill(page);
        const covering = await scenePoint(game, 100, 100);
        await watchArrival(page);
        await retry.click();
        await untilArrived(page);
        // A tap on the covering button right after the picture came is inside the settle time: the game does not end.
        await page.mouse.click(covering.x, covering.y);
        const arrival = await arrivalOf(page);
        expect(arrival.focus, 'the focus that was on Try again moved to the slide, not to the page').toBe(
            'scene-stage',
        );
        const taps = arrival.clicks.filter((at) => at > arrival.loadedAt!);
        expect(taps, 'one tap after the picture came').toHaveLength(1);
        expect(taps[0]! - arrival.loadedAt!, 'the tap was aimed inside the 350 ms after the picture').toBeLessThan(300);
        await page.waitForTimeout(150);
        await expect(player.getByTestId('slide-end')).toHaveCount(0);
        await expect(game).toHaveAttribute('data-scene-slide', 's6');
        await expect(stage).toHaveAttribute('data-picture', 'loaded');
        await expect(failed).toHaveCount(0);
        expect(gate.state.asked, 'Try again asked for the picture again').toBeGreaterThan(askedAtStall);
        await expect
            .poll(() => game.getByTestId('scene-base').evaluate((img: HTMLImageElement) => img.naturalWidth))
            .toBeGreaterThan(0);
        expect(await button.evaluateAll((all) => all.map((one) => (one as HTMLElement).inert))).toEqual(
            Array(ROBOT_SCENE.slides[5]!.hotspots.length).fill(false),
        );

        // Once the slide has settled a deliberate tap on the covering button is taken: the game ends.
        await page.waitForTimeout(SETTLE_WAIT_MS);
        await pageIsStill(page);
        const coveringNow = await scenePoint(game, 100, 100);
        // The whole-slide button lets a tap through to the stage, which hands it to that button (a background button).
        expect(await meetsAt(page, coveringNow), 'the tap meets the stage').toBe('scene-stage');
        await page.mouse.click(coveringNow.x, coveringNow.y);
        await expect(player.getByTestId('slide-end')).toBeVisible({ timeout: 5_000 });
        await expect(player).toHaveAttribute('data-state', 'ended');
        expect((await timesTold(page)).count, 'the loss was told once in all').toBe(1);
        expectNothingSent(log, sentBefore);
    });

    test('"Try again" while the first request for the picture still hangs asks for it again', async ({ page }) => {
        // E2E-4 finding (fixed by the lead, 2026-11-09). A new <img> for a URL whose request is still pending joins that
        // request in Chromium: no second request is made, so Try again did nothing until the old request ended (probed
        // with a plain page and server). The request is usually the look-ahead image's of the slide before, which lives on
        // after it has left the page, so the player asks for the picture under a new address on every try (`?try=N`,
        // `baseSource` in SceneBoard.vue).
        test.setTimeout(120_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await signIn(page, studentUsername, STUDENT.password, 'username');
        const gate = await gatePicture(page, (await basePictures(page, runId)).s2!, 'hold');
        const { game } = await openGame(page);
        const stage = game.getByTestId('scene-stage');
        const retry = game.getByTestId('scene-failed').getByTestId('scene-retry');
        await tap(page, game, 'Start');
        await expect(game).toHaveAttribute('data-scene-slide', 's2');
        await expect(stage).toHaveAttribute('data-picture', 'failed', { timeout: 25_000 });
        const askedAtStall = gate.state.asked;

        // The first request still hangs; the connection now holds for a new one.
        gate.letNewOnesThrough();
        await retry.click();
        await expect
            .poll(() => gate.state.asked, { message: 'Try again asked for the picture again', timeout: 5_000 })
            .toBeGreaterThan(askedAtStall);
        await expect(stage).toHaveAttribute('data-picture', 'loaded', { timeout: 15_000 });
    });

    test("a double tap on the last slide does not press the end card's buttons, Enter is not held back, and a deliberate tap a moment later works", async ({
        page,
    }) => {
        test.setTimeout(240_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        // A tall window: the page does not scroll in either state, so the finger meets the layout the test measured.
        await page.setViewportSize({ width: 1280, height: 1800 });
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        const player = page.getByTestId('slide-player');
        const stage = game.getByTestId('scene-stage');
        const end = player.getByTestId('slide-end');
        const replay = player.getByRole('button', { name: 'আবার শুরু', exact: true });
        const explainCopy = end.getByRole('button', { name: 'আমি বুঝিনি', exact: true });
        const explainBar = page.getByTestId('explain-again');
        const lastSlide = async () => {
            await tap(page, game, 'Start');
            await tap(page, game, '৭৭৮');
            await tap(page, game, 'Next');
            await tap(page, game, 'শেষে যাও');
            await expect(game).toHaveAttribute('data-scene-slide', 's6');
            await pictureHere(game);
            await page.waitForTimeout(SETTLE_WAIT_MS);
        };
        /**
         * Two real clicks 120 ms apart at one point, as a child's double tap, and then what they sent: a press on "I didn't
         * understand" is a write, so any write fails here, with the request named.
         */
        const doubleTap = async (at: { x: number; y: number }) => {
            const before = log.length;
            await page.mouse.click(at.x, at.y);
            await page.waitForTimeout(120);
            await page.mouse.click(at.x, at.y);
            await page.waitForTimeout(60);
            expect(
                log
                    .slice(before)
                    .filter((request) => request.method !== 'GET')
                    .map((request) => `${request.method} ${request.url.replace(ORIGIN, '')}`),
                'the double tap sent nothing (no "I didn\'t understand", no "I\'ve read it")',
            ).toEqual([]);
        };

        interface EndRecord {
            clicks: { at: number; hit: string; held: boolean; card: string | null; bar: string | null }[];
            appearedAt: number | null;
            releasedAt: number | null;
        }
        // Every click (what it met, whether the end card was held, what the card and the page's bar do with a finger
        // at that instant), and when the end card appeared and when its hold ended.
        await page.evaluate(() => {
            const record: EndRecord = { clicks: [], appearedAt: null, releasedAt: null };
            (window as unknown as { vthEnd: EndRecord }).vthEnd = record;
            const card = () => document.querySelector('[data-testid="slide-end"]');
            const bar = () => document.querySelector('[data-testid="explain-again"]');
            document.addEventListener(
                'click',
                (event) => {
                    const target = event.target as HTMLElement;
                    const button = target.closest('button');
                    record.clicks.push({
                        at: performance.now(),
                        hit:
                            button !== null
                                ? `button ${(button.textContent ?? '').trim()}`
                                : (target.closest('[data-testid]')?.getAttribute('data-testid') ?? target.tagName),
                        held: card()?.getAttribute('data-held') === 'true',
                        card: card() === null ? null : getComputedStyle(card()!).pointerEvents,
                        bar: bar() === null ? null : getComputedStyle(bar()!).pointerEvents,
                    });
                },
                true,
            );
            new MutationObserver(() => {
                const present = card();

                if (present === null) {
                    record.appearedAt = null;
                    record.releasedAt = null;
                } else {
                    record.appearedAt ??= performance.now();

                    if (present.getAttribute('data-held') !== 'true') {
                        record.releasedAt ??= performance.now();
                    }
                }
            }).observe(document.body, {
                subtree: true,
                childList: true,
                attributes: true,
                attributeFilter: ['data-held'],
            });
        });
        const recorded = () => page.evaluate(() => (window as unknown as { vthEnd: EndRecord }).vthEnd);

        // 1. By the keyboard, which is never held: the end card, where its buttons are, how long a finger is held off.
        await lastSlide();
        await stage.focus();
        await page.keyboard.press('Tab');
        expect(await focusedLabel(page)).toBe(ROBOT_SCENE.slides[5]!.hotspots[0]!.label);
        await page.keyboard.press('Enter');
        await expect(end).toBeVisible();
        const cardAt = await centreOf(explainCopy);
        const barAt = await centreOf(explainBar);
        const replayAt = await centreOf(replay);
        expect(await page.evaluate(() => window.scrollY), 'the page did not scroll').toBe(0);
        await expect(end).not.toHaveAttribute('data-held', 'true');
        const first = await recorded();
        expect(first.releasedAt! - first.appearedAt!, 'a finger is held off for about 600 ms').toBeGreaterThanOrEqual(
            550,
        );
        expect(first.releasedAt! - first.appearedAt!, 'and then taken').toBeLessThan(1_500);

        // Once the hold is over a deliberate tap on the end card works: Replay by mouse starts the game again.
        for (const control of [end, explainBar, replay]) {
            expect(await control.evaluate((element) => getComputedStyle(element).pointerEvents)).not.toBe('none');
        }

        await replay.click();
        await expect(player.getByTestId('scene-slide')).toHaveAttribute('data-scene-slide', 's1');

        // 2. A double tap on the last slide, two real clicks 120 ms apart at the place where, once the game has handed
        // over, the end card's "I didn't understand" is. The first ends the game; the second must press nothing.
        await lastSlide();
        const stageBox = (await stage.boundingBox())!;
        const inside = (at: { x: number; y: number }) =>
            at.x > stageBox.x &&
            at.x < stageBox.x + stageBox.width &&
            at.y > stageBox.y &&
            at.y < stageBox.y + stageBox.height;
        expect(inside(cardAt), "the end card's button lies where the last slide's stage is").toBe(true);
        await doubleTap(cardAt);
        await expect(end).toBeVisible();
        await expect(end).toHaveAttribute('data-held', 'true');
        // The keyboard is not held back: Replay answers at once, while a finger is still held off.
        await replay.focus();
        await page.keyboard.press('Enter');
        await expect(player.getByTestId('scene-slide')).toHaveAttribute('data-scene-slide', 's1');
        const card = (await recorded()).clicks.slice(-3);
        expect(
            card.map((click) => [click.held, click.card]),
            'ended by the first tap; the second and Enter met the hold',
        ).toEqual([
            [false, null],
            [true, 'none'],
            [true, 'none'],
        ]);
        expect(card[1]!.hit, 'the second tap pressed no button').not.toMatch(/^button/);

        // 3. The same double tap where the page's own "I didn't understand" (below the player) will be.
        await lastSlide();
        expect(inside(barAt), "the page bar's button lies where the last slide's stage is").toBe(true);
        await doubleTap(barAt);
        await expect(end).toBeVisible();
        await expect(end).not.toHaveAttribute('data-held', 'true');
        const bar = (await recorded()).clicks.slice(-2);
        expect(bar.map((click) => [click.held, click.card, click.bar])).toEqual([
            [false, null, 'auto'],
            [true, 'none', 'none'],
        ]);
        expect(bar[1]!.hit, 'the second tap pressed no button').not.toMatch(/^button/);
        await expect(player).toHaveAttribute('data-state', 'ended');
        await expect(page.getByTestId('lesson-player')).toHaveAttribute('data-stage', 'explaining');

        // 4. And where Replay is: a second tap there would start the game again, behind the child's back.
        await replay.click();
        await lastSlide();
        expect(inside(replayAt), "Replay lies where the last slide's stage is").toBe(true);
        await doubleTap(replayAt);
        await expect(end).toBeVisible();
        await expect(end).not.toHaveAttribute('data-held', 'true');
        await expect(player).toHaveAttribute('data-state', 'ended');
        const again = (await recorded()).clicks.slice(-2);
        expect(again.map((click) => [click.held, click.card])).toEqual([
            [false, null],
            [true, 'none'],
        ]);
        expect(again[1]!.hit, 'the second tap pressed no button').not.toMatch(/^button/);

        // A deliberate tap a moment later is taken again.
        await replay.click();
        await expect(player.getByTestId('scene-slide')).toHaveAttribute('data-scene-slide', 's1');
        expectNothingSent(log, sentBefore);
        await page.setViewportSize({ width: 1280, height: 720 });
    });

    test('the end of the game goes on with the lesson, and the game was never recorded', async ({ page }) => {
        test.setTimeout(180_000);
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const { game, log } = await openGame(page);
        const sentBefore = log.length;
        const player = page.getByTestId('slide-player');

        // The game, to its end by the way a child would: Start, a wrong answer, a right one, the bonus and back,
        // then the menu to the last slide, whose button ends it.
        await tap(page, game, 'Start');
        await pictureHere(game);
        await spot(game, '৭৬৮').click();
        await expect(game.locator('[data-layer="l15"]')).toBeVisible();
        await tap(page, game, '৭৭৮');
        await expect(game).toHaveAttribute('data-scene-slide', 's3');
        await tap(page, game, 'বোনাস');
        await expect(game).toHaveAttribute('data-scene-slide', 's4');
        await tap(page, game, 'ফিরে যাও');
        await expect(game).toHaveAttribute('data-scene-slide', 's3');
        await tap(page, game, 'Next');
        await expect(game).toHaveAttribute('data-scene-slide', 's5');
        await tap(page, game, 'প্রথম থেকে');
        await expect(game).toHaveAttribute('data-scene-slide', 's1');
        await tap(page, game, 'Start');
        await tap(page, game, '৭৭৮');
        await tap(page, game, 'Next');
        await tap(page, game, 'শেষে যাও');
        await expect(game).toHaveAttribute('data-scene-slide', 's6');
        await expect(game.getByTestId('scene-live')).toContainText('তুমি ৩টি রোবট বানিয়েছ', { timeout: 5_000 });
        await expect(game.locator('[data-layer="l3"]')).toBeVisible();
        expectNothingSent(log, sentBefore);

        // The last slide's one button covers the slide and is a background button (it takes no pointer events, so it
        // never covers a real button): a tap on the empty stage reaches it, and the game ends.
        const covering = game.locator('[data-hotspot="hnext"]');
        await expect(covering).toHaveAttribute('aria-label', ROBOT_SCENE.slides[5]!.hotspots[0]!.label);
        expect(await covering.evaluate((element) => getComputedStyle(element).pointerEvents)).toBe('none');
        const empty = await scenePoint(game, 100, 100);
        expect(
            await page.evaluate(
                ({ x, y }) => document.elementFromPoint(x, y)?.getAttribute('data-testid') ?? null,
                empty,
            ),
            'the whole-slide button is not what a finger meets',
        ).toBe('scene-stage');
        await pictureHere(game);
        await page.waitForTimeout(SETTLE_WAIT_MS);
        await page.mouse.click(empty.x, empty.y);
        const end = player.getByTestId('slide-end');
        await expect(end).toBeVisible();
        await expect(player).toHaveAttribute('data-state', 'ended');
        await expect(end.getByRole('heading')).toHaveText('স্লাইড শেষ! এবার কী করবে?');
        // Still nothing sent: the game itself is not recorded.
        expectNothingSent(log, sentBefore);

        // The lesson goes on from the end card: "I've read it" completes a lesson without questions.
        const finish = end.getByRole('button', { name: 'পড়া শেষ', exact: true });
        await expect(finish).toBeVisible();
        await expect(finish).not.toHaveAttribute('aria-disabled', 'true', { timeout: 30_000 });
        const completed = page.waitForResponse(
            (response) => response.request().method() === 'POST' && /\/runs\/[0-9a-z]{26}\/.+/.test(response.url()),
        );
        await finish.click();
        expect((await completed).status()).toBeLessThan(300);
        await expect(page.getByTestId('lesson-player')).toHaveAttribute('data-stage', 'completed');

        // What the server wrote is the lesson's reading, not the game: no answer and no star of the game.
        const written = log.slice(sentBefore).filter((request) => request.method !== 'GET');
        expect(written.every((request) => !/(answers|stars|rewards)/.test(request.url))).toBe(true);
    });
});
