import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, provide, reactive } from 'vue';

import type { ContentVersionDetail, EditorSlide } from '@/api/content';
import { documentInput, draftFromVersion, type LessonDraft, sceneErrors } from '@/components/authoring/draft';
import { createImportGate, IMPORT_GATE } from '@/components/authoring/importGate';
import LessonDocumentEditor from '@/components/authoring/LessonDocumentEditor.vue';
import { convertPptxToScene } from '@/components/authoring/slides/scene/convert';
import { SceneConvertError } from '@/components/authoring/slides/scene/errors';
import { uploadSceneImages } from '@/components/authoring/slides/scene/upload';
import { setContentApi } from '@/composables/useContentApi';
import { useAuthStore } from '@/stores/auth';
import { makeMe } from '@/test-utils/auth';
import { fakeContentApi, makeContentVersion, makeEditorSlide, makeMediaAsset } from '@/test-utils/content';
import { AUTHOR_KEYS } from '@/test-utils/curriculum';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

import { baseOf, makeBusyScene, makeConversion, makeScene, makeSceneRow, note } from './sceneFixtures';

// Vitest hands CSS imports (`?raw` too) back empty, and the app's TypeScript has no Node types by design: the
// stylesheet is read with Node's own loader, from the project root that Vitest runs in.
const nodeFs = 'node:fs';
const { readFileSync } = (await import(/* @vite-ignore */ nodeFs)) as {
    readFileSync: (path: string, encoding: 'utf8') => string;
};
const css = readFileSync(
    `${(globalThis as unknown as { process: { cwd: () => string } }).process.cwd()}/resources/css/panel/authoring.css`,
    'utf8',
);

vi.mock('@/components/authoring/slides/scene/convert', () => ({ convertPptxToScene: vi.fn() }));
vi.mock('@/components/authoring/slides/scene/upload', () => ({ uploadSceneImages: vi.fn() }));

const PPTX = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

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

async function chooseFile(editor: ReturnType<typeof deck>, name = 'robot mission.pptx', lang = 'bn'): Promise<void> {
    const input = editor.get(`[data-testid="scene-importer"][data-lang="${lang}"] [data-testid="scene-file"]`);
    Object.defineProperty(input.element, 'files', {
        value: [new File(['PK'], name, { type: PPTX })],
        configurable: true,
    });
    await input.trigger('change');
    await settle();
}

function versionWith(variant: string, rows: EditorSlide[]): ContentVersionDetail {
    return makeContentVersion({
        slides: { primary: [], simpler_words: [], drawing: [], real_life: [], small_steps: [], [variant]: rows },
        media: [makeMediaAsset({ id: baseOf(1), url: '/media/base-1' })],
    });
}

const NO_BLOCKS = { primary: [], simpler_words: [], drawing: [], real_life: [], small_steps: [] };
const NO_SLIDES = NO_BLOCKS;

function deferred<T>() {
    let resolve!: (value: T) => void;
    const promise = new Promise<T>((done) => {
        resolve = done;
    });

    return { promise, resolve };
}

/** The fields of a picture or animation slide that a PowerPoint deck must never show. */
const PICTURE_FIELDS =
    /\.(alt|caption|transcript|hold_seconds|still_frame|loop|same_visual|audio_media_id|visual_media_id)$/;

describe('the one-button PowerPoint upload in the deck editor', () => {
    let stored: number;

    beforeEach(() => {
        document.body.innerHTML = '';
        stored = 0;
        setContentApi(
            fakeContentApi({
                uploadMedia: vi.fn(async (_file: File, label: string) => {
                    stored += 1;

                    return makeMediaAsset({ id: fixtureId('SCV', stored), label });
                }),
            }),
        );
        vi.mocked(uploadSceneImages).mockImplementation(async (images, upload) => {
            const ids = new Map<string, string>();

            for (const image of images) {
                ids.set(image.id, await upload(image.blob, `picture ${image.id}`));
            }

            return ids;
        });
    });

    afterEach(() => {
        setContentApi(null);
        vi.mocked(convertPptxToScene).mockReset();
        vi.mocked(uploadSceneImages).mockReset();
    });

    it('starts an empty deck with the one button, and folds every other format away', async () => {
        const { wrapper } = mountEditor(makeContentVersion());
        await sourceRadio(wrapper, 'real_life', 'slides').setValue(true);
        await settle();
        const editor = deck(wrapper, 'real_life');

        expect(editor.get('[data-testid="scene-start"] [data-testid="scene-pick"]').text()).toBe(
            'Choose a PowerPoint file',
        );
        expect(editor.get('[data-testid="scene-start"]').text()).toContain('Interactive slides from PowerPoint');
        expect(editor.text()).toContain('This deck has no slides yet.');

        // Pictures, PDF pages, animations and narration stay, behind one disclosure that starts closed.
        const other = editor.get('[data-testid="other-formats"]');
        expect(other.element.tagName).toBe('DETAILS');
        expect(other.attributes('open')).toBeUndefined();
        expect(other.get('summary').text()).toBe('Other formats');
        for (const inside of [
            'select[name="slide_type"]',
            '[data-action="add-slide"]',
            '[data-testid="slide-import-images"]',
            '[data-testid="slide-import-lottie"]',
            '[data-testid="slide-import-pdf"]',
        ]) {
            expect(other.find(inside).exists()).toBe(true);
        }
        expect(editor.find('[data-testid="scene-start"] details').exists()).toBe(false);

        // The old picture-per-slide PowerPoint importer cannot be reached any more.
        expect(editor.find('[data-testid="pptx-importer"]').exists()).toBe(false);
        expect(editor.find('[data-testid="slide-import-pptx"]').exists()).toBe(false);
        expect(editor.find('[name="slide_pptx"]').exists()).toBe(false);
    });

    it('turns the chosen file into the deck’s one row, announces it and puts focus on its button', async () => {
        const conversion = makeConversion({
            slides: 3,
            notes: [note('animation_unsupported', 2, 'unsupported'), note('transition_ignored', null, 'info')],
        });
        vi.mocked(convertPptxToScene).mockResolvedValue(conversion);
        const { wrapper, draft } = mountEditor(makeContentVersion());
        await sourceRadio(wrapper, 'real_life', 'slides').setValue(true);
        await settle();
        const editor = deck(wrapper, 'real_life');

        await chooseFile(editor);

        expect(convertPptxToScene).toHaveBeenCalledTimes(1);
        expect(draft.slides.real_life).toHaveLength(1);
        const row = draft.slides.real_life[0]!;
        expect(row.type).toBe('scene');
        expect(row.bn.scene?.slides.map((slide) => slide.base)).toEqual([1, 2, 3].map((n) => fixtureId('SCV', n)));
        expect(row.bn.sceneNotes.map((entry) => entry.code)).toEqual(['animation_unsupported', 'transition_ignored']);

        // The row: the converted slides read-only, the notes, one secondary button; the start section is gone.
        const rows = editor.findAll('[data-testid="slide-row"]');
        expect(rows).toHaveLength(1);
        expect(rows[0]!.attributes('data-type')).toBe('scene');
        expect(rows[0]!.get('legend').text()).toBe('PowerPoint slides (interactive)');
        expect(rows[0]!.findAll('[data-testid="scene-strip-slide"]')).toHaveLength(3);
        expect(rows[0]!.findAll('[data-testid="scene-note"]')).toHaveLength(2);
        expect(rows[0]!.get('[data-testid="scene-pick"]').text()).toBe('Replace the file');
        expect(editor.find('[data-testid="scene-start"]').exists()).toBe(false);
        expect(editor.find('[data-testid="other-formats"]').exists()).toBe(false);
        expect(editor.get('[data-testid="scene-alone"]').text()).toContain('stands alone');
        expect(editor.get('[data-testid="slide-announcement"]').text()).toBe('PowerPoint deck added with 3 slides.');
        expect(document.activeElement?.getAttribute('data-path')).toBe('slides.real_life.0.translations.bn.scene');
        // The variant's hint counts the child's slides, not rows.
        expect(wrapper.text()).toContain('3 slides');

        // What is sent: no timing, no loop, no caption, no narration; the poster and its description from the start slide.
        expect(documentInput(draft, 3).slides?.real_life).toEqual([
            {
                id: null,
                type: 'scene',
                hold_seconds: null,
                loop: false,
                still_frame: null,
                translations: {
                    bn: {
                        visual_media_id: fixtureId('SCV', 1),
                        alt: conversion.draft.slides[0]!.alt,
                        caption: null,
                        transcript: null,
                        audio_media_id: null,
                        scene: row.bn.scene,
                    },
                    en: null,
                },
            },
        ]);
    });

    it('shows a PowerPoint row with no description, caption, time on screen, narration or kind of its own', async () => {
        const { wrapper } = mountEditor(versionWith('real_life', [makeSceneRow(1, makeBusyScene())]));
        await settle();
        const row = deck(wrapper, 'real_life').get('[data-testid="slide-row"]');

        const names = row.findAll('[name]').map((field) => field.attributes('name') ?? '');
        expect(names.filter((name) => PICTURE_FIELDS.test(name))).toEqual([]);
        expect(row.find('textarea').exists()).toBe(false);
        expect(row.find('input:not([type="file"])').exists()).toBe(false);
        expect(row.find('select').exists()).toBe(false);
        expect(row.find('[data-slide-move]').exists()).toBe(false);
        expect(deck(wrapper, 'real_life').find('select[name="slide_type"]').exists()).toBe(false);
        expect(deck(wrapper, 'real_life').find('[data-testid="media-picker"]').exists()).toBe(false);
        // Its buttons: replace the file, add English, remove the deck. Nothing else.
        expect(row.findAll('button').map((button) => button.text())).toEqual([
            'Replace the file',
            'Add English',
            'Remove the deck',
        ]);
        expect(row.findAll('button').every((button) => button.element.tagName === 'BUTTON')).toBe(true);
        // Each slide’s derived description is there to read.
        expect(row.findAll('[data-testid="scene-alt"]').map((alt) => alt.text())).toEqual([
            'Slide 1: স্লাইড 1-এর বর্ণনা',
            'Slide 2: স্লাইড 2-এর বর্ণনা',
            'Slide 3: স্লাইড 3-এর বর্ণনা',
        ]);
        expect(row.find('[data-testid="scene-strip-slide"] img').attributes('src')).toBe('/media/base-1');
    });

    it('replaces the file of a saved deck, replacing the notes with the new file’s, and announces it', async () => {
        const replacement = makeConversion({ slides: 2, notes: [note('video_ignored', 1, 'unsupported')] });
        vi.mocked(convertPptxToScene).mockResolvedValue(replacement);
        const { wrapper, draft } = mountEditor(versionWith('real_life', [makeSceneRow(1)]));
        await settle();
        const editor = deck(wrapper, 'real_life');
        const id = draft.slides.real_life[0]!.id;
        expect(editor.findAll('[data-testid="scene-strip-slide"]')).toHaveLength(3);
        expect(editor.find('[data-testid="scene-notes"]').exists()).toBe(false);

        await chooseFile(editor);

        expect(draft.slides.real_life).toHaveLength(1);
        // The same row (its identity stays), with the new scene.
        expect(draft.slides.real_life[0]!.id).toBe(id);
        expect(draft.slides.real_life[0]!.bn.scene?.slides).toHaveLength(2);
        expect(editor.findAll('[data-testid="scene-strip-slide"]')).toHaveLength(2);
        expect(editor.findAll('[data-testid="scene-note"]')).toHaveLength(1);
        expect(editor.get('[data-testid="slide-announcement"]').text()).toBe(
            'PowerPoint file replaced (Bangla): 2 slides.',
        );
    });

    it('offers English as the same single picker, all or nothing', async () => {
        const english = makeConversion({ slides: 2 });
        vi.mocked(convertPptxToScene).mockResolvedValue(english);
        const { wrapper, draft } = mountEditor(versionWith('real_life', [makeSceneRow(1)]));
        await settle();
        const editor = deck(wrapper, 'real_life');
        expect(editor.findAll('[data-testid="scene-importer"]')).toHaveLength(1);

        await editor.get('[data-action="toggle-english"]').trigger('click');
        await settle();

        // The same picker, for English; English without a file is refused before saving.
        const pickers = editor.findAll('[data-testid="scene-importer"]');
        expect(pickers.map((picker) => picker.attributes('data-lang'))).toEqual(['bn', 'en']);
        expect(pickers[1]!.get('[data-testid="scene-pick"]').text()).toBe('Choose a PowerPoint file');
        expect(editor.text()).toContain('Pictures with words in them are never shown in the other language.');
        expect(editor.get('[data-testid="slide-announcement"]').text()).toBe(
            'English added to the PowerPoint deck: choose the English file.',
        );
        expect(Object.keys(sceneErrors(draft, { alone: 'a', empty: 'b', tooMany: 'c', english: 'd' }))).toEqual([
            'slides.real_life.0.translations.en.scene',
        ]);

        await chooseFile(editor, 'english.pptx', 'en');

        expect(draft.slides.real_life[0]!.en?.scene?.slides).toHaveLength(2);
        expect(draft.slides.real_life[0]!.bn.scene?.slides).toHaveLength(3);
        expect(sceneErrors(draft, { alone: 'a', empty: 'b', tooMany: 'c', english: 'd' })).toEqual({});
        expect(documentInput(draft, 3).slides?.real_life[0]!.translations.en).toMatchObject({
            visual_media_id: fixtureId('SCV', 1),
            caption: null,
            audio_media_id: null,
        });
        expect(
            editor.findAll('[data-testid="scene-importer"][data-lang="en"] [data-testid="scene-strip-slide"]'),
        ).toHaveLength(2);

        await editor.get('[data-action="toggle-english"]').trigger('click');
        await settle();
        expect(draft.slides.real_life[0]!.en).toBeNull();
        expect(editor.findAll('[data-testid="scene-importer"]')).toHaveLength(1);
    });

    it('asks before removing the deck, and then offers the one button again', async () => {
        const { wrapper, draft } = mountEditor(versionWith('real_life', [makeSceneRow(1)]));
        await settle();
        const editor = deck(wrapper, 'real_life');

        await editor.get('[data-action="remove-slide"]').trigger('click');
        await settle();
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('Remove this PowerPoint deck?');
        await dialog
            .findAll('button')
            .find((button) => button.text() === 'Cancel')!
            .trigger('click');
        await settle();
        expect(draft.slides.real_life).toHaveLength(1);

        await editor.get('[data-action="remove-slide"]').trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        expect(draft.slides.real_life).toHaveLength(0);
        expect(editor.get('[data-testid="slide-announcement"]').text()).toBe('The PowerPoint deck has been removed.');
        expect(editor.find('[data-testid="scene-start"] [data-testid="scene-pick"]').exists()).toBe(true);
        expect(editor.find('[data-testid="other-formats"]').exists()).toBe(true);
        expect(document.activeElement?.getAttribute('data-path')).toBe('slides.real_life.0.translations.bn.scene');
    });

    it('keeps picture decks as they were: no PowerPoint button beside their slides, and their formats open', async () => {
        const version = makeContentVersion({
            slides: {
                primary: [],
                simpler_words: [],
                drawing: [makeEditorSlide(1), makeEditorSlide(2)],
                real_life: [],
                small_steps: [],
            },
        });
        const { wrapper, draft } = mountEditor(version);
        await settle();
        const editor = deck(wrapper, 'drawing');

        expect(editor.find('[data-testid="scene-start"]').exists()).toBe(false);
        expect(editor.get('[data-testid="scene-needs-empty"]').text()).toContain('remove the slides above first');
        expect(editor.get('[data-testid="other-formats"]').attributes('open')).toBeDefined();
        expect(editor.findAll('[data-testid="slide-row"]').map((row) => row.attributes('data-type'))).toEqual([
            'image',
            'image',
        ]);
        expect(editor.find('[name="slides.drawing.0.translations.bn.alt"]').exists()).toBe(true);
        expect(editor.find('[name="slides.drawing.0.hold_seconds"]').exists()).toBe(true);
        expect(draft.slides.drawing).toHaveLength(2);

        // A deck built from blocks is untouched too.
        expect(deck(wrapper, 'primary').find('[data-testid="scene-start"]').exists()).toBe(false);
        expect(deck(wrapper, 'primary').find('[data-testid="other-formats"]').exists()).toBe(false);
    });

    it('tells the author that PowerPoint is behind the radio, in words', async () => {
        const { wrapper } = mountEditor(makeContentVersion());
        const labels = deck(wrapper, 'real_life')
            .findAll('[data-testid="slide-source"] label')
            .map((label) => label.text());

        expect(labels).toEqual(['Slides made from the blocks', 'PowerPoint or ready-made slides']);
    });

    it('counts the slides of a PowerPoint file, not its one row, when switching back to blocks', async () => {
        const { wrapper, draft } = mountEditor(versionWith('real_life', [makeSceneRow(1, makeScene({ slides: 12 }))]));
        await settle();

        await sourceRadio(wrapper, 'real_life', 'blocks').setValue(true);
        await settle();

        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('Its 12 ready-made slides are removed from the draft first.');
        expect(dialog.text()).not.toContain('Its 1 ready-made slides');
        // Nothing is removed until it is confirmed.
        expect(draft.slides.real_life).toHaveLength(1);
    });

    it('draws a marker on the closed and the open “Other formats”, which the flex summary would otherwise lose', () => {
        // jsdom lays nothing out, so the stylesheet itself is read: a chevron before the summary that turns when open.
        const rule = (selector: string) => {
            const at = css.indexOf(selector);

            return at < 0 ? '' : css.slice(at, css.indexOf('}', at));
        };

        expect(rule('.authoring-other__summary {')).toContain('display: flex');
        expect(rule('.authoring-other__summary::before')).toMatch(/content:\s*''/);
        expect(rule('.authoring-other__summary::before')).toContain('transform: rotate(-45deg)');
        expect(rule('.authoring-other[open] > .authoring-other__summary::before')).toContain('rotate(45deg)');
        expect(css).toMatch(/prefers-reduced-motion: reduce\)\s*{\s*\.authoring-other__summary::before/);
    });

    it('puts the server’s errors on the scene, names them in the summary, and focuses the button from there', async () => {
        const version = versionWith('primary', [makeSceneRow(1)]);
        const { wrapper } = mountEditor(version, {
            'slides.primary.0.translations.bn.scene.slides.1.base': 'The picture is not available.',
            'slides.primary.0.translations.bn.alt': 'The description is too long.',
            'slides.primary.0.translations.bn.visual_media_id': 'The picture must be the first slide’s picture.',
        });
        await settle();

        const summary = wrapper.get('[data-testid="error-summary"]').text();
        // The slide and the part inside the PowerPoint file are named, so the author knows what to look at.
        expect(summary).toContain(
            'Main explanation · Slide 1 · Bangla · PowerPoint file · Slide 2 · Slide picture: The picture is not available.',
        );
        expect(summary).toContain(
            'Main explanation · Slide 1 · Bangla · Picture or animation: The picture must be the first slide’s picture.',
        );
        expect(summary).toContain(
            'Main explanation · Slide 1 · Bangla · Alternative text: The description is too long.',
        );
        const editor = deck(wrapper, 'primary');
        expect(editor.get('[data-testid="scene-problems"]').text()).toBe(
            'Slide 2 · Slide picture: The picture is not available.',
        );
        // What cannot be edited here is still shown on the row, so it is not lost.
        expect(editor.get('[data-testid="slide-row"] > .authoring-block__errors').text()).toContain(
            'The description is too long.',
        );
        expect(editor.get('[data-testid="slide-row"] > .authoring-block__errors').text()).toContain(
            'The picture must be the first slide’s picture.',
        );

        await wrapper.get('[data-target="slides.primary.0.translations.bn.scene.slides.1.base"]').trigger('click');
        await settle();
        expect(document.activeElement?.getAttribute('data-path')).toBe('slides.primary.0.translations.bn.scene');
    });

    describe('the limit of a refresher or a practice set (every slide of a deck counts)', () => {
        const tooLong =
            'This PowerPoint file has 13 slides. A refresher or a practice set holds at most 12 blocks or slides, and a PowerPoint deck counts every slide. Remove slides in PowerPoint and choose the file again. No pictures were uploaded.';

        it.each(['refresher', 'practice'] as const)(
            'refuses a first deck of 13 slides in a %s before any picture is stored, and takes 12',
            async (kind) => {
                vi.mocked(convertPptxToScene).mockResolvedValueOnce(makeConversion({ slides: 13 }));
                const { wrapper, draft } = mountEditor(
                    makeContentVersion({ kind, variants: NO_BLOCKS, media: [makeMediaAsset({ id: baseOf(1) })] }),
                );
                await sourceRadio(wrapper, 'primary', 'slides').setValue(true);
                await settle();
                const editor = deck(wrapper, 'primary');

                await chooseFile(editor);

                expect(editor.get('[data-testid="scene-error"]').text()).toBe(tooLong);
                expect(uploadSceneImages).not.toHaveBeenCalled();
                expect(stored).toBe(0);
                expect(draft.slides.primary).toHaveLength(0);

                vi.mocked(convertPptxToScene).mockResolvedValueOnce(makeConversion({ slides: 12 }));
                await chooseFile(editor);

                expect(draft.slides.primary).toHaveLength(1);
                expect(draft.slides.primary[0]!.bn.scene?.slides).toHaveLength(12);
            },
        );

        it('refuses a replacement of 13 slides and keeps the saved deck', async () => {
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 13 }));
            const { wrapper, draft } = mountEditor(
                makeContentVersion({
                    kind: 'refresher',
                    variants: NO_BLOCKS,
                    slides: { ...NO_BLOCKS, primary: [makeSceneRow(1)] },
                    media: [makeMediaAsset({ id: baseOf(1) })],
                }),
            );
            await settle();
            const editor = deck(wrapper, 'primary');

            await chooseFile(editor);

            expect(editor.get('[data-testid="scene-error"]').text()).toBe(tooLong);
            expect(draft.slides.primary[0]!.bn.scene?.slides).toHaveLength(3);
            expect(stored).toBe(0);
        });

        it('puts the limit in the note of the refresher, and no limit on a lesson’s deck of 13 slides', async () => {
            const refresher = mountEditor(makeContentVersion({ kind: 'refresher', variants: NO_BLOCKS }));
            expect(refresher.wrapper.get('.authoring-variants > .p-note').text()).toBe(
                'A refresher has only the main explanation. It holds at most 12 blocks or slides, and a PowerPoint deck counts every slide.',
            );

            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 13 }));
            const { wrapper, draft } = mountEditor(makeContentVersion());
            await sourceRadio(wrapper, 'real_life', 'slides').setValue(true);
            await settle();

            await chooseFile(deck(wrapper, 'real_life'));

            expect(draft.slides.real_life[0]!.bn.scene?.slides).toHaveLength(13);
        });
    });

    describe('what the last save found wrong in a deck, once another file is chosen for it', () => {
        const scenePath = (variant: string) => `slides.${variant}.0.translations.bn.scene`;

        function mountWithTwoDecks() {
            const version = makeContentVersion({
                slides: {
                    primary: [makeSceneRow(1)],
                    simpler_words: [],
                    drawing: [],
                    real_life: [makeSceneRow(2)],
                    small_steps: [],
                },
                media: [makeMediaAsset({ id: baseOf(1) })],
            });

            return mountEditor(version, {
                [`${scenePath('primary')}.slides.1.base`]: 'The picture is not available.',
                [`${scenePath('primary')}.slides.0.alt`]: 'This must be plain words.',
                [`${scenePath('real_life')}.slides.2.base`]: 'The other picture is not available.',
                'title.bn': 'The title is too long.',
            });
        }

        it('drops the errors of the old file from the summary and the deck, and keeps every other error', async () => {
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 2 }));
            const { wrapper } = mountWithTwoDecks();
            await settle();
            const summary = () => wrapper.get('[data-testid="error-summary"]').text();

            expect(wrapper.findAll('[data-testid="error-summary"] li')).toHaveLength(4);
            expect(deck(wrapper, 'primary').findAll('[data-testid="scene-problems"] li')).toHaveLength(2);

            await chooseFile(deck(wrapper, 'primary'));

            // The new file is not what was refused: its lines are gone, here and in the summary above.
            expect(deck(wrapper, 'primary').find('[data-testid="scene-problems"]').exists()).toBe(false);
            expect(
                deck(wrapper, 'primary').find('[data-testid="scene-pick"]').attributes('aria-invalid'),
            ).toBeUndefined();
            expect(wrapper.findAll('[data-testid="error-summary"] li')).toHaveLength(2);
            expect(summary()).not.toContain('The picture is not available.');
            expect(summary()).not.toContain('This must be plain words.');
            // The other deck and the title keep theirs.
            expect(summary()).toContain('The other picture is not available.');
            expect(summary()).toContain('The title is too long.');
            expect(deck(wrapper, 'real_life').findAll('[data-testid="scene-problems"] li')).toHaveLength(1);
        });

        it('drops them for the language of the file that was chosen, and not for the other', async () => {
            vi.mocked(convertPptxToScene).mockResolvedValue(makeConversion({ slides: 2 }));
            const row = makeSceneRow(1, makeScene(), makeScene({ slides: 2 }));
            const { wrapper } = mountEditor(
                makeContentVersion({
                    slides: { ...NO_SLIDES, primary: [row] },
                    media: [makeMediaAsset({ id: baseOf(1) })],
                }),
                {
                    'slides.primary.0.translations.bn.scene.slides.1.base': 'Bangla picture refused.',
                    'slides.primary.0.translations.en.scene.slides.1.base': 'English picture refused.',
                },
            );
            await settle();

            await chooseFile(deck(wrapper, 'primary'), 'english.pptx', 'en');

            const summary = wrapper.get('[data-testid="error-summary"]').text();
            expect(summary).toContain('Bangla picture refused.');
            expect(summary).not.toContain('English picture refused.');
        });
    });

    describe('the import gate: Save waits for a PowerPoint file that is being prepared', () => {
        function mountGated() {
            const gate = createImportGate();
            const draft = reactive(draftFromVersion(versionWith('real_life', [makeSceneRow(1)]))) as LessonDraft;
            const saves = vi.fn();
            const mounted = mountWithApp(
                defineComponent({
                    setup() {
                        provide(IMPORT_GATE, gate);

                        return () =>
                            h(LessonDocumentEditor, {
                                draft,
                                kind: 'lesson',
                                anchor: 'topic',
                                outline: null,
                                media: [makeMediaAsset({ id: baseOf(1) })],
                                onSave: saves,
                            });
                    },
                }),
                { locale: 'en', attachTo: document.body },
            );
            useAuthStore(mounted.pinia).user = makeMe({
                contexts: [{ type: 'platform', key: 'platform' }],
                permissions: [{ scope: 'platform', keys: AUTHOR_KEYS }],
            });

            return { ...mounted, gate, draft, saves };
        }

        it('disables Save, says why, and lets the form submit nothing until the file is ready', async () => {
            const converting = deferred<ReturnType<typeof makeConversion>>();
            vi.mocked(convertPptxToScene).mockImplementation(() => converting.promise);
            const { wrapper, gate, saves } = mountGated();
            await settle();
            const save = () => wrapper.get('[data-testid="save-document"]');

            expect(save().attributes('disabled')).toBeUndefined();
            expect(wrapper.find('[data-testid="save-waits"]').exists()).toBe(false);

            await chooseFile(deck(wrapper, 'real_life'));
            expect(gate.working).toBe(1);

            expect(save().attributes('disabled')).toBeDefined();
            const reason = wrapper.get('[data-testid="save-waits"]');
            expect(reason.text()).toBe('A PowerPoint file is still being prepared. You can save when it is ready.');
            expect(save().attributes('aria-describedby')).toBe(reason.attributes('id'));
            // Pressing Enter in a field submits the form too: that goes nowhere either.
            await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
            expect(saves).not.toHaveBeenCalled();

            converting.resolve(makeConversion({ slides: 2 }));
            await settle();

            expect(gate.working).toBe(0);
            expect(save().attributes('disabled')).toBeUndefined();
            expect(wrapper.find('[data-testid="save-waits"]').exists()).toBe(false);
            await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
            expect(saves).toHaveBeenCalledTimes(1);
        });

        it('lets Save go again when the author stops the file', async () => {
            vi.mocked(convertPptxToScene).mockImplementation(
                (_data, options) =>
                    new Promise((_resolve, reject) => {
                        options?.signal?.addEventListener('abort', () =>
                            reject(new SceneConvertError('SceneCancelled')),
                        );
                    }),
            );
            const { wrapper, gate } = mountGated();
            await settle();

            await chooseFile(deck(wrapper, 'real_life'));
            expect(wrapper.get('[data-testid="save-document"]').attributes('disabled')).toBeDefined();

            await wrapper.get('[data-testid="scene-cancel"]').trigger('click');
            await settle();

            expect(gate.working).toBe(0);
            expect(wrapper.get('[data-testid="save-document"]').attributes('disabled')).toBeUndefined();
        });

        it('keeps the file from being chosen while the page saves', async () => {
            const { wrapper, gate } = mountGated();
            await settle();
            const pick = () => deck(wrapper, 'real_life').get('[data-testid="scene-pick"]');
            expect(pick().attributes('disabled')).toBeUndefined();

            gate.locked = true;
            await settle();

            expect(pick().attributes('disabled')).toBeDefined();
        });
    });

    it('lets the reviewer read the description of every slide under the strip', async () => {
        const scene = makeScene({ slides: 2, alt: (n) => `বর্ণনা নম্বর ${n}` });
        const { wrapper } = mountEditor(versionWith('primary', [makeSceneRow(1, scene)]));
        await settle();

        const alts = deck(wrapper, 'primary').findAll('[data-testid="scene-alt"]');
        expect(alts.map((alt) => alt.text())).toEqual(['Slide 1: বর্ণনা নম্বর 1', 'Slide 2: বর্ণনা নম্বর 2']);
        expect(alts[0]!.get('[lang="bn"]').text()).toBe('বর্ণনা নম্বর 1');
    });
});
