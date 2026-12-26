import { isReactive, reactive } from 'vue';
import { describe, expect, it } from 'vitest';

import {
    deckSlideCount,
    documentInput,
    draftFromVersion,
    emptySlide,
    fingerprint,
    type LessonDraft,
    numberErrors,
    sceneAltOf,
    sceneBaseOf,
    sceneErrors,
    type SceneMessages,
    sceneSlide,
    setScene,
    slideFrom,
    slideInput,
} from '@/components/authoring/draft';
import { describePath, describeScenePath } from '@/components/authoring/paths';
import { readOnlyDeck } from '@/components/authoring/slides/readOnlyDeck';
import {
    formatSlideList,
    groupNotes,
    keyNumber,
    sortNotes,
    summariseScene,
} from '@/components/authoring/slides/sceneSummary';
import { SCENE_LIMITS, SCENE_NEXT_HOTSPOT_KEY } from '@/components/slides/scene/types';
import { createAppI18n, LOCALE_TAGS } from '@/i18n';
import { makeContentVersion, makeEditorSlide, makeLottieAsset, makeMediaAsset } from '@/test-utils/content';
import { fixtureId } from '@/test-utils/library';

import { baseOf, makeBusyScene, makeScene, makeSceneRow, note } from './sceneFixtures';

const MESSAGES: SceneMessages = { alone: 'ALONE', empty: 'EMPTY', tooMany: 'TOO MANY', english: 'ENGLISH' };

function draftWith(rows: ReturnType<typeof makeSceneRow>[], variant = 'primary'): LessonDraft {
    return draftFromVersion(
        makeContentVersion({
            slides: { primary: [], simpler_words: [], drawing: [], real_life: [], small_steps: [], [variant]: rows },
        }),
    );
}

describe('a scene row in the draft', () => {
    it('is read from the API with its scene kept raw and no timing, and sent back as the same row', () => {
        const scene = makeBusyScene();
        const row = makeSceneRow(1, scene);
        const draft = draftWith([row]);
        const slide = draft.slides.primary[0]!;

        expect(slide.type).toBe('scene');
        expect(slide.hold_seconds).toBe('');
        expect(slide.loop).toBe(false);
        expect(slide.bn.scene).toEqual(scene);
        expect(isReactive(slide.bn.scene)).toBe(false);
        // Reactive wrappers (the editor's draft is reactive) still do not make the scene reactive.
        expect(isReactive(reactive(slide).bn.scene)).toBe(false);
        expect(draft.sources.primary).toBe('slides');
        expect(slideInput(slide)).toEqual({
            id: row.id,
            type: 'scene',
            hold_seconds: null,
            loop: false,
            still_frame: null,
            translations: {
                bn: {
                    visual_media_id: baseOf(1),
                    alt: scene.slides[0]!.alt,
                    caption: null,
                    transcript: null,
                    audio_media_id: null,
                    scene,
                },
                en: null,
            },
        });
        expect(documentInput(draft, 3).slides?.primary[0]).toEqual(slideInput(slide));
    });

    it('takes the picture and the description from the slide the scene starts on', () => {
        const scene = makeScene({ slides: 3, start: 's2' });

        expect(sceneBaseOf(scene)).toBe(baseOf(2));
        expect(sceneAltOf(scene)).toBe(scene.slides[1]!.alt);
        // An unknown start falls back to the first slide; no scene has neither.
        expect(sceneBaseOf({ ...scene, start: 'zz' })).toBe(baseOf(1));
        expect(sceneBaseOf(null)).toBe('');
        expect(sceneAltOf(null)).toBe('');
    });

    it('cuts the description at 250 characters without splitting a character, and sends null when it is empty', () => {
        const long = makeScene({ slides: 1, alt: () => `${'ক'.repeat(249)}😀😀` });
        const cut = sceneAltOf(long);

        expect([...cut]).toHaveLength(250);
        expect(cut.endsWith('😀')).toBe(true);
        expect(cut).not.toContain('�');

        const blank = sceneSlide(makeScene({ slides: 1, alt: () => '   ' }));
        expect(slideInput(blank).translations.bn?.alt).toBeNull();
    });

    it('sends English with its own scene and picture, and null without English', () => {
        const english = makeScene({ slides: 2, base: (n) => fixtureId('SCE', n), alt: (n) => `English slide ${n}` });
        const draft = draftWith([makeSceneRow(1, makeScene(), english)]);
        const input = slideInput(draft.slides.primary[0]!);

        expect(input.translations.en).toEqual({
            visual_media_id: fixtureId('SCE', 1),
            alt: 'English slide 1',
            caption: null,
            transcript: null,
            audio_media_id: null,
            scene: english,
        });
        expect(slideInput(draftWith([makeSceneRow(1)]).slides.primary[0]!).translations.en).toBeNull();
    });

    it('is built from a converted scene, which is copied so the converter keeps nothing shared', () => {
        const scene = makeScene({ slides: 2 });
        const notes = [note('transition_ignored', 1)];
        const slide = sceneSlide(scene, notes);

        expect(slide.type).toBe('scene');
        expect(slide.id).toBeNull();
        expect(slide.bn.scene).toEqual(scene);
        expect(slide.bn.scene).not.toBe(scene);
        expect(slide.bn.sceneNotes).toEqual(notes);
        expect(slide.bn.visual_media_id).toBe(baseOf(1));
        expect(sceneSlide().bn.scene).toBeNull();

        const other = makeScene({ slides: 1, base: () => 'zzz' });
        setScene(slide.bn, other);
        expect(slide.bn.scene).toEqual(other);
        expect(slide.bn.sceneNotes).toEqual([]);
        expect(slide.bn.visual_media_id).toBe('zzz');
    });

    it('does not change a picture or animation row, which carries no scene', () => {
        const input = slideInput(slideFrom(makeEditorSlide(1)));

        expect(input.translations.bn).toEqual({
            visual_media_id: expect.any(String),
            alt: expect.any(String),
            caption: null,
            transcript: null,
            audio_media_id: null,
        });
        expect(input.translations.bn).not.toHaveProperty('scene');
        expect(slideFrom(makeEditorSlide(1)).bn.scene).toBeNull();
    });

    it('is a change of the document when the file is replaced, and not when only the notes change', () => {
        const draft = draftWith([makeSceneRow(1)]);
        const before = fingerprint(draft);

        draft.slides.primary[0]!.bn.sceneNotes = [note('video_ignored', 2)];
        expect(fingerprint(draft)).toBe(before);

        setScene(draft.slides.primary[0]!.bn, makeScene({ slides: 4 }));
        expect(fingerprint(draft)).not.toBe(before);
    });

    it('counts the slides of a deck by the child’s slides, not by rows', () => {
        const picture = emptySlide('image', 'x');

        expect(deckSlideCount([sceneSlide(makeScene({ slides: 5 }))])).toBe(5);
        expect(deckSlideCount([picture, picture])).toBe(2);
        expect(deckSlideCount([sceneSlide()])).toBe(0);
    });
});

describe('scene validation before saving', () => {
    it('accepts a deck that stands alone with 1 to 40 slides', () => {
        expect(sceneErrors(draftWith([makeSceneRow(1, makeScene({ slides: 1 }))]), MESSAGES)).toEqual({});
        expect(sceneErrors(draftWith([makeSceneRow(1, makeScene({ slides: SCENE_LIMITS.slides }))]), MESSAGES)).toEqual(
            {},
        );
        // Other ways of explaining are free to hold other slides.
        const draft = draftWith([makeSceneRow(1)]);
        draft.slides.drawing.push(emptySlide('image', 'x'));
        expect(sceneErrors(draft, MESSAGES)).toEqual({});
    });

    it('refuses a scene row that shares its way of explaining with another slide', () => {
        const draft = draftWith([makeSceneRow(1), makeEditorSlide(2)]);

        expect(sceneErrors(draft, MESSAGES)).toEqual({ 'slides.primary': 'ALONE' });
        // Two decks side by side are as wrong.
        expect(sceneErrors(draftWith([makeSceneRow(1), makeSceneRow(2)]), MESSAGES)).toEqual({
            'slides.primary': 'ALONE',
        });
        // The way is named by its own variant.
        expect(sceneErrors(draftWith([makeSceneRow(1), makeEditorSlide(2)], 'real_life'), MESSAGES)).toEqual({
            'slides.real_life': 'ALONE',
        });
    });

    it('refuses a scene row without slides, and more than 40 slides', () => {
        const empty = draftWith([makeSceneRow(1, makeScene({ slides: 0 }))]);
        expect(sceneErrors(empty, MESSAGES)).toEqual({ 'slides.primary.0.translations.bn.scene': 'EMPTY' });

        const none = draftWith([makeSceneRow(1)]);
        none.slides.primary[0]!.bn.scene = null;
        expect(sceneErrors(none, MESSAGES)).toEqual({ 'slides.primary.0.translations.bn.scene': 'EMPTY' });

        const many = draftWith([makeSceneRow(1, makeScene({ slides: SCENE_LIMITS.slides + 1 }))]);
        expect(sceneErrors(many, MESSAGES)).toEqual({ 'slides.primary.0.translations.bn.scene': 'TOO MANY' });
    });

    it('refuses English that was added without its own scene (English is all or nothing)', () => {
        const draft = draftWith([makeSceneRow(1)]);
        draft.slides.primary[0]!.en = { ...draft.slides.primary[0]!.bn, scene: null, sceneNotes: [] };
        expect(sceneErrors(draft, MESSAGES)).toEqual({ 'slides.primary.0.translations.en.scene': 'ENGLISH' });

        setScene(draft.slides.primary[0]!.en, makeScene({ slides: 2 }));
        expect(sceneErrors(draft, MESSAGES)).toEqual({});
    });

    it('does not ask a scene row for a time on screen', () => {
        expect(numberErrors(draftWith([makeSceneRow(1)]), 'bad', { hold: 'bad hold' })).toEqual({});
    });
});

describe('where a scene error points', () => {
    const t = (key: string, values?: Record<string, unknown>) =>
        key.startsWith('authoring.paths.slide') ? `Slide ${values?.position}` : key.replace('authoring.paths.', '');
    const format = (value: number) => String(value);

    it('is the PowerPoint file, then the slide and the part inside it, in words', () => {
        expect(describePath('slides.primary.0.translations.bn.scene', t, format)).toBe(
            'lessons.variants.primary · Slide 1 · authoring.blocks.languages.bn · scene',
        );
        expect(describePath('slides.primary.0.translations.en.scene.slides.2.hotspots.1.label', t, format)).toBe(
            'lessons.variants.primary · Slide 1 · authoring.blocks.languages.en · scene · Slide 3 · inScene.hotspot · inScene.label',
        );
    });

    it('names the slide by the number the author knows, when a slide of the scene is not slide N of the file', () => {
        const numbered = (index: number) => [1, 2, 7][index]!;

        expect(describePath('slides.primary.0.translations.bn.scene.slides.2.alt', t, format, numbered)).toBe(
            'lessons.variants.primary · Slide 1 · authoring.blocks.languages.bn · scene · Slide 7 · inScene.alt',
        );
        expect(
            describePath('slides.primary.0.translations.bn.scene.slides.1.layers.0.media', t, format, numbered),
        ).toBe(
            'lessons.variants.primary · Slide 1 · authoring.blocks.languages.bn · scene · Slide 2 · inScene.layer · inScene.media',
        );
    });

    it.each([
        ['slides.0.alt', ['Slide 1', 'inScene.alt']],
        ['slides.3.base', ['Slide 4', 'inScene.base']],
        ['slides.1.hotspots.2.label', ['Slide 2', 'inScene.hotspot', 'inScene.label']],
        ['slides.1.hotspots.2.steps.0.layer', ['Slide 2', 'inScene.hotspot', 'inScene.step']],
        ['slides.1.hotspots.2.jump.to', ['Slide 2', 'inScene.hotspot', 'inScene.jump']],
        ['slides.0.onEnter.4.layer', ['Slide 1', 'inScene.onEnter']],
        ['slides.0.animations.1.effect.keyframes.2', ['Slide 1', 'inScene.animation', 'inScene.keyframes']],
        ['slides.0.layers.0.media', ['Slide 1', 'inScene.layer', 'inScene.media']],
        // The motion rules (flash, shake, toggles per second) point at the whole list or at an effect.
        ['slides.0.onEnter', ['Slide 1', 'inScene.onEnterSteps']],
        ['slides.1.hotspots.2.steps', ['Slide 2', 'inScene.hotspot', 'inScene.steps']],
        ['slides.0.animations.1.effect', ['Slide 1', 'inScene.animation']],
        ['start', ['inScene.start']],
        ['size.w', ['inScene.size']],
        ['v', ['inScene.v']],
        ['', []],
        ['slides.0.something.unknown', ['Slide 1']],
    ])('words the part of the scene at %s', (rest, expected) => {
        expect(describeScenePath(rest === '' ? [] : rest.split('.'), t, format)).toEqual(expected);
    });
});

describe('where a motion-rule error points, in the words of the page', () => {
    it.each([
        ['en', 'Slide 3 · Button 2 · Steps', 'Slide 3 · Start steps', 'Slide 3 · Movement 1'],
        ['bn', 'স্লাইড ৩ · বোতাম ২ · ধাপগুলো', 'স্লাইড ৩ · শুরুর ধাপগুলো', 'স্লাইড ৩ · নড়াচড়া ১'],
    ] as const)('names the step lists and the movement in %s', (locale, steps, enter, movement) => {
        const { t } = createAppI18n(locale).global;
        const digits = new Intl.NumberFormat(LOCALE_TAGS[locale].intl, { useGrouping: false });
        const words = (rest: string) =>
            describeScenePath(rest.split('.'), t, (value) => digits.format(value)).join(' · ');

        expect(words('slides.2.hotspots.1.steps')).toBe(steps);
        expect(words('slides.2.onEnter')).toBe(enter);
        expect(words('slides.2.animations.0.effect')).toBe(movement);
    });
});

describe('the converted deck as the author and the reviewer read it', () => {
    it('summarises each slide: tap areas, moving things, hidden marks, and the text a screen reader says', () => {
        const scene = makeBusyScene();
        scene.slides[2]!.key = 's7';
        const summary = summariseScene(scene, [note('hidden_slide_kept', 7), note('hidden_slide_kept', null)]);

        expect(
            summary.map((slide) => [slide.number, slide.clickable, slide.animated, slide.hidden, slide.alt]),
        ).toEqual([
            [1, 0, 0, false, 'স্লাইড 1-এর বর্ণনা'],
            [2, 2, 1, false, 'স্লাইড 2-এর বর্ণনা'],
            [7, 0, 0, true, 'স্লাইড 3-এর বর্ণনা'],
        ]);
        expect(summary.map((slide) => slide.position)).toEqual([1, 2, 3]);
        expect(keyNumber('s12')).toBe(12);
        expect(keyNumber('intro')).toBeNull();
        // Without notes (after a reload) nothing is marked hidden.
        expect(summariseScene(scene).every((slide) => !slide.hidden)).toBe(true);
    });

    it('does not count the whole-slide "next" hotspot the converter adds among the tap areas', () => {
        const scene = makeBusyScene();
        const slide = scene.slides[0]!;
        slide.hotspots = [
            {
                key: SCENE_NEXT_HOTSPOT_KEY,
                x: 0,
                y: 0,
                w: scene.size.w,
                h: scene.size.h,
                label: 'পরের স্লাইড',
                jump: { rel: 'next' },
                steps: [],
                layer: null,
            },
        ];

        expect(summariseScene(scene)[0]!.clickable).toBe(0);
    });

    it('lists the notes worst first and keeps the converter’s order inside a level', () => {
        const sorted = sortNotes([
            note('text_overflow', 1, 'info'),
            note('animation_unsupported', 2, 'unsupported'),
            note('alt_missing', 3, 'warning'),
            note('video_ignored', 4, 'unsupported'),
        ]);

        expect(sorted.map((entry) => entry.code)).toEqual([
            'animation_unsupported',
            'video_ignored',
            'alt_missing',
            'text_overflow',
        ]);
    });
});

describe('the converter’s notes as the author reads them', () => {
    const digits = (value: number) => String(value);

    it('writes slide numbers as runs: 1–3, 5, 8, 9', () => {
        expect(formatSlideList([1, 2, 3, 5, 8, 9], digits)).toBe('1–3, 5, 8, 9');
        expect(formatSlideList([9, 3, 1, 2, 3], digits)).toBe('1–3, 9');
        expect(formatSlideList([4], digits)).toBe('4');
        expect(formatSlideList([4, 5], digits)).toBe('4, 5');
        expect(formatSlideList([], digits)).toBe('');
        expect(
            formatSlideList(
                Array.from({ length: 30 }, (_, index) => index + 1),
                digits,
            ),
        ).toBe('1–30');
        expect(formatSlideList([1, 2, 3], (value) => '০১২৩৪৫৬৭৮৯'[value]!)).toBe('১–৩');
    });

    it('makes one group of every level and code, worst first, with the slides ascending and each once', () => {
        const groups = groupNotes([
            note('transition_ignored', 3, 'info'),
            note('narration_ignored', 9, 'unsupported'),
            note('transition_ignored', 1, 'info'),
            note('narration_ignored', 2, 'unsupported'),
            note('narration_ignored', 2, 'unsupported'),
            note('link_unresolved', 5, 'warning'),
        ]);

        expect(groups.map((group) => [group.level, group.code, group.slides])).toEqual([
            ['unsupported', 'narration_ignored', [2, 9]],
            ['warning', 'link_unresolved', [5]],
            ['info', 'transition_ignored', [1, 3]],
        ]);
    });

    it('keeps a note about the whole file apart from the notes about slides, even of the same kind', () => {
        const groups = groupNotes([
            note('link_external_ignored', null, 'warning'),
            note('link_external_ignored', 4, 'warning'),
            note('link_external_ignored', 6, 'warning'),
        ]);

        expect(groups.map((group) => group.slides)).toEqual([[], [4, 6]]);
    });

    it('collects the names of the shapes, by slide, each once and no longer than 40 characters', () => {
        const long = 'A shape named like a whole sentence by somebody in a hurry, with 70 characters';
        const groups = groupNotes([
            note('animation_unsupported', 7, 'unsupported', '  Oval   7 '),
            note('animation_unsupported', 2, 'unsupported', 'Freeform 5'),
            note('animation_unsupported', 7, 'unsupported', 'Oval 7'),
            note('animation_unsupported', 2, 'unsupported', long),
            note('animation_unsupported', 3, 'unsupported', null),
            note('animation_unsupported', 4, 'unsupported', '   '),
        ]);

        expect(groups).toHaveLength(1);
        expect(groups[0]!.slides).toEqual([2, 3, 4, 7]);
        expect(groups[0]!.subjects.map((entry) => [entry.slide, [...entry.subject].length])).toEqual([
            [2, 10],
            [2, 40],
            [7, 6],
        ]);
        expect(groups[0]!.subjects[1]!.subject.endsWith('…')).toBe(true);
    });

    it('never carries the converter’s technical detail', () => {
        const groups = groupNotes([note('animation_unsupported', 2, 'unsupported', 'Oval 7')]);

        expect(JSON.stringify(groups)).not.toContain('technical detail for support');
    });
});

describe('a PowerPoint deck in a version nobody can edit any more', () => {
    it('is delivered as its scene with every picture resolved through the version’s media', () => {
        const scene = makeBusyScene();
        const layer = fixtureId('SCY', 1);
        const media = [
            makeMediaAsset({ id: baseOf(1), width: 1280, height: 720 }),
            makeMediaAsset({ id: layer, width: 400, height: 50 }),
        ];
        const deck = readOnlyDeck([makeSceneRow(1, scene)], media, 'bn');

        expect(deck).toHaveLength(1);
        const slide = deck[0]!;
        expect(slide.kind).toBe('scene');

        if (slide.kind !== 'scene') {
            return;
        }

        expect(slide.alt).toBe(scene.slides[0]!.alt);
        expect(slide.scene.start).toBe('s1');
        expect(Object.keys(slide.scene.media).sort()).toEqual([baseOf(1), baseOf(2), baseOf(3), layer].sort());
        expect(slide.scene.media[baseOf(1)]).toMatchObject({ id: baseOf(1), kind: 'image', width: 1280 });
        // A picture the version’s media list does not hold still gets the studio route.
        expect(slide.scene.media[baseOf(2)]!.url).toBe(`/api/v1/admin/media/${baseOf(2)}/file`);
    });

    it('leaves out a scene row without a scene in that language, as a missing language row is', () => {
        const english = readOnlyDeck([makeSceneRow(1)], [], 'en');
        const picture = readOnlyDeck(
            [makeEditorSlide(1, { type: 'lottie', loop: false, still_frame: 'last' })],
            [makeLottieAsset()],
            'bn',
        );

        const unfinished = makeSceneRow(1);
        unfinished.translations.bn!.scene = null;

        expect(english).toEqual([]);
        expect(readOnlyDeck([unfinished], [], 'bn')).toEqual([]);
        expect(picture[0]!.kind).toBe('lottie');
    });
});
