import { expect, type Locator, type Page, test } from '@playwright/test';

import { adminPassword, call, ORIGIN, runSuffix, violations } from '../support/full-stack';
import {
    AUTHOR_EMAIL,
    createLesson,
    heading,
    imageBlock,
    ok,
    type P4Curriculum,
    paragraph,
    pdfjsFiles,
    pptxFiles,
    publishCurriculum,
    readSentBodies,
    recordRequests,
    REVIEWER_EMAIL,
    signIn,
    staffSession,
    steps,
    transition,
    uploadMedia,
    watchSentBodies,
} from '../support/learning';
import { pngImage, silentMp3 } from '../support/media';
import { expectLottieContained } from '../support/layout';
import { capture, overflowProblems, writeIndex } from '../support/screenshots';
import { dotLottie, lottieJson, pdfDocument } from '../support/slides';

/**
 * Full-stack Phase 4 (2 of 3) against vth_platform_test: slide decks in the
 * Studio. The author turns three ways of explaining into pre-made decks:
 * pictures imported together (sorted by file name) with narration, a caption
 * and a transcript; a Lottie animation from a `.lottie` archive (an
 * animation with an expression is refused and names the reason); and the
 * pages of a PDF converted in the browser, where pdf.js loads only now and
 * the PDF itself never leaves the browser; and the slides of a PowerPoint
 * converted in the browser too (owner decision O-10), with their speaker
 * notes as captions and a warning about text in an old Bijoy font, where the
 * renderer loads only now and the .pptx itself never leaves the browser.
 * The preview plays the primary explanation as slides generated from its
 * blocks, and the reviewer plays the narrated pre-made deck before
 * publishing. Screenshots 04–10.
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
const LOTTIE_ALT = 'একটি নীল বল বাঁ দিক থেকে ডান দিকে গড়িয়ে যাচ্ছে';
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
const PDF_ALTS = [
    'প্রথম পাতা: নীল আয়তক্ষেত্রের ওপরে লেখা Test page 1',
    '',
    'তৃতীয় পাতা: নীল আয়তক্ষেত্রের ওপরে লেখা Test page 3',
];

test.describe.configure({ mode: 'serial' });

let curriculum: P4Curriculum;
let versionId = '';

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
        curriculum = await publishCurriculum(page, RUN);
        await signIn(page, AUTHOR_EMAIL, PASSWORD);
        const image = await uploadMedia(
            page,
            { name: 'cards.png', bytes: pngImage(96, 64), mime: 'image/png' },
            IMAGE_LABEL,
        );
        await uploadMedia(page, { name: 'narration.mp3', bytes: silentMp3(), mime: 'audio/mpeg' }, NARRATION_LABEL);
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

    test('the author imports two pictures as a narrated deck for the drawing explanation', async ({ page }) => {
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

        // Chosen together, uploaded in file-name order: slide 2 before slide 10.
        await editor.getByTestId('slide-import-images').setInputFiles([
            { name: 'slide-10.png', mimeType: 'image/png', buffer: pngImage(80, 60) },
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
        await expect
            .poll(() =>
                rows
                    .nth(0)
                    .locator('img')
                    .evaluate((img: HTMLImageElement) => img.naturalWidth),
            )
            .toBe(64);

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
                bn: { alt: string; caption: string | null; transcript: string | null; audio_media_id: string | null };
            };
        }[];
        expect(slides.map((slide) => slide.type)).toEqual(['image', 'image']);
        expect(slides[0]!.translations.bn).toMatchObject({
            alt: DRAWING.alt1,
            caption: DRAWING.caption1,
            transcript: DRAWING.transcript1,
        });
        expect(slides[0]!.translations.bn.audio_media_id).toBeTruthy();
        expect(slides[1]!.hold_seconds).toBe(8);
        expect(saved.variants.drawing).toEqual([]);
        await editor.scrollIntoViewIfNeeded();
        await shot(
            page,
            'studio-slides-image',
            'Slide editor: picture slides with narration, captions and descriptions',
            AUTHOR_ROLE,
        );
    });

    test('an animation with an expression is refused, and a .lottie becomes a still animation slide', async ({
        page,
    }) => {
        await openDraft(page);
        const editor = await premade(page, 'বাস্তব উদাহরণে', 'real_life');
        const input = editor.getByTestId('slide-import-lottie');

        await input.setInputFiles({
            name: 'moving-expression.json',
            mimeType: 'application/json',
            buffer: Buffer.from(lottieJson({ expression: true })),
        });
        const fieldBox = input.locator('xpath=ancestor::div[contains(@class, "p-field")][1]');
        await expect(fieldBox).toContainText('এই অ্যানিমেশনে এক্সপ্রেশন আছে। এক্সপ্রেশন ছাড়া আবার এক্সপোর্ট করুন।');
        await expect(input).toHaveAttribute('aria-invalid', 'true');
        await expect(editor.getByTestId('slide-row')).toHaveCount(0);

        await input.setInputFiles({
            name: 'moving-circle.lottie',
            mimeType: 'application/zip',
            buffer: dotLottie(lottieJson()),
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

        const submitted = await transition(page, versionId, 'submit');
        expect(submitted.status).toBe('in_review');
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

        await page.getByTestId('workflow-bar').locator('button[data-action="publish"]').click();
        const dialog = page.getByRole('dialog', { name: 'প্রকাশ করবেন?' });
        await expect(dialog).toBeVisible();
        expect(await violations(page)).toEqual([]);
        await dialog.getByRole('button', { name: 'প্রকাশ করুন', exact: true }).click();
        await expect(dialog).toBeHidden();
        await expect(page.getByText('পাঠটি প্রকাশ করা হয়েছে।')).toBeVisible();
        expect((await detail(page)).status).toBe('published');
    });
});
