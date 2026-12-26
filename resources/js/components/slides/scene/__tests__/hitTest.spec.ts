import { describe, expect, it } from 'vitest';

import { MIN_TOUCH_PX, pickHotspot, pickTarget } from '../hitTest';

const box = (key: string, x: number, y: number, w: number, h: number) => ({ key, x, y, w, h });
const pick = (spots: ReturnType<typeof box>[], x: number, y: number, scale = 1) =>
    pickHotspot(spots, { x, y }, scale)?.key ?? null;

describe('pickHotspot', () => {
    it('asks for a touch target of at least 44 CSS pixels', () => {
        expect(MIN_TOUCH_PX).toBe(44);
    });

    describe('a tap inside a drawn box', () => {
        it('goes to that box', () => {
            const spots = [box('a', 100, 100, 200, 80), box('b', 500, 100, 200, 80)];

            expect(pick(spots, 150, 140)).toBe('a');
            expect(pick(spots, 600, 140)).toBe('b');
        });

        it('goes to the smallest of the boxes drawn there: a small button on a bigger one is the one meant', () => {
            const spots = [box('big', 100, 100, 600, 300), box('small', 300, 200, 100, 60)];

            expect(pick(spots, 350, 230)).toBe('small');
            expect(pick(spots, 120, 120)).toBe('big');
            // whatever the order they come in
            expect(pick([...spots].reverse(), 350, 230)).toBe('small');
        });

        it('goes to the later one of two boxes of the same size', () => {
            const spots = [box('first', 100, 100, 100, 100), box('second', 150, 100, 100, 100)];

            expect(pick(spots, 170, 150)).toBe('second');
        });

        it('is never taken by the widened reach of a neighbour', () => {
            // Four stacked answers 100 scene px apart, on a phone where one scene px is 0.23 CSS px:
            // each is 14.7 CSS px tall, widened to 44, and the widened boxes overlap their neighbours' drawn boxes.
            const scale = 0.23;
            const answers = [0, 1, 2, 3].map((i) => box(`answer${i}`, 100, 100 + i * 100, 240, 64));

            for (const [index, answer] of answers.entries()) {
                for (const fraction of [0.05, 0.5, 0.95]) {
                    const y = answer.y + answer.h * fraction;

                    expect(pick(answers, answer.x + 120, y, scale), `answer ${index} at ${fraction}`).toBe(answer.key);
                }
            }
        });
    });

    describe('a tap beside the drawn boxes', () => {
        const scale = 0.25; // 44 CSS px are 176 scene px

        it('reaches a small button from up to 44 CSS pixels around its centre', () => {
            const spots = [box('go', 600, 300, 96, 64)]; // 24 x 16 CSS px: a finger misses it easily

            expect(pick(spots, 600 + 48, 300 + 32 + 60, scale)).toBe('go');
            expect(pick(spots, 600 - 30, 300 + 32, scale)).toBe('go');
            expect(pick(spots, 600 + 48, 300 + 32 + 120, scale)).toBeNull();
        });

        it('does not widen a button that is already big enough', () => {
            const spots = [box('wide', 100, 100, 800, 300)];

            expect(pick(spots, 100 + 800 + 20, 250, scale)).toBeNull();
        });

        it('goes to the button whose drawn box is nearest', () => {
            const spots = [box('left', 100, 300, 96, 64), box('right', 400, 300, 96, 64)];

            // between them, 12 scene px from the left one and 192 from the right
            expect(pick(spots, 196 + 12, 332, scale)).toBe('left');
            expect(pick(spots, 400 - 12, 332, scale)).toBe('right');
        });

        it('goes to the nearer centre when two boxes are equally near, and to the later one when that is equal too', () => {
            // a tap 27 scene px from the edge of both, midway between two small buttons
            const equal = [box('a', 100, 100, 96, 64), box('b', 250, 100, 96, 64)];
            expect(pick(equal, 223, 132, scale)).toBe('b');
            expect(pick([...equal].reverse(), 223, 132, scale)).toBe('a');

            // the same gap to a tall box and a short one: the short one's centre is nearer
            const tall = [box('tall', 100, 100, 96, 400), box('short', 250, 100, 96, 64)];
            expect(pick(tall, 223, 132, scale)).toBe('short');
            expect(pick([...tall].reverse(), 223, 132, scale)).toBe('short');
        });

        it('takes a tap in the gap between two small buttons that are close, for the nearer one', () => {
            const spots = [box('one', 100, 100, 96, 64), box('two', 100, 200, 96, 64)];

            expect(pick(spots, 140, 170, scale)).toBe('one');
            expect(pick(spots, 140, 194, scale)).toBe('two');
        });

        it('finds nothing in empty space', () => {
            expect(pick([box('a', 100, 100, 96, 64)], 900, 600, scale)).toBeNull();
            expect(pick([], 100, 100, scale)).toBeNull();
        });
    });

    it('finds nothing when the scale is not usable', () => {
        const spots = [box('a', 100, 100, 200, 80)];

        for (const scale of [0, -1, Number.NaN, Number.POSITIVE_INFINITY]) {
            expect(pick(spots, 150, 140, scale)).toBeNull();
        }
    });

    it('returns the same object it was given, so a caller can read its other fields', () => {
        const spot = { ...box('a', 100, 100, 200, 80), label: 'Start' };

        expect(pickHotspot([spot], { x: 150, y: 140 }, 1)).toBe(spot);
    });
});

describe('pickTarget', () => {
    /** The converter's whole-slide "next slide" button, and a small answer tile on a phone (0.28 CSS px per scene px). */
    const scale = 0.28;
    const hnext = box('hnext', 0, 0, 1280, 720);
    const tile = box('tile', 560, 300, 110, 64); // 31 x 18 CSS px
    const isBackground = (spot: { key: string }) => spot.key === 'hnext';
    const target = (spots: ReturnType<typeof box>[], x: number, y: number, s = scale) =>
        pickTarget(spots, isBackground, { x, y }, s)?.key ?? null;

    it('gives a tap beside a small answer to that answer, not to the whole-slide button under it', () => {
        // 11 CSS px (39 scene px) above the tile: inside its 44 px reach, outside its drawn box
        expect(target([hnext, tile], 600, 300 - 39)).toBe('tile');
        // and to its left (the tile is 110 wide, so its reach is 23 scene px there), and below
        expect(target([hnext, tile], 560 - 20, 330)).toBe('tile');
        expect(target([hnext, tile], 600, 364 + 39)).toBe('tile');
        // the whole-slide button on its own would have taken all of them
        expect(pickHotspot([hnext, tile], { x: 600, y: 300 - 39 }, scale)?.key).toBe('hnext');
    });

    it('gives a tap on the drawn box of the answer to the answer', () => {
        expect(target([hnext, tile], 600, 330)).toBe('tile');
    });

    it('falls back to the whole-slide button only when no real button is within reach', () => {
        expect(target([hnext, tile], 100, 100)).toBe('hnext');
        expect(target([hnext, tile], 1200, 650)).toBe('hnext');
        expect(target([hnext], 600, 330)).toBe('hnext');
    });

    it('does not depend on the order of the list', () => {
        expect(target([tile, hnext], 600, 300 - 39)).toBe('tile');
        expect(target([tile, hnext], 100, 100)).toBe('hnext');
    });

    it('is plain pickHotspot where the slide has no background button', () => {
        expect(target([tile], 600, 300 - 39)).toBe('tile');
        expect(target([tile], 100, 100)).toBeNull();
        expect(target([], 100, 100)).toBeNull();
    });

    it('never gives a tap to a neighbour by way of the background button', () => {
        const near = box('near', 700, 300, 110, 64);

        // inside the drawn box of "tile": tile, whatever reaches there
        expect(target([hnext, tile, near], 665, 330)).toBe('tile');
        // between the two: the nearer one
        expect(target([hnext, tile, near], 690, 330)).toBe('near');
    });

    it('finds nothing when the scale is not usable, not even the background button', () => {
        for (const bad of [0, -1, Number.NaN, Number.POSITIVE_INFINITY]) {
            expect(target([hnext, tile], 100, 100, bad)).toBeNull();
        }
    });

    it('returns the object it was given', () => {
        expect(pickTarget([hnext, tile], isBackground, { x: 100, y: 100 }, scale)).toBe(hnext);
    });
});
