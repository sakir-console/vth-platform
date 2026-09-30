import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, reactive } from 'vue';

import type { ContentVersionDetail, MediaAsset } from '@/api/content';
import { documentInput, draftFromVersion, type LessonDraft, slideInput } from '@/components/authoring/draft';
import LessonDocumentEditor from '@/components/authoring/LessonDocumentEditor.vue';
import { openPdf, pageText, renderPages } from '@/components/authoring/slides/pdfDeck';
import { openPptx, type OpenedPptx, type RenderedSlide, renderSlides } from '@/components/authoring/slides/pptxDeck';
import { loadLottie } from '@/components/slides/lottie';
import { setContentApi } from '@/composables/useContentApi';
import { useAuthStore } from '@/stores/auth';
import { apiError, makeMe } from '@/test-utils/auth';
import {
    AUDIO_ID,
    fakeContentApi,
    IMAGE_ID,
    LOTTIE_ID,
    makeAudioAsset,
    makeContentVersion,
    makeEditorSlide,
    makeLottieAsset,
    makeMediaAsset,
    paginated,
} from '@/test-utils/content';
import { AUTHOR_KEYS } from '@/test-utils/curriculum';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

import { fakeLottieFetch, fakeLottiePlayer } from '../../slides/__tests__/lottieFakes';
import { dotLottie } from './zipFixtures';

vi.mock('@/components/slides/lottie', () => ({ loadLottie: vi.fn() }));
vi.mock('@/components/authoring/slides/pdfDeck', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/components/authoring/slides/pdfDeck')>()),
    openPdf: vi.fn(),
    renderPages: vi.fn(),
    pageText: vi.fn(),
}));
vi.mock('@/components/authoring/slides/pptxDeck', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/components/authoring/slides/pptxDeck')>()),
    openPptx: vi.fn(),
    renderSlides: vi.fn(),
}));

async function settle(): Promise<void> {
    for (let round = 0; round < 5; round++) {
        await flushPromises();
    }
}

function mountEditor(version: ContentVersionDetail, errors: Record<string, string> = {}) {
    const draft = reactive(draftFromVersion(version)) as LessonDraft;
    const mounted = mountWithApp(
        defineComponent({
            render: () =>
                h(LessonDocumentEditor, {
                    draft,
                    kind: version.kind,
                    anchor: version.anchor,
                    outline: null,
                    media: version.media,
                    errors,
                    previewTo: { name: 'admin-content-preview', params: { contentVersionId: version.id } },
                }),
        }),
        { locale: 'en', attachTo: document.body },
    );
    useAuthStore(mounted.pinia).user = makeMe({
        contexts: [{ type: 'platform', key: 'platform' }],
        permissions: [{ scope: 'platform', keys: AUTHOR_KEYS }],
    });

    return { ...mounted, draft };
}

const deck = (wrapper: VueWrapper, variant: string) =>
    wrapper.get(`[data-testid="slide-deck-editor"][data-variant="${variant}"]`);
const sourceRadio = (wrapper: VueWrapper, variant: string, value: string) =>
    deck(wrapper, variant).get(`[data-testid="slide-source"] input[value="${value}"]`);

function file(name: string, type: string, content: BlobPart = 'x'): File {
    return new File([content], name, { type });
}

async function chooseFiles(wrapper: VueWrapper, selector: string, files: File[]): Promise<void> {
    const input = wrapper.get(selector);
    Object.defineProperty(input.element, 'files', { value: files, configurable: true });
    await input.trigger('change');
    await settle();
}

/** The file name a FileInput shows beside its button (the first id its native input is described by). */
function chosenName(wrapper: VueWrapper, selector: string): string | null | undefined {
    return document.getElementById(wrapper.get(selector).attributes('aria-describedby')!.split(' ')[0]!)?.textContent;
}

function drawingVersion(): ContentVersionDetail {
    return makeContentVersion({
        slides: {
            primary: [],
            simpler_words: [],
            drawing: [
                makeEditorSlide(1, {
                    translations: {
                        bn: {
                            visual_media_id: IMAGE_ID,
                            alt: 'তিনটি সারিতে চারটি করে আম',
                            caption: '৩ × ৪',
                            transcript: 'এখানে তিনটি সারি।',
                            audio_media_id: AUDIO_ID,
                        },
                        en: {
                            visual_media_id: IMAGE_ID,
                            alt: 'Three rows of four mangoes',
                            caption: null,
                            transcript: 'Here are three rows.',
                            audio_media_id: AUDIO_ID,
                        },
                    },
                }),
                makeEditorSlide(2, {
                    type: 'lottie',
                    loop: false,
                    still_frame: 'last',
                    hold_seconds: 4,
                    translations: {
                        bn: {
                            visual_media_id: LOTTIE_ID,
                            alt: 'আমগুলো গোনা হচ্ছে',
                            caption: null,
                            transcript: null,
                            audio_media_id: null,
                        },
                        en: null,
                    },
                }),
            ],
            real_life: [],
            small_steps: [],
        },
        media: [makeMediaAsset(), makeAudioAsset(), makeLottieAsset()],
    });
}

describe('SlideDeckEditor', () => {
    let lottie: ReturnType<typeof fakeLottiePlayer>;

    beforeEach(() => {
        document.body.innerHTML = '';
        lottie = fakeLottiePlayer();
        vi.mocked(loadLottie).mockResolvedValue(lottie.player);
        fakeLottieFetch();
        URL.createObjectURL = vi.fn((blob: Blob) => `blob:${blob.size}`);
        URL.revokeObjectURL = vi.fn();
    });

    afterEach(() => {
        setContentApi(null);
        vi.mocked(openPdf).mockReset();
        vi.mocked(renderPages).mockReset();
        vi.mocked(pageText).mockReset();
        vi.mocked(openPptx).mockReset();
        vi.mocked(renderSlides).mockReset();
    });

    it('switches a way of explaining to ready-made slides only after confirming the removal of its blocks', async () => {
        setContentApi(fakeContentApi());
        const { wrapper, draft } = mountEditor(makeContentVersion());

        expect(deck(wrapper, 'primary').attributes('data-source')).toBe('blocks');
        expect(deck(wrapper, 'primary').text()).toContain('a heading starts a new slide');
        expect(deck(wrapper, 'primary').get('a').attributes('href')).toContain('/preview');

        await sourceRadio(wrapper, 'primary', 'slides').setValue(true);
        await settle();
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('Its 3 blocks are removed from the draft first.');
        expect((sourceRadio(wrapper, 'primary', 'blocks').element as HTMLInputElement).checked).toBe(true);
        expect((sourceRadio(wrapper, 'primary', 'slides').element as HTMLInputElement).checked).toBe(false);

        // Cancel keeps everything.
        await dialog
            .findAll('button')
            .find((button) => button.text() === 'Cancel')!
            .trigger('click');
        await settle();
        expect(draft.variants.primary).toHaveLength(3);
        expect(draft.sources.primary).toBe('blocks');

        await sourceRadio(wrapper, 'primary', 'slides').setValue(true);
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();
        expect(draft.variants.primary).toHaveLength(0);
        expect(draft.sources.primary).toBe('slides');
        expect(deck(wrapper, 'primary').attributes('data-source')).toBe('slides');
        expect(wrapper.find('[data-path="variants.primary"]').exists()).toBe(false);
        expect(deck(wrapper, 'primary').text()).toContain('This deck has no slides yet.');

        // An empty way of explaining switches at once.
        await sourceRadio(wrapper, 'simpler_words', 'slides').setValue(true);
        await settle();
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(draft.sources.simpler_words).toBe('slides');
    });

    it('edits a slide per language: the picture (same for English), alt text, caption, narration and transcript', async () => {
        setContentApi(fakeContentApi());
        const { wrapper, draft } = mountEditor(drawingVersion());
        await settle();

        const rows = deck(wrapper, 'drawing').findAll('[data-testid="slide-row"]');
        expect(rows.map((row) => [row.attributes('data-position'), row.attributes('data-type')])).toEqual([
            ['1', 'image'],
            ['2', 'lottie'],
        ]);
        const first = rows[0]!;
        expect(first.get('[name="slides.drawing.0.translations.bn.alt"]').element).toHaveProperty(
            'value',
            'তিনটি সারিতে চারটি করে আম',
        );
        expect(first.get('[name="slides.drawing.0.translations.en.alt"]').element).toHaveProperty(
            'value',
            'Three rows of four mangoes',
        );
        expect(first.text()).toContain('Caption');
        expect(first.text()).toContain(
            'The narration must say everything important that the picture or animation shows, and the transcript must be its exact words.',
        );
        expect(first.find('[name="slides.drawing.0.translations.bn.transcript"]').exists()).toBe(true);
        expect(first.find('[data-path="slides.drawing.0.translations.bn.audio_media_id"]').exists()).toBe(true);

        // The English row shows the Bangla picture until the author chooses another.
        const same = first.get('[name="slides.drawing.0.same_visual"]');
        expect(same.element).toHaveProperty('checked', true);
        expect(first.find('[data-path="slides.drawing.0.translations.en.visual_media_id"]').exists()).toBe(false);
        expect(slideInput(draft.slides.drawing[0]!).translations.en?.visual_media_id).toBe(IMAGE_ID);
        await same.setValue(false);
        expect(first.find('[data-path="slides.drawing.0.translations.en.visual_media_id"]').exists()).toBe(true);

        // The animation slide has its own settings; a picture slide has none.
        const second = rows[1]!;
        expect(second.find('[name="slides.drawing.1.still_frame"]').exists()).toBe(true);
        expect(second.find('[name="slides.drawing.1.loop"]').exists()).toBe(true);
        expect(first.find('[name="slides.drawing.0.still_frame"]').exists()).toBe(false);
        expect(second.get('[data-testid="slide-lottie"]').attributes('data-animation')).toBe('loading');
        lottie.animations[0]!.fire('DOMLoaded');
        await settle();
        expect(second.get('[data-testid="slide-lottie"]').attributes('data-animation')).toBe('still');
        expect(lottie.animations[0]!.params.autoplay).toBe(false);

        expect(documentInput(draft, 3).slides?.drawing[1]).toEqual({
            id: fixtureId('SDE', 2),
            type: 'lottie',
            hold_seconds: 4,
            loop: false,
            still_frame: 'last',
            translations: {
                bn: {
                    visual_media_id: LOTTIE_ID,
                    alt: 'আমগুলো গোনা হচ্ছে',
                    caption: null,
                    transcript: null,
                    audio_media_id: null,
                },
                en: null,
            },
        });
    });

    it("prefills a new animation slide's time on screen from the chosen animation's length", async () => {
        const animation = makeLottieAsset({ id: fixtureId('ANM', 7), duration_ms: 4200 });
        const api = fakeContentApi({ media: vi.fn().mockResolvedValue(paginated([animation])) });
        setContentApi(api);
        const { wrapper, draft } = mountEditor(makeContentVersion());

        await sourceRadio(wrapper, 'real_life', 'slides').setValue(true);
        await settle();
        const editor = deck(wrapper, 'real_life');
        await editor.get('select[name="slide_type"]').setValue('lottie');
        await editor.get('[data-action="add-slide"]').trigger('click');
        await settle();
        expect(draft.slides.real_life[0]!.hold_seconds).toBe('');

        await editor
            .findAll('button')
            .find((button) => button.text() === 'Choose an animation')!
            .trigger('click');
        await settle();
        expect(api.media).toHaveBeenLastCalledWith(expect.objectContaining({ kind: 'lottie' }), expect.anything());
        expect(wrapper.get('[data-testid="media-picker"] h2').text()).toBe('Choose an animation');
        await wrapper.get('[data-testid="media-picker"] .authoring-media .btn--brand').trigger('click');
        await settle();

        expect(draft.slides.real_life[0]!.bn.visual_media_id).toBe(animation.id);
        expect(draft.slides.real_life[0]!.hold_seconds).toBe('5');
        expect(editor.get('[name="slides.real_life.0.hold_seconds"]').element).toHaveProperty('value', '5');
    });

    it('imports pictures one by one in numeric file-name order, one slide each', async () => {
        const uploaded: MediaAsset[] = [];
        const api = fakeContentApi({
            uploadMedia: vi.fn(async (_file: File, label: string) => {
                const asset = makeMediaAsset({ id: fixtureId('VPD', uploaded.length + 1), label });
                uploaded.push(asset);

                return asset;
            }),
        });
        setContentApi(api);
        const { wrapper, draft } = mountEditor(makeContentVersion());

        await sourceRadio(wrapper, 'drawing', 'slides').setValue(true);
        await settle();
        await chooseFiles(wrapper, '[data-testid="slide-import-images"]', [
            file('slide-10.png', 'image/png'),
            file('slide-2.png', 'image/png'),
            file('notes.txt', 'text/plain'),
        ]);

        expect(api.uploadMedia.mock.calls.map(([sent, label]) => [(sent as File).name, label])).toEqual([
            ['slide-2.png', 'slide-2'],
            ['slide-10.png', 'slide-10'],
        ]);
        expect(draft.slides.drawing.map((slide) => [slide.type, slide.bn.visual_media_id])).toEqual([
            ['image', fixtureId('VPD', 1)],
            ['image', fixtureId('VPD', 2)],
        ]);
        expect(deck(wrapper, 'drawing').findAll('[data-testid="slide-row"]')).toHaveLength(2);
        expect(deck(wrapper, 'drawing').text()).toContain('notes.txt is not a PNG or JPEG picture.');
        expect(deck(wrapper, 'drawing').get('[data-testid="slide-import-status"]').text()).toBe(
            '2 picture slides added.',
        );
        // Done: the field is back to its first state, like the PDF importer; the status line alone says what was added.
        expect(chosenName(wrapper, '[data-testid="slide-import-images"]')).toBe('No file chosen');
    });

    it('opens a .lottie in the browser and uploads its animation as JSON, or shows the server reason', async () => {
        const api = fakeContentApi({
            uploadMedia: vi
                .fn()
                .mockRejectedValueOnce(
                    apiError(
                        422,
                        'validation.failed',
                        {},
                        { file: ['The animation uses expressions, which are not allowed.'] },
                    ),
                )
                .mockResolvedValueOnce(makeLottieAsset({ id: fixtureId('ANM', 3), duration_ms: 2000 })),
        });
        setContentApi(api);
        const { wrapper, draft } = mountEditor(makeContentVersion());
        await sourceRadio(wrapper, 'real_life', 'slides').setValue(true);
        await settle();
        const input = '[data-testid="slide-import-lottie"]';

        expect(wrapper.get(input).attributes('accept')).toBe('.json,.lottie,application/json');
        await chooseFiles(wrapper, input, [file('bad.json', 'application/json', '{"v":"5"}')]);
        expect(
            document.getElementById(wrapper.get(input).attributes('aria-describedby')!.split(' ').at(-1)!)?.textContent,
        ).toBe('The animation uses expressions, which are not allowed.');
        expect(wrapper.get(input).attributes('aria-invalid')).toBe('true');
        expect(draft.slides.real_life).toHaveLength(0);
        expect(chosenName(wrapper, input)).toBe('No file chosen');

        await chooseFiles(wrapper, input, [new File([await dotLottie('counting')], 'counting.lottie')]);
        const [sent, label] = api.uploadMedia.mock.calls[1]! as [File, string];
        expect(sent.name).toBe('counting.json');
        expect(sent.type).toBe('application/json');
        expect(JSON.parse(await sent.text())).toMatchObject({ fr: 30, w: 200 });
        expect(label).toBe('counting');
        expect(draft.slides.real_life.map((slide) => [slide.type, slide.hold_seconds, slide.still_frame])).toEqual([
            ['lottie', '3', 'last'],
        ]);
        expect(wrapper.get('[data-testid="slide-import-status"]').text()).toContain('Animation slide added');
        expect(chosenName(wrapper, input)).toBe('No file chosen');

        // Too large before any upload.
        await chooseFiles(wrapper, input, [
            Object.defineProperty(file('huge.json', 'application/json'), 'size', { value: 1024 * 1024 + 1 }),
        ]);
        expect(wrapper.text()).toContain('This animation is too large');
        expect(api.uploadMedia).toHaveBeenCalledTimes(2);
    });

    it('turns PDF pages into picture slides in the browser, within the room the deck has left', async () => {
        const uploads: [File, string][] = [];
        const api = fakeContentApi({
            uploadMedia: vi.fn(async (sent: File, label: string) => {
                uploads.push([sent, label]);

                return makeMediaAsset({ id: fixtureId('PDFPG', uploads.length), label });
            }),
        });
        setContentApi(api);
        const pdfDocument = { numPages: 40, getPage: vi.fn(async (page: number) => ({ page })) };
        const close = vi.fn(async () => undefined);
        vi.mocked(openPdf).mockResolvedValue({ document: pdfDocument as never, numPages: 40, close });
        vi.mocked(renderPages).mockImplementation(async (_document, range) =>
            Array.from({ length: range.last - range.first + 1 }, (_, index) => ({
                page: range.first + index,
                width: 990,
                height: 1280,
                blob: new Blob([new Uint8Array([0xff, 0xd8, 0xff])], { type: 'image/jpeg' }),
            })),
        );
        vi.mocked(pageText).mockResolvedValue('Test page 2');

        // The variant already has 25 slides: one import may take 5 pages.
        const version = makeContentVersion({
            slides: {
                primary: [],
                simpler_words: [],
                drawing: [],
                real_life: [],
                small_steps: Array.from({ length: 25 }, (_, index) => makeEditorSlide(index + 1)),
            },
        });
        const { wrapper, draft } = mountEditor(version);
        await settle();

        await chooseFiles(wrapper, '[data-testid="slide-import-pdf"]', [
            file('deck.pdf', 'application/pdf', '%PDF-1.4'),
        ]);

        expect(openPdf).toHaveBeenCalledTimes(1);
        expect(vi.mocked(renderPages).mock.calls[0]![1]).toEqual({ first: 1, last: 5 });
        const pages = deck(wrapper, 'small_steps').findAll('[data-testid="pdf-page"]');
        expect(pages.map((page) => page.attributes('data-page'))).toEqual(['1', '2', '3', '4', '5']);
        expect(deck(wrapper, 'small_steps').text()).toContain('The PDF has 40 pages; this import can take 5.');

        await pages[1]!.get('[data-action="insert-page-text"]').trigger('click');
        await settle();
        expect(pages[1]!.get('textarea').element).toHaveProperty('value', 'Test page 2');
        await pages[0]!.get('textarea').setValue('প্রথম পাতা');

        await deck(wrapper, 'small_steps').get('[data-testid="pdf-upload"]').trigger('click');
        await settle();

        expect(uploads.map(([sent, label]) => [sent.name, sent.type, label])).toEqual([
            ['page-1.jpg', 'image/jpeg', 'deck — page 1'],
            ['page-2.jpg', 'image/jpeg', 'deck — page 2'],
            ['page-3.jpg', 'image/jpeg', 'deck — page 3'],
            ['page-4.jpg', 'image/jpeg', 'deck — page 4'],
            ['page-5.jpg', 'image/jpeg', 'deck — page 5'],
        ]);
        const added = draft.slides.small_steps.slice(25);
        expect(added.map((slide) => [slide.type, slide.hold_seconds, slide.bn.alt])).toEqual([
            ['image', '8', 'প্রথম পাতা'],
            ['image', '8', 'Test page 2'],
            ['image', '8', ''],
            ['image', '8', ''],
            ['image', '8', ''],
        ]);
        expect(deck(wrapper, 'small_steps').findAll('[data-testid="pdf-page"]')).toHaveLength(0);

        // Done: the importer is back to its first state; the menu's status line alone says what it added.
        const importer = deck(wrapper, 'small_steps').get('[data-testid="pdf-importer"]');
        expect(importer.get('[data-testid="pdf-status"]').text()).toBe('');
        expect(importer.text()).not.toContain('added');
        expect(importer.get('[data-testid="file-name"]').text()).toBe('No file chosen');
        expect(importer.text()).not.toContain('The PDF has 40 pages');
        expect(importer.text()).not.toContain('Uploading page');
        expect(importer.find('[data-testid="pdf-upload"]').exists()).toBe(false);
        expect(close).toHaveBeenCalled();
        expect(deck(wrapper, 'small_steps').get('[data-testid="slide-import-status"]').text()).toBe(
            '5 slides added from the PDF.',
        );
    });

    it('resets the PDF importer on cancel and on errors, and a failed upload never adds a page twice', async () => {
        let calls = 0;
        const api = fakeContentApi({
            uploadMedia: vi.fn(async (_sent: File, label: string) => {
                calls++;

                if (calls === 2) {
                    throw apiError(500, 'server_error');
                }

                return makeMediaAsset({ id: fixtureId('PDFPG', calls), label });
            }),
        });
        setContentApi(api);
        const pdfDocument = { numPages: 3, getPage: vi.fn(async (page: number) => ({ page })) };
        // Releasing the PDF may take its time; the importer never waits for it.
        const close = vi.fn(() => new Promise<void>(() => undefined));
        vi.mocked(openPdf).mockResolvedValue({ document: pdfDocument as never, numPages: 3, close });
        vi.mocked(renderPages).mockImplementation(async (_document, range) =>
            Array.from({ length: range.last - range.first + 1 }, (_, index) => ({
                page: range.first + index,
                width: 990,
                height: 1280,
                blob: new Blob([new Uint8Array([0xff, 0xd8, 0xff])], { type: 'image/jpeg' }),
            })),
        );
        const { wrapper, draft } = mountEditor(
            makeContentVersion({
                slides: {
                    primary: [],
                    simpler_words: [],
                    drawing: [],
                    real_life: [],
                    small_steps: [makeEditorSlide(1)],
                },
            }),
        );
        await settle();
        const importer = () => deck(wrapper, 'small_steps').get('[data-testid="pdf-importer"]');
        const choosePdf = () =>
            chooseFiles(wrapper, '[data-testid="slide-import-pdf"]', [
                file('three.pdf', 'application/pdf', '%PDF-1.4'),
            ]);

        // Cancel: no pages, no page-count note, no progress line, no file name.
        await choosePdf();
        expect(importer().findAll('[data-testid="pdf-page"]')).toHaveLength(3);
        expect(importer().get('[data-testid="file-name"]').text()).toBe('three.pdf');
        await importer()
            .findAll('button')
            .find((button) => button.text() === 'Cancel')!
            .trigger('click');
        await settle();
        expect(importer().findAll('[data-testid="pdf-page"]')).toHaveLength(0);
        expect(importer().text()).not.toContain('The PDF has 3 pages');
        expect(importer().get('[data-testid="pdf-status"]').text()).toBe('');
        expect(importer().get('[data-testid="file-name"]').text()).toBe('No file chosen');
        expect(importer().text()).not.toContain('added');

        // An upload that fails on page 2: page 1 is a slide already, pages 2 and 3 stay for another try.
        await choosePdf();
        await importer().get('[data-testid="pdf-upload"]').trigger('click');
        await settle();
        expect(draft.slides.small_steps).toHaveLength(2);
        expect(importer().text()).toContain('1 pages were uploaded; then an upload failed');
        expect(importer().get('[data-testid="pdf-status"]').text()).toBe('');
        expect(
            importer()
                .findAll('[data-testid="pdf-page"]')
                .map((page) => page.attributes('data-page')),
        ).toEqual(['2', '3']);
        await importer().get('[data-testid="pdf-upload"]').trigger('click');
        await settle();
        expect(draft.slides.small_steps).toHaveLength(4);
        expect(deck(wrapper, 'small_steps').get('[data-testid="slide-import-status"]').text()).toBe(
            '2 slides added from the PDF.',
        );
        expect(importer().text()).not.toContain('added');
        expect(importer().findAll('[data-testid="pdf-page"]')).toHaveLength(0);

        // A PDF that cannot be read: the error stays, everything else is back to the start.
        vi.mocked(openPdf).mockRejectedValueOnce(Object.assign(new Error('bad'), { name: 'PdfUnreadable' }));
        await choosePdf();
        expect(importer().text()).toContain('This PDF cannot be read.');
        expect(importer().get('[data-testid="pdf-status"]').text()).toBe('');
        expect(importer().get('[data-testid="file-name"]').text()).toBe('No file chosen');
        expect(importer().text()).not.toContain('added');
        expect(importer().find('[data-testid="pdf-upload"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('turns a PowerPoint into picture slides with its speaker notes as captions, warning about Bijoy text first', async () => {
        const uploads: [File, string][] = [];
        setContentApi(
            fakeContentApi({
                uploadMedia: vi.fn(async (sent: File, label: string) => {
                    uploads.push([sent, label]);

                    return makeMediaAsset({ id: fixtureId('PPTXS', uploads.length), label });
                }),
            }),
        );
        const info = (number: number, hidden = false) => ({
            number,
            path: `ppt/slides/slide${number}.xml`,
            hidden,
            text: `লেখা ${number}`,
            notes: '',
            legacyFonts: [],
            notesLegacyFonts: [],
        });
        const close = vi.fn();
        const slides = [info(1), info(2, true), info(3), info(4)];
        vi.mocked(openPptx).mockResolvedValue({
            width: 1280,
            height: 720,
            slides,
            visible: slides.filter((slide) => !slide.hidden),
            close,
        } as unknown as OpenedPptx);
        const drawn = (number: number, caption: string, legacyFonts: string[] = []): RenderedSlide => ({
            number,
            width: 1600,
            height: 900,
            blob: new Blob([new Uint8Array([0x89, 0x50])], { type: 'image/png' }),
            notes: caption,
            caption,
            captionCut: false,
            text: `লেখা ${number}`,
            legacyFonts,
            notesLegacyFonts: [],
            outsidePictures: 0,
        });
        vi.mocked(renderSlides).mockImplementation(async (_opened, chosen, _deps, onSlide) => {
            onSlide?.(chosen.length, chosen.length);

            return [drawn(1, 'প্রথম নোট'), drawn(3, '', ['SutonnyMJ']), drawn(4, 'শেষ নোট')];
        });
        const { wrapper, draft } = mountEditor(
            makeContentVersion({
                slides: {
                    primary: [],
                    simpler_words: [],
                    drawing: [],
                    real_life: [],
                    small_steps: [makeEditorSlide(1)],
                },
            }),
        );
        await settle();
        const importer = () => deck(wrapper, 'small_steps').get('[data-testid="pptx-importer"]');
        expect(importer().get('[data-testid="slide-import-pptx"]').attributes('accept')).toBe(
            '.pptx,application/vnd.openxmlformats-officedocument.presentationml.presentation',
        );
        expect(importer().get('[data-testid="pptx-limits"]').text()).toContain('animations, transitions');

        // A legacy .ppt is refused without being opened.
        await chooseFiles(wrapper, '[data-testid="slide-import-pptx"]', [
            file('old.ppt', 'application/vnd.ms-powerpoint'),
        ]);
        expect(openPptx).not.toHaveBeenCalled();
        expect(importer().text()).toContain('This is an old .ppt file');

        await chooseFiles(wrapper, '[data-testid="slide-import-pptx"]', [
            file('deck.pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'),
        ]);

        expect(openPptx).toHaveBeenCalledTimes(1);
        expect(vi.mocked(renderSlides).mock.calls[0]![1].map((slide) => slide.number)).toEqual([1, 3, 4]);
        expect(importer().text()).toContain('1 hidden slides were left out.');
        const rows = importer().findAll('[data-testid="pptx-slide"]');
        expect(rows.map((row) => row.attributes('data-slide'))).toEqual(['1', '3', '4']);
        expect(rows.map((row) => (row.get('textarea').element as HTMLTextAreaElement).value)).toEqual([
            'প্রথম নোট',
            '',
            'শেষ নোট',
        ]);
        const warning = importer().get('[data-testid="pptx-bijoy-warning"]');
        expect(warning.attributes('role')).toBe('alert');
        expect(warning.text()).toContain('Slides 3 have text in an old (non-Unicode) Bijoy font (SutonnyMJ)');
        expect(rows[1]!.attributes('data-legacy')).toBe('true');
        expect(importer().get('[data-testid="pptx-upload"]').attributes('aria-describedby')).toBe(
            warning.attributes('id'),
        );

        await rows[0]!.get('[data-action="insert-slide-text"]').trigger('click');
        await settle();
        expect((rows[0]!.get('textarea[name="pptx-slide-1-alt"]').element as HTMLTextAreaElement).value).toBe('লেখা 1');
        await rows[1]!.get('textarea[name="pptx-slide-3-caption"]').setValue('দ্বিতীয় ক্যাপশন');

        await importer().get('[data-testid="pptx-upload"]').trigger('click');
        await settle();

        expect(uploads.map(([sent, label]) => [sent.name, sent.type, label])).toEqual([
            ['slide-1.png', 'image/png', 'deck — slide 1'],
            ['slide-3.png', 'image/png', 'deck — slide 3'],
            ['slide-4.png', 'image/png', 'deck — slide 4'],
        ]);
        expect(
            draft.slides.small_steps
                .slice(1)
                .map((slide) => [slide.type, slide.hold_seconds, slide.bn.alt, slide.bn.caption]),
        ).toEqual([
            ['image', '8', 'লেখা 1', 'প্রথম নোট'],
            ['image', '8', '', 'দ্বিতীয় ক্যাপশন'],
            ['image', '8', '', 'শেষ নোট'],
        ]);
        // Done: one message in the menu's status line; the importer is back to its first state.
        expect(deck(wrapper, 'small_steps').get('[data-testid="slide-import-status"]').text()).toBe(
            '3 slides added from PowerPoint.',
        );
        expect(importer().findAll('[data-testid="pptx-slide"]')).toHaveLength(0);
        expect(importer().find('[data-testid="pptx-bijoy-warning"]').exists()).toBe(false);
        expect(importer().get('[data-testid="pptx-status"]').text()).toBe('');
        expect(importer().get('[data-testid="file-name"]').text()).toBe('No file chosen');
        expect(close).toHaveBeenCalled();
    });

    it('keeps a server error on its slide when slides move, and names it in the summary', async () => {
        setContentApi(fakeContentApi());
        const { wrapper } = mountEditor(drawingVersion(), {
            'slides.drawing.1.translations.bn.alt': 'Describe the animation.',
        });
        await settle();

        expect(wrapper.get('[data-testid="error-summary"]').text()).toContain(
            'With drawings · Slide 2 · Bangla · Alternative text: Describe the animation.',
        );
        const field = (path: string) => wrapper.get(`[name="${path}"]`);
        expect(field('slides.drawing.1.translations.bn.alt').attributes('aria-invalid')).toBe('true');

        await deck(wrapper, 'drawing')
            .findAll('[data-testid="slide-row"]')[1]!
            .get('[data-slide-move="-1"]')
            .trigger('click');
        await settle();

        expect(deck(wrapper, 'drawing').findAll('[data-testid="slide-row"]')[0]!.attributes('data-type')).toBe(
            'lottie',
        );
        expect(field('slides.drawing.0.translations.bn.alt').attributes('aria-invalid')).toBe('true');
        expect(field('slides.drawing.1.translations.bn.alt').attributes('aria-invalid')).toBeUndefined();
        expect(deck(wrapper, 'drawing').get('[data-testid="slide-announcement"]').text()).toBe(
            'Slide moved to position 1 of 2.',
        );
    });
});
