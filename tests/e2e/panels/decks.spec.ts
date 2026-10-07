import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';

import { expect, type Locator, type Page, type Response, type Route, test } from '@playwright/test';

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
    createLesson,
    enableLearning,
    heading,
    imageBlock,
    lottieFile,
    type MediaFile,
    ok,
    type P4Curriculum,
    paragraph,
    pdfjsFiles,
    pptxFiles,
    publishCurriculum,
    readSentBodies,
    recordRequests,
    rememberSession,
    REVIEWER_EMAIL,
    signIn,
    staffSession,
    steps,
    uploadMedia,
    watchSentBodies,
} from '../support/learning';
import { expectLottieContained } from '../support/layout';
import { gifImage, jpegImage, pngImage, silentMp3, svgImage, wavAudio, webpImage } from '../support/media';
import { capture, overflowProblems, writeIndex } from '../support/screenshots';
import { deflatedCopy, dotLottie, lottieJson, pdfDocument, zipEntries } from '../support/slides';

/**
 * Full-stack Phase 4 (2 of 3) against vth_platform_test: slide decks in the
 * Studio, from each supported file format to the student's player. Both MP3
 * narrations reach the library as an author puts them there, through the
 * media library page's uploader, byte for byte, and are attached with the
 * media picker. The author turns four ways of explaining into pre-made decks
 * through the Studio's import menu: a PNG and a JPEG imported together
 * (sorted by file name; the server decodes both and stores them as WebP) with
 * the narration, a caption and a transcript; a Lottie animation from a
 * deflated `.lottie` archive, opened in the browser with its own
 * DecompressionStream, and another from a Lottie `.json` sent byte for byte
 * (an animation with an expression is refused and names the reason, also
 * from a stored `.lottie`); the pages of a PDF converted in the browser,
 * where pdf.js loads only now and the PDF itself never leaves the browser;
 * and the slides of a PowerPoint converted in the browser too (owner
 * decision O-10), with their speaker notes as captions and a warning about
 * text in an old Bijoy font, where the renderer loads only now and the .pptx
 * itself never leaves the browser. A legacy `.ppt` is refused before
 * anything loads or is sent; a real GIF, WebP and SVG are refused by the
 * picture importer, and a real WAV by the media library's uploader, each with
 * its Bangla message and nothing uploaded (the server's own refusals are
 * Pest's ContentMediaTest). The same PowerPoint, deflated as PowerPoint
 * writes it, then becomes the whole simpler-words deck (exactly three
 * slides), with the second narration and its transcript on the first slide.
 * The preview plays the primary explanation as slides generated from its
 * blocks, the author submits the lesson from the Studio's workflow bar, and a
 * different account, the reviewer, plays the animation deck and the
 * PDF-and-PowerPoint deck, then the narrated pre-made decks (the narration
 * played and paused), before publishing (four eyes). A Class 3 student of a
 * fresh institute with learning on then opens the published lesson and,
 * asking "I didn't understand" each time, plays every deck in the fixed
 * order, coming back each time through the subject page to the same run:
 * the PowerPoint deck by itself (slide 1 timed in the page until its
 * narration's end; slide 2 paused well past its time, then the rest of it)
 * and by hand (no slide moves on by itself); the PNG and JPEG deck by hand
 * (its narration played, paused and resumed) and by itself (the narrated
 * picture paused and resumed where it was, and waiting for its narration's
 * end); the animation deck by itself, where each animation plays to its end,
 * pauses and resumes where it was, and holds its slide for its whole length;
 * the same deck with reduced motion, where each animation is its last frame,
 * still, until the child plays it, also by hand; the `.lottie` animation
 * paused and resumed by itself too; and the PDF-and-PowerPoint deck by hand
 * and by itself. Every slide medium streams privately from this run's own
 * media route only, never without the student's session, never through the
 * Studio's route, and never for a medium outside the run's pinned version.
 * Then the author opens a new draft of the lesson and changes a deck: while
 * it is a draft, the student's open run keeps the published version, its
 * caption, and none of the draft's media, and a classmate who starts the
 * lesson only now gets a new run on the published version too, and nothing
 * of the first student's run. The author submits version 2 and the reviewer
 * publishes it, both through the Studio: the first student's open run still
 * plays version 1, its caption and media, and never version 2's picture,
 * while a newcomer enrolled now starts a new run on version 2, with its new
 * caption and its new picture streaming on that run (the races around a
 * publish are Pest's LearningConcurrencyTest). Last, on a slow connection a
 * Lottie file that arrives late is still played to its end before autoplay
 * moves on, while a file that never arrives holds its slide only 10 s past
 * its hold (and the child can move on by hand at once). Screenshots 04–15.
 */
const PHASE = 4;
const INDEX_TITLE = 'Phase 4 — Learning, gamified slides and rewards';
const RUN = runSuffix();
const PASSWORD = adminPassword();
const LESSON = `স্লাইডের পাঠ ${RUN}`;
const IMAGE_LABEL = `স্লাইডের পাঠের ছবি ${RUN}`;
const NARRATION_LABEL = `স্লাইডের বর্ণনা-অডিও ${RUN}`;
const MEDIA_URL = `${ORIGIN}/api/v1/admin/media`;
const AUTHOR_ROLE = 'Content author';
const REVIEWER_ROLE = 'Content reviewer';

const PRIMARY = {
    heading1: 'বাক্য কীভাবে তৈরি হয়',
    paragraph1: 'ইংরেজি বাক্যে প্রথমে থাকে কে, তারপর কী করে।',
    alt: 'তিনটি রঙিন কার্ডে I, eat, rice লেখা',
    heading2: 'ধাপে ধাপে বাক্য বানাই',
    steps: ['কে তা লিখি।', 'কী করে তা লিখি।', 'বাকিটা শেষে লিখি।'],
    paragraph2: 'যেমন: I eat rice.',
    paragraph3: 'যেমন: You drink milk.',
    paragraph4: 'এবার নিজে একটি বাক্য বানাও।',
};
const DRAWING = {
    alt1: 'একটি ছেলে থালা থেকে ভাত খাচ্ছে',
    caption1: 'I eat rice.',
    transcript1: 'ছবিতে একটি ছেলে ভাত খাচ্ছে। ইংরেজিতে বলি: I eat rice.',
    alt2: 'একটি মেয়ে গ্লাস থেকে দুধ খাচ্ছে',
};
/** About 12 s of silence, so the narrated picture slide can be played and paused by hand. */
const DRAWING_NARRATION_FRAMES = 460;
/** The second picture of the drawing deck is a JPEG (the first a PNG); the server stores both as WebP. */
const DRAWING_JPEG = { name: 'slide-10.jpg', width: 80, height: 60 };
const LOTTIE_ALT = 'একটি নীল বল বাঁ দিক থেকে ডান দিকে গড়িয়ে যাচ্ছে';
/**
 * The ball of every test animation (support/slides.ts) moves from x 50 to x 150 of its 200-wide composition, at
 * y 100; its last frame (the still picture) is near the right end.
 */
const BALL = { start: 50, end: 150, nearEnd: 140 };
/** A Lottie .json of 6 s: longer than its slide's 3 s, so the slide holds for the animation's whole length. */
const JSON_LOTTIE = {
    name: 'rolling-ball.json',
    label: 'rolling-ball',
    frames: 180,
    alt: 'নীল বলটি ধীরে ধীরে বাঁ দিক থেকে ডান দিকে চলে যায়',
    caption: 'বলটি গড়িয়ে গড়িয়ে এগোয়।',
};
/** A legacy PowerPoint 97–2003 file starts with the OLE compound file signature. */
const OLE_SIGNATURE = [0xd0, 0xcf, 0x11, 0xe0, 0xa1, 0xb1, 0x1a, 0xe1];
const PPT_LEGACY =
    'এটি পুরোনো .ppt ফাইল বা পাসওয়ার্ড দেওয়া প্রেজেন্টেশন। PowerPoint-এ খুলে পাসওয়ার্ড ছাড়া .pptx হিসেবে সংরক্ষণ (Save as) করে আবার বেছে নিন।';
/**
 * What the author changes in version 2, a new draft after the publish: never seen on a run pinned to version 1,
 * also after version 2 is published, and seen only on a run started after that publish.
 */
const DRAFT = {
    caption: 'খসড়া: এই লেখা এখনো প্রকাশ হয়নি।',
    picture: 'slide-30.png',
    alt: 'খসড়ার নতুন ছবি: একটি বিড়াল দুধ খাচ্ছে',
};
const OUTSIDE_LABEL = `পাঠের বাইরের ছবি ${RUN}`;
/** The fixture written by scripts/make-pptx-fixture.mjs. */
const PPTX_FIXTURE = 'tests/Fixtures/pptx/bangla-notes.pptx';
/** The same deck with colour values that are CSS `url(…)` layers (scripts/make-pptx-fixture.mjs). */
const PPTX_PAYLOADS = 'tests/Fixtures/pptx/colour-payloads.pptx';
const PPTX = {
    limits: 'PowerPoint-এর অ্যানিমেশন, ট্রানজিশন ও ভেতরে রেকর্ড করা বর্ণনা আসে না। বর্ণনার জন্য প্রতিটি স্লাইডে MP3 বর্ণনা-অডিও দিন, আর নড়াচড়ার জন্য Lottie অ্যানিমেশন ব্যবহার করুন। ইন্টারনেট থেকে লিঙ্ক করা ছবি ও লিঙ্কও আসে না; ছবি ফাইলের ভেতরেই রাখুন।',
    notes1: 'দুটি আপেলের সঙ্গে আরও তিনটি আপেল যোগ করলে পাঁচটি আপেল হয়। আঙুল গুনে দেখাও।',
    notes2: 'এই স্লাইডের লেখা পুরোনো বিজয় ফন্টে লেখা।',
    bijoyNotes: 'Avwg cÖwZw`b fvZ LvB|',
    outsidePictures:
        'নিরাপত্তার জন্য ইন্টারনেট থেকে লিঙ্ক করা ১টি ছবি এই স্লাইড থেকে বাদ দেওয়া হয়েছে। ছবিটি দেখাতে চাইলে সেটি আপলোড করে ছবির স্লাইড হিসেবে যোগ করুন।',
    caption3: 'আমরা প্রতিদিন ভাত খাই।',
    alts: [
        'নীল রেখার নিচে লেখা: যোগ করি, ২ + ৩ = ৫',
        'শিরোনাম: বিজয় ফন্টের লেখা; নিচে পুরোনো ফন্টে লেখা একটি বাক্য',
        'I eat rice. আমি ভাত খাই। পাশে একটি নীল বর্গ',
    ],
};
/** About 12 s of silence: longer than the slide's 3 s, so autoplay waits for the narration's end. */
const PPTX_NARRATION_FRAMES = 460;
const PPTX_NARRATION_LABEL = `পাওয়ারপয়েন্টের বর্ণনা-অডিও ${RUN}`;
const PPTX_TRANSCRIPT = 'শোনো আর গোনো: দুটি আপেল, তারপর আরও তিনটি আপেল। সব মিলিয়ে পাঁচটি আপেল।';
const STUDENT = {
    institute: `স্লাইড দেখার বিদ্যালয় ${RUN}`,
    headName: 'স্লাইড দেখার প্রধান',
    headPhone: `0178${RUN}`,
    headPassword: 'deck learning head pass phrase',
    name: `স্লাইড দেখা শিক্ষার্থী ${RUN}`,
    password: 'deck learning student pass phrase',
};
/** A classmate who opens the lesson for the first time only while a newer draft of it exists. */
const CLASSMATE = {
    name: `স্লাইড দেখা দ্বিতীয় শিক্ষার্থী ${RUN}`,
    password: 'deck learning classmate pass phrase',
};
/** A third student, enrolled after version 2 is published, who opens the lesson for the first time then. */
const NEWCOMER = {
    name: `স্লাইড দেখা তৃতীয় শিক্ষার্থী ${RUN}`,
    password: 'deck learning newcomer pass phrase',
};
/** How late the first animation's file reaches the page on the slow connection: past most of its 5 s slide. */
const LATE_LOTTIE_MS = 4_500;
/**
 * How long past its hold autoplay waits for a Lottie file that has not arrived before the slide moves on
 * (`LOTTIE_LOAD_WAIT_MS` of resources/js/components/slides/useSlidePlayback.ts).
 */
const LOTTIE_LOAD_WAIT_MS = 10_000;
/** The label given to a WAV recording the media library refuses: no medium may ever carry it. */
const WAV_LABEL = `স্লাইডের WAV রেকর্ডিং ${RUN}`;
const NOT_PICTURE = (name: string) => `${name} একটি PNG বা JPEG ছবি নয়।`;
const NOT_MEDIA = 'একটি PNG, JPEG, MP3 বা Lottie (.json, .lottie) ফাইল বেছে নিন।';
const STUDENT_ROLE = 'Student';
const PDF_ALTS = [
    'প্রথম পাতা: নীল আয়তক্ষেত্রের ওপরে লেখা Test page 1',
    '',
    'তৃতীয় পাতা: নীল আয়তক্ষেত্রের ওপরে লেখা Test page 3',
];

test.describe.configure({ mode: 'serial' });

let curriculum: P4Curriculum;
let versionId = '';
let instituteId = '';
let classSubjectId = '';
let studentUsername = '';
/** The student's run of the lesson, opened in the PowerPoint test and continued by the later student tests. */
let runId = '';
/** The description of the PDF's second page, filled from the page's own text. */
let pdfAltTwo = '';
/** The class section the student is enrolled in, where the classmate is enrolled later. */
let sectionId = '';
/**
 * The second version of the lesson: a draft the author opens after the first publish, which the reviewer
 * publishes later as version 2.
 */
let draftId = '';
/** The picture that only the draft (version 2) has. */
let draftPicture = '';
/** The drawing deck's narration, uploaded through the media library page. */
let drawingNarration = '';
/** The simpler-words (PowerPoint) deck's narration, uploaded through the media library page. */
let pptxNarration = '';

const runPath = (run = runId) => `/student/${instituteId}/learn/runs/${run}`;
const runMediaUrl = (run = runId) =>
    new RegExp(`^/api/v1/institutes/${instituteId}/learning/runs/${run}/media/[0-9a-z]{26}$`, 'i');
const sha256 = (bytes: Buffer | string) => createHash('sha256').update(bytes).digest('hex');

interface DeliveredMediaView {
    id: string;
    url: string;
    mime_type: string;
    width: number | null;
    height: number | null;
    duration_ms: number | null;
}

interface DeliveredSlideView {
    kind: string;
    hold_ms: number;
    alt: string;
    caption: string | null;
    transcript: string | null;
    narration: DeliveredMediaView | null;
    visual: DeliveredMediaView;
    loop?: boolean;
    still_frame?: string;
}

interface PlayerSample {
    at: number;
    slide: string | null;
    state: string | null;
    mode: string | null;
    animation: string | null;
    narration: string | null;
}

/** A frame lottie-web drew in the slide player: where the ball was, on which slide, in which animation state. */
interface FrameSample {
    at: number;
    slide: string | null;
    animation: string | null;
    x: number | null;
}

/**
 * Records, from now on, every change of the slide player's slide, state and mode and of its animation's and
 * narration's state, with its time, and every frame lottie-web draws there with the ball's x (MutationObservers:
 * exact, without polling gaps). `playerLog` and `frameLog` read the records.
 */
async function watchPlayer(page: Page): Promise<void> {
    await page.evaluate(() => {
        const samples: PlayerSample[] = [];
        const frames: FrameSample[] = [];
        const record = window as unknown as { vthPlayer: PlayerSample[]; vthFrames: FrameSample[] };
        record.vthPlayer = samples;
        record.vthFrames = frames;
        let last = '';
        const read = () => {
            const player = document.querySelector('[data-testid="slide-player"]');
            const animation = player?.querySelector('[data-testid="slide-lottie"]') ?? null;
            const narration = player?.querySelector('[data-testid="slide-narration"]') ?? null;
            const sample = {
                at: performance.now(),
                slide: player?.getAttribute('data-slide') ?? null,
                state: player?.getAttribute('data-state') ?? null,
                mode: player?.getAttribute('data-mode') ?? null,
                animation: animation?.getAttribute('data-animation') ?? null,
                narration: narration?.getAttribute('data-narration') ?? null,
            };
            const key = `${sample.slide}|${sample.state}|${sample.mode}|${sample.animation}|${sample.narration}`;

            if (key !== last) {
                last = key;
                samples.push(sample);
            }
        };
        read();
        new MutationObserver(read).observe(document.body, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ['data-slide', 'data-state', 'data-mode', 'data-animation', 'data-narration'],
        });
        // lottie-web draws a frame by setting the layer's `matrix(a,b,c,d,x,y)`; the ball's layer is the one at y 100.
        new MutationObserver((changes) => {
            const player = document.querySelector('[data-testid="slide-player"]');
            const animation = player?.querySelector('[data-testid="slide-lottie"]') ?? null;

            for (const change of changes) {
                const target = change.target as Element;

                if (animation === null || !animation.contains(target)) {
                    continue;
                }

                const matrix = /^matrix\(([^)]*)\)$/.exec(target.getAttribute('transform') ?? '');
                const values = matrix === null ? [] : matrix[1]!.split(',').map(Number);

                if (values.length === 6 && Math.abs(values[5]! - 100) < 0.01) {
                    frames.push({
                        at: performance.now(),
                        slide: player?.getAttribute('data-slide') ?? null,
                        animation: animation.getAttribute('data-animation'),
                        x: values[4]!,
                    });
                }
            }
        }).observe(document.body, { subtree: true, attributes: true, attributeFilter: ['transform'] });
    });
}

async function playerLog(page: Page): Promise<PlayerSample[]> {
    return page.evaluate(() => (window as unknown as { vthPlayer?: PlayerSample[] }).vthPlayer ?? []);
}

async function frameLog(page: Page): Promise<FrameSample[]> {
    return page.evaluate(() => (window as unknown as { vthFrames?: FrameSample[] }).vthFrames ?? []);
}

/** The animation states of a stretch of the log, each run of one state once. */
function animationStates(samples: PlayerSample[]): string[] {
    return samples
        .map((sample) => sample.animation)
        .filter((state): state is string => state !== null)
        .filter((state, index, all) => index === 0 || all[index - 1] !== state);
}

/** The frame lottie-web has drawn: the transforms it sets on the animation's SVG elements. */
async function frameOf(animation: Locator): Promise<string> {
    return animation
        .locator('svg')
        .evaluate((svg) =>
            [...svg.querySelectorAll('[transform]')].map((element) => element.getAttribute('transform')).join(' | '),
        );
}

/** The ball's x in the frame lottie-web has drawn: the `matrix(a,b,c,d,x,y)` of its layer, the one at y 100. */
async function ballX(animation: Locator): Promise<number> {
    return animation.locator('svg').evaluate((svg) => {
        for (const element of svg.querySelectorAll('[transform]')) {
            const matrix = /^matrix\(([^)]*)\)$/.exec(element.getAttribute('transform') ?? '');
            const values = matrix === null ? [] : matrix[1]!.split(',').map(Number);

            if (values.length === 6 && Math.abs(values[5]! - 100) < 0.01) {
                return values[4]!;
            }
        }

        return Number.NaN;
    });
}

/** Every answer of this run's media route the page receives, with its headers. */
function runMediaResponses(page: Page, run = runId): Response[] {
    const responses: Response[] = [];
    page.on('response', (response) => {
        if (runMediaUrl(run).test(new URL(response.url()).pathname)) {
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
async function explainAgain(page: Page, run = runId) {
    const confusion = page.waitForResponse(
        (response) => response.url().endsWith(`/runs/${run}/confusions`) && response.request().method() === 'POST',
    );
    await page.getByTestId('explain-again').click();
    const answer = await confusion;
    expect(answer.status()).toBe(200);

    return (await answer.json()).data;
}

interface RunView {
    id: string;
    current_variant: string | null;
    lesson: {
        version_id: string;
        version_number: number;
        variants: { variant: string; deck: { source: string; slides: DeliveredSlideView[] } }[];
    };
}

/** The run as the student's own page reads it (GET …/learning/runs/{run}), with its raw text for leak checks. */
async function readRun(page: Page, run = runId): Promise<{ text: string; data: RunView }> {
    const answer = await page.evaluate(async (url) => {
        const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });

        return { status: response.status, text: await response.text() };
    }, `/api/v1/institutes/${instituteId}/learning/runs/${run}`);
    expect(answer.status, answer.text.slice(0, 500)).toBe(200);

    return { text: answer.text, data: (JSON.parse(answer.text) as { data: RunView }).data };
}

/**
 * A GET from the page with its own session (same-origin fetch): the status, the type, the caching and sniffing
 * headers and, for a JSON answer, its error `code`.
 */
async function pageGet(page: Page, url: string) {
    return page.evaluate(async (target) => {
        const response = await fetch(target, { credentials: 'same-origin' });
        const type = response.headers.get('content-type');
        const body = await response.arrayBuffer();
        const json =
            (type ?? '').includes('application/json') && response.status >= 400
                ? (JSON.parse(new TextDecoder().decode(body)) as { code?: string })
                : null;

        return {
            status: response.status,
            type,
            code: json?.code ?? null,
            cache: response.headers.get('cache-control'),
            sniff: response.headers.get('x-content-type-options'),
            size: body.byteLength,
        };
    }, url);
}

/** The red, green and blue of a picture's pixel at a point given on a `base`-wide picture. */
async function pixelOf(picture: Locator, x: number, y: number, base: number): Promise<number[]> {
    return picture.evaluate(
        (img: HTMLImageElement, [px, py, width]) => {
            const canvas = document.createElement('canvas');
            canvas.width = img.naturalWidth;
            canvas.height = img.naturalHeight;
            const context = canvas.getContext('2d')!;
            context.drawImage(img, 0, 0);
            const scale = img.naturalWidth / width;

            return [...context.getImageData(Math.round(px * scale), Math.round(py * scale), 1, 1).data.slice(0, 3)];
        },
        [x, y, base] as const,
    );
}

async function shot(page: Page, name: string, title: string, role: string) {
    expect(await violations(page), `accessibility of "${name}"`).toEqual([]);
    await page.evaluate(() => window.scrollTo(0, 0));
    const measurements = await capture(page, { phase: PHASE, name, title, role });
    expect(overflowProblems(measurements), `horizontal overflow on "${name}"`).toEqual([]);
}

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

/** Opens a way of explaining in the editor and switches it to pre-made slides (it has no blocks). */
async function premade(page: Page, tab: string, variant: string): Promise<Locator> {
    await page.getByRole('tablist', { name: 'ব্যাখ্যার ধরন' }).getByRole('tab', { name: tab }).click();
    const editor = deck(page, variant);
    await expect(editor).toBeVisible();
    await editor.getByTestId('slide-source').getByRole('radio', { name: 'তৈরি স্লাইড' }).check();
    await expect(editor).toHaveAttribute('data-source', 'slides');
    await expect(editor.getByTestId('slide-import-images')).toBeVisible();

    return editor;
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

async function detail(page: Page) {
    return ok(await call(page, 'GET', `/api/v1/admin/content-versions/${versionId}`));
}

/** A medium as the Studio's media library answers it (POST and GET /admin/media). */
interface StoredMedium {
    id: string;
    kind: string;
    mime_type: string;
    size_bytes: number;
    width: number | null;
    height: number | null;
    duration_ms: number | null;
    label: string;
    url: string;
}

/**
 * The author uploads a file as an author does: on the media library page (/admin/media), through its uploader's
 * file field, label and button. The file goes up byte for byte (its name, type, size and SHA-256 as the page sent
 * them; the page must be watched by watchSentBodies), the server answers 201 with the stored medium, the page says
 * so, and the library lists it. Returns the stored medium.
 */
async function uploadThroughLibrary(page: Page, file: MediaFile, label: string): Promise<StoredMedium> {
    await page.goto('/admin/media');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('ছবি ও অডিও');
    const upload = page.getByTestId('media-upload');
    await upload
        .locator('input[name="file"]')
        .setInputFiles({ name: file.name, mimeType: file.mime, buffer: file.bytes });
    await upload.locator('input[name="label"]').fill(label);
    const answer = page.waitForResponse(
        (response) => response.url() === MEDIA_URL && response.request().method() === 'POST',
    );
    await upload.getByRole('button', { name: 'আপলোড করুন', exact: true }).click();
    const answered = await answer;
    expect(answered.status(), 'the library stored the file').toBe(201);
    const stored = (await answered.json()).data as StoredMedium;
    await expect(upload.getByRole('status')).toHaveText(`${label} আপলোড করা হয়েছে।`);
    expect(stored.label).toBe(label);

    const sentFiles = async () =>
        (await readSentBodies(page))
            .filter((entry) => entry.method === 'POST' && entry.url === MEDIA_URL)
            .flatMap((entry) => entry.parts.filter((part) => part.name === 'file'));
    await expect.poll(async () => (await sentFiles()).every((part) => part.sha256 !== null)).toBe(true);
    expect(
        (await sentFiles()).map((part) => [part.fileName, part.type, part.size, part.sha256]),
        'one upload, the chosen file byte for byte',
    ).toEqual([[file.name, file.mime, file.bytes.length, sha256(file.bytes)]]);

    const listed = page.getByTestId('media-list').locator('li').filter({ hasText: label });
    await expect(listed).toHaveCount(1);
    await expect(listed.locator('.authoring-media__label')).toHaveText(label);

    return stored;
}

/** The student opens the lesson again from the subject page: the open run is resumed (200), at its own URL. */
async function resumeRun(page: Page, run = runId): Promise<void> {
    await page.goto(`/student/${instituteId}/learn/subjects/${classSubjectId}`);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('ইংরেজি — তৃতীয় শ্রেণি');
    const start = page.waitForResponse(
        (response) =>
            response.request().method() === 'POST' &&
            /\/class-subjects\/[0-9a-z]{26}\/lessons\/[0-9a-z]{26}\/runs$/i.test(new URL(response.url()).pathname),
    );
    await page.getByRole('link', { name: LESSON }).click();
    const resumed = await start;
    expect(resumed.status(), 'the open run is resumed, not a new one started').toBe(200);
    expect((await resumed.json()).data.id).toBe(run);
    await expect(page).toHaveURL(new RegExp(`${runPath(run)}$`));
}

/** The size the page's browser decodes a picture file to (an `<img>` of a blob URL), or fails. */
async function decodedSize(page: Page, bytes: Buffer, type: string): Promise<number[]> {
    return page.evaluate(
        async ([data, mime]) => {
            const url = URL.createObjectURL(new Blob([new Uint8Array(data)], { type: mime }));

            try {
                const img = new Image();
                img.src = url;
                await img.decode();

                return [img.naturalWidth, img.naturalHeight];
            } finally {
                URL.revokeObjectURL(url);
            }
        },
        [[...bytes], type] as const,
    );
}

test.beforeEach(async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
});

test.afterAll(() => {
    writeIndex(PHASE, INDEX_TITLE);
});

test.describe('Phase 4 slide decks in the Studio (full stack)', () => {
    test('a lesson whose primary explanation is eight blocks is prepared, with a recording in the library', async ({
        page,
    }) => {
        await watchSentBodies(page);
        curriculum = await publishCurriculum(page, RUN);
        await signIn(page, AUTHOR_EMAIL, PASSWORD);
        const image = await uploadMedia(
            page,
            { name: 'cards.png', bytes: pngImage(96, 64), mime: 'image/png' },
            IMAGE_LABEL,
        );
        // The narration goes into the library as an author puts it there: through the media library page's uploader.
        const narration = silentMp3(DRAWING_NARRATION_FRAMES);
        const recording = await uploadThroughLibrary(
            page,
            { name: 'narration.mp3', bytes: narration, mime: 'audio/mpeg' },
            NARRATION_LABEL,
        );
        // Stored as the MP3 it is: its frames kept whole, nothing to strip from a file without tags.
        expect(recording).toMatchObject({
            kind: 'audio',
            mime_type: 'audio/mpeg',
            size_bytes: narration.length,
            width: null,
            height: null,
            duration_ms: null,
            label: NARRATION_LABEL,
        });
        expect(recording.url).toBe(`/api/v1/admin/media/${recording.id}/file`);
        drawingNarration = recording.id;
        versionId = await createLesson(page, {
            curriculumId: curriculum.curriculumId,
            anchor: 'topic',
            topicId: curriculum.topics.C,
            conceptIds: [curriculum.concepts.C.id],
            title: LESSON,
            blocks: {
                primary: [
                    heading(PRIMARY.heading1),
                    paragraph(PRIMARY.paragraph1),
                    imageBlock(image, PRIMARY.alt),
                    heading(PRIMARY.heading2),
                    steps(PRIMARY.steps),
                    paragraph(PRIMARY.paragraph2),
                    paragraph(PRIMARY.paragraph3),
                    paragraph(PRIMARY.paragraph4),
                ],
            },
        });
        const draft = await detail(page);
        expect(draft.variants.primary).toHaveLength(8);
        expect(Object.values(draft.slides as Record<string, unknown[]>).every((list) => list.length === 0)).toBe(true);
    });

    test('the author imports a PNG and a JPEG as a narrated deck for the drawing explanation, stored as WebP', async ({
        page,
    }) => {
        const log = recordRequests(page);
        await watchSentBodies(page);
        await openDraft(page);
        const editor = await premade(page, 'ছবি এঁকে', 'drawing');
        await expect(editor.getByTestId('slide-row')).toHaveCount(0);
        // The file controls speak the interface language, not the browser's "Choose Files / No file chosen".
        await expect(editor.locator('.p-file__button')).toHaveText([
            'ফাইল বেছে নিন',
            'ফাইল বেছে নিন',
            'ফাইল বেছে নিন',
            'ফাইল বেছে নিন',
        ]);
        await expect(editor.getByTestId('file-name').first()).toHaveText('কোনো ফাইল বেছে নেওয়া হয়নি');

        // Chosen together, uploaded in file-name order: slide 2 (a PNG) before slide 10 (a JPEG from the browser's
        // own encoder).
        const jpeg = await jpegImage(page, DRAWING_JPEG.width, DRAWING_JPEG.height);
        const firstUpload = log.length;
        await editor.getByTestId('slide-import-images').setInputFiles([
            { name: DRAWING_JPEG.name, mimeType: 'image/jpeg', buffer: jpeg },
            { name: 'slide-2.png', mimeType: 'image/png', buffer: pngImage(64, 48) },
        ]);
        const rows = editor.getByTestId('slide-row');
        await expect(rows).toHaveCount(2);
        await expect(editor.getByTestId('slide-import-status')).toHaveText('২টি ছবির স্লাইড যোগ হয়েছে।');
        // Done: the field is back to “no file chosen”, as in the PDF importer; the status line says what was added.
        await expect(editor.getByTestId('file-name').first()).toHaveText('কোনো ফাইল বেছে নেওয়া হয়নি');
        await expect(rows.nth(0).locator('.authoring-choice__label')).toHaveText('slide-2');
        await expect(rows.nth(1).locator('.authoring-choice__label')).toHaveText('slide-10');
        await expect(rows.nth(0)).toHaveAttribute('data-type', 'image');
        await expect(rows.nth(1)).toHaveAttribute('data-type', 'image');
        await expect
            .poll(() =>
                rows
                    .nth(0)
                    .locator('img')
                    .evaluate((img: HTMLImageElement) => img.naturalWidth),
            )
            .toBe(64);
        await expect
            .poll(() =>
                rows
                    .nth(1)
                    .locator('img')
                    .evaluate((img: HTMLImageElement) => img.naturalWidth),
            )
            .toBe(DRAWING_JPEG.width);

        // The PNG and the JPEG went up as they are, one by one, in file-name order.
        const uploads = log
            .slice(firstUpload)
            .filter((request) => request.method === 'POST' && request.url === MEDIA_URL);
        expect(uploads).toHaveLength(2);
        const sent = (await readSentBodies(page)).filter((entry) => entry.method === 'POST' && entry.url === MEDIA_URL);
        expect(sent).toHaveLength(2);
        const files = sent.map((upload) => upload.parts.filter((part) => part.name === 'file'));
        expect(files.map((parts) => parts.length)).toEqual([1, 1]);
        expect(files[0]![0]!.type).toBe('image/png');
        expect(files[0]![0]!.head?.slice(0, 4)).toEqual([0x89, 0x50, 0x4e, 0x47]);
        expect(files[1]![0]!.type).toBe('image/jpeg');
        expect(files[1]![0]!.head?.slice(0, 3)).toEqual([0xff, 0xd8, 0xff]);

        await field(page, 'slides.drawing.0.translations.bn.alt').fill(DRAWING.alt1);
        await field(page, 'slides.drawing.0.translations.bn.caption').fill(DRAWING.caption1);
        await chooseMedia(
            page,
            page.locator('button[data-path="slides.drawing.0.translations.bn.audio_media_id"]'),
            NARRATION_LABEL,
        );
        await field(page, 'slides.drawing.0.translations.bn.transcript').fill(DRAWING.transcript1);
        await field(page, 'slides.drawing.1.translations.bn.alt').fill(DRAWING.alt2);
        await field(page, 'slides.drawing.1.hold_seconds').fill('৮');
        await saveLesson(page);

        const saved = await detail(page);
        const slides = saved.slides.drawing as {
            type: string;
            hold_seconds: number | null;
            translations: {
                bn: {
                    visual_media_id: string;
                    alt: string;
                    caption: string | null;
                    transcript: string | null;
                    audio_media_id: string | null;
                };
            };
        }[];
        expect(slides.map((slide) => slide.type)).toEqual(['image', 'image']);
        expect(slides[0]!.translations.bn).toMatchObject({
            alt: DRAWING.alt1,
            caption: DRAWING.caption1,
            transcript: DRAWING.transcript1,
        });
        expect(slides[0]!.translations.bn.audio_media_id).toBeTruthy();
        // The media picker attached the recording uploaded through the library page.
        expect(slides[0]!.translations.bn.audio_media_id).toBe(drawingNarration);
        expect(slides[1]!.hold_seconds).toBe(8);
        expect(saved.variants.drawing).toEqual([]);

        // The server decoded both pictures and stored each as a WebP of the same size.
        const media = saved.media as {
            id: string;
            kind: string;
            mime_type: string;
            width: number | null;
            height: number | null;
            url: string;
        }[];
        const stored = slides.map((slide) => media.find((asset) => asset.id === slide.translations.bn.visual_media_id));
        expect(stored.map((asset) => [asset?.kind, asset?.mime_type, asset?.width, asset?.height])).toEqual([
            ['image', 'image/webp', 64, 48],
            ['image', 'image/webp', DRAWING_JPEG.width, DRAWING_JPEG.height],
        ]);

        for (const asset of stored) {
            const file = await page.evaluate(async (url) => {
                const response = await fetch(url, { credentials: 'same-origin' });
                const bytes = new Uint8Array(await response.arrayBuffer());

                return {
                    status: response.status,
                    type: response.headers.get('content-type'),
                    riff: String.fromCharCode(...bytes.slice(0, 4)),
                    webp: String.fromCharCode(...bytes.slice(8, 12)),
                };
            }, asset!.url);
            expect(file).toEqual({ status: 200, type: 'image/webp', riff: 'RIFF', webp: 'WEBP' });
        }

        await editor.scrollIntoViewIfNeeded();
        await shot(
            page,
            'studio-slides-image',
            'Slide editor: picture slides with narration, captions and descriptions',
            AUTHOR_ROLE,
        );
    });

    test('an animation with an expression is refused, also from a .lottie, and a deflated .lottie becomes a still animation slide', async ({
        page,
    }) => {
        const log = recordRequests(page);
        await watchSentBodies(page);
        await openDraft(page);
        const editor = await premade(page, 'বাস্তব উদাহরণে', 'real_life');
        const input = editor.getByTestId('slide-import-lottie');
        const expression = lottieJson({ expression: true });
        const refusal = 'এই অ্যানিমেশনে এক্সপ্রেশন আছে। এক্সপ্রেশন ছাড়া আবার এক্সপোর্ট করুন।';
        const uploaded = () =>
            page.waitForResponse((response) => response.url() === MEDIA_URL && response.request().method() === 'POST');
        const firstUpload = log.length;

        let answer = uploaded();
        await input.setInputFiles({
            name: 'moving-expression.json',
            mimeType: 'application/json',
            buffer: Buffer.from(expression),
        });
        const fieldBox = input.locator('xpath=ancestor::div[contains(@class, "p-field")][1]');
        await expect(fieldBox).toContainText(refusal);
        await expect(input).toHaveAttribute('aria-invalid', 'true');
        await expect(editor.getByTestId('slide-row')).toHaveCount(0);
        expect((await answer).status()).toBe(422);

        // The same refusal for an animation inside a stored .lottie: the Studio opened the archive and sent its JSON.
        const archivedExpression = lottieJson({ expression: true, frames: 90 });
        const storedArchive = dotLottie(archivedExpression, 'expression-ball', 0);
        expect(zipEntries(storedArchive).map((entry) => entry.method)).toEqual([0, 0]);
        answer = uploaded();
        await input.setInputFiles({
            name: 'expression-ball.lottie',
            mimeType: 'application/zip',
            buffer: storedArchive,
        });
        expect((await answer).status()).toBe(422);
        await expect(fieldBox.locator('.p-field__error')).toHaveText(refusal);
        await expect(input).toHaveAttribute('aria-invalid', 'true');
        await expect(editor.getByTestId('slide-row')).toHaveCount(0);

        // A .lottie as archivers write it, its entries deflated: the browser inflates it and sends its animation.
        const circle = lottieJson();
        const archive = dotLottie(circle, 'circle', 8);
        expect(zipEntries(archive).map((entry) => entry.method)).toEqual([8, 8]);
        expect(archive.includes(Buffer.from('"layers"')), 'the animation is compressed in the archive').toBe(false);
        await input.setInputFiles({
            name: 'moving-circle.lottie',
            mimeType: 'application/zip',
            buffer: archive,
        });
        const row = editor.getByTestId('slide-row');
        await expect(row).toHaveCount(1);
        await expect(row).toHaveAttribute('data-type', 'lottie');
        await expect(editor.getByTestId('slide-import-status')).toContainText('অ্যানিমেশন স্লাইড যোগ হয়েছে');
        await expect(fieldBox.getByTestId('file-name')).toHaveText('কোনো ফাইল বেছে নেওয়া হয়নি');
        const animation = row.getByTestId('slide-lottie');
        await expect(animation).not.toHaveAttribute('data-animation', 'loading', { timeout: 20_000 });
        await expect(animation).toHaveAttribute('data-animation', 'still');
        await expect(animation.getByRole('img')).toHaveCount(1);
        // A 2-second animation starts with the shortest time on screen.
        await expect(field(page, 'slides.real_life.0.hold_seconds')).toHaveValue(/^(3|৩)$/);

        // Three uploads, each one JSON file, byte for byte the animation chosen or found in the archive; no archive
        // ever left the browser.
        const uploads = log
            .slice(firstUpload)
            .filter((request) => request.method === 'POST' && request.url === MEDIA_URL);
        expect(uploads).toHaveLength(3);
        const sentFiles = async () =>
            (await readSentBodies(page))
                .filter((entry) => entry.method === 'POST' && entry.url === MEDIA_URL)
                .flatMap((entry) => entry.parts.filter((part) => part.name === 'file'));
        await expect.poll(async () => (await sentFiles()).every((part) => part.sha256 !== null)).toBe(true);
        const files = await sentFiles();
        expect(files.map((part) => [part.fileName, part.type, part.size, part.sha256])).toEqual([
            ['moving-expression.json', 'application/json', Buffer.byteLength(expression), sha256(expression)],
            [
                'expression-ball.json',
                'application/json',
                Buffer.byteLength(archivedExpression),
                sha256(archivedExpression),
            ],
            ['circle.json', 'application/json', Buffer.byteLength(circle), sha256(circle)],
        ]);
        const zipHead = [0x50, 0x4b, 0x03, 0x04]; // PK\3\4: a .lottie is a ZIP
        expect(
            (await readSentBodies(page)).filter(
                (entry) =>
                    zipHead.every((byte, index) => entry.bodyHead?.[index] === byte) ||
                    entry.parts.some(
                        (part) =>
                            (part.type ?? '').includes('zip') ||
                            zipHead.every((byte, index) => part.head?.[index] === byte),
                    ),
            ),
        ).toEqual([]);

        await field(page, 'slides.real_life.0.translations.bn.alt').fill(LOTTIE_ALT);
        await field(page, 'slides.real_life.0.still_frame').selectOption('last');
        await field(page, 'slides.real_life.0.hold_seconds').fill('৫');
        await saveLesson(page);

        const saved = await detail(page);
        expect(saved.slides.real_life).toHaveLength(1);
        expect(saved.slides.real_life[0]).toMatchObject({
            type: 'lottie',
            hold_seconds: 5,
            loop: false,
            still_frame: 'last',
        });
        const lottie = (saved.media as { id: string; kind: string; duration_ms: number | null }[]).find(
            (asset) => asset.id === saved.slides.real_life[0].translations.bn.visual_media_id,
        );
        expect(lottie).toMatchObject({ kind: 'lottie', duration_ms: 2000 });
        await expect(row.getByTestId('slide-lottie')).toHaveAttribute('data-animation', 'still');
        // The preview stays in its 14rem × 10rem thumbnail box, above the description and caption fields.
        const thumbnail = row
            .locator('.authoring-slide-visual__current')
            .filter({ has: page.getByTestId('slide-lottie') });
        await expectLottieContained(page, row.getByTestId('slide-lottie'), thumbnail, { height: 160, maxWidth: 224 });
        const described = await field(page, 'slides.real_life.0.translations.bn.alt').boundingBox();
        const preview = await row.getByTestId('slide-lottie').boundingBox();
        expect(preview!.y + preview!.height, 'the preview ends above the description field').toBeLessThanOrEqual(
            described!.y,
        );
        await editor.scrollIntoViewIfNeeded();
        await shot(
            page,
            'studio-slides-animation',
            'Slide editor: a Lottie animation slide from a .lottie file',
            AUTHOR_ROLE,
        );
    });

    test('a Lottie .json becomes a second animation slide, sent as it is and kept for its whole length', async ({
        page,
    }) => {
        const log = recordRequests(page);
        await watchSentBodies(page);
        await openDraft(page);
        const editor = await premade(page, 'বাস্তব উদাহরণে', 'real_life');
        const rows = editor.getByTestId('slide-row');
        await expect(rows).toHaveCount(1);
        const input = editor.getByTestId('slide-import-lottie');
        const fieldBox = input.locator('xpath=ancestor::div[contains(@class, "p-field")][1]');

        const firstUpload = log.length;
        const json = lottieJson({ frames: JSON_LOTTIE.frames });
        await input.setInputFiles({ name: JSON_LOTTIE.name, mimeType: 'application/json', buffer: Buffer.from(json) });
        await expect(rows).toHaveCount(2);
        await expect(rows.nth(1)).toHaveAttribute('data-type', 'lottie');
        await expect(editor.getByTestId('slide-import-status')).toHaveText(
            `অ্যানিমেশন স্লাইড যোগ হয়েছে: ${JSON_LOTTIE.label}।`,
        );
        await expect(fieldBox.getByTestId('file-name')).toHaveText('কোনো ফাইল বেছে নেওয়া হয়নি');
        await expect(input).not.toHaveAttribute('aria-invalid', 'true');
        await expect(fieldBox.locator('.p-field__error')).toHaveText('');
        const animation = rows.nth(1).getByTestId('slide-lottie');
        await expect(animation).not.toHaveAttribute('data-animation', 'loading', { timeout: 20_000 });
        await expect(animation).toHaveAttribute('data-animation', 'still');
        await expect(animation.getByRole('img')).toHaveCount(1);
        await expect(animation.locator('svg')).toHaveCount(1);
        expect(await animation.locator('svg path').count()).toBeGreaterThan(0);
        // A 6-second animation starts with its own length as its time on screen.
        await expect(field(page, 'slides.real_life.1.hold_seconds')).toHaveValue(/^(6|৬)$/);

        // The .json went up as it is: one JSON file, byte for byte the file chosen (its size and SHA-256), nothing
        // converted.
        const uploads = log
            .slice(firstUpload)
            .filter((request) => request.method === 'POST' && request.url === MEDIA_URL);
        expect(uploads).toHaveLength(1);
        const sentUploads = async () =>
            (await readSentBodies(page)).filter((entry) => entry.method === 'POST' && entry.url === MEDIA_URL);
        await expect
            .poll(async () =>
                (await sentUploads())
                    .flatMap((entry) => entry.parts)
                    .every((part) => part.name !== 'file' || part.sha256 !== null),
            )
            .toBe(true);
        const sent = await sentUploads();
        expect(sent).toHaveLength(1);
        const files = sent[0]!.parts.filter((part) => part.name === 'file');
        expect(files).toHaveLength(1);
        expect(files[0]!.type).toBe('application/json');
        expect(files[0]!.head).toEqual([...Buffer.from(json.slice(0, 5))]);
        expect([files[0]!.fileName, files[0]!.size, files[0]!.sha256]).toEqual([
            JSON_LOTTIE.name,
            Buffer.byteLength(json),
            sha256(json),
        ]);

        // The author gives it a shorter time on screen: the learner's slide still lasts the whole animation.
        await field(page, 'slides.real_life.1.translations.bn.alt').fill(JSON_LOTTIE.alt);
        await field(page, 'slides.real_life.1.translations.bn.caption').fill(JSON_LOTTIE.caption);
        await field(page, 'slides.real_life.1.hold_seconds').fill('৩');
        await saveLesson(page);

        const saved = await detail(page);
        expect(saved.slides.real_life).toHaveLength(2);
        expect(saved.slides.real_life[0]).toMatchObject({
            type: 'lottie',
            hold_seconds: 5,
            loop: false,
            still_frame: 'last',
        });
        expect(saved.slides.real_life[1]).toMatchObject({
            type: 'lottie',
            hold_seconds: 3,
            loop: false,
            still_frame: 'last',
            translations: { bn: { alt: JSON_LOTTIE.alt, caption: JSON_LOTTIE.caption } },
        });
        const stored = (
            saved.media as {
                id: string;
                kind: string;
                mime_type: string;
                width: number | null;
                height: number | null;
                duration_ms: number | null;
                label: string;
            }[]
        ).find((asset) => asset.id === saved.slides.real_life[1].translations.bn.visual_media_id);
        expect(stored).toMatchObject({
            kind: 'lottie',
            mime_type: 'application/json',
            width: 200,
            height: 200,
            duration_ms: 6000,
            label: JSON_LOTTIE.label,
        });
        await expect(rows.nth(1).getByTestId('slide-lottie')).toHaveAttribute('data-animation', 'still');
    });

    test('a PDF becomes picture slides in the browser: pdf.js loads only now and the PDF is never sent', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        const log = recordRequests(page);
        await watchSentBodies(page);
        const pdfjs = pdfjsFiles();
        await openDraft(page);
        const editor = await premade(page, 'ছোট ছোট ধাপে', 'small_steps');
        const pdfRequests = () => log.filter((request) => pdfjs.some((file) => request.url.endsWith(file)));
        expect(pdfRequests(), 'no pdf.js chunk or worker before a PDF is chosen').toEqual([]);

        await editor
            .getByTestId('slide-import-pdf')
            .setInputFiles({ name: 'three-pages.pdf', mimeType: 'application/pdf', buffer: pdfDocument(3) });
        const pages = editor.getByTestId('pdf-page');
        await expect(pages).toHaveCount(3, { timeout: 60_000 });
        await expect(pages.nth(1)).toHaveAttribute('data-page', '2');
        // Exactly one picture per page, each decoded.
        await expect(pages.locator('img')).toHaveCount(3);

        for (const thumbnail of await pages.locator('img').all()) {
            await expect.poll(() => thumbnail.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
        }

        // The pdf.js chunk and its worker come from the application's own origin, now.
        const loaded = pdfRequests();
        expect(loaded.length, 'the pdf.js chunk and worker were fetched').toBeGreaterThanOrEqual(2);
        expect(loaded.every((request) => request.url.startsWith(`${ORIGIN}/build/`))).toBe(true);
        expect(
            new Set(loaded.map((request) => pdfjs.find((file) => request.url.endsWith(file)))).size,
        ).toBeGreaterThanOrEqual(2);

        await pages.nth(1).getByRole('button', { name: '২ নম্বর পাতার লেখা বসান' }).click();
        const pageTwoAlt = pages.nth(1).locator('textarea[name="pdf-page-2-alt"]');
        await expect(pageTwoAlt).toHaveValue(/Test page 2/);
        await pages.nth(0).locator('textarea[name="pdf-page-1-alt"]').fill(PDF_ALTS[0]!);
        await pageTwoAlt.fill(`দ্বিতীয় পাতা: নীল আয়তক্ষেত্রের ওপরে লেখা ${await pageTwoAlt.inputValue()}`);
        await pages.nth(2).locator('textarea[name="pdf-page-3-alt"]').fill(PDF_ALTS[2]!);
        await editor.getByTestId('pdf-importer').scrollIntoViewIfNeeded();
        await shot(
            page,
            'studio-slides-pdf-pages',
            'PDF to slides in the browser: pages ready to upload, each with its description',
            AUTHOR_ROLE,
        );

        const altTwo = await pageTwoAlt.inputValue();
        pdfAltTwo = altTwo;
        const firstUpload = log.length;
        await editor.getByTestId('pdf-upload').click();
        const rows = editor.getByTestId('slide-row');
        await expect(rows).toHaveCount(3, { timeout: 60_000 });
        await expect(editor.getByTestId('slide-import-status')).toContainText('PDF থেকে ৩টি স্লাইড যোগ হয়েছে।');
        // Done: the importer is back to its first state; the menu's status line alone says what it added.
        const importer = editor.getByTestId('pdf-importer');
        await expect(importer).not.toContainText('যোগ হয়েছে');
        await expect(importer.getByTestId('pdf-status')).toHaveText('');
        await expect(importer.getByTestId('file-name')).toHaveText('কোনো ফাইল বেছে নেওয়া হয়নি');
        await expect(importer.getByTestId('pdf-page')).toHaveCount(0);
        await expect(importer).not.toContainText('PDF-এ ৩টি পাতা আছে');
        await expect(importer).not.toContainText('আপলোড হচ্ছে');
        await expect(field(page, 'slides.small_steps.0.translations.bn.alt')).toHaveValue(PDF_ALTS[0]!);
        await expect(field(page, 'slides.small_steps.1.translations.bn.alt')).toHaveValue(altTwo);
        await expect(field(page, 'slides.small_steps.2.translations.bn.alt')).toHaveValue(PDF_ALTS[2]!);

        for (let index = 0; index < 3; index++) {
            await expect(field(page, `slides.small_steps.${index}.hold_seconds`)).toHaveValue(/^(8|৮)$/);
        }

        await saveLesson(page);
        const saved = await detail(page);
        expect(
            (saved.slides.small_steps as { type: string; hold_seconds: number }[]).map((slide) => [
                slide.type,
                slide.hold_seconds,
            ]),
        ).toEqual([
            ['image', 8],
            ['image', 8],
            ['image', 8],
        ]);
        await editor.scrollIntoViewIfNeeded();
        await shot(page, 'studio-slides-pdf-deck', 'A PDF deck saved as picture slides', AUTHOR_ROLE);

        // Three JPEG pages went up as ordinary pictures; the PDF itself never left the browser. Chromium keeps
        // Blob parts out of the request log's post data, so the parts are read as the page sends them.
        const uploads = log
            .slice(firstUpload)
            .filter((request) => request.method === 'POST' && request.url === MEDIA_URL);
        expect(uploads).toHaveLength(3);
        expect(uploads.every((request) => /^multipart\/form-data/.test(request.contentType ?? ''))).toBe(true);
        const sent = await readSentBodies(page);
        const pageUploads = sent.filter((entry) => entry.method === 'POST' && entry.url === MEDIA_URL);
        expect(pageUploads).toHaveLength(3);

        for (const upload of pageUploads) {
            const files = upload.parts.filter((part) => part.name === 'file');
            expect(files).toHaveLength(1);
            expect(files[0]!.type).toBe('image/jpeg');
            expect(files[0]!.head?.slice(0, 3)).toEqual([0xff, 0xd8, 0xff]);
        }

        const pdfHead = [0x25, 0x50, 0x44, 0x46, 0x2d]; // %PDF-
        const isPdf = (head: number[] | null) => head !== null && pdfHead.every((byte, index) => head[index] === byte);
        expect(log.filter((request) => (request.contentType ?? '').includes('application/pdf'))).toEqual([]);
        expect(
            log.filter(
                (request) => request.body !== null && request.body.subarray(0, 5).toString('latin1') === '%PDF-',
            ),
        ).toEqual([]);
        expect(
            sent.filter(
                (entry) =>
                    (entry.contentType ?? '').includes('application/pdf') ||
                    isPdf(entry.bodyHead) ||
                    entry.parts.some((part) => part.type === 'application/pdf' || isPdf(part.head)),
            ),
        ).toEqual([]);
    });

    test('a PowerPoint becomes picture slides with its speaker notes as captions, after a warning about Bijoy text', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        // The renderer's own English placeholder for a picture it cannot find ("Image not found") is text it
        // sets on a box of its own: any such text set anywhere in the page is recorded.
        await page.addInitScript(() => {
            const placeholders: string[] = [];
            (window as unknown as { vthPlaceholders: string[] }).vthPlaceholders = placeholders;
            const text = Object.getOwnPropertyDescriptor(Node.prototype, 'textContent')!;
            Object.defineProperty(Node.prototype, 'textContent', {
                ...text,
                set(this: Node, value: string | null) {
                    if (
                        typeof value === 'string' &&
                        /image not found|missing image reference|no image data/i.test(value)
                    ) {
                        placeholders.push(value);
                    }

                    text.set!.call(this, value);
                },
            });
        });
        const log = recordRequests(page);
        await watchSentBodies(page);
        const chunks = pptxFiles();
        await openDraft(page);
        const editor = await premade(page, 'ছোট ছোট ধাপে', 'small_steps');
        await expect(editor.getByTestId('slide-row')).toHaveCount(3);
        const pptxRequests = () => log.filter((request) => chunks.some((file) => request.url.endsWith(file)));
        expect(pptxRequests(), 'no PowerPoint importer chunk before a file is chosen').toEqual([]);
        const importer = editor.getByTestId('pptx-importer');
        await expect(importer.getByTestId('pptx-limits')).toHaveText(PPTX.limits);

        const firstRequest = log.length;
        await editor.getByTestId('slide-import-pptx').setInputFiles(PPTX_FIXTURE);
        const slides = importer.getByTestId('pptx-slide');
        await expect(slides).toHaveCount(3, { timeout: 90_000 });
        await expect(importer.getByTestId('pptx-status')).toHaveText(
            '৩টি স্লাইড তৈরি। আপলোডের আগে প্রতিটি মিলিয়ে দেখুন।',
        );
        await expect(slides.locator('img')).toHaveCount(3);

        for (const thumbnail of await slides.locator('img').all()) {
            await expect.poll(() => thumbnail.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(1600);
        }

        // The picture inside the file (a blue PNG at 9.4–12.4 in × 1.0–3.25 in on slide 3) is drawn: pictures reach
        // the rasteriser as data URLs read for the slide, never through html-to-image's own session cache.
        const pixel = await slides
            .nth(2)
            .locator('img')
            .evaluate((img: HTMLImageElement) => {
                const canvas = document.createElement('canvas');
                canvas.width = img.naturalWidth;
                canvas.height = img.naturalHeight;
                const context = canvas.getContext('2d')!;
                context.drawImage(img, 0, 0);

                return [...context.getImageData(1308, 255, 1, 1).data.slice(0, 3)];
            });
        expect(pixel).toEqual([0x44, 0x72, 0xc4]);

        // The picture linked from the internet (9.4–12.4 in × 3.9–6.15 in on slide 3) is left out for safety: its
        // place is the plain white slide, never the renderer's grey "Image not found" box, and the slide says so.
        const linkedArea = await slides
            .nth(2)
            .locator('img')
            .evaluate((img: HTMLImageElement) => {
                const canvas = document.createElement('canvas');
                canvas.width = img.naturalWidth;
                canvas.height = img.naturalHeight;
                const context = canvas.getContext('2d')!;
                context.drawImage(img, 0, 0);
                const at = (x: number, y: number) => [...context.getImageData(x, y, 1, 1).data.slice(0, 3)];

                return [at(1128, 468), at(1140, 480), at(1308, 603), at(1480, 730)];
            });
        expect(linkedArea).toEqual([
            [255, 255, 255],
            [255, 255, 255],
            [255, 255, 255],
            [255, 255, 255],
        ]);
        expect(await page.evaluate(() => (window as unknown as { vthPlaceholders: string[] }).vthPlaceholders)).toEqual(
            [],
        );
        await expect(importer).not.toContainText('Image not found');
        await expect(slides.nth(2).getByTestId('pptx-outside-pictures')).toHaveText(PPTX.outsidePictures);
        await expect(slides.nth(0).getByTestId('pptx-outside-pictures')).toHaveCount(0);
        await expect(slides.nth(1).getByTestId('pptx-outside-pictures')).toHaveCount(0);

        // The renderer and the rasteriser come from the application's own origin, now; nothing in the file (a
        // linked picture and a hyperlink on example.invalid) is ever fetched, and no other origin is asked.
        const loaded = pptxRequests();
        expect(loaded.length, 'the importer chunks were fetched').toBeGreaterThanOrEqual(3);
        expect(loaded.every((request) => request.url.startsWith(`${ORIGIN}/build/`))).toBe(true);
        const elsewhere = log
            .slice(firstRequest)
            .filter((request) => /^https?:/.test(request.url) && !request.url.startsWith(`${ORIGIN}/`));
        expect(elsewhere.map((request) => request.url)).toEqual([]);

        // The speaker notes fill the captions; the Bijoy text and notes are named before anything is sent.
        await expect(importer.locator('textarea[name="pptx-slide-1-caption"]')).toHaveValue(PPTX.notes1);
        await expect(importer.locator('textarea[name="pptx-slide-2-caption"]')).toHaveValue(PPTX.notes2);
        await expect(importer.locator('textarea[name="pptx-slide-3-caption"]')).toHaveValue(PPTX.bijoyNotes);
        const warning = importer.getByTestId('pptx-bijoy-warning');
        await expect(warning).toHaveAttribute('role', 'alert');
        await expect(warning).toContainText(
            '২, ৩ নম্বর স্লাইডে পুরোনো (ইউনিকোড নয়) বিজয় ফন্টের লেখা আছে (SutonnyMJ)',
        );
        await expect(slides.nth(1).getByTestId('pptx-legacy-text')).toContainText('SutonnyMJ');
        await expect(slides.nth(2).getByTestId('pptx-legacy-notes')).toContainText('SutonnyMJ');
        await expect(slides.nth(0)).not.toHaveAttribute('data-legacy', 'true');

        await slides.nth(0).getByRole('button', { name: '১ নম্বর স্লাইডের লেখা বসান' }).click();
        await expect(importer.locator('textarea[name="pptx-slide-1-alt"]')).toHaveValue('যোগ করি\n২ + ৩ = ৫');
        await importer.locator('textarea[name="pptx-slide-1-alt"]').fill(PPTX.alts[0]!);
        await importer.locator('textarea[name="pptx-slide-2-alt"]').fill(PPTX.alts[1]!);
        await importer.locator('textarea[name="pptx-slide-3-alt"]').fill(PPTX.alts[2]!);
        // The author follows the warning for the notes and writes the caption in Unicode.
        await importer.locator('textarea[name="pptx-slide-3-caption"]').fill(PPTX.caption3);
        // The capture shows the page at rest: no focus ring on the field just typed in.
        await importer.locator('textarea[name="pptx-slide-3-caption"]').blur();
        await importer.scrollIntoViewIfNeeded();
        await shot(
            page,
            'studio-slides-pptx',
            'PowerPoint to slides in the browser: each slide with its speaker notes as the caption, and a warning about old Bijoy text',
            AUTHOR_ROLE,
        );

        const firstUpload = log.length;
        await importer.getByTestId('pptx-upload').click();
        const rows = editor.getByTestId('slide-row');
        await expect(rows).toHaveCount(6, { timeout: 60_000 });
        await expect(editor.getByTestId('slide-import-status')).toHaveText('PowerPoint থেকে ৩টি স্লাইড যোগ হয়েছে।');
        // Done: the importer is back to its first state; the menu's status line alone says what it added.
        await expect(importer.getByTestId('pptx-slide')).toHaveCount(0);
        await expect(importer.getByTestId('pptx-bijoy-warning')).toHaveCount(0);
        await expect(importer.getByTestId('pptx-status')).toHaveText('');
        await expect(importer.getByTestId('file-name')).toHaveText('কোনো ফাইল বেছে নেওয়া হয়নি');
        await expect(field(page, 'slides.small_steps.3.translations.bn.caption')).toHaveValue(PPTX.notes1);
        await expect(field(page, 'slides.small_steps.4.translations.bn.caption')).toHaveValue(PPTX.notes2);
        await expect(field(page, 'slides.small_steps.5.translations.bn.caption')).toHaveValue(PPTX.caption3);
        await expect(field(page, 'slides.small_steps.5.translations.bn.alt')).toHaveValue(PPTX.alts[2]!);
        await expect(field(page, 'slides.small_steps.3.hold_seconds')).toHaveValue(/^(8|৮)$/);

        await saveLesson(page);
        const saved = await detail(page);
        const deckSlides = saved.slides.small_steps as {
            type: string;
            hold_seconds: number;
            translations: { bn: { alt: string; caption: string | null } };
        }[];
        expect(
            deckSlides
                .slice(3)
                .map((slide) => [
                    slide.type,
                    slide.hold_seconds,
                    slide.translations.bn.alt,
                    slide.translations.bn.caption,
                ]),
        ).toEqual([
            ['image', 8, PPTX.alts[0], PPTX.notes1],
            ['image', 8, PPTX.alts[1], PPTX.notes2],
            ['image', 8, PPTX.alts[2], PPTX.caption3],
        ]);

        // Three PNG pictures went up as ordinary pictures; the .pptx itself never left the browser.
        const uploads = log
            .slice(firstUpload)
            .filter((request) => request.method === 'POST' && request.url === MEDIA_URL);
        expect(uploads).toHaveLength(3);
        const sent = await readSentBodies(page);
        const slideUploads = sent.filter((entry) => entry.method === 'POST' && entry.url === MEDIA_URL).slice(-3);

        for (const upload of slideUploads) {
            const files = upload.parts.filter((part) => part.name === 'file');
            expect(files).toHaveLength(1);
            expect(files[0]!.type).toBe('image/png');
            expect(files[0]!.head?.slice(0, 4)).toEqual([0x89, 0x50, 0x4e, 0x47]);
        }

        const zipHead = [0x50, 0x4b, 0x03, 0x04]; // PK\3\4: a .pptx is a ZIP
        const isZip = (head: number[] | null) => head !== null && zipHead.every((byte, index) => head[index] === byte);
        expect(log.filter((request) => (request.contentType ?? '').includes('presentationml'))).toEqual([]);
        expect(
            sent.filter(
                (entry) =>
                    isZip(entry.bodyHead) ||
                    entry.parts.some((part) => (part.type ?? '').includes('presentationml') || isZip(part.head)),
            ),
        ).toEqual([]);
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
        await openDraft(page);
        const policy = await page.evaluate(async () =>
            (await fetch(location.href, { credentials: 'same-origin' })).headers.get('content-security-policy'),
        );
        expect(policy).toContain("img-src 'self' blob: data:");
        expect(policy).toContain("connect-src 'self' blob: data:");
        const editor = await premade(page, 'ছোট ছোট ধাপে', 'small_steps');
        const rowsBefore = await editor.getByTestId('slide-row').count();
        const importer = editor.getByTestId('pptx-importer');

        const firstRequest = log.length;
        await editor.getByTestId('slide-import-pptx').setInputFiles(PPTX_PAYLOADS);
        const slides = importer.getByTestId('pptx-slide');
        await expect(slides).toHaveCount(3, { timeout: 90_000 });
        await expect(importer.getByTestId('pptx-status')).toHaveText(
            '৩টি স্লাইড তৈরি। আপলোডের আগে প্রতিটি মিলিয়ে দেখুন।',
        );
        // Exactly three thumbnails, each decoded at the full 1600 px.
        await expect(slides.locator('img')).toHaveCount(3);

        for (const thumbnail of await slides.locator('img').all()) {
            await expect.poll(() => thumbnail.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(1600);
        }

        // Slide background, text run, shape and theme colours each carried `url(http://payload.invalid/…)`.
        const elsewhere = log
            .slice(firstRequest)
            .filter((request) => /^https?:/.test(request.url) && !request.url.startsWith(`${ORIGIN}/`));
        expect(elsewhere.map((request) => request.url)).toEqual([]);
        expect(await page.evaluate(() => (window as unknown as { vthViolations: string[] }).vthViolations)).toEqual([]);

        // Nothing is added: the author cancels.
        await importer.getByRole('button', { name: 'বাতিল' }).click();
        await expect(slides).toHaveCount(0);
        await expect(editor.getByTestId('slide-row')).toHaveCount(rowsBefore);
    });

    test('a legacy PowerPoint (.ppt) is refused, also renamed .pptx, and nothing is uploaded', async ({ page }) => {
        test.setTimeout(120_000);
        const log = recordRequests(page);
        await watchSentBodies(page);
        const chunks = pptxFiles();
        const importerChunks = () => log.filter((request) => chunks.some((file) => request.url.endsWith(file)));
        await openDraft(page);
        const editor = await premade(page, 'ছোট ছোট ধাপে', 'small_steps');
        const rows = editor.getByTestId('slide-row');
        await expect(rows).toHaveCount(6);
        const importer = editor.getByTestId('pptx-importer');
        const input = editor.getByTestId('slide-import-pptx');
        const fieldBox = input.locator('xpath=ancestor::div[contains(@class, "p-field")][1]');
        const error = fieldBox.locator('.p-field__error');
        // A PowerPoint 97–2003 file: an OLE compound file, never a ZIP package.
        const legacy = Buffer.concat([Buffer.from(OLE_SIGNATURE), Buffer.alloc(4088)]);
        const firstRequest = log.length;

        // By its name: refused at once, and the PowerPoint importer's code is not even loaded.
        await input.setInputFiles({
            name: 'old-lesson.ppt',
            mimeType: 'application/vnd.ms-powerpoint',
            buffer: legacy,
        });
        await expect(error).toHaveText(PPT_LEGACY);
        await expect(input).toHaveAttribute('aria-invalid', 'true');
        await expect(fieldBox.getByTestId('file-name')).toHaveText('কোনো ফাইল বেছে নেওয়া হয়নি');
        await expect(importer.getByTestId('pptx-slide')).toHaveCount(0);
        await expect(importer.getByTestId('pptx-status')).toHaveText('');
        expect(importerChunks(), 'no PowerPoint importer chunk for a .ppt').toEqual([]);

        // Another kind of file says so instead, so the field shows each answer afresh.
        await input.setInputFiles({ name: 'lesson.key', mimeType: 'application/octet-stream', buffer: legacy });
        await expect(error).toHaveText('একটি PowerPoint (.pptx) ফাইল বেছে নিন।');

        // The same legacy file renamed .pptx: the importer loads now and recognises it by its content.
        await input.setInputFiles({
            name: 'old-lesson.pptx',
            mimeType: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            buffer: legacy,
        });
        await expect(error).toHaveText(PPT_LEGACY, { timeout: 30_000 });
        expect(importerChunks().length, 'the importer was loaded to read the file').toBeGreaterThan(0);
        expect(importerChunks().every((request) => request.url.startsWith(`${ORIGIN}/build/`))).toBe(true);
        await expect(input).toHaveAttribute('aria-invalid', 'true');
        await expect(importer.getByTestId('pptx-slide')).toHaveCount(0);
        await expect(importer.getByTestId('pptx-upload')).toHaveCount(0);

        // Nothing was sent anywhere, and the deck is as it was.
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
        await expect(rows).toHaveCount(6);
        expect((await detail(page)).slides.small_steps).toHaveLength(6);
    });

    test('a GIF, a WebP and an SVG are refused by the picture importer, and a WAV by the media library, and nothing is uploaded', async ({
        page,
    }) => {
        const log = recordRequests(page);
        await watchSentBodies(page);
        await openDraft(page);
        const editor = await premade(page, 'ছবি এঁকে', 'drawing');
        const rows = editor.getByTestId('slide-row');
        await expect(rows).toHaveCount(2);
        const input = editor.getByTestId('slide-import-images');
        const fieldBox = input.locator('xpath=ancestor::div[contains(@class, "p-field")][1]');
        const error = fieldBox.locator('.p-field__error');
        const status = editor.getByTestId('slide-import-status');

        // Each file is a real picture of its kind: the browser itself decodes it.
        const pictures = [
            { name: 'drawing.gif', mimeType: 'image/gif', buffer: gifImage(), size: [1, 1] },
            { name: 'photo.webp', mimeType: 'image/webp', buffer: await webpImage(page, 40, 30), size: [40, 30] },
            { name: 'shape.svg', mimeType: 'image/svg+xml', buffer: svgImage(40, 30), size: [40, 30] },
        ];

        for (const picture of pictures) {
            expect(await decodedSize(page, picture.buffer, picture.mimeType), picture.name).toEqual(picture.size);
        }

        expect(gifImage().toString('latin1', 0, 6)).toBe('GIF89a');
        const firstRequest = log.length;

        // One by one: each is named as not a PNG or JPEG picture, the field is marked, and nothing is added.
        for (const { name, mimeType, buffer } of pictures) {
            await input.setInputFiles({ name, mimeType, buffer });
            await expect(error).toHaveText(NOT_PICTURE(name));
            await expect(input).toHaveAttribute('aria-invalid', 'true');
            await expect(status).toHaveText('০টি ছবির স্লাইড যোগ হয়েছে।');
            await expect(fieldBox.getByTestId('file-name')).toHaveText('কোনো ফাইল বেছে নেওয়া হয়নি');
            await expect(rows).toHaveCount(2);
        }

        // All three chosen together, handed over out of order: each one is named, in file-name order.
        const chosen = ['shape.svg', 'drawing.gif', 'photo.webp'].map((name) =>
            pictures.find((picture) => picture.name === name)!,
        );
        const byName = ['drawing.gif', 'photo.webp', 'shape.svg'];
        expect(chosen.map((picture) => picture.name)).not.toEqual(byName);
        expect([...chosen.map((picture) => picture.name)].sort()).toEqual(byName);
        await input.setInputFiles(chosen.map(({ name, mimeType, buffer }) => ({ name, mimeType, buffer })));
        await expect(error).toHaveText(byName.map((name) => NOT_PICTURE(name)).join(' '));
        await expect(input).toHaveAttribute('aria-invalid', 'true');
        await expect(rows).toHaveCount(2);

        // Nothing was sent: no upload, no other write, and the saved deck is as it was.
        expect(
            log.slice(firstRequest).filter((request) => request.method !== 'GET'),
            'no upload or other write',
        ).toEqual([]);
        expect((await readSentBodies(page)).filter((entry) => entry.method !== 'GET')).toEqual([]);
        expect((await detail(page)).slides.drawing).toHaveLength(2);

        // The media library's uploader refuses a WAV recording (a real one: the browser decodes it) with its
        // message, and sends nothing.
        const wav = wavAudio(500);
        await page.goto('/admin/media');
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('ছবি ও অডিও');
        const decoded = await page.evaluate(
            async (bytes) => {
                const context = new OfflineAudioContext(1, 8000, 8000);
                const audio = await context.decodeAudioData(new Uint8Array(bytes).buffer);

                return [audio.numberOfChannels, audio.sampleRate, Math.round(audio.duration * 1000)];
            },
            [...wav],
        );
        expect(decoded).toEqual([1, 8000, 500]);
        const upload = page.getByTestId('media-upload');
        const file = upload.locator('input[name="file"]');
        const fileError = file
            .locator('xpath=ancestor::div[contains(@class, "p-field")][1]')
            .locator('.p-field__error');
        const libraryStart = log.length;
        await file.setInputFiles({ name: 'narration.wav', mimeType: 'audio/wav', buffer: wav });
        await upload.locator('input[name="label"]').fill(WAV_LABEL);
        await upload.getByRole('button', { name: 'আপলোড করুন', exact: true }).click();
        await expect(fileError).toHaveText(NOT_MEDIA);
        await expect(file).toHaveAttribute('aria-invalid', 'true');
        await expect(file).toBeFocused();
        await expect(upload.getByRole('status')).toHaveCount(0);
        await expect(page.getByTestId('media-list').getByText(WAV_LABEL, { exact: true })).toHaveCount(0);
        expect(
            log.slice(libraryStart).filter((request) => request.method !== 'GET'),
            'the WAV is never sent',
        ).toEqual([]);
        expect((await readSentBodies(page)).filter((entry) => entry.method !== 'GET')).toEqual([]);
        const named = await ok(await call(page, 'GET', `/api/v1/admin/media?q=${encodeURIComponent(WAV_LABEL)}`));
        expect(named, 'no medium carries the label').toEqual([]);
    });

    test('the same PowerPoint, deflated as PowerPoint writes it, becomes the simpler-words deck, with a narration on its first slide', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await watchSentBodies(page);
        // The narration goes into the library through the media library page's uploader, before the editor opens
        // (a new page, so the uploads recorded below are the editor's alone).
        await staffSession(page, AUTHOR_EMAIL, PASSWORD);
        const narration = silentMp3(PPTX_NARRATION_FRAMES);
        const recording = await uploadThroughLibrary(
            page,
            { name: 'pptx-narration.mp3', bytes: narration, mime: 'audio/mpeg' },
            PPTX_NARRATION_LABEL,
        );
        expect(recording).toMatchObject({
            kind: 'audio',
            mime_type: 'audio/mpeg',
            size_bytes: narration.length,
            width: null,
            height: null,
            duration_ms: null,
            label: PPTX_NARRATION_LABEL,
        });
        expect(recording.url).toBe(`/api/v1/admin/media/${recording.id}/file`);
        pptxNarration = recording.id;
        await openDraft(page);
        const editor = await premade(page, 'আরও সহজ কথায়', 'simpler_words');
        await expect(editor.getByTestId('slide-row')).toHaveCount(0);
        const importer = editor.getByTestId('pptx-importer');

        // The fixture's parts are stored; this copy has every part deflated, with the same contents, as PowerPoint
        // saves a file: the browser inflates each part it reads (slide list, text, notes, fonts) and each it draws.
        const original = readFileSync(PPTX_FIXTURE);
        const deflated = deflatedCopy(original);
        expect(zipEntries(original).every((entry) => entry.method === 0)).toBe(true);
        expect(zipEntries(deflated).every((entry) => entry.method === 8)).toBe(true);
        expect(zipEntries(deflated).map((entry) => [entry.name, sha256(entry.data)])).toEqual(
            zipEntries(original).map((entry) => [entry.name, sha256(entry.data)]),
        );
        expect(deflated.length).toBeLessThan(original.length);
        await editor.getByTestId('slide-import-pptx').setInputFiles({
            name: 'bangla-notes.pptx',
            mimeType: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            buffer: deflated,
        });
        const slides = importer.getByTestId('pptx-slide');
        await expect(slides).toHaveCount(3, { timeout: 90_000 });
        await expect(importer.getByTestId('pptx-status')).toHaveText(
            '৩টি স্লাইড তৈরি। আপলোডের আগে প্রতিটি মিলিয়ে দেখুন।',
        );
        await expect(importer.locator('textarea[name="pptx-slide-1-caption"]')).toHaveValue(PPTX.notes1);
        await expect(importer.locator('textarea[name="pptx-slide-2-caption"]')).toHaveValue(PPTX.notes2);
        await expect(importer.locator('textarea[name="pptx-slide-3-caption"]')).toHaveValue(PPTX.bijoyNotes);
        // The fonts were read from the inflated slides and notes: the Bijoy text is named again.
        const warning = importer.getByTestId('pptx-bijoy-warning');
        await expect(warning).toHaveAttribute('role', 'alert');
        await expect(warning).toContainText(
            '২, ৩ নম্বর স্লাইডে পুরোনো (ইউনিকোড নয়) বিজয় ফন্টের লেখা আছে (SutonnyMJ)',
        );
        await expect(slides.nth(1).getByTestId('pptx-legacy-text')).toContainText('SutonnyMJ');
        await expect(slides.nth(2).getByTestId('pptx-legacy-notes')).toContainText('SutonnyMJ');
        // The slide's own text, read from its inflated XML.
        await slides.nth(0).getByRole('button', { name: '১ নম্বর স্লাইডের লেখা বসান' }).click();
        await expect(importer.locator('textarea[name="pptx-slide-1-alt"]')).toHaveValue('যোগ করি\n২ + ৩ = ৫');

        // Every slide is drawn, and so is the picture inside the file (the blue PNG on slide 3, deflated too):
        // exactly three thumbnails, each decoded at the full 1600 px.
        await expect(slides.locator('img')).toHaveCount(3);

        for (const thumbnail of await slides.locator('img').all()) {
            await expect.poll(() => thumbnail.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(1600);
        }

        expect(await pixelOf(slides.nth(2).locator('img'), 1308, 255, 1600)).toEqual([0x44, 0x72, 0xc4]);

        for (const [index, alt] of PPTX.alts.entries()) {
            await importer.locator(`textarea[name="pptx-slide-${index + 1}-alt"]`).fill(alt);
        }

        await importer.locator('textarea[name="pptx-slide-3-caption"]').fill(PPTX.caption3);
        await importer.getByTestId('pptx-upload').click();
        await expect(editor.getByTestId('slide-row')).toHaveCount(3, { timeout: 60_000 });
        await expect(editor.getByTestId('slide-import-status')).toHaveText('PowerPoint থেকে ৩টি স্লাইড যোগ হয়েছে।');

        // The author narrates the first slide (an MP3 from the library, with its transcript) and shortens the
        // slides' time on screen to the least; a narrated slide stays until its narration ends.
        await chooseMedia(
            page,
            page.locator('button[data-path="slides.simpler_words.0.translations.bn.audio_media_id"]'),
            PPTX_NARRATION_LABEL,
        );
        await field(page, 'slides.simpler_words.0.translations.bn.transcript').fill(PPTX_TRANSCRIPT);

        for (let index = 0; index < 3; index++) {
            await field(page, `slides.simpler_words.${index}.hold_seconds`).fill('৩');
        }

        await saveLesson(page);
        const saved = await detail(page);
        expect(saved.variants.simpler_words).toEqual([]);
        const deckSlides = saved.slides.simpler_words as {
            type: string;
            hold_seconds: number;
            translations: {
                bn: { alt: string; caption: string | null; transcript: string | null; audio_media_id: string | null };
            };
        }[];
        expect(
            deckSlides.map((slide) => [
                slide.type,
                slide.hold_seconds,
                slide.translations.bn.alt,
                slide.translations.bn.caption,
                slide.translations.bn.transcript,
                slide.translations.bn.audio_media_id !== null,
            ]),
        ).toEqual([
            ['image', 3, PPTX.alts[0], PPTX.notes1, PPTX_TRANSCRIPT, true],
            ['image', 3, PPTX.alts[1], PPTX.notes2, null, false],
            ['image', 3, PPTX.alts[2], PPTX.caption3, null, false],
        ]);
        // The narration attached by the media picker is the recording uploaded through the library page.
        expect(deckSlides[0]!.translations.bn.audio_media_id).toBe(recording.id);

        // Three PNG pictures went up; the deflated .pptx itself never left the browser.
        const sent = await readSentBodies(page);
        const pictures = sent
            .filter((entry) => entry.method === 'POST' && entry.url === MEDIA_URL)
            .map((entry) => entry.parts.filter((part) => part.name === 'file'));
        expect(pictures.map((files) => files.map((part) => [part.type, part.head?.slice(0, 4)]))).toEqual([
            [['image/png', [0x89, 0x50, 0x4e, 0x47]]],
            [['image/png', [0x89, 0x50, 0x4e, 0x47]]],
            [['image/png', [0x89, 0x50, 0x4e, 0x47]]],
        ]);
        const zipHead = [0x50, 0x4b, 0x03, 0x04];
        const isZip = (head: number[] | null | undefined) =>
            head !== null && head !== undefined && zipHead.every((byte, index) => head[index] === byte);
        expect(
            sent.filter(
                (entry) =>
                    isZip(entry.bodyHead) ||
                    entry.parts.some((part) => (part.type ?? '').includes('presentationml') || isZip(part.head)),
            ),
        ).toEqual([]);
    });

    test('the build carries the licences and notices of the third-party code it sends to authors', async ({
        request,
    }) => {
        const licences = await request.get(`${ORIGIN}/build/third-party-licenses.md`);
        expect(licences.ok()).toBe(true);
        const licenceText = await licences.text();

        for (const bundled of [
            '@aiden0z/pptx-renderer - 1.3.0 (Apache-2.0)',
            'html-to-image - 1.11.13 (MIT)',
            'echarts - ',
            'zrender - ',
            'jszip - ',
        ]) {
            expect(licenceText).toContain(`## ${bundled}`);
        }

        const notices = await request.get(`${ORIGIN}/build/third-party-notices.md`);
        expect(notices.ok()).toBe(true);
        const noticeText = await notices.text();
        // MPL-2.0 §3.2(a): where the source of the bundled mtx-decompressor is, and the licence itself.
        expect(noticeText).toContain('## mtx-decompressor 1.4.2');
        expect(noticeText).toContain(
            'https://github.com/ChristopherVR/mtx-decompressor/archive/refs/tags/v1.4.2.tar.gz',
        );
        expect(noticeText).toContain('Mozilla Public License Version 2.0');
        // Apache-2.0 §4(d): the NOTICE of ECharts.
        expect(noticeText).toContain('This product includes software developed at\nThe Apache Software Foundation');
        expect(noticeText).toContain('JSZip uses the library pako released under the MIT license');

        // Every chunk of the importer says where they are.
        for (const chunk of pptxFiles().filter((file) => !file.includes('pptxDeck'))) {
            const body = await (await request.get(`${ORIGIN}${chunk}`)).text();
            expect(body.startsWith('/*! Third-party software: licences in ../third-party-licenses.md'), chunk).toBe(
                true,
            );
        }
    });

    test('the preview plays the primary blocks as generated slides, one per heading', async ({ page }) => {
        await openDraft(page);
        await page.goto(`/admin/content-versions/${versionId}/preview`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`প্রিভিউ: ${LESSON}`);
        const toggle = page.getByTestId('preview-as-slides');
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-pressed', 'true');
        const section = page.getByTestId('preview-slides');
        await expect(section.getByRole('tab', { name: 'মূল ব্যাখ্যা' })).toHaveAttribute('aria-selected', 'true');
        await expect(section.getByRole('tab')).toHaveText([
            'মূল ব্যাখ্যা',
            'আরও সহজ কথায়',
            'ছবি এঁকে',
            'বাস্তব উদাহরণে',
            'ছোট ছোট ধাপে',
        ]);

        const player = section.getByTestId('slide-player');
        await expect(player).toHaveAttribute('data-state', 'choosing');
        await player.getByTestId('slide-start-manual').click();
        await expect(player).toHaveAttribute('data-mode', 'manual');
        await expect(player).toHaveAttribute('data-source', 'blocks');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ৩');
        const group = player.locator('.slide-group');
        await expect(group).toHaveAttribute('aria-label', 'স্লাইড ১ / ৩');
        await expect(group).toContainText(PRIMARY.heading1);
        await expect(group).toContainText(PRIMARY.paragraph1);
        await expect(group.locator('img')).toHaveAttribute('alt', PRIMARY.alt);

        await player.getByTestId('slide-next').click();
        await expect(player).toHaveAttribute('data-slide', '2');
        await expect(group).toContainText(PRIMARY.heading2);
        await expect(group).toContainText(PRIMARY.steps[2]!);
        await expect(group).toContainText(PRIMARY.paragraph2);
        await expect(group).toContainText(PRIMARY.paragraph3);
        await expect(group).not.toContainText(PRIMARY.paragraph4);

        await player.getByTestId('slide-next').click();
        await expect(player).toHaveAttribute('data-slide', '3');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ৩ / ৩');
        await expect(group).toContainText(PRIMARY.paragraph4);
        await expect(group).not.toContainText(PRIMARY.heading2);

        await player.getByTestId('slide-previous').click();
        await player.getByTestId('slide-previous').click();
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.getByTestId('slide-previous')).toHaveAttribute('aria-disabled', 'true');
        await expect.poll(() => group.locator('img').evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(96);
        await shot(
            page,
            'studio-slides-generated',
            'Slides made from blocks: each heading starts a new slide',
            AUTHOR_ROLE,
        );
    });

    test('the author submits the lesson for review from the Studio workflow bar', async ({ page }) => {
        await openDraft(page);
        const workflow = page.getByTestId('workflow-bar');
        await expect(workflow).toContainText('খসড়া');
        const submit = workflow.locator('button[data-action="submit"]');
        await expect(submit).toBeEnabled();
        await submit.click();
        const dialog = page.getByRole('dialog', { name: 'পর্যালোচনার জন্য জমা দেবেন?' });
        await expect(dialog).toBeVisible();
        expect(await violations(page)).toEqual([]);
        await dialog.getByRole('button', { name: 'পর্যালোচনার জন্য জমা দিন', exact: true }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('পাঠটি পর্যালোচনার জন্য জমা দেওয়া হয়েছে।')).toBeVisible();
        await expect(workflow).toContainText('পর্যালোচনায়');
        await expect(workflow.locator('button[data-action="submit"]')).toHaveCount(0);
        const submitted = await detail(page);
        expect(submitted.status).toBe('in_review');
    });

    test('the reviewer plays the animation deck and the PDF and PowerPoint deck in the preview', async ({ page }) => {
        test.setTimeout(180_000);
        await staffSession(page, REVIEWER_EMAIL, PASSWORD);
        await page.goto(`/admin/content-versions/${versionId}/preview`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`প্রিভিউ: ${LESSON}`);
        await page.getByTestId('preview-as-slides').click();
        const section = page.getByTestId('preview-slides');
        const player = section.getByTestId('slide-player');
        const studioMedia = /^\/api\/v1\/admin\/media\/[0-9a-z]{26}\/file$/i;

        // The animation deck: the .lottie and the .json slide, each drawn by lottie-web as an SVG.
        await section.getByRole('tab', { name: 'বাস্তব উদাহরণে' }).click();
        await expect(section.getByRole('tab', { name: 'বাস্তব উদাহরণে' })).toHaveAttribute('aria-selected', 'true');
        await expect(section).toContainText('তৈরি স্লাইড');
        await player.getByTestId('slide-start-manual').click();
        await expect(player).toHaveAttribute('data-source', 'slides');
        await expect(player).toHaveAttribute('data-mode', 'manual');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ২');
        const animation = player.getByTestId('slide-lottie');
        await expect(animation).not.toHaveAttribute('data-animation', 'loading', { timeout: 20_000 });
        // Reduced motion: the still picture, until the reviewer plays it.
        await expect(animation).toHaveAttribute('data-animation', 'still');
        await expect(animation.getByRole('img')).toHaveAttribute('aria-label', LOTTIE_ALT);
        await expect(animation.locator('svg')).toHaveCount(1);
        expect(await animation.locator('svg path').count()).toBeGreaterThan(0);
        const toggle = animation.getByRole('button');
        await expect(toggle).toHaveText('ছবি চালু');
        // The still picture is the last frame (still_frame last): the ball at the right.
        const stillFrame = await frameOf(animation);
        expect(stillFrame).not.toBe('');
        expect(await ballX(animation)).toBeGreaterThan(BALL.nearEnd);
        await toggle.click();
        await expect(animation).toHaveAttribute('data-animation', 'playing');
        // Played, it starts again from the left and the drawing moves.
        await expect.poll(() => frameOf(animation), { message: 'the .lottie animation moves' }).not.toBe(stillFrame);
        // The 2-second animation plays to its end and stops there.
        await expect(animation).toHaveAttribute('data-animation', 'ended', { timeout: 10_000 });
        expect(await ballX(animation), 'it stops at its last frame').toBeGreaterThan(BALL.nearEnd);

        await player.getByTestId('slide-next').click();
        await expect(player).toHaveAttribute('data-slide', '2');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ২ / ২');
        await expect(animation).not.toHaveAttribute('data-animation', 'loading', { timeout: 20_000 });
        await expect(animation).toHaveAttribute('data-animation', 'still');
        await expect(animation.getByRole('img')).toHaveAttribute('aria-label', JSON_LOTTIE.alt);
        await expect(animation.locator('svg')).toHaveCount(1);
        expect(await animation.locator('svg path').count()).toBeGreaterThan(0);
        await expect(player.locator('.slide-figure__caption')).toHaveText(JSON_LOTTIE.caption);
        await toggle.click();
        await expect(animation).toHaveAttribute('data-animation', 'playing');
        const before = await frameOf(animation);
        await expect.poll(() => frameOf(animation), { message: 'the animation moves' }).not.toBe(before);
        await toggle.click();
        await expect(animation).toHaveAttribute('data-animation', 'paused');

        // The PDF pages, then the PowerPoint slides: six pictures, each decoded, with their descriptions and notes.
        await section.getByRole('tab', { name: 'ছোট ছোট ধাপে' }).click();
        await expect(section.getByRole('tab', { name: 'ছোট ছোট ধাপে' })).toHaveAttribute('aria-selected', 'true');
        await expect(player).toHaveAttribute('data-source', 'slides');
        await expect(player).toHaveAttribute('data-mode', 'manual');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ৬');
        const picture = player.locator('.slide-figure__image');
        const notes = player.locator('.slide-figure__caption');
        const expected: [string, string | null][] = [
            [PDF_ALTS[0]!, null],
            [pdfAltTwo, null],
            [PDF_ALTS[2]!, null],
            [PPTX.alts[0]!, PPTX.notes1],
            [PPTX.alts[1]!, PPTX.notes2],
            [PPTX.alts[2]!, PPTX.caption3],
        ];

        for (const [index, [alt, caption]] of expected.entries()) {
            if (index > 0) {
                await player.getByTestId('slide-next').click();
            }

            await expect(player).toHaveAttribute('data-slide', String(index + 1));
            await expect(picture).toHaveAttribute('alt', alt);
            await expect(picture).toHaveAttribute('src', studioMedia);
            await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);

            if (caption === null) {
                await expect(notes).toHaveCount(0);
            } else {
                await expect(notes).toHaveText(caption);
            }
        }

        // Back to the first PDF page: its blue rectangle is drawn (the PDF's 0.12 0.44 0.70 fill).
        for (let slide = 5; slide >= 1; slide--) {
            await player.getByTestId('slide-previous').click();
            await expect(player).toHaveAttribute('data-slide', String(slide));
        }

        await expect(player.getByTestId('slide-previous')).toHaveAttribute('aria-disabled', 'true');
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
        const blue = await pixelOf(picture, 200, 205, 400);
        [31, 112, 179].forEach((channel, index) => expect(Math.abs(blue[index]! - channel)).toBeLessThan(16));
        expect((await detail(page)).status).toBe('in_review');
    });

    test('the reviewer plays the narrated pre-made deck before publishing', async ({ page }) => {
        await staffSession(page, REVIEWER_EMAIL, PASSWORD);
        await page.goto(`/admin/content-versions/${versionId}/preview`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(`প্রিভিউ: ${LESSON}`);
        await page.getByTestId('preview-as-slides').click();
        const section = page.getByTestId('preview-slides');
        await section.getByRole('tab', { name: 'ছবি এঁকে' }).click();
        await expect(section.getByRole('tab', { name: 'ছবি এঁকে' })).toHaveAttribute('aria-selected', 'true');
        await expect(section).toContainText('তৈরি স্লাইড');

        const player = section.getByTestId('slide-player');
        await player.getByTestId('slide-start-manual').click();
        await expect(player).toHaveAttribute('data-source', 'slides');
        await expect(player).toHaveAttribute('data-mode', 'manual');
        await expect(player).toHaveAttribute('data-state', 'paused');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ২');
        // The narrated slide keeps its whole transcript on screen, and its caption under the picture.
        await expect(player.getByTestId('slide-caption')).toHaveText(DRAWING.transcript1);
        await expect(player.locator('.slide-figure__caption')).toHaveText(DRAWING.caption1);
        await expect(player.locator('.slide-figure__image')).toHaveAttribute('alt', DRAWING.alt1);
        await expect(player.getByTestId('slide-narration')).toHaveAttribute('data-narration', 'idle');
        await expect
            .poll(() => player.locator('.slide-figure__image').evaluate((img: HTMLImageElement) => img.naturalWidth))
            .toBe(64);
        await expect(page.getByTestId('review-checklist')).toBeVisible();
        await shot(
            page,
            'studio-preview-slides',
            'Preview: the reviewer plays the pre-made decks before publishing',
            REVIEWER_ROLE,
        );

        // The reviewer listens to the narration: Play starts the MP3 from the Studio's own route, and it plays;
        // Pause stops it where it is.
        const narration = player.getByTestId('slide-narration');
        const playPause = player.getByTestId('slide-play-pause');
        await expect(narration).toHaveAttribute('src', `/api/v1/admin/media/${drawingNarration}/file`);
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'playing');
        await expect(player).toHaveAttribute('data-state', 'playing');
        await expect
            .poll(() => narration.evaluate((audio: HTMLAudioElement) => audio.currentTime))
            .toBeGreaterThan(0.3);
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'paused');
        await expect(player).toHaveAttribute('data-state', 'paused');
        const stopped = await narration.evaluate((audio: HTMLAudioElement) => ({
            paused: audio.paused,
            at: audio.currentTime,
            duration: audio.duration,
        }));
        expect(stopped.paused).toBe(true);
        expect(stopped.at).toBeGreaterThan(0.3);
        expect(stopped.duration, 'the whole 12 s recording').toBeGreaterThan(11);
        await expect(player).toHaveAttribute('data-slide', '1');

        // Slide 2 is the JPEG, shown as the WebP the server made of it, with no caption or transcript.
        await player.getByTestId('slide-next').click();
        await expect(player).toHaveAttribute('data-slide', '2');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ২ / ২');
        await expect(player.locator('.slide-figure__image')).toHaveAttribute('alt', DRAWING.alt2);
        await expect
            .poll(() => player.locator('.slide-figure__image').evaluate((img: HTMLImageElement) => img.naturalWidth))
            .toBe(DRAWING_JPEG.width);
        await expect(player.locator('.slide-figure__caption')).toHaveCount(0);
        await expect(player.getByTestId('slide-caption')).toHaveCount(0);

        // The reviewer also plays the PowerPoint deck of the simpler-words explanation, with its narration.
        await section.getByRole('tab', { name: 'আরও সহজ কথায়' }).click();
        await expect(section.getByRole('tab', { name: 'আরও সহজ কথায়' })).toHaveAttribute('aria-selected', 'true');
        await expect(player).toHaveAttribute('data-source', 'slides');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ৩');
        await expect(player.getByTestId('slide-caption')).toHaveText(PPTX_TRANSCRIPT);
        await expect(player.locator('.slide-figure__caption')).toHaveText(PPTX.notes1);
        await expect(player.locator('.slide-figure__image')).toHaveAttribute('alt', PPTX.alts[0]!);

        // Its narration is the recording uploaded through the library, from the Studio's own route: Play starts
        // it and it plays; Pause stops it where it is.
        const pptxNarrationUrl = `/api/v1/admin/media/${pptxNarration}/file`;
        expect(pptxNarration).toMatch(/^[0-9a-z]{26}$/i);
        await expect(narration).toHaveAttribute('src', pptxNarrationUrl);
        await expect(narration).toHaveAttribute('data-narration', 'idle');
        await expect(player).toHaveAttribute('data-state', 'paused');
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'playing');
        await expect(player).toHaveAttribute('data-state', 'playing');
        await expect
            .poll(() => narration.evaluate((audio: HTMLAudioElement) => audio.currentTime))
            .toBeGreaterThan(0.3);
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'paused');
        await expect(player).toHaveAttribute('data-state', 'paused');
        const held = await narration.evaluate((audio: HTMLAudioElement) => ({
            paused: audio.paused,
            at: audio.currentTime,
            duration: audio.duration,
            source: new URL(audio.currentSrc).pathname,
        }));
        expect(held.paused).toBe(true);
        expect(held.at).toBeGreaterThan(0.3);
        expect(held.duration, 'the whole 12 s recording').toBeGreaterThan(11);
        expect(held.source, 'the PowerPoint narration itself played').toBe(pptxNarrationUrl);
        await expect(player).toHaveAttribute('data-slide', '1');

        // Slides 2 and 3: each picture decoded, with its description and its speaker notes (slide 3's notes as the
        // author replaced them), and neither has a narration or a transcript.
        const pptxPicture = player.locator('.slide-figure__image');
        const laterSlides: [string, string, string][] = [
            ['স্লাইড ২ / ৩', PPTX.alts[1]!, PPTX.notes2],
            ['স্লাইড ৩ / ৩', PPTX.alts[2]!, PPTX.caption3],
        ];

        for (const [index, [counter, alt, notes]] of laterSlides.entries()) {
            await player.getByTestId('slide-next').click();
            await expect(player).toHaveAttribute('data-slide', String(index + 2));
            await expect(player.locator('.slide-counter')).toHaveText(counter);
            await expect(pptxPicture).toHaveAttribute('alt', alt);
            await expect(pptxPicture).toHaveAttribute('src', /^\/api\/v1\/admin\/media\/[0-9a-z]{26}\/file$/i);
            await expect
                .poll(() => pptxPicture.evaluate((img: HTMLImageElement) => img.naturalWidth))
                .toBeGreaterThan(0);
            await expect(player.locator('.slide-figure__caption')).toHaveText(notes);
            await expect(player.getByTestId('slide-caption')).toHaveCount(0);
            await expect(narration).not.toHaveAttribute('src', /.+/);
            await expect(narration).toHaveAttribute('data-narration', 'idle');
        }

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
            eiin: `2${RUN}`,
        });
        const base = `/api/v1/institutes/${instituteId}`;
        const year = new Date().getFullYear() + 1;
        const session = await ok(
            await call(page, 'POST', `${base}/academic-sessions`, {
                name: `${RUN}-স্লাইড`,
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
        sectionId = section.id;
        const student = await createStudent(page, instituteId, STUDENT.headPassword, STUDENT.name);
        studentUsername = student.username;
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
        await changeFirstPassword(page, student.temporaryPassword, STUDENT.password);
        await rememberSession(page, studentUsername);
    });

    test('the student plays the PowerPoint deck by itself and by hand, with its narration, notes and pictures', async ({
        page,
    }) => {
        test.setTimeout(240_000);
        // The learner's slide player runs with its animations, as in the learning flow.
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const log = recordRequests(page);
        const chunks = pptxFiles();
        await signIn(page, studentUsername, STUDENT.password, 'username');
        await page.goto(`/student/${instituteId}/learn/subjects/${classSubjectId}`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('ইংরেজি — তৃতীয় শ্রেণি');
        await page.getByRole('link', { name: LESSON }).click();
        await expect(page).toHaveURL(/\/learn\/runs\/[0-9a-z]{26}$/i);
        // The later student tests continue this run.
        runId = new URL(page.url()).pathname.split('/').pop()!;
        const runMedia = new RegExp(`/learning/runs/${runId}/media/[0-9a-z]{26}$`, 'i');
        const lesson = page.getByTestId('lesson-player');
        const player = page.getByTestId('slide-player');
        const narration = player.getByTestId('slide-narration');
        const picture = player.locator('.slide-figure__image');
        const notes = player.locator('.slide-figure__caption');
        const playPause = player.getByTestId('slide-play-pause');
        await expect(lesson).toHaveAttribute('data-stage', 'explaining');
        await expect(player).toHaveAttribute('data-state', 'choosing');
        // Every change of the player is timed in the page itself, for the measurements below.
        await watchPlayer(page);

        // The child chooses "by itself"; "I didn't understand" brings the simpler-words PowerPoint deck.
        await player.getByTestId('slide-start-autoplay').click();
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        await expect(player).toHaveAttribute('data-source', 'blocks');
        const confusion = page.waitForResponse(
            (response) =>
                response.url().endsWith(`/runs/${runId}/confusions`) && response.request().method() === 'POST',
        );
        await page.getByTestId('explain-again').click();
        const simpler = (await (await confusion).json()).data;
        expect(simpler.variant.variant).toBe('simpler_words');
        const deck = simpler.variant.deck;
        expect(deck.source).toBe('slides');
        expect(
            (
                deck.slides as {
                    kind: string;
                    hold_ms: number;
                    alt: string;
                    caption: string | null;
                    transcript: string | null;
                    narration: { mime_type: string } | null;
                    visual: { mime_type: string };
                }[]
            ).map((slide) => [
                slide.kind,
                slide.hold_ms,
                slide.alt,
                slide.caption,
                slide.transcript,
                slide.narration?.mime_type ?? null,
                slide.visual.mime_type,
            ]),
        ).toEqual([
            ['image', 3000, PPTX.alts[0], PPTX.notes1, PPTX_TRANSCRIPT, 'audio/mpeg', 'image/webp'],
            ['image', 3000, PPTX.alts[1], PPTX.notes2, null, null, 'image/webp'],
            ['image', 3000, PPTX.alts[2], PPTX.caption3, null, null, 'image/webp'],
        ]);

        // AUTO-PLAY: slide 1's narration plays with its transcript, under the converted picture and its notes.
        await expect(page.getByTestId('variant-heading')).toHaveText('আরও সহজ কথায়');
        await expect(player).toHaveAttribute('data-source', 'slides');
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(narration).toHaveAttribute('data-narration', 'playing');
        const narrating = Date.now();
        await expect(player).toHaveAttribute('data-state', 'playing');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ৩');
        await expect(narration).toHaveAttribute('src', runMedia);
        const narrationLength = await narration.evaluate((audio: HTMLAudioElement) => audio.duration);
        expect(narrationLength, 'the narration lasts about 12 s').toBeGreaterThan(11);
        await expect(player.getByTestId('slide-caption')).toHaveText(PPTX_TRANSCRIPT);
        await expect(notes).toHaveText(PPTX.notes1);
        await expect(picture).toHaveAttribute('alt', PPTX.alts[0]!);
        await expect(picture).toHaveAttribute('src', runMedia);
        await expect
            .poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth))
            .toBe(deck.slides[0].visual.width);
        expect(deck.slides[0].visual.width).toBeGreaterThan(0);
        // Autoplay loads slide 2's picture ahead, through the run, without showing it under the controls.
        const ahead = player.locator('img.slide-lookahead');
        await expect(ahead).toHaveCount(1);
        await expect(ahead).toHaveAttribute('src', runMedia);
        await expect.poll(() => ahead.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
        await expect(ahead).toBeHidden();
        await shot(
            page,
            'student-plays-pptx-autoplay',
            'A student plays a PowerPoint deck by itself: its narration, the speaker notes as captions',
            STUDENT_ROLE,
        );

        // The 3 s slide waits for its 12 s narration, then the deck moves on by itself to the end. (Slide 2 is
        // caught at the frame it appears, so the child can pause it about 1 s into its 3 s.)
        await page.waitForFunction(
            () => document.querySelector('[data-testid="slide-player"]')?.getAttribute('data-slide') === '2',
            null,
            { polling: 'raf', timeout: 30_000 },
        );
        await expect(player).toHaveAttribute('data-slide', '2', { timeout: 30_000 });
        expect(Date.now() - narrating, 'slide 1 stayed until its narration ended').toBeGreaterThan(10_000);
        await expect(notes).toHaveText(PPTX.notes2);
        await expect(picture).toHaveAttribute('alt', PPTX.alts[1]!);
        await expect(player.getByTestId('slide-caption')).toHaveCount(0);
        // PAUSE in autoplay on a picture without narration, 1 s into its 3 s (timed in the page from the frame
        // slide 2 appeared): the slide's time stops, and the slide stays well past its 3 s; Play resumes it, and
        // the deck moves on once the remaining 2 s are over, not a whole 3 s again.
        await page.waitForFunction(
            () => {
                const samples = (window as unknown as { vthPlayer: PlayerSample[] }).vthPlayer;
                const start = samples.findIndex(
                    (sample) => sample.narration === 'loading' || sample.narration === 'playing',
                );
                const two = samples.find((sample, index) => start >= 0 && index > start && sample.slide === '2');

                return two !== undefined && performance.now() - two.at >= 1_000;
            },
            null,
            { polling: 'raf', timeout: 10_000 },
        );
        expect(await player.getAttribute('data-slide'), 'still slide 2, 1 s into its 3 s').toBe('2');
        await playPause.click();
        await expect(player).toHaveAttribute('data-state', 'paused');
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        await page.waitForTimeout(4_500);
        expect(await player.getAttribute('data-slide'), 'paused, slide 2 stays well past its 3 s').toBe('2');
        expect(await player.getAttribute('data-state')).toBe('paused');
        await playPause.click();
        await expect(player).toHaveAttribute('data-state', 'playing');
        await expect(player).toHaveAttribute('data-slide', '3', { timeout: 10_000 });
        await expect(notes).toHaveText(PPTX.caption3);
        await expect(player.getByTestId('slide-end')).toBeVisible({ timeout: 10_000 });
        await expect(player).toHaveAttribute('data-state', 'ended');

        // What the player did, timed in the page (performance.now): the deck's slide 1 came with its narration and
        // stayed, alone and by itself, until that narration had played to its end; it moved on only after the
        // narration's end, 800 ms later.
        const samples = await playerLog(page);
        const deckStart = samples.findIndex(
            (sample) => sample.narration === 'loading' || sample.narration === 'playing',
        );
        expect(deckStart, 'the narrated slide 1 was recorded').toBeGreaterThanOrEqual(0);
        const narrationPlays = samples.find((sample, index) => index >= deckStart && sample.narration === 'playing');
        const narrationEnds = samples.find((sample, index) => index >= deckStart && sample.narration === 'ended');
        const slideTwo = samples.findIndex((sample, index) => index > deckStart && sample.slide === '2');
        const slideThree = samples.findIndex((sample, index) => index > slideTwo && sample.slide === '3');
        expect(narrationPlays, 'the narration played').toBeTruthy();
        expect(narrationEnds, 'the narration ended').toBeTruthy();
        expect(slideTwo, 'the deck moved on to slide 2').toBeGreaterThan(deckStart);
        expect(slideThree, 'and then to slide 3').toBeGreaterThan(slideTwo);
        expect(
            samples.slice(deckStart, slideTwo).every((sample) => sample.slide === '1' && sample.mode === 'autoplay'),
            'slide 1 alone, by itself, until slide 2',
        ).toBe(true);
        expect(narrationEnds!.at - narrationPlays!.at, 'the narration played to its end').toBeGreaterThanOrEqual(
            narrationLength * 1000 - 250,
        );
        expect(samples[slideTwo]!.at, 'slide 2 only after the narration ended').toBeGreaterThan(narrationEnds!.at);
        expect(samples[slideTwo]!.at - narrationEnds!.at, 'then the 800 ms gap').toBeGreaterThanOrEqual(750);
        expect(
            samples[slideTwo]!.at - samples[deckStart]!.at,
            'slide 1 (3 s) was shown for at least its whole narration',
        ).toBeGreaterThanOrEqual(narrationLength * 1000);
        // Slide 2: paused about 1 s into its 3 s, it stayed paused for 4.5 s, and after Play only the rest of its
        // 3 s (and the gap) passed before slide 3: the hold kept its remaining time. Paused at least 800 ms in, a
        // hold that started again from zero (3 s and the gap after Play) would break the upper bound.
        const onTwo = samples.slice(slideTwo, slideThree);
        expect(onTwo.every((sample) => sample.slide === '2' && sample.mode === 'autoplay')).toBe(true);
        const pausedOnTwo = onTwo.find((sample) => sample.state === 'paused');
        const resumedOnTwo = onTwo.find((sample) => pausedOnTwo !== undefined && sample.at > pausedOnTwo.at);
        expect(pausedOnTwo, 'slide 2 was paused').toBeTruthy();
        expect(resumedOnTwo?.state, 'and played again').toBe('playing');
        const beforePause = pausedOnTwo!.at - samples[slideTwo]!.at;
        const afterPlay = samples[slideThree]!.at - resumedOnTwo!.at;
        expect(beforePause, 'paused about 1 s into its 3 s').toBeGreaterThanOrEqual(800);
        expect(beforePause, 'paused well before its 3 s were over').toBeLessThan(2_000);
        expect(3_000 - beforePause + 800 + 250, 'the upper bound below is below a whole 3 s and the gap').toBeLessThan(
            3_000 + 800,
        );
        expect(resumedOnTwo!.at - pausedOnTwo!.at, 'paused well past its 3 s').toBeGreaterThanOrEqual(4_500);
        expect(beforePause + afterPlay, 'its whole 3 s, and the gap, were played').toBeGreaterThanOrEqual(3_750);
        expect(afterPlay, 'after Play, only the rest of the 3 s and the gap').toBeLessThanOrEqual(
            3_000 - beforePause + 800 + 250,
        );

        // MANUAL: autoplay off; back from the end, slide by slide, and nothing moves on by itself.
        const toggle = player.getByTestId('slide-autoplay-toggle');
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-pressed', 'false');
        await expect(player).toHaveAttribute('data-mode', 'manual');
        const previous = player.getByTestId('slide-previous');
        const next = player.getByTestId('slide-next');
        await previous.click();
        await expect(player).toHaveAttribute('data-slide', '3');

        for (const [slide, alt, caption] of [
            ['3', PPTX.alts[2]!, PPTX.caption3],
            ['2', PPTX.alts[1]!, PPTX.notes2],
            ['1', PPTX.alts[0]!, PPTX.notes1],
        ] as const) {
            if (slide !== '3') {
                await previous.click();
            }

            await expect(player).toHaveAttribute('data-slide', slide);
            await expect(picture).toHaveAttribute('alt', alt);
            await expect(picture).toHaveAttribute('src', runMedia);
            await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
            await expect(notes).toHaveText(caption);
        }

        await expect(previous).toHaveAttribute('aria-disabled', 'true');
        // By hand, the narration waits to be asked for; Play starts it and Pause stops it.
        await expect(player).toHaveAttribute('data-state', 'paused');
        await expect(narration).not.toHaveAttribute('data-narration', 'playing');
        await expect(player.getByTestId('slide-caption')).toHaveText(PPTX_TRANSCRIPT);
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'playing');
        await expect(player).toHaveAttribute('data-state', 'playing');
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'paused');
        await expect(player).toHaveAttribute('data-state', 'paused');
        await expect(player).toHaveAttribute('data-slide', '1');

        await next.click();
        // By hand, a slide that is not the last one stays well past its 3 s too: nothing moves on by itself.
        await expect(player).toHaveAttribute('data-slide', '2');
        const keptFrom = (await playerLog(page)).length;
        await page.waitForTimeout(4_500);
        expect(await player.getAttribute('data-slide'), 'by hand, slide 2 stays past its 3 s').toBe('2');
        expect(await player.getAttribute('data-state')).toBe('paused');
        expect(
            (await playerLog(page)).slice(keptFrom).filter((sample) => sample.slide !== '2'),
            'no change of slide while waiting',
        ).toEqual([]);
        await next.click();
        await expect(player).toHaveAttribute('data-slide', '3');
        await page.waitForTimeout(4_500);
        expect(await player.getAttribute('data-slide'), 'by hand, slide 3 stays past its 3 s').toBe('3');

        // The converted picture is the PowerPoint's slide 3: its blue picture (9.4–12.4 in × 1.0–3.25 in) is drawn.
        const pixel = await picture.evaluate((img: HTMLImageElement) => {
            const canvas = document.createElement('canvas');
            canvas.width = img.naturalWidth;
            canvas.height = img.naturalHeight;
            const context = canvas.getContext('2d')!;
            context.drawImage(img, 0, 0);
            const scale = img.naturalWidth / 1600;

            return [...context.getImageData(Math.round(1308 * scale), Math.round(255 * scale), 1, 1).data.slice(0, 3)];
        });
        [0x44, 0x72, 0xc4].forEach((channel, index) => expect(Math.abs(pixel[index]! - channel)).toBeLessThan(16));
        await shot(
            page,
            'student-plays-pptx-manual',
            'A student plays a PowerPoint deck by hand: Next, Back and Pause, a converted slide with its notes',
            STUDENT_ROLE,
        );

        // The student pages never fetched the PowerPoint importer, nor anything from another origin.
        expect(log.filter((request) => chunks.some((file) => request.url.endsWith(file)))).toEqual([]);
        expect(
            log
                .filter((request) => !/^(data|blob|about):/.test(request.url) && !request.url.startsWith(`${ORIGIN}/`))
                .map((request) => request.url),
        ).toEqual([]);
    });

    test('the student plays the PNG and JPEG deck by hand, with its narration, caption and transcript', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        const streams = runMediaResponses(page);
        await signIn(page, studentUsername, STUDENT.password, 'username');
        // Opening the lesson again resumes the same run, where the child left it.
        await page.goto(`/student/${instituteId}/learn/subjects/${classSubjectId}`);
        await page.getByRole('link', { name: LESSON }).click();
        await expect(page).toHaveURL(new RegExp(`${runPath()}$`));
        const player = page.getByTestId('slide-player');
        await expect(page.getByTestId('lesson-player')).toHaveAttribute('data-stage', 'explaining');
        await expect(page.getByTestId('variant-heading')).toHaveText('আরও সহজ কথায়');
        await expect(player).toHaveAttribute('data-state', 'choosing');
        await player.getByTestId('slide-start-manual').click();
        await expect(player).toHaveAttribute('data-mode', 'manual');

        // "I didn't understand" brings the drawing explanation: the PNG and the JPEG, both delivered as WebP.
        const drawing = await explainAgain(page);
        expect(drawing.run.current_variant).toBe('drawing');
        expect(drawing.variant.variant).toBe('drawing');
        expect(drawing.variant.deck.source).toBe('slides');
        const slides = drawing.variant.deck.slides as DeliveredSlideView[];
        expect(
            slides.map((slide) => [
                slide.kind,
                slide.hold_ms,
                slide.alt,
                slide.caption,
                slide.transcript,
                slide.narration?.mime_type ?? null,
                slide.visual.mime_type,
                slide.visual.width,
                slide.visual.height,
            ]),
        ).toEqual([
            ['image', 0, DRAWING.alt1, DRAWING.caption1, DRAWING.transcript1, 'audio/mpeg', 'image/webp', 64, 48],
            ['image', 8000, DRAWING.alt2, null, null, null, 'image/webp', DRAWING_JPEG.width, DRAWING_JPEG.height],
        ]);

        for (const url of [slides[0]!.visual.url, slides[1]!.visual.url, slides[0]!.narration!.url]) {
            expect(url).toMatch(runMediaUrl());
        }

        await expect(page.getByTestId('variant-heading')).toHaveText('ছবি এঁকে');
        await expect(player).toHaveAttribute('data-source', 'slides');
        await expect(player).toHaveAttribute('data-mode', 'manual');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player).toHaveAttribute('data-state', 'paused');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ২');
        const previous = player.getByTestId('slide-previous');
        const next = player.getByTestId('slide-next');
        const playPause = player.getByTestId('slide-play-pause');
        const picture = player.locator('.slide-figure__image');
        const notes = player.locator('.slide-figure__caption');
        const narration = player.getByTestId('slide-narration');
        const transcript = player.getByTestId('slide-caption');
        await expect(previous).toHaveAttribute('aria-disabled', 'true');
        await expect(picture).toHaveAttribute('alt', DRAWING.alt1);
        await expect(picture).toHaveAttribute('src', slides[0]!.visual.url);
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(64);
        await expect(notes).toHaveText(DRAWING.caption1);
        await expect(transcript).toHaveText(DRAWING.transcript1);
        await expect(narration).toHaveAttribute('src', slides[0]!.narration!.url);
        await expect(narration).toHaveAttribute('data-narration', 'idle');

        // By hand, the narration waits to be asked for: Play starts the MP3, Pause stops it where it is.
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'playing');
        await expect(player).toHaveAttribute('data-state', 'playing');
        await expect
            .poll(() => narration.evaluate((audio: HTMLAudioElement) => audio.currentTime))
            .toBeGreaterThan(0.3);
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'paused');
        await expect(player).toHaveAttribute('data-state', 'paused');
        const stopped = await narration.evaluate((audio: HTMLAudioElement) => ({
            paused: audio.paused,
            at: audio.currentTime,
        }));
        expect(stopped.paused).toBe(true);
        await page.waitForTimeout(700);
        expect(await narration.evaluate((audio: HTMLAudioElement) => audio.currentTime)).toBe(stopped.at);
        // Play again resumes the narration where it stopped, never from its start; Pause stops it again.
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'playing');
        await expect(player).toHaveAttribute('data-state', 'playing');
        const resumed = await narration.evaluate((audio: HTMLAudioElement) => ({
            paused: audio.paused,
            at: audio.currentTime,
        }));
        expect(resumed.paused).toBe(false);
        expect(resumed.at, 'the narration resumes where it stopped').toBeGreaterThanOrEqual(stopped.at);
        await expect
            .poll(() => narration.evaluate((audio: HTMLAudioElement) => audio.currentTime))
            .toBeGreaterThan(stopped.at + 0.3);
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'paused');
        await expect(player).toHaveAttribute('data-state', 'paused');
        await expect(transcript).toHaveText(DRAWING.transcript1);
        await expect(player).toHaveAttribute('data-slide', '1');

        // Next: the JPEG, decoded from its WebP, with no caption and no narration.
        await next.click();
        await expect(player).toHaveAttribute('data-slide', '2');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ২ / ২');
        await expect(previous).not.toHaveAttribute('aria-disabled', 'true');
        await expect(picture).toHaveAttribute('alt', DRAWING.alt2);
        await expect(picture).toHaveAttribute('src', slides[1]!.visual.url);
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(DRAWING_JPEG.width);
        await expect(notes).toHaveCount(0);
        await expect(transcript).toHaveCount(0);
        await expect.poll(() => narration.getAttribute('src')).toBeNull();

        // Previous: back to slide 1, and no further.
        await previous.click();
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(previous).toHaveAttribute('aria-disabled', 'true');
        await expect(picture).toHaveAttribute('alt', DRAWING.alt1);
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(64);
        // The disabled control keeps its focus, and pressing it does nothing.
        await previous.focus();
        await page.keyboard.press('Enter');
        await expect(previous).toBeFocused();
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ২');
        // The capture shows the page at rest: no focus ring on the control just pressed.
        await previous.blur();

        // Both pictures and the narration came from this run's own route, privately; the pictures as WebP.
        await expectPrivateStream(streams, slides[0]!.visual.url, 'image/webp');
        await expectPrivateStream(streams, slides[1]!.visual.url, 'image/webp');
        await expectPrivateStream(streams, slides[0]!.narration!.url, 'audio/mpeg');
        await shot(
            page,
            'student-plays-picture-deck',
            'A student plays a picture deck by hand: a PNG and a JPEG, with narration, caption and transcript',
            STUDENT_ROLE,
        );
    });

    test('the student plays the PNG and JPEG deck by itself: the narrated picture waits for its narration, the JPEG for its 8 s', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        // The learner's slide player runs with its animations, as in the learning flow.
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const streams = runMediaResponses(page);
        await signIn(page, studentUsername, STUDENT.password, 'username');
        await resumeRun(page);
        const player = page.getByTestId('slide-player');
        const narration = player.getByTestId('slide-narration');
        const picture = player.locator('.slide-figure__image');
        const playPause = player.getByTestId('slide-play-pause');
        await expect(page.getByTestId('variant-heading')).toHaveText('ছবি এঁকে');
        await expect(player).toHaveAttribute('data-state', 'choosing');
        const run = await readRun(page);
        expect(run.data.current_variant).toBe('drawing');
        const slides = run.data.lesson.variants.find((variant) => variant.variant === 'drawing')!.deck.slides;
        expect(slides.map((slide) => [slide.hold_ms, slide.narration?.mime_type ?? null, slide.visual.width])).toEqual([
            [0, 'audio/mpeg', 64],
            [8000, null, DRAWING_JPEG.width],
        ]);
        await watchPlayer(page);

        // By itself: slide 1 (the PNG, hold 0) plays its narration with its transcript and caption.
        await player.getByTestId('slide-start-autoplay').click();
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        await expect(player).toHaveAttribute('data-source', 'slides');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ২');
        await expect(narration).toHaveAttribute('data-narration', 'playing');
        await expect(player).toHaveAttribute('data-state', 'playing');
        await expect(narration).toHaveAttribute('src', slides[0]!.narration!.url);
        await expect(player.getByTestId('slide-caption')).toHaveText(DRAWING.transcript1);
        await expect(player.locator('.slide-figure__caption')).toHaveText(DRAWING.caption1);
        await expect(picture).toHaveAttribute('alt', DRAWING.alt1);
        await expect(picture).toHaveAttribute('src', slides[0]!.visual.url);
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(64);
        // Autoplay loads slide 2's JPEG ahead, through the run, without showing it.
        const ahead = player.locator('img.slide-lookahead');
        await expect(ahead).toHaveCount(1);
        await expect(ahead).toHaveAttribute('src', slides[1]!.visual.url);
        await expect.poll(() => ahead.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(DRAWING_JPEG.width);
        await expect(ahead).toBeHidden();
        const length = await narration.evaluate((audio: HTMLAudioElement) => audio.duration);
        expect(length, 'the narration lasts about 12 s').toBeGreaterThan(11);

        // PAUSE in autoplay on the narrated slide: the narration stops where it is and the slide stays; Play
        // resumes the narration where it stopped, never from its start.
        await expect
            .poll(() => narration.evaluate((audio: HTMLAudioElement) => audio.currentTime))
            .toBeGreaterThan(1.5);
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'paused');
        await expect(player).toHaveAttribute('data-state', 'paused');
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        const stopped = await narration.evaluate((audio: HTMLAudioElement) => ({
            paused: audio.paused,
            at: audio.currentTime,
        }));
        expect(stopped.paused).toBe(true);
        expect(stopped.at).toBeGreaterThan(1.5);
        await page.waitForTimeout(3_000);
        expect(
            await narration.evaluate((audio: HTMLAudioElement) => audio.currentTime),
            'a paused narration keeps its place',
        ).toBe(stopped.at);
        expect(await player.getAttribute('data-slide'), 'paused, the narrated slide stays').toBe('1');
        await playPause.click();
        await expect(narration).toHaveAttribute('data-narration', 'playing');
        await expect(player).toHaveAttribute('data-state', 'playing');
        const resumed = await narration.evaluate((audio: HTMLAudioElement) => ({
            paused: audio.paused,
            at: audio.currentTime,
        }));
        expect(resumed.paused).toBe(false);
        expect(resumed.at, 'the narration resumes where it stopped').toBeGreaterThanOrEqual(stopped.at);

        // Slide 2 (the JPEG, 8 s, no narration) comes only once the narration has ended; then the deck ends.
        await expect(player).toHaveAttribute('data-slide', '2', { timeout: 30_000 });
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ২ / ২');
        await expect(picture).toHaveAttribute('alt', DRAWING.alt2);
        await expect(picture).toHaveAttribute('src', slides[1]!.visual.url);
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(DRAWING_JPEG.width);
        await expect(player.locator('.slide-figure__caption')).toHaveCount(0);
        await expect(player.getByTestId('slide-caption')).toHaveCount(0);
        await expect(player.getByTestId('slide-end')).toBeVisible({ timeout: 20_000 });
        await expect(player).toHaveAttribute('data-state', 'ended');

        // What the player did, change by change: slide 1 stayed for its whole narration, slide 2 for its 8 s.
        const samples = await playerLog(page);
        const started = samples.find((sample) => sample.slide === '1' && sample.state === 'playing');
        const narrating = samples.find((sample) => sample.slide === '1' && sample.narration === 'playing');
        const narrated = samples.find((sample) => sample.slide === '1' && sample.narration === 'ended');
        const second = samples.find((sample) => sample.slide === '2');
        const end = samples.find((sample) => sample.state === 'ended');
        expect(started, 'slide 1 played').toBeTruthy();
        expect(narrating, 'slide 1 narration played').toBeTruthy();
        expect(narrated, 'slide 1 narration ended').toBeTruthy();
        expect(second, 'the deck moved on to slide 2').toBeTruthy();
        expect(end, 'the deck ended').toBeTruthy();
        expect(
            samples
                .filter((sample) => sample.at >= started!.at && sample.at < second!.at)
                .every((sample) => sample.slide === '1' && sample.mode === 'autoplay'),
            'slide 1 alone, by itself, until slide 2',
        ).toBe(true);
        expect(narrated!.at - narrating!.at, 'the narration played to its end').toBeGreaterThanOrEqual(
            length * 1000 - 250,
        );
        expect(second!.at, 'slide 1 (hold 0) moves on only after its narration ended').toBeGreaterThan(narrated!.at);
        expect(end!.at - second!.at, 'slide 2 holds for its 8 s').toBeGreaterThanOrEqual(8_000);
        // The pause, in the page's own time: 3 s with the narration paused on slide 1, then only the rest of the
        // narration (a restart would play its whole 12 s again) before its end, and slide 2 only after that.
        const pausedAt = samples.find((sample) => sample.slide === '1' && sample.narration === 'paused');
        // Play: the player plays again at once (its narration loading), and the narration then plays on.
        const playedAt = samples.find(
            (sample) => pausedAt !== undefined && sample.at > pausedAt.at && sample.state === 'playing',
        );
        const resumedAt = samples.find(
            (sample) => pausedAt !== undefined && sample.at > pausedAt.at && sample.narration === 'playing',
        );
        expect(pausedAt, 'the narration was paused').toBeTruthy();
        expect(pausedAt!.state).toBe('paused');
        expect(playedAt, 'Play was pressed').toBeTruthy();
        expect(resumedAt, 'and the narration played again').toBeTruthy();
        expect(pausedAt!.at).toBeGreaterThan(narrating!.at);
        expect(resumedAt!.at).toBeGreaterThanOrEqual(playedAt!.at);
        expect(playedAt!.at - pausedAt!.at, 'paused for 3 s').toBeGreaterThanOrEqual(3_000);
        expect(
            samples
                .filter((sample) => sample.at >= pausedAt!.at && sample.at < playedAt!.at)
                .every((sample) => sample.slide === '1' && sample.state === 'paused' && sample.narration === 'paused'),
            'paused on slide 1 the whole time',
        ).toBe(true);
        expect(
            samples
                .filter((sample) => sample.at >= playedAt!.at && sample.at < resumedAt!.at)
                .every((sample) => sample.slide === '1' && sample.narration === 'loading'),
            'between Play and the narration playing again, only its loading',
        ).toBe(true);
        expect(narrated!.at, 'the narration ended only after Play').toBeGreaterThan(resumedAt!.at);
        const rest = (length - stopped.at) * 1000;
        expect(narrated!.at - resumedAt!.at, 'after Play, the rest of the narration').toBeGreaterThanOrEqual(
            rest - 250,
        );
        expect(narrated!.at - resumedAt!.at, 'not the whole narration again').toBeLessThan(rest + 1_000);

        // Both pictures and the narration came from this run's own route, privately.
        await expectPrivateStream(streams, slides[0]!.visual.url, 'image/webp');
        await expectPrivateStream(streams, slides[1]!.visual.url, 'image/webp');
        await expectPrivateStream(streams, slides[0]!.narration!.url, 'audio/mpeg');
    });

    test('the student plays the animation deck by itself: each animation plays, pauses, resumes and holds its slide', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        // The learner's slide player runs with its animations, as in the learning flow.
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const streams = runMediaResponses(page);
        const log = recordRequests(page);
        await signIn(page, studentUsername, STUDENT.password, 'username');
        await resumeRun(page);
        const player = page.getByTestId('slide-player');
        await expect(page.getByTestId('variant-heading')).toHaveText('ছবি এঁকে');
        await expect(player).toHaveAttribute('data-state', 'choosing');
        await player.getByTestId('slide-start-autoplay').click();
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        await watchPlayer(page);

        const realLife = await explainAgain(page);
        expect(realLife.run.current_variant).toBe('real_life');
        expect(realLife.variant.deck.source).toBe('slides');
        const slides = realLife.variant.deck.slides as DeliveredSlideView[];
        // A non-looping animation holds its slide at least as long as it lasts: 5 s (> 2 s), and 6 s (> 3 s).
        expect(
            slides.map((slide) => [
                slide.kind,
                slide.hold_ms,
                slide.alt,
                slide.caption,
                slide.narration,
                slide.visual.mime_type,
                slide.visual.duration_ms,
                slide.loop,
                slide.still_frame,
            ]),
        ).toEqual([
            ['lottie', 5000, LOTTIE_ALT, null, null, 'application/json', 2000, false, 'last'],
            ['lottie', 6000, JSON_LOTTIE.alt, JSON_LOTTIE.caption, null, 'application/json', 6000, false, 'last'],
        ]);
        slides.forEach((slide) => expect(slide.visual.url).toMatch(runMediaUrl()));

        await expect(page.getByTestId('variant-heading')).toHaveText('জীবনের উদাহরণে');
        await expect(player).toHaveAttribute('data-source', 'slides');
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        const animation = player.getByTestId('slide-lottie');
        // Slide 1, from the .lottie: drawn by lottie-web as an SVG, labelled by its description.
        await expect(animation.getByRole('img')).toHaveAttribute('aria-label', LOTTIE_ALT);
        await expect(animation.locator('svg')).toHaveCount(1);

        // Slide 2, from the .json, comes by itself once slide 1's time is over, and plays by itself.
        await expect(player).toHaveAttribute('data-slide', '2', { timeout: 15_000 });
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ২ / ২');
        await expect(animation.getByRole('img')).toHaveAttribute('aria-label', JSON_LOTTIE.alt);
        await expect(animation.locator('svg')).toHaveCount(1);
        await expect(player.locator('.slide-figure__caption')).toHaveText(JSON_LOTTIE.caption);
        await expect(animation).toHaveAttribute('data-animation', 'playing');
        const moving = await frameOf(animation);
        await expect.poll(() => frameOf(animation), { message: 'the animation moves' }).not.toBe(moving);
        // The ball has rolled a good way (a quarter of its path) before the child pauses.
        await expect.poll(() => ballX(animation), { message: 'the ball rolls on' }).toBeGreaterThan(75);

        // Pause stops the animation and the slide's time together; Play resumes both.
        const playPause = player.getByTestId('slide-play-pause');
        await playPause.click();
        await expect(animation).toHaveAttribute('data-animation', 'paused');
        await expect(player).toHaveAttribute('data-state', 'paused');
        const held = await frameOf(animation);
        const heldX = await ballX(animation);
        expect(held).not.toBe('');
        expect(heldX).toBeGreaterThan(75);
        expect(heldX).toBeLessThan(BALL.nearEnd);
        await page.waitForTimeout(1_500);
        expect(await frameOf(animation), 'a paused animation keeps its frame').toBe(held);
        expect(await player.getAttribute('data-slide'), 'a paused deck stays on its slide').toBe('2');
        await playPause.click();
        await expect(animation).toHaveAttribute('data-animation', 'playing');
        await expect(player).toHaveAttribute('data-state', 'playing');
        await expect.poll(() => frameOf(animation), { message: 'the animation moves on' }).not.toBe(held);
        expect(await ballX(animation), 'it resumes where it was, not from the start').toBeGreaterThanOrEqual(heldX);

        // The deck ends by itself once the 6-second animation is over.
        await expect(player.getByTestId('slide-end')).toBeVisible({ timeout: 20_000 });
        await expect(player).toHaveAttribute('data-state', 'ended');

        // What the player did, change by change: each animation played to its end before its slide moved on.
        const samples = await playerLog(page);
        const first = samples.findIndex((sample) => sample.animation !== null);
        const second = samples.findIndex((sample, index) => index > first && sample.slide === '2');
        const end = samples.findIndex((sample, index) => index > second && sample.state === 'ended');
        expect(first, 'the animation deck was recorded').toBeGreaterThanOrEqual(0);
        expect(second).toBeGreaterThan(first);
        expect(end).toBeGreaterThan(second);
        const slideOne = samples.slice(first, second);
        const slideTwo = samples.slice(second, end);
        expect(slideOne.every((sample) => sample.slide === '1' && sample.mode === 'autoplay')).toBe(true);
        expect(animationStates(slideOne).filter((state) => state !== 'loading' && state !== 'still')).toEqual([
            'playing',
            'ended',
        ]);
        expect(samples[second]!.at - samples[first]!.at, 'slide 1 holds for its 5 s').toBeGreaterThanOrEqual(5_000);
        expect(animationStates(slideTwo).filter((state) => state !== 'loading' && state !== 'still')).toEqual([
            'playing',
            'paused',
            'playing',
            'ended',
        ]);
        const pausedAt = slideTwo.find((sample) => sample.state === 'paused')!;
        const resumedAt = slideTwo.find((sample) => sample.at > pausedAt.at && sample.state === 'playing')!;
        const unpaused = samples[end]!.at - samples[second]!.at - (resumedAt.at - pausedAt.at);
        expect(unpaused, 'slide 2 holds for its 6 s animation, not its own 3 s').toBeGreaterThanOrEqual(6_000);
        // Resumed, the animation plays only what was left of it: a restart would play its whole 6 s again.
        const playedFrom = slideTwo.find((sample) => sample.animation === 'playing')!;
        const endedAt = slideTwo.find((sample) => sample.at > resumedAt.at && sample.animation === 'ended')!;
        const before = pausedAt.at - playedFrom.at;
        expect(before, 'it played for a while before the pause').toBeGreaterThan(1_000);
        expect(endedAt.at - resumedAt.at, 'after Play, only the rest of the animation').toBeLessThan(
            6_000 - before + 1_000,
        );

        // Every frame drawn, ball by ball: on slide 1 the .lottie's ball rolled from the left to the right, never
        // back; on slide 2, after the pause, the ball never went back to the start.
        const frames = await frameLog(page);
        const rolled = frames
            .filter((frame) => frame.slide === '1' && frame.animation === 'playing')
            .map((frame) => frame.x!);
        expect(rolled.length, 'the .lottie animation drew its frames').toBeGreaterThan(10);
        expect(Math.min(...rolled)).toBeLessThan(BALL.start + 10);
        expect(Math.max(...rolled)).toBeGreaterThan(BALL.nearEnd);
        expect(
            rolled.every((x, index) => index === 0 || x >= rolled[index - 1]! - 0.01),
            'the ball only moves forward',
        ).toBe(true);
        const afterPause = frames
            .filter((frame) => frame.slide === '2' && frame.at > pausedAt.at)
            .map((frame) => frame.x!);
        expect(afterPause.length, 'frames drawn after the pause').toBeGreaterThan(10);
        expect(Math.min(...afterPause), 'never back to the start after Play').toBeGreaterThanOrEqual(heldX - 0.01);
        expect(Math.max(...afterPause)).toBeGreaterThan(BALL.nearEnd);

        // The Lottie data came from this run's own route as JSON, privately, fetched by the page; lottie-web from
        // the application's own build.
        for (const slide of slides) {
            await expectPrivateStream(streams, slide.visual.url, 'application/json');
            const requests = log.filter((request) => request.url === `${ORIGIN}${slide.visual.url}`);
            expect(requests.length).toBeGreaterThan(0);
            expect(requests.every((request) => request.resourceType === 'fetch')).toBe(true);
        }

        expect(log.filter((request) => request.url === `${ORIGIN}${lottieFile()}`).length).toBeGreaterThan(0);
    });

    test('with reduced motion the animation deck shows each still picture until the child plays it', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await signIn(page, studentUsername, STUDENT.password, 'username');
        await resumeRun(page);
        expect(await page.evaluate(() => window.matchMedia('(prefers-reduced-motion: reduce)').matches)).toBe(true);
        const player = page.getByTestId('slide-player');
        await expect(page.getByTestId('variant-heading')).toHaveText('জীবনের উদাহরণে');
        await expect(player).toHaveAttribute('data-state', 'choosing');
        await watchPlayer(page);
        await player.getByTestId('slide-start-autoplay').click();
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        await expect(player).toHaveAttribute('data-slide', '1');
        const animation = player.getByTestId('slide-lottie');
        const toggle = animation.getByRole('button');

        // Slide 1: the .lottie's still picture (its last frame), with the control that plays it.
        await expect(animation).not.toHaveAttribute('data-animation', 'loading', { timeout: 20_000 });
        await expect(animation).toHaveAttribute('data-animation', 'still');
        await expect(animation.getByRole('img')).toHaveAttribute('aria-label', LOTTIE_ALT);
        await expect(animation.locator('svg')).toHaveCount(1);
        await expect(toggle).toHaveText('ছবি চালু');
        await expect(toggle).toHaveAttribute('aria-pressed', 'false');
        const still = await frameOf(animation);
        expect(still, 'lottie-web drew the still picture').not.toBe('');
        expect(await ballX(animation), 'the still picture is the last frame').toBeGreaterThan(BALL.nearEnd);
        await page.waitForTimeout(800);
        expect(await frameOf(animation), 'a still picture does not move').toBe(still);

        // The deck still moves on by itself, to slide 2's still picture.
        await expect(player).toHaveAttribute('data-slide', '2', { timeout: 15_000 });
        await expect(animation).not.toHaveAttribute('data-animation', 'loading', { timeout: 20_000 });
        await expect(animation).toHaveAttribute('data-animation', 'still');
        await expect(animation.getByRole('img')).toHaveAttribute('aria-label', JSON_LOTTIE.alt);
        await expect(toggle).toHaveText('ছবি চালু');

        // The child turns "by itself" off; nothing has played by itself so far.
        const autoplay = player.getByTestId('slide-autoplay-toggle');
        await autoplay.click();
        await expect(autoplay).toHaveAttribute('aria-pressed', 'false');
        await expect(player).toHaveAttribute('data-mode', 'manual');
        await expect(player).toHaveAttribute('data-slide', '2');
        expect(animationStates(await playerLog(page))).not.toContain('playing');

        // Slide 2, the .json: its still picture too, the control unpressed, the frame not moving.
        await expect(toggle).toHaveAttribute('aria-pressed', 'false');
        const stillTwo = await frameOf(animation);
        expect(stillTwo, 'lottie-web drew the still picture').not.toBe('');
        expect(await ballX(animation), 'the still picture is the last frame').toBeGreaterThan(BALL.nearEnd);
        await page.waitForTimeout(800);
        expect(await frameOf(animation), 'a still picture does not move').toBe(stillTwo);

        // By hand through the animation deck: Back to the .lottie's still picture and no further, Next to the .json's.
        const previous = player.getByTestId('slide-previous');
        const next = player.getByTestId('slide-next');
        await previous.click();
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ২');
        await expect(previous).toHaveAttribute('aria-disabled', 'true');
        await expect(animation).not.toHaveAttribute('data-animation', 'loading', { timeout: 20_000 });
        await expect(animation).toHaveAttribute('data-animation', 'still');
        await expect(animation.getByRole('img')).toHaveAttribute('aria-label', LOTTIE_ALT);
        await expect(toggle).toHaveAttribute('aria-pressed', 'false');
        expect(await ballX(animation)).toBeGreaterThan(BALL.nearEnd);
        await next.click();
        await expect(player).toHaveAttribute('data-slide', '2');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ২ / ২');
        await expect(animation).not.toHaveAttribute('data-animation', 'loading', { timeout: 20_000 });
        await expect(animation).toHaveAttribute('data-animation', 'still');
        await expect(animation.getByRole('img')).toHaveAttribute('aria-label', JSON_LOTTIE.alt);
        await expect(player.locator('.slide-figure__caption')).toHaveText(JSON_LOTTIE.caption);
        await expect(toggle).toHaveAttribute('aria-pressed', 'false');
        expect(animationStates(await playerLog(page))).not.toContain('playing');

        // Asked for, the picture plays; asked again, it pauses.
        await toggle.click();
        await expect(animation).toHaveAttribute('data-animation', 'playing');
        await expect(toggle).toHaveText('বিরতি');
        await expect(toggle).toHaveAttribute('aria-pressed', 'true');
        const from = await frameOf(animation);
        await expect.poll(() => frameOf(animation), { message: 'the animation moves' }).not.toBe(from);
        await toggle.click();
        await expect(animation).toHaveAttribute('data-animation', 'paused');
        await expect(toggle).toHaveText('ছবি চালু');
        await expect(player).toHaveAttribute('data-slide', '2');
        await expectLottieContained(page, animation, player, { square: true });
        await shot(
            page,
            'student-plays-animation-deck',
            'A student plays an animation deck with reduced motion: a still picture until the child plays it',
            STUDENT_ROLE,
        );
    });

    test('the student pauses and resumes the .lottie animation too: its frame stays while paused and its slide waits', async ({
        page,
    }) => {
        test.setTimeout(120_000);
        // The learner's slide player runs with its animations, as in the learning flow.
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await signIn(page, studentUsername, STUDENT.password, 'username');
        await resumeRun(page);
        const player = page.getByTestId('slide-player');
        const animation = player.getByTestId('slide-lottie');
        const playPause = player.getByTestId('slide-play-pause');
        await expect(page.getByTestId('variant-heading')).toHaveText('জীবনের উদাহরণে');
        await expect(player).toHaveAttribute('data-state', 'choosing');
        await watchPlayer(page);

        // By itself: slide 1, the 2-second animation from the .lottie, starts playing from the left.
        await player.getByTestId('slide-start-autoplay').click();
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(animation.getByRole('img')).toHaveAttribute('aria-label', LOTTIE_ALT);
        await expect(animation).toHaveAttribute('data-animation', 'playing', { timeout: 20_000 });
        await expect
            .poll(() => ballX(animation), { message: 'the ball sets off', intervals: [50] })
            .toBeGreaterThan(BALL.start + 5);

        // Pause: the animation stops on its frame, mid-way, and so does the slide's time.
        await playPause.click();
        await expect(animation).toHaveAttribute('data-animation', 'paused');
        await expect(player).toHaveAttribute('data-state', 'paused');
        const held = await frameOf(animation);
        const heldX = await ballX(animation);
        expect(held).not.toBe('');
        expect(heldX, 'paused after it set off').toBeGreaterThan(BALL.start);
        expect(heldX, 'paused before its end').toBeLessThan(BALL.nearEnd);
        await page.waitForTimeout(1_500);
        expect(await frameOf(animation), 'a paused animation keeps its frame').toBe(held);
        expect(await ballX(animation)).toBe(heldX);
        // (Context: early in its 5 s the slide would still be here anyway; the late pause below tests the hold.)
        expect(await player.getAttribute('data-slide'), 'a paused deck stays on its slide').toBe('1');
        expect(await animation.getAttribute('data-animation')).toBe('paused');

        // Play: it moves on from where it was, never from the start, and plays to its end.
        await playPause.click();
        await expect(animation).toHaveAttribute('data-animation', 'playing');
        await expect(player).toHaveAttribute('data-state', 'playing');
        await expect.poll(() => frameOf(animation), { message: 'the animation moves on' }).not.toBe(held);
        expect(await ballX(animation), 'it resumes where it was').toBeGreaterThanOrEqual(heldX);
        await expect(animation).toHaveAttribute('data-animation', 'ended', { timeout: 10_000 });
        expect(await ballX(animation), 'it stops at its last frame').toBeGreaterThan(BALL.nearEnd);

        // Pause again late in the slide's 5 s (4 s in, the first pause aside, timed in the page): the slide stays
        // for 3 s, well past the rest of its 5 s and the 800 ms gap; after Play the deck moves on once that rest is
        // over.
        await page.waitForFunction(
            () => {
                const samples = (window as unknown as { vthPlayer: PlayerSample[] }).vthPlayer;
                const start = samples.findIndex((sample) => sample.slide === '1' && sample.animation !== null);
                const paused = samples.find((sample, index) => index > start && sample.animation === 'paused');
                const resumed = samples.find(
                    (sample) => paused !== undefined && sample.at > paused.at && sample.animation === 'playing',
                );

                return (
                    start >= 0 &&
                    paused !== undefined &&
                    resumed !== undefined &&
                    performance.now() - samples[start]!.at - (resumed.at - paused.at) >= 4_000
                );
            },
            null,
            { polling: 'raf', timeout: 10_000 },
        );
        expect(await player.getAttribute('data-slide'), 'still slide 1, 4 s into its 5 s').toBe('1');
        await playPause.click();
        await expect(player).toHaveAttribute('data-state', 'paused');
        await page.waitForTimeout(3_000);
        expect(await player.getAttribute('data-slide'), 'paused late, slide 1 stays past the rest of its 5 s').toBe(
            '1',
        );
        expect(await player.getAttribute('data-state')).toBe('paused');
        expect(await animation.getAttribute('data-animation'), 'the ended animation stays ended').toBe('ended');
        await playPause.click();
        await expect(player).toHaveAttribute('data-state', 'playing');
        await expect(player).toHaveAttribute('data-slide', '2', { timeout: 15_000 });

        // What the player did, change by change, and every frame drawn: slide 1's animation played, paused and
        // played again to its end; while paused no frame moved; after Play the ball never went back; the slide
        // still held its 5 s, not counting the pauses, and no more than the rest of it after each Play.
        const samples = await playerLog(page);
        const first = samples.findIndex((sample) => sample.slide === '1' && sample.animation !== null);
        const second = samples.findIndex((sample, index) => index > first && sample.slide === '2');
        expect(first, 'the animation slide was recorded').toBeGreaterThanOrEqual(0);
        expect(second).toBeGreaterThan(first);
        const slideOne = samples.slice(first, second);
        expect(slideOne.every((sample) => sample.slide === '1' && sample.mode === 'autoplay')).toBe(true);
        expect(animationStates(slideOne).filter((state) => state !== 'loading' && state !== 'still')).toEqual([
            'playing',
            'paused',
            'playing',
            'ended',
        ]);
        const pausedAt = slideOne.find((sample) => sample.animation === 'paused')!;
        const resumedAt = slideOne.find((sample) => sample.at > pausedAt.at && sample.animation === 'playing')!;
        expect(pausedAt.state).toBe('paused');
        expect(resumedAt.at - pausedAt.at, 'paused for 1.5 s').toBeGreaterThanOrEqual(1_500);
        const pausedLate = slideOne.find((sample) => sample.at > resumedAt.at && sample.state === 'paused');
        const resumedLate = slideOne.find(
            (sample) => pausedLate !== undefined && sample.at > pausedLate.at && sample.state === 'playing',
        );
        expect(pausedLate, 'slide 1 was paused again, late').toBeTruthy();
        expect(resumedLate, 'and played again').toBeTruthy();
        expect(pausedLate!.animation, 'after its animation had ended').toBe('ended');
        const firstPause = resumedAt.at - pausedAt.at;
        const latePause = resumedLate!.at - pausedLate!.at;
        const lateInSlide = pausedLate!.at - samples[first]!.at - firstPause;
        expect(lateInSlide, 'paused again 4 s into its 5 s').toBeGreaterThanOrEqual(3_900);
        expect(lateInSlide, 'with some of its 5 s still left').toBeLessThan(4_500);
        expect(latePause, 'paused for 3 s, past the rest of its 5 s and the gap').toBeGreaterThanOrEqual(3_000);
        const shown = samples[second]!.at - samples[first]!.at - firstPause - latePause;
        expect(shown, 'slide 1 holds for its 5 s, the pauses aside').toBeGreaterThanOrEqual(5_000);
        expect(shown, 'after each Play only the rest of its 5 s, then the gap').toBeLessThanOrEqual(5_000 + 800 + 500);
        const frames = (await frameLog(page)).filter((frame) => frame.slide === '1');
        const whilePaused = frames.filter((frame) => frame.at > pausedAt.at && frame.at < resumedAt.at);
        expect(
            whilePaused.filter((frame) => Math.abs(frame.x! - heldX) > 0.01),
            'no frame moved while paused',
        ).toEqual([]);
        const afterPlay = frames.filter((frame) => frame.at > resumedAt.at).map((frame) => frame.x!);
        expect(afterPlay.length, 'frames drawn after Play').toBeGreaterThan(5);
        expect(Math.min(...afterPlay), 'never back to the start after Play').toBeGreaterThanOrEqual(heldX - 0.01);
        expect(Math.max(...afterPlay)).toBeGreaterThan(BALL.nearEnd);
    });

    test('the student plays the PDF and PowerPoint deck by hand and by itself', async ({ page }) => {
        test.setTimeout(180_000);
        const streams = runMediaResponses(page);
        await signIn(page, studentUsername, STUDENT.password, 'username');
        await resumeRun(page);
        const player = page.getByTestId('slide-player');
        await expect(page.getByTestId('variant-heading')).toHaveText('জীবনের উদাহরণে');
        await player.getByTestId('slide-start-manual').click();
        await expect(player).toHaveAttribute('data-mode', 'manual');

        // "I didn't understand" brings the small-steps explanation: three PDF pages, then three PowerPoint slides.
        const smallSteps = await explainAgain(page);
        expect(smallSteps.run.current_variant).toBe('small_steps');
        expect(smallSteps.variant.deck.source).toBe('slides');
        const slides = smallSteps.variant.deck.slides as DeliveredSlideView[];
        expect(
            slides.map((slide) => [
                slide.kind,
                slide.hold_ms,
                slide.alt,
                slide.caption,
                slide.transcript,
                slide.narration,
                slide.visual.mime_type,
            ]),
        ).toEqual([
            ['image', 8000, PDF_ALTS[0], null, null, null, 'image/webp'],
            ['image', 8000, pdfAltTwo, null, null, null, 'image/webp'],
            ['image', 8000, PDF_ALTS[2], null, null, null, 'image/webp'],
            ['image', 8000, PPTX.alts[0], PPTX.notes1, null, null, 'image/webp'],
            ['image', 8000, PPTX.alts[1], PPTX.notes2, null, null, 'image/webp'],
            ['image', 8000, PPTX.alts[2], PPTX.caption3, null, null, 'image/webp'],
        ]);
        expect(pdfAltTwo).toContain('Test page 2');

        // The PDF pages keep the 4:3 page of the PDF (400 × 300 points); the PowerPoint slides are 16:9.
        for (const slide of slides.slice(0, 3)) {
            expect(Math.abs(slide.visual.width! / slide.visual.height! - 4 / 3)).toBeLessThan(0.01);
        }

        for (const slide of slides.slice(3)) {
            expect(Math.abs(slide.visual.width! / slide.visual.height! - 16 / 9)).toBeLessThan(0.01);
        }

        slides.forEach((slide) => expect(slide.visual.url).toMatch(runMediaUrl()));

        await expect(page.getByTestId('variant-heading')).toHaveText('ছোট ছোট ধাপে');
        await expect(player).toHaveAttribute('data-source', 'slides');
        await expect(player).toHaveAttribute('data-mode', 'manual');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ৬');
        const previous = player.getByTestId('slide-previous');
        const next = player.getByTestId('slide-next');
        const picture = player.locator('.slide-figure__image');
        const notes = player.locator('.slide-figure__caption');
        await expect(previous).toHaveAttribute('aria-disabled', 'true');

        // By hand through the PDF pages, each picture decoded from this run's route.
        for (const index of [0, 1, 2]) {
            if (index > 0) {
                await next.click();
            }

            await expect(player).toHaveAttribute('data-slide', String(index + 1));
            await expect(picture).toHaveAttribute('alt', slides[index]!.alt);
            await expect(picture).toHaveAttribute('src', slides[index]!.visual.url);
            await expect
                .poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth))
                .toBe(slides[index]!.visual.width);
            await expect(notes).toHaveCount(0);
        }

        await previous.click();
        await expect(player).toHaveAttribute('data-slide', '2');
        await expect(picture).toHaveAttribute('alt', pdfAltTwo);
        await previous.click();
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(previous).toHaveAttribute('aria-disabled', 'true');
        await expect(picture).toHaveAttribute('alt', PDF_ALTS[0]!);
        await expect
            .poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth))
            .toBe(slides[0]!.visual.width);
        // The page as the PDF drew it: its blue rectangle (fill 0.12 0.44 0.70) at the middle of its lower part.
        const blue = await pixelOf(picture, 200, 205, 400);
        [31, 112, 179].forEach((channel, index) => expect(Math.abs(blue[index]! - channel)).toBeLessThan(16));
        await shot(
            page,
            'student-plays-pdf-deck',
            'A student plays a deck made from a PDF by hand: each page a picture with its description',
            STUDENT_ROLE,
        );

        // By itself from the last PDF page: it moves on to the first PowerPoint slide after the page's 8 s.
        await next.click();
        await next.click();
        await expect(player).toHaveAttribute('data-slide', '3');
        await watchPlayer(page);
        const autoplay = player.getByTestId('slide-autoplay-toggle');
        await autoplay.click();
        await expect(autoplay).toHaveAttribute('aria-pressed', 'true');
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        await expect(player).toHaveAttribute('data-state', 'playing');
        await expect(player).toHaveAttribute('data-slide', '4', { timeout: 20_000 });
        await expect(picture).toHaveAttribute('alt', PPTX.alts[0]!);
        await expect(notes).toHaveText(PPTX.notes1);
        await expect
            .poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth))
            .toBe(slides[3]!.visual.width);
        const samples = await playerLog(page);
        const started = samples.find((sample) => sample.mode === 'autoplay' && sample.slide === '3');
        const movedOn = samples.find((sample) => sample.slide === '4');
        expect(started, 'autoplay was switched on at page 3').toBeTruthy();
        expect(movedOn, 'the deck moved on to slide 4').toBeTruthy();
        expect(movedOn!.at - started!.at, 'page 3 holds for its 8 s').toBeGreaterThanOrEqual(8_000);
        await autoplay.click();
        await expect(player).toHaveAttribute('data-mode', 'manual');

        for (const slide of slides.slice(0, 4)) {
            await expectPrivateStream(streams, slide.visual.url, 'image/webp');
        }
    });

    test('every slide medium streams privately from this run only: never to a stranger, the Studio route or outside the pinned version', async ({
        page,
        browser,
    }) => {
        test.setTimeout(180_000);
        // A picture in the library that this lesson does not use.
        await signIn(page, AUTHOR_EMAIL, PASSWORD);
        const outside = await uploadMedia(
            page,
            { name: 'outside.png', bytes: pngImage(40, 30), mime: 'image/png' },
            OUTSIDE_LABEL,
        );
        await signIn(page, studentUsername, STUDENT.password, 'username');
        await resumeRun(page);
        await expect(page.getByTestId('lesson-player')).toHaveAttribute('data-stage', 'explaining');
        const fetchJson = (url: string) =>
            page.evaluate(async (target) => {
                const response = await fetch(target, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });

                return {
                    status: response.status,
                    type: response.headers.get('content-type'),
                    body: (await response.json()) as { data?: unknown; code?: string },
                };
            }, url);

        // The run as the student's page reads it: the published version, every medium on this run's route.
        const run = await fetchJson(`/api/v1/institutes/${instituteId}/learning/runs/${runId}`);
        expect(run.status).toBe(200);
        const lesson = (
            run.body.data as {
                lesson: {
                    version_id: string;
                    variants: {
                        variant: string;
                        blocks: { type: string; media?: DeliveredMediaView }[];
                        deck: { slides: (DeliveredSlideView | { kind: 'blocks' })[] };
                    }[];
                };
            }
        ).lesson;
        expect(lesson.version_id).toBe(versionId);
        expect(lesson.variants.map((variant) => variant.variant)).toEqual([
            'primary',
            'simpler_words',
            'drawing',
            'real_life',
            'small_steps',
        ]);
        const media = lesson.variants.flatMap((variant) => [
            ...variant.blocks.flatMap((block) => (block.media ? [block.media] : [])),
            ...variant.deck.slides.flatMap((slide) =>
                slide.kind === 'blocks'
                    ? []
                    : [(slide as DeliveredSlideView).visual, (slide as DeliveredSlideView).narration].filter(
                          (medium): medium is DeliveredMediaView => medium !== null,
                      ),
            ),
        ]);
        // The primary picture; 3 PowerPoint pictures and a narration; a PNG, a JPEG and a narration; 2 animations;
        // 3 PDF pages and 3 PowerPoint pictures.
        expect(media).toHaveLength(16);
        expect(media.filter((medium) => !runMediaUrl().test(medium.url)).map((medium) => medium.url)).toEqual([]);

        // Each is streamed to the student's own session: private, never cached for others, never sniffed, sandboxed.
        for (const medium of media) {
            const streamed = await page.evaluate(async (url) => {
                const response = await fetch(url, { credentials: 'same-origin' });
                const bytes = new Uint8Array(await response.arrayBuffer());

                return {
                    status: response.status,
                    type: response.headers.get('content-type'),
                    cache: response.headers.get('cache-control'),
                    sniff: response.headers.get('x-content-type-options'),
                    policy: response.headers.get('content-security-policy'),
                    disposition: response.headers.get('content-disposition'),
                    head: Array.from(bytes.slice(0, 12)),
                    size: bytes.length,
                    keys:
                        response.headers.get('content-type') === 'application/json'
                            ? Object.keys(JSON.parse(new TextDecoder().decode(bytes)) as object)
                            : null,
                };
            }, medium.url);
            expect(streamed.status, medium.url).toBe(200);
            expect(streamed.type).toBe(medium.mime_type);
            expect(streamed.cache).toContain('private');
            expect(streamed.cache).toContain('no-cache');
            expect(streamed.sniff).toBe('nosniff');
            expect(streamed.policy).toContain('sandbox');
            expect(streamed.disposition).toMatch(/^inline;/);
            expect(streamed.size).toBeGreaterThan(0);

            if (medium.mime_type === 'image/webp') {
                expect(Buffer.from(streamed.head.slice(0, 4)).toString('latin1')).toBe('RIFF');
                expect(Buffer.from(streamed.head.slice(8, 12)).toString('latin1')).toBe('WEBP');
            } else if (medium.mime_type === 'audio/mpeg') {
                expect(streamed.head.slice(0, 2)).toEqual([0xff, 0xfb]);
            } else {
                expect(medium.mime_type).toBe('application/json');
                expect(streamed.keys).toEqual(expect.arrayContaining(['v', 'fr', 'ip', 'op', 'w', 'h', 'layers']));
            }
        }

        // The Studio's route for the same file is closed to the student.
        const visual = media.find((medium) => medium.mime_type === 'image/webp')!;
        const studio = await fetchJson(`/api/v1/admin/media/${visual.id}/file`);
        expect(studio.status).toBe(403);
        expect(studio.type).toContain('application/json');
        expect(studio.body.code).toBe('auth.forbidden');

        // A medium outside the run's pinned version, and one that does not exist, are not found on the run's route.
        const base = `/api/v1/institutes/${instituteId}/learning/runs/${runId}/media`;

        for (const id of [outside, '01jzzzzzzzzzzzzzzzzzzzzzzz']) {
            const refused = await fetchJson(`${base}/${id}`);
            expect(refused.status, id).toBe(404);
            expect(refused.type).toContain('application/json');
            expect(refused.body.code).toBe('resource.not_found');
        }

        // Without the student's session, the file is not given: neither to a page's fetch nor to opening the URL.
        const stranger = await browser.newContext({ baseURL: ORIGIN });

        try {
            const other = await stranger.newPage();
            await other.goto('/login');
            const anonymous = await other.evaluate(async (url) => {
                const response = await fetch(url, { credentials: 'same-origin' });

                return {
                    status: response.status,
                    type: response.headers.get('content-type'),
                    code: ((await response.json()) as { code?: string }).code,
                };
            }, visual.url);
            expect(anonymous).toEqual({ status: 401, type: 'application/json', code: 'auth.unauthenticated' });
            const opened = await other.goto(visual.url);
            expect(opened!.status()).toBe(401);
            expect(await opened!.headerValue('content-type')).toBe('application/json');
        } finally {
            await stranger.close();
        }
    });

    test("a new draft of the lesson never reaches the student's open run: it keeps the published version", async ({
        page,
    }) => {
        test.setTimeout(180_000);
        await staffSession(page, AUTHOR_EMAIL, PASSWORD);
        await page.goto(`/admin/content-versions/${versionId}`);
        const title = page.getByRole('heading', { level: 1 });
        await expect(title).toHaveText(`${LESSON}: সংস্করণ ১`);
        const workflow = page.getByTestId('workflow-bar');
        await expect(workflow).toContainText('প্রকাশিত');
        await workflow.locator('button[data-action="new_version"]').click();
        const dialog = page.getByRole('dialog', { name: 'নতুন সংস্করণ শুরু করবেন?' });
        await expect(dialog).toBeVisible();
        await dialog.getByRole('button', { name: 'নতুন সংস্করণ', exact: true }).click();
        await expect(page).toHaveURL(/\/admin\/content-versions\/[0-9a-z]{26}$/i);
        await expect(title).toHaveText(`${LESSON}: সংস্করণ ২`);
        draftId = new URL(page.url()).pathname.split('/').pop()!;
        expect(draftId).not.toBe(versionId);

        // The author changes the first picture's caption and adds a picture, and saves without submitting.
        const editor = await premade(page, 'ছবি এঁকে', 'drawing');
        const rows = editor.getByTestId('slide-row');
        await expect(rows).toHaveCount(2);
        await expect(field(page, 'slides.drawing.0.translations.bn.caption')).toHaveValue(DRAWING.caption1);
        await field(page, 'slides.drawing.0.translations.bn.caption').fill(DRAFT.caption);
        await editor
            .getByTestId('slide-import-images')
            .setInputFiles({ name: DRAFT.picture, mimeType: 'image/png', buffer: pngImage(48, 36) });
        await expect(rows).toHaveCount(3);
        await field(page, 'slides.drawing.2.translations.bn.alt').fill(DRAFT.alt);
        await field(page, 'slides.drawing.2.hold_seconds').fill('৮');
        await saveLesson(page);
        await expect(workflow).toContainText('খসড়া');

        type SlideRow = { translations: { bn: { visual_media_id: string; caption: string | null } } };
        const draft = await ok(await call(page, 'GET', `/api/v1/admin/content-versions/${draftId}`));
        expect(draft.status).toBe('draft');
        expect(draft.version_number).toBe(2);
        expect((draft.slides.drawing as SlideRow[]).map((slide) => slide.translations.bn.caption)).toEqual([
            DRAFT.caption,
            null,
            null,
        ]);
        draftPicture = (draft.slides.drawing as SlideRow[])[2]!.translations.bn.visual_media_id;
        expect(draftPicture).toMatch(/^[0-9a-z]{26}$/i);
        const published = await detail(page);
        expect(published.status).toBe('published');
        expect((published.slides.drawing as SlideRow[]).map((slide) => slide.translations.bn.caption)).toEqual([
            DRAWING.caption1,
            null,
        ]);

        // The student opens the lesson again: the same run is resumed (200, not a new run's 201), still on the
        // published version. (A run started while the draft exists is the next test's.)
        await signIn(page, studentUsername, STUDENT.password, 'username');
        await page.goto(`/student/${instituteId}/learn/subjects/${classSubjectId}`);
        const start = page.waitForResponse(
            (response) =>
                response.request().method() === 'POST' &&
                /\/class-subjects\/[0-9a-z]{26}\/lessons\/[0-9a-z]{26}\/runs$/i.test(new URL(response.url()).pathname),
        );
        await page.getByRole('link', { name: LESSON }).click();
        const started = await start;
        expect(started.status(), 'the open run is resumed').toBe(200);
        expect((await started.json()).data.id).toBe(runId);
        await expect(page).toHaveURL(new RegExp(`${runPath()}$`));
        const player = page.getByTestId('slide-player');
        await expect(page.getByTestId('variant-heading')).toHaveText('ছোট ছোট ধাপে');
        const run = await page.evaluate(async (url) => {
            const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });

            return { status: response.status, text: await response.text() };
        }, `/api/v1/institutes/${instituteId}/learning/runs/${runId}`);
        expect(run.status).toBe(200);
        const lesson = (
            JSON.parse(run.text) as {
                data: {
                    lesson: {
                        version_id: string;
                        version_number: number;
                        variants: { variant: string; deck: { slides: DeliveredSlideView[] } }[];
                    };
                };
            }
        ).data.lesson;
        expect(lesson.version_id).toBe(versionId);
        expect(lesson.version_number).toBe(1);
        expect(
            lesson.variants
                .find((variant) => variant.variant === 'drawing')!
                .deck.slides.map((slide) => [slide.alt, slide.caption]),
        ).toEqual([
            [DRAWING.alt1, DRAWING.caption1],
            [DRAWING.alt2, null],
        ]);
        expect(run.text).not.toContain(DRAFT.caption);
        expect(run.text).not.toContain(DRAFT.alt);
        expect(run.text).not.toContain(draftPicture);
        expect(run.text).not.toContain(draftId);

        // The draft's new picture is not this run's: its media route answers 404.
        const refused = await page.evaluate(async (url) => {
            const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });

            return { status: response.status, code: ((await response.json()) as { code?: string }).code };
        }, `/api/v1/institutes/${instituteId}/learning/runs/${runId}/media/${draftPicture}`);
        expect(refused).toEqual({ status: 404, code: 'resource.not_found' });

        // In the player, "I didn't understand" goes round to the drawing deck again, exactly as published.
        await player.getByTestId('slide-start-manual').click();
        const simpler = await explainAgain(page);
        expect(simpler.run.current_variant).toBe('simpler_words');
        const drawing = await explainAgain(page);
        expect(drawing.run.current_variant).toBe('drawing');
        expect((drawing.variant.deck.slides as DeliveredSlideView[]).map((slide) => slide.caption)).toEqual([
            DRAWING.caption1,
            null,
        ]);
        await expect(page.getByTestId('variant-heading')).toHaveText('ছবি এঁকে');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ২');
        await expect(player.locator('.slide-figure__caption')).toHaveText(DRAWING.caption1);
        await expect(player).not.toContainText(DRAFT.caption);
        await player.getByTestId('slide-next').click();
        await expect(player).toHaveAttribute('data-slide', '2');
        await expect(player.locator('.slide-figure__image')).toHaveAttribute('alt', DRAWING.alt2);
        await player.getByTestId('slide-next').click();
        await expect(player.getByTestId('slide-end')).toBeVisible();
    });

    test('a classmate who starts the lesson while the draft exists gets a new run on the published version, and nothing of the first run', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        // The previous test's version 2 is still a draft, newer than the published version 1.
        await staffSession(page, AUTHOR_EMAIL, PASSWORD);
        const draft = await ok(await call(page, 'GET', `/api/v1/admin/content-versions/${draftId}`));
        expect([draft.status, draft.version_number]).toEqual(['draft', 2]);
        expect((await detail(page)).status).toBe('published');

        // The head enrols a classmate in the same section; the classmate signs in and sets a password.
        await signIn(page, STUDENT.headPhone, STUDENT.headPassword);
        const classmate = await createStudent(page, instituteId, STUDENT.headPassword, CLASSMATE.name);
        await ok(
            await call(page, 'POST', `/api/v1/institutes/${instituteId}/enrollments`, {
                membership_id: classmate.membershipId,
                class_section_id: sectionId,
            }),
        );
        await signIn(page, classmate.username, classmate.temporaryPassword, 'username');
        await changeFirstPassword(page, classmate.temporaryPassword, CLASSMATE.password);
        await rememberSession(page, classmate.username);

        // The classmate opens the lesson for the first time: a new run (201), pinned to the published version.
        await page.goto(`/student/${instituteId}/learn/subjects/${classSubjectId}`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('ইংরেজি — তৃতীয় শ্রেণি');
        const start = page.waitForResponse(
            (response) =>
                response.request().method() === 'POST' &&
                /\/class-subjects\/[0-9a-z]{26}\/lessons\/[0-9a-z]{26}\/runs$/i.test(new URL(response.url()).pathname),
        );
        await page.getByRole('link', { name: LESSON }).click();
        const started = await start;
        expect(started.status(), 'a new run is started').toBe(201);
        const startText = await started.text();
        const created = (JSON.parse(startText) as { data: RunView }).data;
        const classmateRun = created.id;
        expect(classmateRun).toMatch(/^[0-9a-z]{26}$/i);
        expect(classmateRun).not.toBe(runId);
        expect(created.current_variant).toBe('primary');
        expect([created.lesson.version_id, created.lesson.version_number]).toEqual([versionId, 1]);
        await expect(page).toHaveURL(new RegExp(`${runPath(classmateRun)}$`));
        const streams = runMediaResponses(page, classmateRun);

        // The run as the classmate's page reads it: version 1, with only the explanation seen so far (the others come
        // with "I didn't understand"), and nothing of the draft.
        const run = await readRun(page, classmateRun);
        expect([run.data.lesson.version_id, run.data.lesson.version_number]).toEqual([versionId, 1]);
        expect(run.data.lesson.variants.map((variant) => variant.variant)).toEqual(['primary']);
        const draftOnly = [DRAFT.caption, DRAFT.alt, draftPicture, draftId];

        for (const text of [startText, run.text]) {
            draftOnly.forEach((value) => expect(text).not.toContain(value));
        }

        // In the player: the primary explanation first; "I didn't understand" twice brings the drawing deck, as
        // published, every picture from the classmate's own run.
        const player = page.getByTestId('slide-player');
        const picture = player.locator('.slide-figure__image');
        await expect(page.getByTestId('lesson-player')).toHaveAttribute('data-stage', 'explaining');
        await expect(page.getByTestId('variant-heading')).toHaveText('পাঠের ব্যাখ্যা');
        await expect(player).toHaveAttribute('data-state', 'choosing');
        await player.getByTestId('slide-start-manual').click();
        await expect(player).toHaveAttribute('data-source', 'blocks');
        const simpler = await explainAgain(page, classmateRun);
        expect(simpler.run.current_variant).toBe('simpler_words');
        const drawing = await explainAgain(page, classmateRun);
        expect(drawing.run.current_variant).toBe('drawing');
        const slides = drawing.variant.deck.slides as DeliveredSlideView[];
        expect(slides.map((slide) => [slide.alt, slide.caption, slide.visual.width])).toEqual([
            [DRAWING.alt1, DRAWING.caption1, 64],
            [DRAWING.alt2, null, DRAWING_JPEG.width],
        ]);
        slides.forEach((slide) => expect(slide.visual.url).toMatch(runMediaUrl(classmateRun)));
        await expect(page.getByTestId('variant-heading')).toHaveText('ছবি এঁকে');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ২');
        await expect(player.locator('.slide-figure__caption')).toHaveText(DRAWING.caption1);
        await expect(player).not.toContainText(DRAFT.caption);
        await expect(picture).toHaveAttribute('src', slides[0]!.visual.url);
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(64);
        await player.getByTestId('slide-next').click();
        await expect(player).toHaveAttribute('data-slide', '2');
        await expect(picture).toHaveAttribute('alt', DRAWING.alt2);
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(DRAWING_JPEG.width);
        await player.getByTestId('slide-next').click();
        await expect(player.getByTestId('slide-end')).toBeVisible();
        await expect(page.locator(`img[alt="${DRAFT.alt}"]`)).toHaveCount(0);
        await expectPrivateStream(streams, slides[0]!.visual.url, 'image/webp');
        await expectPrivateStream(streams, slides[1]!.visual.url, 'image/webp');

        // The run now delivers the three explanations seen, all of version 1: the drawing deck as published.
        const seen = await readRun(page, classmateRun);
        expect([seen.data.lesson.version_id, seen.data.lesson.version_number]).toEqual([versionId, 1]);
        expect(seen.data.lesson.variants.map((variant) => variant.variant)).toEqual([
            'primary',
            'simpler_words',
            'drawing',
        ]);
        expect(
            seen.data.lesson.variants
                .find((variant) => variant.variant === 'drawing')!
                .deck.slides.map((slide) => [slide.alt, slide.caption]),
        ).toEqual([
            [DRAWING.alt1, DRAWING.caption1],
            [DRAWING.alt2, null],
        ]);

        for (const text of [seen.text, JSON.stringify(simpler), JSON.stringify(drawing)]) {
            draftOnly.forEach((value) => expect(text).not.toContain(value));
        }

        const answer = (url: string) =>
            page.evaluate(async (target) => {
                const response = await fetch(target, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });

                return { status: response.status, code: ((await response.json()) as { code?: string }).code };
            }, url);
        const runs = `/api/v1/institutes/${instituteId}/learning/runs`;
        // The draft's new picture is not on the classmate's run either.
        expect(await answer(`${runs}/${classmateRun}/media/${draftPicture}`)).toEqual({
            status: 404,
            code: 'resource.not_found',
        });
        // Nothing of the first student's run reaches the classmate: neither the run nor, through it, the very picture
        // the classmate's own run streams.
        expect(await answer(`${runs}/${runId}`)).toEqual({ status: 404, code: 'resource.not_found' });
        expect(await answer(`${runs}/${runId}/media/${slides[0]!.visual.id}`)).toEqual({
            status: 404,
            code: 'resource.not_found',
        });
    });

    test('the author submits version 2 from the Studio, and the reviewer plays its changed deck and publishes it', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        const version = async (id: string) => ok(await call(page, 'GET', `/api/v1/admin/content-versions/${id}`));

        // The author sends version 2, still a draft, for review from the workflow bar.
        await staffSession(page, AUTHOR_EMAIL, PASSWORD);
        await page.goto(`/admin/content-versions/${draftId}`);
        const title = page.getByRole('heading', { level: 1 });
        await expect(title).toHaveText(`${LESSON}: সংস্করণ ২`);
        const workflow = page.getByTestId('workflow-bar');
        await expect(workflow).toContainText('খসড়া');
        await workflow.locator('button[data-action="submit"]').click();
        const submitDialog = page.getByRole('dialog', { name: 'পর্যালোচনার জন্য জমা দেবেন?' });
        await expect(submitDialog).toBeVisible();
        await submitDialog.getByRole('button', { name: 'পর্যালোচনার জন্য জমা দিন', exact: true }).click();
        await expect(submitDialog).toBeHidden();
        await expect(page.getByText('পাঠটি পর্যালোচনার জন্য জমা দেওয়া হয়েছে।')).toBeVisible();
        await expect(workflow).toContainText('পর্যালোচনায়');
        await expect(workflow.locator('button[data-action="submit"]')).toHaveCount(0);
        expect((await version(draftId)).status).toBe('in_review');
        expect((await version(versionId)).status).toBe('published');

        // The reviewer, another account, plays version 2's changed drawing deck in the preview: the new caption on
        // slide 1 and the new picture on slide 3, from the Studio's own route.
        await staffSession(page, REVIEWER_EMAIL, PASSWORD);
        await page.goto(`/admin/content-versions/${draftId}/preview`);
        await expect(title).toHaveText(`প্রিভিউ: ${LESSON}`);
        await page.getByTestId('preview-as-slides').click();
        const section = page.getByTestId('preview-slides');
        await section.getByRole('tab', { name: 'ছবি এঁকে' }).click();
        await expect(section.getByRole('tab', { name: 'ছবি এঁকে' })).toHaveAttribute('aria-selected', 'true');
        const player = section.getByTestId('slide-player');
        const picture = player.locator('.slide-figure__image');
        await player.getByTestId('slide-start-manual').click();
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ৩');
        await expect(player.locator('.slide-figure__caption')).toHaveText(DRAFT.caption);
        await player.getByTestId('slide-next').click();
        await expect(player).toHaveAttribute('data-slide', '2');
        await player.getByTestId('slide-next').click();
        await expect(player).toHaveAttribute('data-slide', '3');
        await expect(picture).toHaveAttribute('alt', DRAFT.alt);
        await expect(picture).toHaveAttribute('src', `/api/v1/admin/media/${draftPicture}/file`);
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(48);

        // Four eyes: the reviewer publishes it from the workflow bar; version 1 is superseded.
        await page.getByTestId('workflow-bar').locator('button[data-action="publish"]').click();
        const dialog = page.getByRole('dialog', { name: 'প্রকাশ করবেন?' });
        await expect(dialog).toBeVisible();
        expect(await violations(page)).toEqual([]);
        await dialog.getByRole('button', { name: 'প্রকাশ করুন', exact: true }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('পাঠটি প্রকাশ করা হয়েছে।')).toBeVisible();
        const published = await version(draftId);
        expect([published.status, published.version_number]).toEqual(['published', 2]);
        expect((await version(versionId)).status, 'version 1 is superseded').toBe('superseded');
    });

    test("after version 2 is published, the first student's open run keeps version 1, and a newcomer's first run gets version 2", async ({
        page,
    }) => {
        test.setTimeout(240_000);
        const runs = `/api/v1/institutes/${instituteId}/learning/runs`;
        const draftOnly = [DRAFT.caption, DRAFT.alt, draftPicture, draftId];

        // THE OPEN RUN: the first student opens the lesson again and the same run is resumed, still on version 1.
        await signIn(page, studentUsername, STUDENT.password, 'username');
        const streams = runMediaResponses(page);
        await resumeRun(page);
        const run = await readRun(page);
        expect([run.data.lesson.version_id, run.data.lesson.version_number]).toEqual([versionId, 1]);
        expect(run.data.current_variant).toBe('drawing');
        const drawingV1 = run.data.lesson.variants.find((variant) => variant.variant === 'drawing')!.deck.slides;
        expect(drawingV1.map((slide) => [slide.alt, slide.caption, slide.visual.width])).toEqual([
            [DRAWING.alt1, DRAWING.caption1, 64],
            [DRAWING.alt2, null, DRAWING_JPEG.width],
        ]);
        draftOnly.forEach((value) => expect(run.text).not.toContain(value));

        // In the player: version 1's drawing deck, its caption, its pictures streaming privately on this run.
        const player = page.getByTestId('slide-player');
        const picture = player.locator('.slide-figure__image');
        await expect(page.getByTestId('variant-heading')).toHaveText('ছবি এঁকে');
        await expect(player).toHaveAttribute('data-state', 'choosing');
        await player.getByTestId('slide-start-manual').click();
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player.locator('.slide-counter')).toHaveText('স্লাইড ১ / ২');
        await expect(player.locator('.slide-figure__caption')).toHaveText(DRAWING.caption1);
        await expect(player).not.toContainText(DRAFT.caption);
        await expect(picture).toHaveAttribute('src', drawingV1[0]!.visual.url);
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(64);
        await player.getByTestId('slide-next').click();
        await expect(player).toHaveAttribute('data-slide', '2');
        await expect(picture).toHaveAttribute('alt', DRAWING.alt2);
        await expect(picture).toHaveAttribute('src', drawingV1[1]!.visual.url);
        await expect.poll(() => picture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(DRAWING_JPEG.width);
        await player.getByTestId('slide-next').click();
        await expect(player.getByTestId('slide-end')).toBeVisible();
        await expectPrivateStream(streams, drawingV1[0]!.visual.url, 'image/webp');
        await expectPrivateStream(streams, drawingV1[1]!.visual.url, 'image/webp');
        // Version 1's narration still streams on this run, privately; version 2's new picture does not.
        const narration = await pageGet(page, drawingV1[0]!.narration!.url);
        expect(narration).toMatchObject({ status: 200, type: 'audio/mpeg', sniff: 'nosniff' });
        expect(narration.cache).toContain('private');
        expect(await pageGet(page, `${runs}/${runId}/media/${draftPicture}`)).toMatchObject({
            status: 404,
            code: 'resource.not_found',
        });

        // THE NEWCOMER: the head enrols a third student in the same section, who signs in and sets a password.
        await signIn(page, STUDENT.headPhone, STUDENT.headPassword);
        const newcomer = await createStudent(page, instituteId, STUDENT.headPassword, NEWCOMER.name);
        await ok(
            await call(page, 'POST', `/api/v1/institutes/${instituteId}/enrollments`, {
                membership_id: newcomer.membershipId,
                class_section_id: sectionId,
            }),
        );
        await signIn(page, newcomer.username, newcomer.temporaryPassword, 'username');
        await changeFirstPassword(page, newcomer.temporaryPassword, NEWCOMER.password);
        await rememberSession(page, newcomer.username);

        // The newcomer opens the lesson from the subject page for the first time: a new run (201) on version 2.
        await page.goto(`/student/${instituteId}/learn/subjects/${classSubjectId}`);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('ইংরেজি — তৃতীয় শ্রেণি');
        const start = page.waitForResponse(
            (response) =>
                response.request().method() === 'POST' &&
                /\/class-subjects\/[0-9a-z]{26}\/lessons\/[0-9a-z]{26}\/runs$/i.test(new URL(response.url()).pathname),
        );
        await page.getByRole('link', { name: LESSON }).click();
        const started = await start;
        expect(started.status(), 'a new run is started').toBe(201);
        const created = (JSON.parse(await started.text()) as { data: RunView }).data;
        const newRun = created.id;
        expect(newRun).toMatch(/^[0-9a-z]{26}$/i);
        expect(newRun).not.toBe(runId);
        expect(created.current_variant).toBe('primary');
        expect([created.lesson.version_id, created.lesson.version_number]).toEqual([draftId, 2]);
        await expect(page).toHaveURL(new RegExp(`${runPath(newRun)}$`));
        const newStreams = runMediaResponses(page, newRun);

        // "I didn't understand" twice brings version 2's drawing deck: the new caption and the new third picture,
        // every medium on the newcomer's own run.
        const newPlayer = page.getByTestId('slide-player');
        const newPicture = newPlayer.locator('.slide-figure__image');
        await expect(page.getByTestId('variant-heading')).toHaveText('পাঠের ব্যাখ্যা');
        await newPlayer.getByTestId('slide-start-manual').click();
        const simpler = await explainAgain(page, newRun);
        expect(simpler.run.current_variant).toBe('simpler_words');
        const drawing = await explainAgain(page, newRun);
        expect(drawing.run.current_variant).toBe('drawing');
        const slides = drawing.variant.deck.slides as DeliveredSlideView[];
        expect(slides.map((slide) => [slide.alt, slide.caption, slide.hold_ms, slide.visual.width])).toEqual([
            [DRAWING.alt1, DRAFT.caption, 0, 64],
            [DRAWING.alt2, null, 8000, DRAWING_JPEG.width],
            [DRAFT.alt, null, 8000, 48],
        ]);
        expect(slides[2]!.visual.id).toBe(draftPicture);
        slides.forEach((slide) => expect(slide.visual.url).toMatch(runMediaUrl(newRun)));
        await expect(page.getByTestId('variant-heading')).toHaveText('ছবি এঁকে');
        await expect(newPlayer).toHaveAttribute('data-slide', '1');
        await expect(newPlayer.locator('.slide-counter')).toHaveText('স্লাইড ১ / ৩');
        await expect(newPlayer.locator('.slide-figure__caption')).toHaveText(DRAFT.caption);
        await newPlayer.getByTestId('slide-next').click();
        await newPlayer.getByTestId('slide-next').click();
        await expect(newPlayer).toHaveAttribute('data-slide', '3');
        await expect(newPicture).toHaveAttribute('alt', DRAFT.alt);
        await expect(newPicture).toHaveAttribute('src', slides[2]!.visual.url);
        await expect.poll(() => newPicture.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBe(48);
        await expectPrivateStream(newStreams, slides[2]!.visual.url, 'image/webp');

        // The run as the newcomer's page reads it: version 2 throughout.
        const seen = await readRun(page, newRun);
        expect([seen.data.lesson.version_id, seen.data.lesson.version_number]).toEqual([draftId, 2]);
        expect(
            seen.data.lesson.variants
                .find((variant) => variant.variant === 'drawing')!
                .deck.slides.map((slide) => [slide.alt, slide.caption]),
        ).toEqual([
            [DRAWING.alt1, DRAFT.caption],
            [DRAWING.alt2, null],
            [DRAFT.alt, null],
        ]);
        // And the first student's run is not the newcomer's to read.
        expect(await pageGet(page, `${runs}/${runId}`)).toMatchObject({ status: 404, code: 'resource.not_found' });
    });

    test('on a slow connection autoplay never cuts an animation short: a Lottie file that arrives late still plays to its end', async ({
        page,
    }) => {
        test.setTimeout(180_000);
        // The learner's slide player runs with its animations, as in the learning flow.
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await signIn(page, studentUsername, STUDENT.password, 'username');
        await resumeRun(page);
        const run = await readRun(page);
        expect([run.data.lesson.version_id, run.data.lesson.version_number]).toEqual([versionId, 1]);
        const animations = run.data.lesson.variants.find((variant) => variant.variant === 'real_life')!.deck.slides;
        expect(animations.map((slide) => [slide.kind, slide.hold_ms, slide.visual.duration_ms, slide.loop])).toEqual([
            ['lottie', 5000, 2000, false],
            ['lottie', 6000, 6000, false],
        ]);

        // The first animation's file reaches the page 4.5 s late: its 2 s can only end after its slide's 5 s.
        const late: number[] = [];
        await page.route(
            (url) => url.pathname === animations[0]!.visual.url,
            async (route) => {
                late.push(Date.now());
                await new Promise((done) => setTimeout(done, LATE_LOTTIE_MS));
                await route.continue();
            },
        );
        const player = page.getByTestId('slide-player');
        const animation = player.getByTestId('slide-lottie');
        await expect(page.getByTestId('variant-heading')).toHaveText('ছবি এঁকে');
        await expect(player).toHaveAttribute('data-state', 'choosing');
        await player.getByTestId('slide-start-autoplay').click();
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        await watchPlayer(page);
        const realLife = await explainAgain(page);
        expect(realLife.run.current_variant).toBe('real_life');
        await expect(page.getByTestId('variant-heading')).toHaveText('জীবনের উদাহরণে');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(animation).toHaveAttribute('data-animation', 'loading');
        await expect(player).toHaveAttribute('data-state', 'playing');

        // By itself to the end: each animation plays to its end on its own slide.
        await expect(player.getByTestId('slide-end')).toBeVisible({ timeout: 40_000 });
        await expect(player).toHaveAttribute('data-state', 'ended');
        expect(late, 'the first animation was fetched once, late').toHaveLength(1);

        const samples = await playerLog(page);
        const first = samples.findIndex((sample) => sample.slide === '1' && sample.animation === 'loading');
        const second = samples.findIndex((sample, index) => index > first && sample.slide === '2');
        const end = samples.findIndex((sample, index) => index > second && sample.state === 'ended');
        expect(first, 'the animation deck was recorded').toBeGreaterThanOrEqual(0);
        expect(second, 'the deck moved on to slide 2').toBeGreaterThan(first);
        expect(end, 'and ended').toBeGreaterThan(second);
        const slideOne = samples.slice(first, second);
        expect(slideOne.every((sample) => sample.slide === '1' && sample.mode === 'autoplay')).toBe(true);
        const playing = slideOne.find((sample) => sample.animation === 'playing');
        const ended = slideOne.find((sample) => sample.animation === 'ended');
        expect(playing, 'slide 1 animation played').toBeTruthy();
        expect(playing!.at - samples[first]!.at, 'its file came late').toBeGreaterThanOrEqual(LATE_LOTTIE_MS - 100);
        expect(ended, 'slide 1 animation played to its end on its own slide, never cut off').toBeTruthy();
        expect(animationStates(slideOne).filter((state) => state !== 'loading' && state !== 'still')).toEqual([
            'playing',
            'ended',
        ]);
        expect(ended!.at - playing!.at, 'its whole 2 s').toBeGreaterThanOrEqual(2_000 - 100);
        expect(samples[second]!.at - ended!.at, 'slide 2 only after the end, 800 ms later').toBeGreaterThanOrEqual(750);
        // A file that arrives within the wait is not given up on: the slide moves on 800 ms after the animation's
        // end, long before its 5 s and the 10 s wait for a file that never arrives would be over.
        expect(samples[second]!.at - ended!.at, 'and no later than that').toBeLessThanOrEqual(800 + 500);
        expect(samples[second]!.at - samples[first]!.at, 'before the wait for a missing file').toBeLessThan(
            5_000 + LOTTIE_LOAD_WAIT_MS,
        );
        // (Context, implied by the late file and the whole 2 s above: never before its 5 s.)
        expect(samples[second]!.at - samples[first]!.at, 'and never before its 5 s').toBeGreaterThanOrEqual(5_000);
        const slideTwo = samples.slice(second, end);
        expect(animationStates(slideTwo).filter((state) => state !== 'loading' && state !== 'still')).toEqual([
            'playing',
            'ended',
        ]);

        // Every frame of slide 1: the ball rolled from the left all the way to the right before the slide moved on.
        const rolled = (await frameLog(page))
            .filter((frame) => frame.slide === '1' && frame.at > playing!.at)
            .map((frame) => frame.x!);
        expect(rolled.length, 'the late animation drew its frames').toBeGreaterThan(10);
        expect(Math.min(...rolled)).toBeLessThan(BALL.start + 10);
        expect(Math.max(...rolled), 'it reached its last frame').toBeGreaterThan(BALL.nearEnd);
    });

    test('autoplay does not wait without end for a Lottie file that never arrives: 10 s after its hold the deck moves on', async ({
        page,
    }) => {
        test.setTimeout(150_000);
        // The learner's slide player runs with its animations, as in the learning flow.
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await signIn(page, studentUsername, STUDENT.password, 'username');
        await resumeRun(page);
        const run = await readRun(page);
        expect([run.data.lesson.version_id, run.data.lesson.version_number]).toEqual([versionId, 1]);
        expect(run.data.current_variant).toBe('real_life');
        const animations = run.data.lesson.variants.find((variant) => variant.variant === 'real_life')!.deck.slides;
        expect(animations.map((slide) => [slide.kind, slide.hold_ms, slide.visual.duration_ms, slide.loop])).toEqual([
            ['lottie', 5000, 2000, false],
            ['lottie', 6000, 6000, false],
        ]);

        // The first animation's file never reaches the page: its request is held open and never answered.
        const asked: number[] = [];
        const held: Route[] = [];
        await page.route(
            (url) => url.pathname === animations[0]!.visual.url,
            (route) => {
                asked.push(Date.now());
                held.push(route);
            },
        );
        const answered: string[] = [];
        page.on('response', (response) => {
            if (new URL(response.url()).pathname === animations[0]!.visual.url) {
                answered.push(response.url());
            }
        });
        const player = page.getByTestId('slide-player');
        const animation = player.getByTestId('slide-lottie');
        await expect(page.getByTestId('variant-heading')).toHaveText('জীবনের উদাহরণে');
        await expect(player).toHaveAttribute('data-state', 'choosing');
        await watchPlayer(page);
        await player.getByTestId('slide-start-autoplay').click();
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(animation).toHaveAttribute('data-animation', 'loading');
        await expect(player).toHaveAttribute('data-state', 'playing');
        await expect.poll(() => asked.length, { message: 'the file was asked for' }).toBe(1);

        // Past its 5 s the slide still waits for the file, but not without end: 10 s after its hold, and the 800 ms
        // gap, the deck moves on by itself, and the second animation plays to its end.
        await page.waitForTimeout(9_000);
        expect(await player.getAttribute('data-slide'), 'past its 5 s, slide 1 still waits for its file').toBe('1');
        expect(await animation.getAttribute('data-animation')).toBe('loading');
        await expect(player).toHaveAttribute('data-slide', '2', { timeout: 15_000 });
        await expect(player.getByTestId('slide-end')).toBeVisible({ timeout: 30_000 });
        await expect(player).toHaveAttribute('data-state', 'ended');
        expect(asked, 'the first file was asked for once').toHaveLength(1);
        expect(answered, 'and never answered').toEqual([]);

        // Timed in the page: slide 1 played (waiting) by itself, its animation never left "loading", and the deck
        // moved on only once its 5 s, the 10 s wait and the gap were over, then at once.
        const samples = await playerLog(page);
        const first = samples.findIndex((sample) => sample.slide === '1' && sample.animation === 'loading');
        const second = samples.findIndex((sample, index) => index > first && sample.slide === '2');
        const end = samples.findIndex((sample, index) => index > second && sample.state === 'ended');
        expect(first, 'the animation deck was recorded').toBeGreaterThanOrEqual(0);
        expect(second, 'the deck moved on to slide 2').toBeGreaterThan(first);
        expect(end, 'and ended').toBeGreaterThan(second);
        const slideOne = samples.slice(first, second);
        expect(
            slideOne.every(
                (sample) =>
                    sample.slide === '1' &&
                    sample.mode === 'autoplay' &&
                    sample.state === 'playing' &&
                    sample.animation === 'loading',
            ),
            'slide 1 waited, playing by itself, for a file that never came',
        ).toBe(true);
        const waited = samples[second]!.at - samples[first]!.at;
        expect(waited, 'not before its 5 s, the 10 s wait and the gap').toBeGreaterThanOrEqual(
            5_000 + LOTTIE_LOAD_WAIT_MS + 800 - 50,
        );
        expect(waited, 'and then at once').toBeLessThanOrEqual(5_000 + LOTTIE_LOAD_WAIT_MS + 800 + 1_000);
        const slideTwo = samples.slice(second, end);
        expect(slideTwo.every((sample) => sample.slide === '2' && sample.mode === 'autoplay')).toBe(true);
        expect(animationStates(slideTwo).filter((state) => state !== 'loading' && state !== 'still')).toEqual([
            'playing',
            'ended',
        ]);
        const twoPlaying = slideTwo.find((sample) => sample.animation === 'playing')!;
        const twoEnded = slideTwo.find((sample) => sample.animation === 'ended')!;
        expect(twoEnded.at - twoPlaying.at, 'the second animation played its whole 6 s').toBeGreaterThanOrEqual(
            6_000 - 100,
        );
        expect(
            (await frameLog(page)).filter((frame) => frame.slide === '1'),
            'slide 1 never drew a frame',
        ).toEqual([]);

        // The child need not wait at all: Play on the end card replays the deck from slide 1, its file still
        // missing, and Next brings slide 2 at once, long before slide 1's 5 s.
        await player.getByTestId('slide-play-pause').click();
        await expect(player).toHaveAttribute('data-slide', '1');
        await expect(player).toHaveAttribute('data-mode', 'autoplay');
        await expect(animation).toHaveAttribute('data-animation', 'loading');
        await expect(player).toHaveAttribute('data-state', 'playing');
        await player.getByTestId('slide-next').click();
        await expect(player).toHaveAttribute('data-slide', '2');
        const replay = (await playerLog(page)).slice(end);
        const again = replay.findIndex((sample) => sample.slide === '1');
        const byHand = replay.findIndex((sample, index) => index > again && sample.slide === '2');
        expect(again, 'the deck was replayed from slide 1').toBeGreaterThanOrEqual(0);
        expect(byHand, 'and Next brought slide 2').toBeGreaterThan(again);
        expect(
            replay.slice(again, byHand).every((sample) => sample.slide === '1' && sample.animation === 'loading'),
        ).toBe(true);
        expect(replay[byHand]!.at - replay[again]!.at, 'at once, long before its 5 s').toBeLessThan(5_000);
        expect(answered, 'the first file never came').toEqual([]);

        // The held request is let go.
        for (const route of held) {
            await route.abort().catch(() => undefined);
        }
    });
});
