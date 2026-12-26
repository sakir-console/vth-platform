import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

import SceneDeckImporter from '@/components/authoring/slides/SceneDeckImporter.vue';
import { convertPptxToScene } from '@/components/authoring/slides/scene/convert';
import { SceneConvertError, type SceneConvertErrorKind } from '@/components/authoring/slides/scene/errors';
import { uploadSceneImages } from '@/components/authoring/slides/scene/upload';
import { createImportGate, IMPORT_GATE } from '@/components/authoring/importGate';
import { createMediaIndex, MEDIA_INDEX } from '@/components/authoring/media';
import type { ConversionNote, SceneConversion } from '@/components/slides/scene/types';
import { setContentApi } from '@/composables/useContentApi';
import { apiError } from '@/test-utils/auth';
import { fakeContentApi, makeMediaAsset } from '@/test-utils/content';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

import { baseOf, makeBusyScene, makeConversion, makeScene, note } from './sceneFixtures';

vi.mock('@/components/authoring/slides/scene/convert', () => ({ convertPptxToScene: vi.fn() }));
vi.mock('@/components/authoring/slides/scene/upload', () => ({ uploadSceneImages: vi.fn() }));

const PPTX = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

async function settle(): Promise<void> {
    for (let round = 0; round < 5; round++) {
        await flushPromises();
    }
}

function deferred<T>() {
    let resolve!: (value: T) => void;
    let reject!: (reason: unknown) => void;
    const promise = new Promise<T>((done, fail) => {
        resolve = done;
        reject = fail;
    });

    return { promise, resolve, reject };
}

function mountImporter(
    props: Record<string, unknown> = {},
    locale: 'bn' | 'en' = 'en',
    gate: ReturnType<typeof createImportGate> | null = null,
) {
    const mounted = mountWithApp(SceneDeckImporter, {
        locale,
        props: { lang: 'bn', scene: null, ...props },
        attachTo: document.body,
        ...(gate === null ? {} : { global: { provide: { [IMPORT_GATE as symbol]: gate } } }),
    });

    return { ...mounted, t: mounted.i18n.global.t };
}

type Mounted = ReturnType<typeof mountImporter>;

async function choose(wrapper: VueWrapper, file: File): Promise<void> {
    const input = wrapper.get('[data-testid="scene-file"]');
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true });
    await input.trigger('change');
    await settle();
}

const deck = (name = 'deck.pptx') => new File(['PK'], name, { type: PPTX });
const status = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-status"]').text();
const pick = (wrapper: VueWrapper) => wrapper.get('[data-testid="scene-pick"]');
const emitted = (mounted: Mounted) => mounted.wrapper.emitted('converted') ?? [];

/** The uploader as the Studio meets it: every picture goes through the page's upload function, one by one. */
function uploadsOneByOne(gate?: Promise<void>) {
    vi.mocked(uploadSceneImages).mockImplementation(async (images, upload, options) => {
        const ids = new Map<string, string>();

        for (const [index, image] of images.entries()) {
            ids.set(image.id, await upload(image.blob, options?.label?.(image, index) ?? `picture ${image.id}`));
            options?.onProgress?.(index + 1, images.length);

            if (index === 0) {
                await gate;
            }
        }

        return ids;
    });
}

describe('SceneDeckImporter', () => {
    let uploaded: { name: string; type: string; label: string }[];

    beforeEach(() => {
        document.body.innerHTML = '';
        uploaded = [];
        setContentApi(
            fakeContentApi({
                uploadMedia: vi.fn(async (file: File, label: string) => {
                    uploaded.push({ name: file.name, type: file.type, label });

                    return makeMediaAsset({ id: fixtureId('SCV', uploaded.length), label });
                }),
            }),
        );
    });

    afterEach(() => {
        setContentApi(null);
        vi.mocked(convertPptxToScene).mockReset();
        vi.mocked(uploadSceneImages).mockReset();
    });

    it('is one button before a file is chosen, with nothing else to fill in', () => {
        const { wrapper } = mountImporter();

        expect(pick(wrapper).text()).toBe('Choose a PowerPoint file');
        expect(pick(wrapper).classes()).toContain('btn--brand');
        expect(wrapper.findAll('button')).toHaveLength(1);
        expect(wrapper.findAll('input')).toHaveLength(1);
        expect(wrapper.get('[data-testid="scene-file"]').attributes('accept')).toBe(`.pptx,${PPTX}`);
        expect(wrapper.find('[data-testid="scene-cancel"]').exists()).toBe(false);
        expect(wrapper.find('textarea, select, [type="radio"], [type="checkbox"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="scene-lede"]').text()).toContain('there is nothing else to fill in.');
        expect(wrapper.get('[data-testid="scene-lede"]').text()).toContain('At most 40 slides.');
        expect(wrapper.get('[data-testid="scene-lede"]').text()).toContain('not carried over yet');
        // The hint describes the button for a screen reader; what is announced is a live region of its own, and the
        // line the eyes read (it changes with every slide and picture) is not.
        expect(pick(wrapper).attributes('aria-describedby')).toBe(
            wrapper.get('[data-testid="scene-lede"]').attributes('id'),
        );
        expect(wrapper.get('[data-testid="scene-announce"]').attributes('role')).toBe('status');
        expect(wrapper.get('[data-testid="scene-status"]').attributes('role')).toBeUndefined();
        expect(wrapper.get('[data-testid="scene-status"]').attributes('aria-hidden')).toBe('true');
        expect(wrapper.find('[data-testid="scene-deck"]').exists()).toBe(false);
    });

    it('opens the file chooser from the button', async () => {
        const { wrapper } = mountImporter();
        const click = vi.spyOn(wrapper.get('[data-testid="scene-file"]').element as HTMLInputElement, 'click');

        await pick(wrapper).trigger('click');

        expect(click).toHaveBeenCalledTimes(1);
    });

    it('says which slide is being made, then which picture is uploading, and hands over the finished scene', async () => {
        const conversion = makeConversion({ slides: 3, notes: [note('video_ignored', 2, 'unsupported', 'media1')] });
        const converting = deferred<SceneConversion>();
        const uploading = deferred<void>();
        let progress: ((value: { slide: number; total: number; step: string }) => void) | undefined;
        let signal: AbortSignal | undefined;
        vi.mocked(convertPptxToScene).mockImplementation((_data, options) => {
            progress = options?.onProgress as typeof progress;
            signal = options?.signal;

            return converting.promise;
        });
        uploadsOneByOne(uploading.promise);
        const mounted = mountImporter();
        const { wrapper } = mounted;

        await choose(wrapper, deck('robot mission.pptx'));

        // Opening: a status line, a stop button, nothing to press twice.
        expect(status(wrapper)).toBe('Opening the PowerPoint file…');
        expect(wrapper.get('[data-testid="scene-cancel"]').text()).toBe('Cancel');
        expect(pick(wrapper).attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="scene-file"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="scene-importer"]').attributes('data-state')).toBe('reading');
        expect(document.activeElement).toBe(wrapper.get('[data-testid="scene-cancel"]').element);

        progress!({ slide: 3, total: 12, step: 'drawing' });
        await settle();
        expect(status(wrapper)).toBe('Making slide 3 / 12…');
        expect(wrapper.get('progress').attributes('max')).toBe('12');
        expect(wrapper.get('progress').attributes('value')).toBe('3');
        expect(wrapper.get('progress').attributes('aria-hidden')).toBe('true');

        converting.resolve(conversion);
        await settle();
        expect(status(wrapper)).toBe('Uploading pictures 1 / 3…');
        expect(signal?.aborted).toBe(false);
        expect(emitted(mounted)).toHaveLength(0);

        uploading.resolve();
        await settle();

        // Every picture is a stored picture labelled by its number only (never by the file's name), and the scene
        // names the stored ids.
        expect(uploaded).toEqual([
            { name: 'slide.png', type: 'image/png', label: 'Slide picture 1' },
            { name: 'slide.png', type: 'image/png', label: 'Slide picture 2' },
            { name: 'slide.png', type: 'image/png', label: 'Slide picture 3' },
        ]);
        expect(JSON.stringify(uploaded)).not.toContain('robot');
        expect(emitted(mounted)).toHaveLength(1);
        const [{ scene, notes }] = emitted(mounted)[0] as [{ scene: ReturnType<typeof makeScene>; notes: unknown[] }];
        expect(scene.slides.map((slide) => slide.base)).toEqual([1, 2, 3].map((n) => fixtureId('SCV', n)));
        expect(notes).toEqual(conversion.notes);
        expect(status(wrapper)).toBe(
            '3 slides are ready. The pictures below do not show what moves or appears when a button is tapped. Save, then try the slides in the preview.',
        );
        expect(wrapper.find('[data-testid="scene-cancel"]').exists()).toBe(false);
        expect(pick(wrapper).attributes('disabled')).toBeUndefined();
        expect(wrapper.find('[data-testid="scene-error"]').exists()).toBe(false);
    });

    it('words the progress in Bangla with Bangla digits', async () => {
        const converting = deferred<SceneConversion>();
        let progress: ((value: { slide: number; total: number; step: string }) => void) | undefined;
        vi.mocked(convertPptxToScene).mockImplementation((_data, options) => {
            progress = options?.onProgress as typeof progress;

            return converting.promise;
        });
        const { wrapper, t } = mountImporter({}, 'bn');

        expect(pick(wrapper).text()).toBe('PowerPoint ফাইল বেছে নিন');
        await choose(wrapper, deck());
        progress!({ slide: 3, total: 12, step: 'drawing' });
        await settle();

        expect(status(wrapper)).toBe('স্লাইড ৩ / ১২ তৈরি হচ্ছে…');
        expect(status(wrapper)).toBe(t('authoring.scene.converting', { slide: '৩', total: '১২' }));
        expect(wrapper.get('[data-testid="scene-cancel"]').text()).toBe('বাতিল');
    });

    it('shows the converted slides read-only with the notes in plain words, and one secondary button to replace the file', async () => {
        const notes = [
            note('text_overflow', 4, 'info'),
            note('animation_unsupported', 2, 'unsupported', 'Oval 7'),
            note('link_external_ignored', null, 'warning'),
            note('hidden_slide_kept', 3, 'info'),
        ];
        const scene = makeBusyScene();
        scene.slides[2]!.key = 's3';
        const { wrapper } = mountImporter({ scene, notes });

        expect(pick(wrapper).text()).toBe('Replace the file');
        expect(pick(wrapper).classes()).toContain('btn--ghost');
        expect(pick(wrapper).attributes('data-action')).toBe('replace-scene');
        expect(wrapper.find('[data-testid="scene-lede"]').exists()).toBe(false);
        // Read-only: no field of any kind.
        expect(wrapper.find('textarea, select, input:not([type="file"])').exists()).toBe(false);
        expect(wrapper.findAll('button')).toHaveLength(1);

        const slides = wrapper.findAll('[data-testid="scene-strip-slide"]');
        expect(slides).toHaveLength(3);
        expect(slides[1]!.text()).toContain('Slide 2');
        expect(slides[1]!.get('[data-testid="scene-clickable"]').text()).toBe('Tap areas: 2');
        expect(slides[1]!.get('[data-testid="scene-animated"]').text()).toBe('Moving: 1');
        expect(slides[0]!.find('[data-testid="scene-clickable"]').exists()).toBe(false);
        expect(slides[2]!.get('[data-testid="scene-hidden"]').text()).toBe('Hidden in PowerPoint');
        expect(slides[0]!.find('[data-testid="scene-hidden"]').exists()).toBe(false);

        // Worst first, each in plain words with where it is, and the name of the shape the author knows it by.
        const lines = wrapper.findAll('[data-testid="scene-note"]');
        expect(lines.map((line) => line.attributes('data-code'))).toEqual([
            'animation_unsupported',
            'link_external_ignored',
            'text_overflow',
            'hidden_slide_kept',
        ]);
        expect(lines[0]!.text()).toContain('Left out Slide 2: A PowerPoint animation or effect does not run');
        expect(lines[0]!.text()).toContain('The part is shown from the start');
        expect(lines[0]!.text()).toMatch(/Which: “Oval 7” \(slide 2\)$/);
        expect(lines[1]!.text()).toContain(
            'Check Whole file: A link to a web page or another file was left out for safety.',
        );
        expect(lines[2]!.text()).toContain('Note Slide 4: Some text may not fit its box');
        expect(wrapper.get('[data-testid="scene-notes"]').attributes('aria-labelledby')).toBeTruthy();

        // Under the strip, what a screen reader will say, slide by slide, for the reviewer.
        const alts = wrapper.findAll('[data-testid="scene-alt"]');
        expect(alts.map((alt) => alt.text())).toEqual([
            'Slide 1: স্লাইড 1-এর বর্ণনা',
            'Slide 2: স্লাইড 2-এর বর্ণনা',
            'Slide 3: স্লাইড 3-এর বর্ণনা',
        ]);
        expect(wrapper.get('[data-testid="scene-alts"]').text()).toContain('What a screen reader says');
    });

    it('never shows the converter’s technical detail, in either language', () => {
        const detail = 'effect 12 (emph, preset 26) on "Freeform 5": its behaviour "animMotion" is not carried over';

        for (const locale of ['bn', 'en'] as const) {
            const { wrapper } = mountImporter(
                {
                    scene: makeScene(),
                    notes: [{ ...note('animation_unsupported', 2, 'unsupported', 'Freeform 5'), detail }],
                },
                locale,
            );

            expect(wrapper.get('[data-testid="scene-note"]').text(), locale).not.toMatch(/animMotion|preset|effect 12/);
            expect(wrapper.get('[data-testid="scene-notes"]').html(), locale).not.toContain('animMotion');
        }
    });

    it('says the answer of a click-to-reveal effect is shown from the start, in the child’s version', () => {
        const en = mountImporter({ scene: makeScene(), notes: [note('animation_unsupported', 2, 'unsupported')] });
        expect(en.wrapper.get('[data-testid="scene-note"]').text()).toMatch(
            /shown from the start: even if PowerPoint shows it only after a click \(an answer, for example\), the child sees it early/,
        );
        expect(en.wrapper.get('[data-testid="scene-note"]').text()).not.toContain('works without it');

        const bn = mountImporter(
            { scene: makeScene(), notes: [note('animation_unsupported', 2, 'unsupported')] },
            'bn',
        );
        expect(bn.wrapper.get('[data-testid="scene-note"]').text()).toContain('শুরু থেকেই দেখা যাবে');
        expect(bn.wrapper.get('[data-testid="scene-note"]').text()).not.toContain('ছাড়াই স্লাইডটি কাজ করবে');
    });

    it('groups a note that repeats into one line with the slide numbers, and keeps the important ones first', () => {
        const slides = Array.from({ length: 30 }, (_, index) => index + 1);
        const notes = [
            ...slides.map((slide) => note('transition_ignored', slide, 'info')),
            ...slides.map((slide) => note('narration_ignored', slide, 'unsupported')),
            note('animation_unsupported', 21, 'unsupported', 'Oval 7'),
            note('animation_unsupported', 14, 'unsupported', 'Freeform 5'),
            note('link_unresolved', 14, 'warning'),
        ];
        const { wrapper } = mountImporter({ scene: makeScene({ slides: 30 }), notes });
        const lines = wrapper.findAll('[data-testid="scene-note"]');

        // 63 notes are four lines, worst first, in the converter's order inside a level.
        expect(lines.map((line) => [line.attributes('data-level'), line.attributes('data-code')])).toEqual([
            ['unsupported', 'narration_ignored'],
            ['unsupported', 'animation_unsupported'],
            ['warning', 'link_unresolved'],
            ['info', 'transition_ignored'],
        ]);
        expect(lines[0]!.text()).toContain('30 slides (1–30): Recorded narration in the file is not carried over yet');
        expect(lines[1]!.text()).toContain('2 slides (14, 21): A PowerPoint animation or effect');
        expect(lines[1]!.text()).toContain('Which: “Freeform 5” (slide 14), “Oval 7” (slide 21)');
        expect(lines[2]!.text()).toContain('Slide 14: ');
        expect(lines[3]!.text()).toContain('30 slides (1–30): The slide transition');
    });

    it('names no more than six shapes in a note, and says how many more there are', () => {
        const notes = Array.from({ length: 9 }, (_, index) =>
            note('shape_placeholder', index + 1, 'unsupported', `Chart ${index + 1}`),
        );
        const { wrapper } = mountImporter({ scene: makeScene(), notes });
        const text = wrapper.get('[data-testid="scene-note"]').text();

        expect(text).toContain('9 slides (1–9): ');
        expect(text).toContain('Which: “Chart 1” (slide 1), “Chart 2” (slide 2)');
        expect(text).toContain('“Chart 6” (slide 6) and 3 more');
        expect(text).not.toContain('Chart 7');
    });

    it('lists no notes after a reload, when the converter’s notes are gone, and falls back for a note it does not know', () => {
        const { wrapper } = mountImporter({ scene: makeScene() });

        expect(wrapper.find('[data-testid="scene-notes"]').exists()).toBe(false);
        expect(wrapper.findAll('[data-testid="scene-strip-slide"]')).toHaveLength(3);

        const future = mountImporter({
            scene: makeScene(),
            notes: [{ slide: 1, level: 'warning', code: 'brand_new_thing', detail: '', subject: null } as never],
        });
        expect(future.wrapper.get('[data-testid="scene-note"]').text()).toContain(
            'Something in the file was left out.',
        );
    });

    describe('wording of everything the converter can say', () => {
        // `satisfies` makes this fail to compile when the converter adds a note code or a refusal the list lacks.
        const NOTE_CODES = Object.keys({
            animation_unsupported: true,
            transition_ignored: true,
            narration_ignored: true,
            video_ignored: true,
            link_unresolved: true,
            link_external_ignored: true,
            shape_in_group: true,
            text_overflow: true,
            alt_missing: true,
            hidden_slide_kept: true,
            slide_no_way_forward: true,
            shape_placeholder: true,
            layer_order: true,
            text_cleaned: true,
            link_program_ignored: true,
            link_action_unknown: true,
            legacy_font: true,
            reveal_lost: true,
            motion_calmed: true,
            picture_external: true,
        } satisfies Record<ConversionNote['code'], true>) as ConversionNote['code'][];
        const ERROR_KINDS = Object.keys({
            SceneNotPptx: true,
            SceneLegacy: true,
            SceneTooLarge: true,
            SceneMacro: true,
            SceneUnreadable: true,
            SceneNoSlides: true,
            SceneTooMany: true,
            SceneTooManyPictures: true,
            SceneSlideFailed: true,
            SceneCancelled: true,
            SceneToolsUnavailable: true,
            SceneFileNotRead: true,
        } satisfies Record<SceneConvertErrorKind, true>) as SceneConvertErrorKind[];

        it.each(['bn', 'en'] as const)('has %s words for every note code, level and refusal', (locale) => {
            const { i18n } = mountImporter({}, locale);
            const { te, t } = i18n.global;
            const words = [
                ...NOTE_CODES.map((code) => `authoring.scene.notes.${code}`),
                ...ERROR_KINDS.map((kind) => `authoring.scene.errors.${kind}`),
                ...(['unsupported', 'warning', 'info'] as const).map((level) => `authoring.scene.levels.${level}`),
                'authoring.scene.notes.unknown',
                'authoring.scene.errors.SceneSlideFailedAny',
                'authoring.scene.errors.SceneUploadFailed',
                'authoring.scene.errors.SceneKindLimit',
                'authoring.scene.dropped',
            ];

            for (const key of words) {
                // `te` with a locale does not fall back to the other language: the key must exist in this one.
                expect(te(key, locale), `${locale}: ${key}`).toBe(true);
                expect(t(key, { slide: '1', count: '1', max: '1', reason: 'x' }).trim(), `${locale}: ${key}`).not.toBe(
                    '',
                );
            }

            // The retired note of a refused macro file is gone: a macro deck is refused before anything is read.
            expect(te('authoring.scene.notes.macro_refused', locale)).toBe(false);

            if (locale === 'bn') {
                for (const code of NOTE_CODES) {
                    expect(t(`authoring.scene.notes.${code}`), code).toMatch(/[ঀ-৿]/);
                }
            }
        });

        it.each(['bn', 'en'] as const)('lists every note code in its own words in %s, never the fallback', (locale) => {
            const notes = NOTE_CODES.map((code, index) => note(code, index % 2 === 0 ? index + 1 : null, 'warning'));
            const { wrapper, t } = mountImporter({ scene: makeScene(), notes }, locale);
            const lines = wrapper.findAll('[data-testid="scene-note"]');

            expect(lines.map((line) => line.attributes('data-code'))).toEqual(NOTE_CODES);

            for (const [index, code] of NOTE_CODES.entries()) {
                expect(lines[index]!.text(), code).toContain(t(`authoring.scene.notes.${code}`));
                expect(lines[index]!.text(), code).not.toContain(t('authoring.scene.notes.unknown'));
            }
        });

        it.each(['bn', 'en'] as const)('uses no jargon of the scene format in the %s wording', (locale) => {
            const { i18n } = mountImporter({}, locale);
            const scene = (i18n.global.getLocaleMessage(locale) as { authoring: { scene: Record<string, unknown> } })
                .authoring.scene;
            const words = JSON.stringify(scene);

            // Teachers know buttons, slides and pictures; the format's own words are not for them.
            expect(words).not.toMatch(/\b(hotspot|layer|scene)s?\b/i);

            if (locale === 'bn') {
                expect(words).not.toMatch(/স্ক্রিন রিডার|হটস্পট|লেয়ার|সিন\b/);
            }
        });

        it('words the fallback texts of the converter, with a number placeholder where a number belongs', () => {
            for (const locale of ['bn', 'en'] as const) {
                const { i18n } = mountImporter({}, locale);
                const { te, t } = i18n.global;

                for (const key of ['button', 'next', 'previous', 'first', 'last', 'back', 'end']) {
                    expect(te(`authoring.scene.fallback.${key}`, locale), key).toBe(true);
                }

                for (const key of ['slideNumber', 'picture']) {
                    expect(t(`authoring.scene.fallback.${key}`, { n: '{n}' }), `${locale}: ${key}`).toContain('{n}');
                }
            }
        });
    });

    it('works with the real uploader: each distinct picture once, labelled by its number, in order', async () => {
        const actual = await vi.importActual<typeof import('@/components/authoring/slides/scene/upload')>(
            '@/components/authoring/slides/scene/upload',
        );
        vi.mocked(uploadSceneImages).mockImplementation(actual.uploadSceneImages);
        const conversion = makeConversion({ slides: 3 });
        // The converter shares identical pictures between slides: the same picture twice is stored once.
        conversion.images.push({ ...conversion.images[0]! });
        vi.mocked(convertPptxToScene).mockResolvedValue(conversion);
        const mounted = mountImporter();

        await choose(mounted.wrapper, deck('robot mission.pptx'));
        await vi.waitFor(() => expect(emitted(mounted)).toHaveLength(1));

        expect(uploaded.map((entry) => entry.label)).toEqual(['Slide picture 1', 'Slide picture 2', 'Slide picture 3']);
        expect(emitted(mounted)).toHaveLength(1);
        const [{ scene }] = emitted(mounted)[0] as [{ scene: ReturnType<typeof makeScene> }];
        expect(scene.slides.map((slide) => slide.base)).toEqual([1, 2, 3].map((n) => fixtureId('SCV', n)));
        expect(status(mounted.wrapper)).toBe(
            '3 slides are ready. The pictures below do not show what moves or appears when a button is tapped. Save, then try the slides in the preview.',
        );
    });

    it('stops the real uploader at the first picture that cannot be stored and adds nothing', async () => {
        const actual = await vi.importActual<typeof import('@/components/authoring/slides/scene/upload')>(
            '@/components/authoring/slides/scene/upload',
        );
        vi.mocked(uploadSceneImages).mockImplementation(actual.uploadSceneImages);
        vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 5 }));
        const calls = vi.fn(async (_file: File, label: string) => {
            if (calls.mock.calls.length === 2) {
                throw apiError(500, 'server_error');
            }

            return makeMediaAsset({ id: fixtureId('SCV', calls.mock.calls.length), label });
        });
        setContentApi(fakeContentApi({ uploadMedia: calls }));
        const mounted = mountImporter();

        await choose(mounted.wrapper, deck());
        await vi.waitFor(() => expect(mounted.wrapper.find('[data-testid="scene-error"]').exists()).toBe(true));

        expect(mounted.wrapper.get('[data-testid="scene-error"]').text()).toMatch(
            /^The pictures could not be uploaded \(.+\)\. Choose the file again; pictures that were already stored are not uploaded twice\.$/,
        );
        // Three at a time: the first failure ends the upload, so the last pictures are never started.
        expect(calls.mock.calls.length).toBeLessThan(5);
        expect(emitted(mounted)).toHaveLength(0);
        expect(pick(mounted.wrapper).attributes('disabled')).toBeUndefined();
    });

    it('shows the stored pictures as thumbnails, and a number where a picture is unknown', () => {
        const index = createMediaIndex([makeMediaAsset({ id: baseOf(1), url: '/api/v1/admin/media/base-1/file' })]);
        const { wrapper } = mountWithApp(SceneDeckImporter, {
            locale: 'en',
            props: { lang: 'bn', scene: makeScene() },
            global: { provide: { [MEDIA_INDEX as symbol]: index } },
        });
        const slides = wrapper.findAll('[data-testid="scene-strip-slide"]');

        expect(slides[0]!.get('img').attributes('src')).toBe('/api/v1/admin/media/base-1/file');
        expect(slides[0]!.get('img').attributes('alt')).toBe('');
        expect(slides[1]!.find('img').exists()).toBe(false);
        expect(slides[1]!.find('.authoring-scene-strip__thumb--none').text()).toBe('2');
    });

    describe('when a file is refused', () => {
        const KINDS: [SceneConvertErrorKind, number | null, string][] = [
            ['SceneNotPptx', null, 'Choose a PowerPoint (.pptx) file.'],
            ['SceneLegacy', null, 'This is an old .ppt file or a password-protected presentation.'],
            ['SceneTooLarge', null, 'This PowerPoint file is too large'],
            ['SceneMacro', null, 'This file can contain macros (small programs that run by themselves, .pptm).'],
            ['SceneUnreadable', null, 'This PowerPoint file cannot be read.'],
            ['SceneNoSlides', null, 'This file has no slides that can be used.'],
            ['SceneTooMany', null, 'This file has more than 40 slides. Remove some slides in PowerPoint'],
            ['SceneTooManyPictures', null, 'This file has too many different pictures (at most 150).'],
            [
                'SceneSlideFailed',
                5,
                'Slide 5 could not be made. Simplify or remove this slide in PowerPoint, then choose the file again.',
            ],
            ['SceneSlideFailed', null, 'A slide could not be made.'],
            [
                'SceneToolsUnavailable',
                null,
                'The tools for opening PowerPoint files could not be loaded. Your file is fine.',
            ],
            ['SceneFileNotRead', null, 'The file could not be read from your device.'],
        ];

        it.each(KINDS)(
            'says why for %s (slide %s), keeps the old slides and adds nothing',
            async (kind, slide, text) => {
                vi.mocked(convertPptxToScene).mockRejectedValue(new SceneConvertError(kind, slide));
                const mounted = mountImporter({ scene: makeScene({ slides: 2 }) });
                const { wrapper } = mounted;

                await choose(wrapper, deck());

                expect(wrapper.get('[data-testid="scene-error"]').text()).toContain(text);
                // A lesson holds one PowerPoint file in a way of explaining: never "split it into two decks".
                expect(wrapper.get('[data-testid="scene-error"]').text()).not.toMatch(/split|two decks|two lessons/i);
                expect(wrapper.get('[data-testid="scene-error"]').attributes('role')).toBe('alert');
                expect(pick(wrapper).attributes('aria-invalid')).toBe('true');
                expect(pick(wrapper).attributes('aria-describedby')).toContain(
                    wrapper.get('[data-testid="scene-error"]').attributes('id'),
                );
                expect(emitted(mounted)).toHaveLength(0);
                expect(uploadSceneImages).not.toHaveBeenCalled();
                // What was there stays, and the file can be chosen again at once.
                expect(wrapper.findAll('[data-testid="scene-strip-slide"]')).toHaveLength(2);
                expect(pick(wrapper).attributes('disabled')).toBeUndefined();
                expect(wrapper.find('[data-testid="scene-cancel"]').exists()).toBe(false);
                expect(document.activeElement).toBe(pick(wrapper).element);
            },
        );

        it('words every error in Bangla too, and clears the error when another file is chosen', async () => {
            vi.mocked(convertPptxToScene).mockRejectedValueOnce(new SceneConvertError('SceneNoSlides'));
            const { wrapper, t } = mountImporter({}, 'bn');

            await choose(wrapper, deck());
            expect(wrapper.get('[data-testid="scene-error"]').text()).toBe(t('authoring.scene.errors.SceneNoSlides'));
            expect(wrapper.get('[data-testid="scene-error"]').text()).toBe(
                'এই ফাইলে ব্যবহার করার মতো কোনো স্লাইড নেই।',
            );

            vi.mocked(convertPptxToScene).mockReturnValueOnce(new Promise(() => undefined));
            await choose(wrapper, deck());
            expect(wrapper.find('[data-testid="scene-error"]').exists()).toBe(false);
        });

        it('refuses by name before reading anything: old .ppt, macro files and other files; and by size', async () => {
            const { wrapper } = mountImporter();
            const error = () => wrapper.get('[data-testid="scene-error"]').text();

            await choose(wrapper, deck('old.ppt'));
            expect(error()).toContain('This is an old .ppt file');
            await choose(wrapper, deck('macros.pptm'));
            expect(error()).toContain('This file can contain macros');
            await choose(wrapper, deck('notes.txt'));
            expect(error()).toBe('Choose a PowerPoint (.pptx) file.');
            await choose(wrapper, Object.defineProperty(deck('huge.pptx'), 'size', { value: 30 * 1024 * 1024 + 1 }));
            expect(error()).toContain('too large (at most 30 MB)');

            expect(convertPptxToScene).not.toHaveBeenCalled();
            expect(wrapper.find('[data-testid="scene-cancel"]').exists()).toBe(false);
        });

        it('says what went wrong with the pictures when they cannot be stored, and adds nothing', async () => {
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 2 }));
            vi.mocked(uploadSceneImages).mockRejectedValue(apiError(500, 'server_error'));
            const mounted = mountImporter();

            await choose(mounted.wrapper, deck());

            expect(mounted.wrapper.get('[data-testid="scene-error"]').text()).toMatch(
                /^The pictures could not be uploaded \(.+\)\./,
            );
            expect(emitted(mounted)).toHaveLength(0);
            expect(pick(mounted.wrapper).attributes('disabled')).toBeUndefined();
        });

        it('shows an unforeseen failure of the converter as an unreadable file', async () => {
            vi.mocked(convertPptxToScene).mockRejectedValue(new TypeError('boom'));
            const { wrapper } = mountImporter();

            await choose(wrapper, deck());

            expect(wrapper.get('[data-testid="scene-error"]').text()).toBe('This PowerPoint file cannot be read.');
        });
    });

    describe('when the author stops it or leaves', () => {
        function stoppable() {
            let signal: AbortSignal | undefined;
            vi.mocked(convertPptxToScene).mockImplementation(
                (_data, options) =>
                    new Promise((_resolve, reject) => {
                        signal = options?.signal;
                        options?.signal?.addEventListener('abort', () =>
                            reject(new SceneConvertError('SceneCancelled')),
                        );
                    }),
            );

            return () => signal;
        }

        it('stops at "Cancel", says nothing was added and is ready for another file', async () => {
            const signal = stoppable();
            const mounted = mountImporter({ scene: makeScene({ slides: 2 }) });
            const { wrapper } = mounted;

            await choose(wrapper, deck());
            await wrapper.get('[data-testid="scene-cancel"]').trigger('click');
            await settle();

            expect(signal()?.aborted).toBe(true);
            expect(status(wrapper)).toBe('Stopped. Nothing was added to the lesson.');
            expect(wrapper.find('[data-testid="scene-error"]').exists()).toBe(false);
            expect(emitted(mounted)).toHaveLength(0);
            expect(uploadSceneImages).not.toHaveBeenCalled();
            expect(wrapper.find('[data-testid="scene-cancel"]').exists()).toBe(false);
            expect(pick(wrapper).attributes('disabled')).toBeUndefined();
            expect(wrapper.findAll('[data-testid="scene-strip-slide"]')).toHaveLength(2);
            expect(document.activeElement).toBe(pick(wrapper).element);
        });

        it('can be stopped while the pictures upload, and then hands over nothing', async () => {
            const conversion = makeConversion({ slides: 3 });
            vi.mocked(convertPptxToScene).mockResolvedValue(conversion);
            const release = deferred<void>();
            let signal: AbortSignal | undefined;
            vi.mocked(uploadSceneImages).mockImplementation(async (images, _upload, options) => {
                signal = options?.signal;
                await release.promise;

                return new Map(images.map((image) => [image.id, `media-${image.id}`]));
            });
            const mounted = mountImporter();

            await choose(mounted.wrapper, deck());
            expect(status(mounted.wrapper)).toBe('Uploading pictures 0 / 3…');
            await mounted.wrapper.get('[data-testid="scene-cancel"]').trigger('click');
            release.resolve();
            await settle();

            expect(signal?.aborted).toBe(true);
            expect(emitted(mounted)).toHaveLength(0);
            expect(status(mounted.wrapper)).toBe('Stopped. Nothing was added to the lesson.');
        });

        it('stops and hands over nothing when the importer leaves the page', async () => {
            const converting = deferred<SceneConversion>();
            let signal: AbortSignal | undefined;
            vi.mocked(convertPptxToScene).mockImplementation((_data, options) => {
                signal = options?.signal;

                return converting.promise;
            });
            uploadsOneByOne();
            const mounted = mountImporter();

            await choose(mounted.wrapper, deck());
            mounted.wrapper.unmount();
            expect(signal?.aborted).toBe(true);

            converting.resolve(makeConversion());
            await settle();
            expect(uploadSceneImages).not.toHaveBeenCalled();
            expect(uploaded).toEqual([]);
            expect(emitted(mounted)).toHaveLength(0);
        });
    });

    it('shows the errors the save or the server put on its scene, and nothing for other paths', () => {
        const path = 'slides.primary.0.translations.bn.scene';
        const scene = makeScene();
        scene.slides[2]!.key = 's7';
        const { wrapper } = mountImporter({
            scene,
            path,
            errors: {
                [path]: 'Choose a PowerPoint file.',
                [`${path}.slides.1.base`]: 'A picture is not available.',
                [`${path}.slides.0.alt`]: 'This must be plain words.',
                // The third slide of the scene is slide 7 of the file: that is the number the author knows.
                [`${path}.slides.2.hotspots.1.label`]: 'Every tappable area needs a name.',
                [`${path}.slides.2.hotspots.1.steps.0.layer`]: 'This refers to a picture that is not on this slide.',
                [`${path}.slides.1.layers.0.media`]: 'This must be one of the uploaded pictures.',
                [`${path}.slides.1.animations.2.effect.keyframes.1`]: 'The steps of a fade must go forward in time.',
                [`${path}.start`]: 'The first slide is not one of the slides.',
                'slides.primary.0.translations.en.scene': 'Not mine.',
                'slides.primary.1.translations.bn.scene': 'Not mine either.',
            },
        });

        expect(wrapper.findAll('[data-testid="scene-problems"] li').map((li) => li.text())).toEqual([
            'Choose a PowerPoint file.',
            'Slide 2 · Slide picture: A picture is not available.',
            'Slide 1 · Text read aloud: This must be plain words.',
            'Slide 7 · Button 2 · Name: Every tappable area needs a name.',
            'Slide 7 · Button 2 · Step 1: This refers to a picture that is not on this slide.',
            'Slide 2 · Moving or hidden picture 1 · Picture: This must be one of the uploaded pictures.',
            'Slide 2 · Movement 3 · Stage 2: The steps of a fade must go forward in time.',
            'First slide: The first slide is not one of the slides.',
        ]);
        // The error summary's link focuses the button by the scene's path.
        expect(pick(wrapper).attributes('data-path')).toBe(path);
        expect(pick(wrapper).attributes('aria-invalid')).toBe('true');
    });

    it('words a refusal inside the scene in Bangla too, with the slide and the part', () => {
        const path = 'slides.primary.0.translations.bn.scene';
        const { wrapper } = mountImporter(
            {
                scene: makeScene(),
                path,
                errors: { [`${path}.slides.1.hotspots.0.label`]: 'নামে ওয়েব ঠিকানা আছে।' },
            },
            'bn',
        );

        expect(wrapper.get('[data-testid="scene-problems"] li').text()).toBe(
            'স্লাইড ২ · বোতাম ১ · নাম: নামে ওয়েব ঠিকানা আছে।',
        );
    });

    describe('the words the converter writes itself', () => {
        it.each([
            ['bn', 'en', 'বোতাম', 'পরের স্লাইড', 'স্লাইড {n}', '৫'],
            ['en', 'bn', 'Button', 'Next slide', 'Slide {n}', '5'],
        ] as const)(
            'are those of the deck’s language (%s), not of the page’s (%s)',
            async (lang, page, button, next, slideNumber, five) => {
                vi.mocked(convertPptxToScene).mockRejectedValue(new SceneConvertError('SceneNoSlides'));
                const { wrapper } = mountImporter({ lang }, page);

                await choose(wrapper, deck());

                const texts = vi.mocked(convertPptxToScene).mock.calls[0]![1].texts;
                expect(texts).toMatchObject({ button, next, slideNumber });
                // The converter fills the number in, in the digits of the deck’s language.
                expect(texts.picture).toContain('{n}');
                expect(texts.formatNumber?.(5)).toBe(five);
                expect(Object.values(texts.jumps ?? {}).every((word) => word.trim() !== '')).toBe(true);
                expect(texts.jumps?.previous).toBe(lang === 'bn' ? 'আগের স্লাইড' : 'Previous slide');
            },
        );
    });

    describe('what a screen reader hears while the work goes on', () => {
        /** Counts how often the announcement is rewritten (each rewrite is one thing a screen reader may say). */
        function observeAnnouncements(wrapper: VueWrapper) {
            let records = 0;
            const observer = new MutationObserver((list) => {
                records += list.length;
            });
            observer.observe(wrapper.get('[data-testid="scene-announce"]').element, {
                childList: true,
                characterData: true,
                subtree: true,
            });

            return { count: () => records, stop: () => observer.disconnect() };
        }

        it('is the phase and every tenth of the slides, not each slide', async () => {
            const converting = deferred<SceneConversion>();
            let progress: ((value: { slide: number; total: number; step: string }) => void) | undefined;
            vi.mocked(convertPptxToScene).mockImplementation((_data, options) => {
                progress = options?.onProgress as typeof progress;

                return converting.promise;
            });
            const { wrapper } = mountImporter();
            await choose(wrapper, deck());
            const heard = observeAnnouncements(wrapper);

            for (let slide = 1; slide <= 40; slide++) {
                progress!({ slide, total: 40, step: 'drawing' });
                await nextTick();
            }

            await settle();
            const changes = heard.count();

            // The first slide, then once for every tenth: eleven announcements for forty slides.
            expect(changes).toBeGreaterThanOrEqual(10);
            expect(changes).toBeLessThanOrEqual(11);
            // The eyes still see every slide.
            expect(status(wrapper)).toBe('Making slide 40 / 40…');
            expect(wrapper.get('[data-testid="scene-announce"]').text()).toBe('Making slide 40 / 40…');
            heard.stop();
        });

        it('is the phase and every tenth of the pictures, not each picture', async () => {
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 150 }));
            let heard: ReturnType<typeof observeAnnouncements> | undefined;
            let during = 0;
            const { wrapper } = mountImporter();
            vi.mocked(uploadSceneImages).mockImplementation(async (images, _upload, options) => {
                heard = observeAnnouncements(wrapper);

                for (let done = 1; done <= images.length; done++) {
                    options?.onProgress?.(done, images.length);
                    await nextTick();
                }

                await settle();
                during = heard.count();

                return new Map(images.map((image) => [image.id, `media-${image.id}`]));
            });

            await choose(wrapper, deck());
            await vi.waitFor(() => expect(wrapper.emitted('converted')).toHaveLength(1));

            // Once for every tenth of the 150 pictures (the first announcement is made before the upload starts).
            expect(during).toBeGreaterThanOrEqual(9);
            expect(during).toBeLessThanOrEqual(11);
            expect(wrapper.get('[data-testid="scene-announce"]').text()).toBe(
                '150 slides are ready. The pictures below do not show what moves or appears when a button is tapped. Save, then try the slides in the preview.',
            );
            heard?.stop();
        });
    });

    describe('when the same file is chosen again after a failure or a stop', () => {
        async function withRealUploader() {
            const actual = await vi.importActual<typeof import('@/components/authoring/slides/scene/upload')>(
                '@/components/authoring/slides/scene/upload',
            );
            vi.mocked(uploadSceneImages).mockImplementation(actual.uploadSceneImages);
        }

        it('sends only the pictures the first try did not store', async () => {
            await withRealUploader();
            // The converter makes the same pictures again from the same file.
            vi.mocked(convertPptxToScene).mockImplementation(async () => makeConversion({ slides: 5 }));
            const stored: string[] = [];
            let failing = true;
            const send = vi.fn(async (_file: File, label: string) => {
                if (failing && label === 'Slide picture 3') {
                    throw apiError(500, 'server_error');
                }

                stored.push(label);

                return makeMediaAsset({ id: fixtureId('SCV', stored.length), label });
            });
            setContentApi(fakeContentApi({ uploadMedia: send }));
            const mounted = mountImporter();

            await choose(mounted.wrapper, deck());
            await vi.waitFor(() => expect(mounted.wrapper.find('[data-testid="scene-error"]').exists()).toBe(true));
            const storedFirst = stored.length;
            expect(storedFirst).toBeGreaterThanOrEqual(1);
            expect(emitted(mounted)).toHaveLength(0);

            failing = false;
            await choose(mounted.wrapper, deck());
            await vi.waitFor(() => expect(emitted(mounted)).toHaveLength(1));

            // Five different pictures, each stored exactly once: the second try spent no upload on the first try’s.
            expect(stored).toHaveLength(5);
            expect(new Set(stored).size).toBe(5);
            const [{ scene }] = emitted(mounted)[0] as [{ scene: ReturnType<typeof makeScene> }];
            expect(new Set(scene.slides.map((slide) => slide.base)).size).toBe(5);
            expect(mounted.wrapper.find('[data-testid="scene-error"]').exists()).toBe(false);
        });

        it('remembers the stored pictures for the lesson page that stored them, and for no other', async () => {
            await withRealUploader();
            vi.mocked(convertPptxToScene).mockImplementation(async () => makeConversion({ slides: 2 }));
            const send = vi.fn(async (_file: File, label: string) =>
                makeMediaAsset({ id: fixtureId('SCV', send.mock.calls.length), label }),
            );
            setContentApi(fakeContentApi({ uploadMedia: send }));
            const page = createMediaIndex();
            const onPage = () =>
                mountWithApp(SceneDeckImporter, {
                    locale: 'en',
                    props: { lang: 'bn', scene: null },
                    global: { provide: { [MEDIA_INDEX as symbol]: page } },
                    attachTo: document.body,
                });
            const first = onPage();
            const second = onPage();
            const elsewhere = mountImporter();

            await choose(first.wrapper, deck());
            await vi.waitFor(() => expect(first.wrapper.emitted('converted')).toHaveLength(1));
            expect(send).toHaveBeenCalledTimes(2);

            // The same page (the editor’s media index): nothing is sent again.
            await choose(second.wrapper, deck());
            await vi.waitFor(() => expect(second.wrapper.emitted('converted')).toHaveLength(1));
            expect(send).toHaveBeenCalledTimes(2);

            // Another page (or another person) does not know those pictures: it stores its own.
            await choose(elsewhere.wrapper, deck());
            await vi.waitFor(() => expect(emitted(elsewhere)).toHaveLength(1));
            expect(send).toHaveBeenCalledTimes(4);
        });

        it('aborts the picture being sent when the author stops, and remembers what arrived', async () => {
            await withRealUploader();
            vi.mocked(convertPptxToScene).mockImplementation(async () => makeConversion({ slides: 3 }));
            const signals: (AbortSignal | undefined)[] = [];
            const send = vi.fn(
                (_file: File, label: string, signal?: AbortSignal) =>
                    new Promise<never>((_resolve, reject) => {
                        signals.push(signal);
                        signal?.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
                        void label;
                    }),
            );
            setContentApi(fakeContentApi({ uploadMedia: send }));
            const mounted = mountImporter();

            await choose(mounted.wrapper, deck());
            await vi.waitFor(() => expect(send).toHaveBeenCalledTimes(3));
            expect(signals.every((signal) => signal !== undefined && !signal.aborted)).toBe(true);

            await mounted.wrapper.get('[data-testid="scene-cancel"]').trigger('click');
            await settle();

            // The requests under way are cancelled, not waited for.
            expect(signals.every((signal) => signal?.aborted)).toBe(true);
            expect(status(mounted.wrapper)).toBe('Stopped. Nothing was added to the lesson.');
            expect(mounted.wrapper.find('[data-testid="scene-error"]').exists()).toBe(false);
            expect(emitted(mounted)).toHaveLength(0);
            expect(pick(mounted.wrapper).attributes('disabled')).toBeUndefined();
        });
    });

    describe('when the tools for opening PowerPoint cannot be loaded, or the file cannot be read', () => {
        it('says the tools could not be loaded, not that the file is bad, and tries the same file again', async () => {
            vi.mocked(convertPptxToScene).mockRejectedValueOnce(new SceneConvertError('SceneToolsUnavailable'));
            vi.mocked(convertPptxToScene).mockResolvedValueOnce(makeConversion({ slides: 2 }));
            uploadsOneByOne();
            const mounted = mountImporter();
            const { wrapper } = mounted;
            const file = deck('robot.pptx');
            const read = vi.spyOn(file, 'arrayBuffer');

            await choose(wrapper, file);

            const message = wrapper.get('[data-testid="scene-error"]').text();
            expect(message).toBe(
                'The tools for opening PowerPoint files could not be loaded. Your file is fine. Check your connection and press “Try again”, or reload the page.',
            );
            expect(message).not.toContain('cannot be read');
            expect(wrapper.get('[data-testid="scene-retry"]').text()).toBe('Try again');
            expect(pick(wrapper).attributes('disabled')).toBeUndefined();
            expect(emitted(mounted)).toHaveLength(0);

            // One press repeats the same file: the chooser is not opened again.
            await wrapper.get('[data-testid="scene-retry"]').trigger('click');
            await settle();

            expect(read).toHaveBeenCalledTimes(2);
            expect(convertPptxToScene).toHaveBeenCalledTimes(2);
            expect(emitted(mounted)).toHaveLength(1);
            expect(wrapper.find('[data-testid="scene-error"]').exists()).toBe(false);
            expect(wrapper.find('[data-testid="scene-retry"]').exists()).toBe(false);
        });

        it('says the file could not be read from the device, in its own words, and offers to try again', async () => {
            let reads = 0;
            const file = deck('robot.pptx');
            Object.defineProperty(file, 'arrayBuffer', {
                value: () =>
                    ++reads === 1
                        ? Promise.reject(new DOMException('The file is gone', 'NotFoundError'))
                        : Promise.resolve(new ArrayBuffer(2)),
            });
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 2 }));
            uploadsOneByOne();
            const mounted = mountImporter();
            const { wrapper } = mounted;

            await choose(wrapper, file);

            const message = wrapper.get('[data-testid="scene-error"]').text();
            expect(message).toContain('The file could not be read from your device.');
            expect(message).toContain('a file in a cloud folder may still be downloading');
            // Not the wording of a broken PowerPoint file: re-saving it in PowerPoint would not help.
            expect(message).not.toContain('This PowerPoint file cannot be read.');
            expect(convertPptxToScene).not.toHaveBeenCalled();

            await wrapper.get('[data-testid="scene-retry"]').trigger('click');
            await settle();

            expect(reads).toBe(2);
            expect(emitted(mounted)).toHaveLength(1);
        });

        it('offers no “Try again” for a file the converter refuses, and takes it away when another file is chosen', async () => {
            vi.mocked(convertPptxToScene).mockRejectedValueOnce(new SceneConvertError('SceneToolsUnavailable'));
            vi.mocked(convertPptxToScene).mockRejectedValueOnce(new SceneConvertError('SceneNoSlides'));
            const { wrapper } = mountImporter();

            await choose(wrapper, deck());
            expect(wrapper.find('[data-testid="scene-retry"]').exists()).toBe(true);

            await choose(wrapper, deck());
            expect(wrapper.get('[data-testid="scene-error"]').text()).toBe('This file has no slides that can be used.');
            expect(wrapper.find('[data-testid="scene-retry"]').exists()).toBe(false);
        });

        it('words both in Bangla', async () => {
            vi.mocked(convertPptxToScene).mockRejectedValue(new SceneConvertError('SceneToolsUnavailable'));
            const { wrapper, t } = mountImporter({}, 'bn');

            await choose(wrapper, deck());

            expect(wrapper.get('[data-testid="scene-error"]').text()).toBe(
                t('authoring.scene.errors.SceneToolsUnavailable'),
            );
            expect(wrapper.get('[data-testid="scene-retry"]').text()).toBe('আবার চেষ্টা করুন');
            expect(t('authoring.scene.errors.SceneFileNotRead')).toMatch(/[ঀ-৿]/);
        });
    });

    describe('the limit of a refresher or a practice set (every slide of a deck counts)', () => {
        const ENGLISH =
            'This PowerPoint file has 13 slides. A refresher or a practice set holds at most 12 blocks or slides, and a PowerPoint deck counts every slide. Remove slides in PowerPoint and choose the file again. No pictures were uploaded.';

        it('refuses a longer deck once it is converted and before any picture is stored', async () => {
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 13 }));
            uploadsOneByOne();
            const mounted = mountImporter({ scene: makeScene({ slides: 2 }), maxSlides: 12 });
            const { wrapper } = mounted;

            await choose(wrapper, deck());

            expect(wrapper.get('[data-testid="scene-error"]').text()).toBe(ENGLISH);
            expect(wrapper.get('[data-testid="scene-error"]').attributes('role')).toBe('alert');
            expect(uploadSceneImages).not.toHaveBeenCalled();
            expect(uploaded).toEqual([]);
            expect(emitted(mounted)).toHaveLength(0);
            // What was there stays, and another file can be chosen at once.
            expect(wrapper.findAll('[data-testid="scene-strip-slide"]')).toHaveLength(2);
            expect(pick(wrapper).attributes('disabled')).toBeUndefined();
            expect(pick(wrapper).attributes('aria-invalid')).toBe('true');
            expect(wrapper.find('[data-testid="scene-retry"]').exists()).toBe(false);
        });

        it('takes a deck of exactly the limit', async () => {
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 12 }));
            uploadsOneByOne();
            const mounted = mountImporter({ maxSlides: 12 });

            await choose(mounted.wrapper, deck());

            expect(emitted(mounted)).toHaveLength(1);
            expect(mounted.wrapper.find('[data-testid="scene-error"]').exists()).toBe(false);
        });

        it('has no limit of its own when the page gives none, and none for the English deck (the server counts the Bangla one)', async () => {
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 13 }));
            uploadsOneByOne();
            const general = mountImporter();
            const english = mountImporter({ lang: 'en', maxSlides: 12 });

            await choose(general.wrapper, deck());
            await choose(english.wrapper, deck());

            expect(emitted(general)).toHaveLength(1);
            expect(emitted(english)).toHaveLength(1);
        });

        it('words the refusal in Bangla with Bangla digits', async () => {
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 13 }));
            const { wrapper } = mountImporter({ maxSlides: 12 }, 'bn');

            await choose(wrapper, deck());

            expect(wrapper.get('[data-testid="scene-error"]').text()).toBe(
                'এই PowerPoint ফাইলে ১৩টি স্লাইড আছে। ঝালাই বা অনুশীলন-সেটে সর্বোচ্চ ১২টি অংশ বা স্লাইড থাকতে পারে, আর PowerPoint-এর প্রতিটি স্লাইড গোনা হয়। PowerPoint-এ স্লাইড কমিয়ে ফাইলটি আবার বেছে নিন। কোনো ছবি আপলোড হয়নি।',
            );
        });
    });

    describe('the page’s import gate', () => {
        it('counts the importer while it converts and uploads, and lets go when it ends, fails or is stopped', async () => {
            const gate = createImportGate();
            const converting = deferred<SceneConversion>();
            vi.mocked(convertPptxToScene).mockImplementationOnce(() => converting.promise);
            uploadsOneByOne();
            const mounted = mountImporter({}, 'en', gate);
            const { wrapper } = mounted;
            expect(gate.working).toBe(0);

            await choose(wrapper, deck());
            expect(gate.working).toBe(1);

            converting.resolve(makeConversion({ slides: 2 }));
            await settle();
            expect(emitted(mounted)).toHaveLength(1);
            expect(gate.working).toBe(0);

            vi.mocked(convertPptxToScene).mockRejectedValueOnce(new SceneConvertError('SceneNoSlides'));
            await choose(wrapper, deck());
            expect(wrapper.find('[data-testid="scene-error"]').exists()).toBe(true);
            expect(gate.working).toBe(0);

            vi.mocked(convertPptxToScene).mockImplementationOnce(
                (_data, options) =>
                    new Promise((_resolve, reject) => {
                        options?.signal?.addEventListener('abort', () =>
                            reject(new SceneConvertError('SceneCancelled')),
                        );
                    }),
            );
            await choose(wrapper, deck());
            expect(gate.working).toBe(1);
            await wrapper.get('[data-testid="scene-cancel"]').trigger('click');
            await settle();
            expect(gate.working).toBe(0);
            expect(gate.dropped).toBe(0);
        });

        it('counts every importer that works, one each', async () => {
            const gate = createImportGate();
            vi.mocked(convertPptxToScene).mockReturnValue(new Promise(() => undefined));
            const first = mountImporter({}, 'en', gate);
            const second = mountImporter({ lang: 'en' }, 'en', gate);

            await choose(first.wrapper, deck());
            await choose(second.wrapper, deck());

            expect(gate.working).toBe(2);
        });

        it('reports an import that has to leave while it works, and lets go of its count', async () => {
            const gate = createImportGate();
            vi.mocked(convertPptxToScene).mockReturnValue(new Promise(() => undefined));
            const mounted = mountImporter({}, 'en', gate);

            await choose(mounted.wrapper, deck());
            expect(gate.working).toBe(1);
            mounted.wrapper.unmount();

            expect(gate.working).toBe(0);
            expect(gate.dropped).toBe(1);
            expect(emitted(mounted)).toHaveLength(0);
        });

        it('reports nothing for an importer that leaves while it is idle', () => {
            const gate = createImportGate();
            const mounted = mountImporter({}, 'en', gate);

            mounted.wrapper.unmount();

            expect(gate.working).toBe(0);
            expect(gate.dropped).toBe(0);
        });

        it('starts no file while the page saves or runs a workflow action', async () => {
            const gate = createImportGate();
            gate.locked = true;
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion());
            const { wrapper } = mountImporter({}, 'en', gate);

            expect(pick(wrapper).attributes('disabled')).toBeDefined();
            expect(wrapper.get('[data-testid="scene-file"]').attributes('disabled')).toBeDefined();
            await choose(wrapper, deck());
            expect(convertPptxToScene).not.toHaveBeenCalled();
            expect(gate.working).toBe(0);

            gate.locked = false;
            await nextTick();
            expect(pick(wrapper).attributes('disabled')).toBeUndefined();
        });
    });

    describe('once a run has ended', () => {
        it('says nothing more when a picture reports late, so the error alert is the last thing heard', async () => {
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 4 }));
            let late: ((done: number, total: number) => void) | undefined;
            vi.mocked(uploadSceneImages).mockImplementation(async (_images, _upload, options) => {
                late = options?.onProgress;

                throw apiError(500, 'server_error');
            });
            const { wrapper } = mountImporter();
            const heard = () => wrapper.get('[data-testid="scene-announce"]').text();

            await choose(wrapper, deck());
            expect(wrapper.find('[data-testid="scene-error"]').exists()).toBe(true);
            expect(heard()).toBe('');

            late?.(2, 4);
            late?.(4, 4);
            await settle();

            expect(heard()).toBe('');
            expect(status(wrapper)).toBe('');
        });

        it('says nothing more when the converter reports a slide late', async () => {
            let progress: ((value: { slide: number; total: number; step: string }) => void) | undefined;
            vi.mocked(convertPptxToScene).mockImplementation((_data, options) => {
                progress = options?.onProgress as typeof progress;

                return Promise.reject(new SceneConvertError('SceneSlideFailed', 3));
            });
            const { wrapper } = mountImporter();

            await choose(wrapper, deck());
            expect(wrapper.find('[data-testid="scene-error"]').exists()).toBe(true);

            progress?.({ slide: 4, total: 12, step: 'drawing' });
            await settle();

            expect(wrapper.get('[data-testid="scene-announce"]').text()).toBe('');
            expect(wrapper.get('[data-testid="scene-importer"]').attributes('data-state')).toBe('idle');
        });

        it('gives the uploader the uploads on their way for the lesson page, so a quick retry waits for them', async () => {
            vi.mocked(convertPptxToScene).mockImplementation(async () => makeConversion({ slides: 2 }));
            const seen: { inflight: unknown; session: unknown }[] = [];
            vi.mocked(uploadSceneImages).mockImplementation(async (images, _upload, options) => {
                seen.push({ inflight: options?.inflight, session: options?.session });

                return new Map(images.map((image) => [image.id, `media-${image.id}`]));
            });
            const page = createMediaIndex();
            const onPage = () =>
                mountWithApp(SceneDeckImporter, {
                    locale: 'en',
                    props: { lang: 'bn', scene: null },
                    global: { provide: { [MEDIA_INDEX as symbol]: page } },
                    attachTo: document.body,
                });
            const first = onPage();
            const second = onPage();
            const elsewhere = mountImporter();

            await choose(first.wrapper, deck());
            await choose(second.wrapper, deck());
            await choose(elsewhere.wrapper, deck());

            expect(seen).toHaveLength(3);
            expect(seen[0]!.inflight).toBeInstanceOf(Map);
            expect(seen[1]!.inflight).toBe(seen[0]!.inflight);
            expect(seen[1]!.session).toBe(seen[0]!.session);
            expect(seen[2]!.inflight).not.toBe(seen[0]!.inflight);
        });
    });

    it('does nothing while disabled', async () => {
        const mounted = mountImporter({ disabled: true });

        expect(pick(mounted.wrapper).attributes('disabled')).toBeDefined();
        await choose(mounted.wrapper, deck());
        expect(convertPptxToScene).not.toHaveBeenCalled();
    });
});
