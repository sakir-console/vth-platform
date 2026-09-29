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
 * the PDF itself never leaves the browser. The preview plays the primary
 * explanation as slides generated from its blocks, and the reviewer plays
 * the narrated pre-made deck before publishing. Screenshots 04–09.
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
        await expect(editor.locator('.p-file__button')).toHaveText(['ফাইল বেছে নিন', 'ফাইল বেছে নিন', 'ফাইল বেছে নিন']);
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
