import type { Scene } from '@/components/slides/scene/types';

/** A small scene that satisfies the format (two slides, one layer, a jump, steps and an animation of each kind). */
export function makeValidScene(): Scene {
    return {
        v: 1,
        size: { w: 1280, h: 720 },
        start: 's1',
        slides: [
            {
                key: 's1',
                alt: 'প্রথম স্লাইড',
                altAuto: true,
                base: 'p1',
                layers: [{ key: 'l1', media: 'p2', x: 4, y: 600, w: 400, h: 50, label: 'আবার চেষ্টা', hidden: true }],
                hotspots: [
                    {
                        key: 'h1',
                        x: 200,
                        y: 500,
                        w: 110,
                        h: 64,
                        label: 'এগিয়ে যাও',
                        jump: { to: 's2' },
                        steps: [
                            { at: 0, op: 'show', layer: 'l1' },
                            { at: 1500, op: 'hide', layer: 'l1' },
                        ],
                        layer: null,
                    },
                ],
                animations: [
                    {
                        layer: 'l1',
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
                        layer: 'l1',
                        effect: {
                            kind: 'fade',
                            keyframes: [
                                [0, 1],
                                [0.2, 0.5],
                                [1, 1],
                            ],
                            dur: 1000,
                            repeat: 4,
                            delay: 0,
                        },
                    },
                    {
                        layer: 'l1',
                        effect: {
                            kind: 'rotate',
                            keyframes: [
                                [0, 0],
                                [0.25, -4],
                                [0.75, 4],
                                [1, 0],
                            ],
                            dur: 600,
                            repeat: 3,
                            delay: 200,
                        },
                    },
                ],
                onEnter: [{ at: 500, op: 'show', layer: 'l1' }],
            },
            {
                key: 's2',
                alt: 'দ্বিতীয় স্লাইড',
                altAuto: true,
                base: 'p3',
                layers: [],
                hotspots: [],
                animations: [],
                onEnter: [],
            },
        ],
    };
}
