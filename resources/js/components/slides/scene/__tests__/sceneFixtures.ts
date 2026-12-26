import type { DeliveredMedia, DeliveredSlide } from '@/api/library';
import { fixtureId, makeMedia } from '@/test-utils/library';

import type { DeliveredScene, Scene, SceneEffect, SceneHotspot, SceneLayer, SceneSlide } from '../types';

export type SceneDeliveredSlide = Extract<DeliveredSlide, { kind: 'scene' }>;

export const pictureUrl = (ref: string): string => `/api/v1/media/${ref}/file`;

/** A hotspot with nothing to do yet; the tests give it a jump and/or steps. */
export function hotspot(key: string, label: string, overrides: Partial<SceneHotspot> = {}): SceneHotspot {
    return { key, x: 100, y: 100, w: 200, h: 80, label, jump: null, steps: [], layer: null, ...overrides };
}

export function layer(key: string, overrides: Partial<SceneLayer> = {}): SceneLayer {
    return { key, media: `pic${key}`, x: 10, y: 600, w: 440, h: 52, label: null, hidden: false, ...overrides };
}

export function slideOf(key: string, overrides: Partial<SceneSlide> = {}): SceneSlide {
    return {
        key,
        alt: `Alt text of ${key}`,
        altAuto: true,
        base: `base${key}`,
        layers: [],
        hotspots: [],
        animations: [],
        onEnter: [],
        ...overrides,
    };
}

/** PowerPoint's Teeter: one cycle that ends where it began, repeated as a whole (0, -a, +a, 0). */
export const TEETER: SceneEffect = {
    kind: 'rotate',
    keyframes: [
        [0, 0],
        [0.25, -5],
        [0.75, 5],
        [1, 0],
    ],
    dur: 600,
    repeat: 3,
    delay: 200,
};

/** A single turn of a quarter: 0 to 90 degrees. */
export const TURN: [number, number][] = [
    [0, 0],
    [1, 90],
];

/**
 * A game shaped like the owner's sample deck ("রোবটের সংখ্যা মিশন", the trial's out/scene.json):
 * a title slide with looping effects and a Start button, a story slide, a question slide (a right answer that
 * jumps on, two wrong ones that show "try again" for 1.5 s), a slide with Next, and a last slide that can go
 * back, go to the start or leave the scene. It starts on `s1`.
 */
export function robotScene(): Scene {
    return {
        v: 1,
        size: { w: 1280, h: 720 },
        start: 's1',
        slides: [
            slideOf('s1', {
                alt: 'Robot mission: the title slide',
                layers: [
                    layer('l9', { x: 400, y: 200, w: 480, h: 200 }),
                    layer('l11', { x: 500, y: 450, w: 300, h: 100 }),
                    layer('l13', { x: 100, y: 100, w: 150, h: 150 }),
                ],
                hotspots: [hotspot('h1', 'Start', { x: 560, y: 560, w: 160, h: 70, jump: { to: 's2' } })],
                animations: [
                    {
                        layer: 'l9',
                        effect: {
                            kind: 'scale',
                            by: [1.05, 1.05],
                            dur: 500,
                            autoRev: true,
                            repeat: 'indefinite',
                            delay: 0,
                        },
                    },
                    {
                        layer: 'l9',
                        effect: {
                            kind: 'fade',
                            keyframes: [
                                [0, 1],
                                [0.2, 0.5],
                                [0.8, 0.5],
                                [1, 1],
                            ],
                            dur: 1000,
                            repeat: 4,
                            delay: 0,
                        },
                    },
                    { layer: 'l13', effect: TEETER },
                ],
            }),
            slideOf('s2', {
                alt: 'The story of the robots',
                hotspots: [hotspot('h2', 'Start', { x: 560, y: 600, w: 160, h: 70, jump: { to: 's3' } })],
            }),
            slideOf('s3', {
                alt: 'Level 1: pick the right number',
                layers: [
                    layer('l15', { label: 'আবার চেস্টা করো', hidden: true }),
                    layer('l16', { label: 'Try again', hidden: true, y: 640 }),
                ],
                hotspots: [
                    hotspot('h20', '৭৬৮', {
                        x: 560,
                        y: 300,
                        steps: [
                            { at: 0, op: 'show', layer: 'l15' },
                            { at: 1500, op: 'hide', layer: 'l15' },
                        ],
                    }),
                    hotspot('h21', '৮৭৮', {
                        x: 800,
                        y: 300,
                        steps: [
                            { at: 0, op: 'show', layer: 'l16' },
                            { at: 1500, op: 'hide', layer: 'l16' },
                        ],
                    }),
                    hotspot('h18', '৭৭৮', { x: 220, y: 300, jump: { to: 's4' } }),
                ],
            }),
            slideOf('s4', {
                alt: 'Well done: next',
                hotspots: [hotspot('h30', 'Next', { x: 1000, y: 600, jump: { rel: 'next' } })],
                animations: [
                    { layer: 'l40', effect: { kind: 'rotate', keyframes: TURN, dur: 400, repeat: 1, delay: 0 } },
                ],
                layers: [layer('l40', { x: 50, y: 50, w: 100, h: 100 })],
            }),
            slideOf('s5', {
                alt: 'You finished the mission',
                hotspots: [
                    hotspot('h50', 'Back', { x: 100, y: 600, jump: { rel: 'back' } }),
                    hotspot('h51', 'Again', { x: 500, y: 600, jump: { rel: 'first' } }),
                    hotspot('h52', 'Finish', { x: 900, y: 600, jump: { end: true } }),
                ],
            }),
        ],
    };
}

/** A scene as the server delivers it: the scene plus the media map for every picture it references. */
export function delivered(scene: Scene = robotScene()): DeliveredScene {
    const media: Record<string, DeliveredMedia> = {};
    const add = (ref: string): void => {
        media[ref] = makeMedia({ id: ref, url: pictureUrl(ref), width: 1280, height: 720 });
    };

    for (const slide of scene.slides) {
        add(slide.base);
        slide.layers.forEach((l) => add(l.media));
    }

    return { ...scene, media };
}

export function sceneSlide(scene: Scene | DeliveredScene = robotScene(), index = 1): SceneDeliveredSlide {
    return {
        kind: 'scene',
        index,
        key: fixtureId('SDG', index),
        hold_ms: 0,
        alt: 'Robot mission: the title slide',
        scene: 'media' in scene ? scene : delivered(scene),
    };
}

/**
 * The "show Next after the right answer" pattern of PowerPoint games: slide `q` has an answer that shows a hidden
 * "Next" arrow (layer `arrow`, announced as "Well done") and a button `next` that sits on that arrow and leads to
 * `done`. `hide` is a button that hides the arrow again. Before the answer the arrow must not be usable.
 */
export function arrowScene(): Scene {
    return {
        v: 1,
        size: { w: 1280, h: 720 },
        start: 'q',
        slides: [
            slideOf('q', {
                alt: 'Question',
                layers: [layer('arrow', { x: 1000, y: 600, w: 200, h: 80, hidden: true, label: 'Well done' })],
                hotspots: [
                    hotspot('answer', 'Right answer', {
                        x: 100,
                        y: 300,
                        steps: [{ at: 0, op: 'show', layer: 'arrow' }],
                    }),
                    hotspot('hide', 'Reset', { x: 500, y: 300, steps: [{ at: 0, op: 'hide', layer: 'arrow' }] }),
                    hotspot('next', 'Next', {
                        x: 1000,
                        y: 600,
                        w: 200,
                        h: 80,
                        jump: { to: 'done' },
                        layer: 'arrow',
                    }),
                ],
            }),
            slideOf('done', { alt: 'All done' }),
        ],
    };
}

/** A scene of one slide whose only button ends it. */
export function oneSlideScene(): Scene {
    return {
        v: 1,
        size: { w: 1280, h: 720 },
        start: 'a',
        slides: [
            slideOf('a', { alt: 'The only slide', hotspots: [hotspot('end', 'Finish', { jump: { end: true } })] }),
        ],
    };
}
