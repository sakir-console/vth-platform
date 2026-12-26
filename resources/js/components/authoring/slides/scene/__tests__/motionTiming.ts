/**
 * PowerPoint timing written the way PowerPoint writes it, for the motion safety tests (O-16, D-248): a Pulse, a Teeter
 * of strokes, "Appear" and "Disappear" effects, single fades; and a whole deck of the awkward timings
 * (`motionDeckBytes`) that the parity test commits to tests/Fixtures/scene/ so the server's own validator judges what
 * the converter makes of them.
 */
import { animRot, animScale, effect, interactiveSequence, mainSequence, setVisibility, target } from './buildHarness';
import { deckOf, shapeOf, slideOf } from './fakeScene';

export const emph = (inner: string, attrs = '', delay = 0) =>
    effect(`presetID="26" presetClass="emph" nodeType="withEffect" ${attrs}`, inner, delay);

export const withSlide = (effects: string) => mainSequence([{ auto: true, effects }]);

/** A fade of `dur` ms through a time function (the part of PowerPoint's Pulse that fades). */
export const fadeOf = (spid: string, dur: number, tmFilter = '0, 0; .2, .5; .8, .5; 1, 0') =>
    `<p:animEffect transition="out" filter="fade"><p:cBhvr><p:cTn id="6" dur="${dur}" tmFilter="${tmFilter}"/>${target(spid)}</p:cBhvr></p:animEffect>`;

/** PowerPoint's Pulse: the fade above and a grow of 5 % that goes back, both `dur` ms. */
export const pulse = (spid: string, dur: number) => fadeOf(spid, dur) + animScale(spid, 105_000, dur);

/** A turn of `degrees` over `dur` ms, `delay` ms into the effect. */
export const stroke = (spid: string, degrees: number, dur: number, delay: number) =>
    animRot(spid, Math.round(degrees * 60_000), dur, delay);

/** Seven strokes of 57 ms: +30, then 60 degrees to and fro, then back to rest (a cycle of 399 ms). */
export const SEVEN_STROKES = [30, -60, 60, -60, 60, -60, 30];

export const sevenStrokes = (spid: string) =>
    SEVEN_STROKES.map((degrees, index) => stroke(spid, degrees, 57, index * 57)).join('');

/** "Appear" (even) and "Disappear" (odd) of `spid`, `gap` ms apart, `count` of them; the first is `first`, the others `rest`. */
export const appearAndDisappear = (
    spid: string,
    count: number,
    gap: number,
    first = 'withEffect',
    rest = 'withEffect',
) =>
    Array.from({ length: count }, (_, index) =>
        effect(
            `presetID="1" presetClass="${index % 2 === 0 ? 'entr' : 'exit'}" nodeType="${index === 0 ? first : rest}"`,
            setVisibility(spid, index % 2 === 0 ? 'visible' : 'hidden'),
            index * gap,
        ),
    ).join('');

/** Two steps at every instant, `gap` ms apart: "hide, show" at the even ones and "show, hide" at the odd ones. */
export const pairsAtOneInstant = (spid: string, count: number, gap: number) =>
    Array.from({ length: count }, (_, index) => {
        const order: ('visible' | 'hidden')[] = index % 2 === 0 ? ['hidden', 'visible'] : ['visible', 'hidden'];

        return order
            .map((value) =>
                effect(
                    `presetID="1" presetClass="${value === 'visible' ? 'entr' : 'exit'}" nodeType="withEffect"`,
                    setVisibility(spid, value),
                    index * gap,
                ),
            )
            .join('');
    }).join('');

/** "Disappear" then "Appear" at every instant, `gap` ms apart, `count` instants: the last of the two always wins. */
export const hideThenShow = (spid: string, count: number, gap: number) =>
    Array.from(
        { length: count },
        (_, index) =>
            effect(
                'presetID="1" presetClass="exit" nodeType="withEffect"',
                setVisibility(spid, 'hidden'),
                index * gap,
            ) +
            effect(
                'presetID="1" presetClass="entr" nodeType="withEffect"',
                setVisibility(spid, 'visible'),
                index * gap,
            ),
    ).join('');

/** 24 single dips (full, gone, full) of 100 ms, one every 100 ms. */
export const chainedDips = (spid: string) =>
    Array.from({ length: 24 }, (_, index) => emph(fadeOf(spid, 100, '0, 0; .5, 1; 1, 0'), '', index * 100)).join('');

/** A fade that flashes seven times within a few milliseconds whatever its cycle: no speed makes it safe. */
export const HOPELESS_FADE = '0, 1; .0001, 0; .0002, 1; .0003, 0; .0004, 1; .0005, 0; .0006, 1; 1, 1';

/** The `at` of the n-th toggle when six to a second are allowed: n/6 whole seconds and (n mod 6) steps of `gap`. */
export const sixAtATime = (count: number, gap: number) =>
    Array.from({ length: count }, (_, index) => Math.floor(index / 6) * 1000 + (index % 6) * gap);

const box = (index: number): [number, number, number, number] => [
    40 + (index % 6) * 200,
    100 + Math.floor(index / 6) * 150,
    160,
    100,
];

/**
 * A deck of seven slides of the awkward timings: a Teeter of seven 57 ms strokes beside a Pulse of 100 ms, 24 effects
 * 100 ms apart on a click, 24 on entry, 24 chained dips, hide and show at one instant, and a fade that is too fast at
 * any speed. Slide 7 is plain, so every slide before it has somewhere to go.
 */
export function motionDeckBytes(): Promise<ArrayBuffer> {
    const shape = (id: number, index: number) => shapeOf(id, box(index), `ক${id}`, undefined, { fill: true });

    return deckOf([
        slideOf(shape(13, 0) + shape(9, 1), {
            timing: withSlide(
                emph(sevenStrokes('13'), 'repeatCount="indefinite"') +
                    emph(pulse('9', 100), 'repeatCount="indefinite"'),
            ),
        }),
        slideOf(shape(15, 0) + shape(20, 1), {
            timing: interactiveSequence('20', appearAndDisappear('15', 24, 100, 'clickEffect', 'afterEffect')),
        }),
        slideOf(shape(15, 0), { timing: withSlide(appearAndDisappear('15', 24, 100)) }),
        slideOf(shape(9, 0), { timing: withSlide(chainedDips('9')) }),
        slideOf(shape(15, 0), { timing: withSlide(pairsAtOneInstant('15', 15, 50)) }),
        slideOf(shape(9, 0), {
            timing: withSlide(
                emph(fadeOf('9', 1000, HOPELESS_FADE)) +
                    emph(animScale('9', 105_000, 1000), 'repeatCount="indefinite"'),
            ),
        }),
        slideOf(shape(2, 0)),
    ]);
}
