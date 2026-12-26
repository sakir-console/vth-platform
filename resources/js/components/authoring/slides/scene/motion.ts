/**
 * Motion safety in the converter (owner decision O-16, D-244 and D-248; docs/interactive-slides.md "Flicker and
 * shake").
 *
 * On a child's screen one picture (layer) never flashes more than 3 times a second and never shakes or pulses more than
 * 3 times a second, however its effects, delays, repeats and steps are combined. PowerPoint itself does not care: a
 * Teeter of seven 57 ms strokes, a hundred "Appear / Disappear" effects 100 ms apart or two Pulses on one shape are
 * legal there. The converter must never hand the server a scene it refuses (the server's `SceneMotion` is the
 * authority), so it changes what PowerPoint does as little as it can and tells the author in a note:
 *
 * - an effect that is too fast on its own, or does not fit beside the other effects of its picture, is SLOWED: the cycle
 *   gets the shortest length (in whole milliseconds) for which the rule holds, and an effect that repeats a fixed number
 *   of times runs proportionally fewer cycles, as the 400 ms floor already does;
 * - or it STARTS LATER, after the events it clashes with (a single beat that only clashes with the others waits for its
 *   turn before it slows down; an effect that goes on slows down before it waits). A beat never waits into the part
 *   the rule cannot see: the rule looks at the first 16 cycles of an effect, so beside an effect on the same picture that
 *   goes on for ever (or for more than 16 cycles) an effect that ends in view - a single beat, or one that repeats a few
 *   times and is cut down by the slowing - is kept within that looked-at part, a whole window before its end - slowed
 *   there, or left out - and never put after it, where the clash would only be hidden (M-2);
 * - show and hide steps of one picture in one list are SPACED: the last of several steps at one instant wins, and a
 *   toggle that would be the 7th within a second moves to the earliest instant at which it is not (the order and the
 *   state at the end stay);
 * - what cannot be made safe, or would come after 60 s, is LEFT OUT, last first.
 *
 * The rule itself is the player's pure module `sceneMotion.ts` (the player's guard, runtime and effect builder use the
 * same file): there is one TypeScript copy of the algorithm, which the shared vectors
 * (`tests/Fixtures/scene/motion-cases.json`) hold equal to the server's. A slide that passes is returned untouched (the
 * same arrays), so the owner's deck (Pulse, Teeter of +-2 degrees, the show-then-hide banner) needs no change.
 */
import {
    effectEvents,
    isCrowded,
    maxEventsOf,
    type MotionSlide,
    slideMotionProblems,
    timelineOf,
    toggleTimes,
    withoutUnsafeMotion,
} from '@/components/slides/scene/sceneMotion';
import {
    SCENE_LIMITS,
    type SceneAnimation,
    type SceneEffect,
    type SceneHotspot,
    type SceneStep,
} from '@/components/slides/scene/types';

const MAX_MS = SCENE_LIMITS.maxMs;
const WINDOW = SCENE_LIMITS.flashWindowMs;
/** The tolerance for times that the player's module uses (milliseconds). */
const EPSILON_MS = 1e-6;

/** Something the converter changed so that a layer does not flash or shake too fast. */
export interface MotionChange {
    /** The key of the layer. */
    layer: string;
    kind: 'slowed' | 'delayed' | 'spaced' | 'left_out';
    /** English technical text for tests and support (the Studio words the note through i18n). */
    detail: string;
}

/** The parts of a slide whose motion is judged, as the converter has them just before the slide is finished. */
export type MotionParts = Pick<MotionSlide, 'layers' | 'hotspots' | 'animations' | 'onEnter'>;

export interface CalmedMotion {
    hotspots: SceneHotspot[];
    animations: SceneAnimation[];
    onEnter: SceneStep[];
    changes: MotionChange[];
}

// ——— Words ———

const nounOf = (effect: SceneEffect) =>
    effect.kind === 'fade' ? 'fade' : effect.kind === 'rotate' ? 'turn' : 'size change';
const verbOf = (effect: SceneEffect) =>
    effect.kind === 'fade' ? 'flash' : effect.kind === 'rotate' ? 'shake' : 'pulse';

// ——— Effects ———

/** An effect that goes round more than once with a cycle under the floor is the floor's to fix, not the rate rule's. */
const analysed = (effect: SceneEffect) =>
    !((effect.repeat === 'indefinite' || effect.repeat > 1) && effect.dur < SCENE_LIMITS.minCycleMs);

/** A cycle of `dur` ms; a fixed number of cycles becomes proportionally fewer, so the whole takes about as long. */
function withDur(effect: SceneEffect, dur: number): SceneEffect {
    const repeat =
        effect.repeat === 'indefinite' || effect.repeat === 1
            ? effect.repeat
            : Math.max(1, Math.round((effect.repeat * effect.dur) / dur));

    return { ...effect, dur, repeat };
}

/** The next cycle length to try: 10 % longer (at least 1 ms more), never beyond the limit. */
const longer = (dur: number) => Math.min(MAX_MS, Math.max(dur + 1, Math.ceil(dur * 1.1)));

/**
 * The effect with the shortest cycle (whole milliseconds) for which `fine` holds, found by growing the cycle by a tenth
 * until it does and then halving back to the shortest; the effect itself when it is fine; null when no cycle up to the
 * limit is. Whatever it returns was checked with `fine` itself.
 */
function slowed(effect: SceneEffect, fine: (candidate: SceneEffect) => boolean): SceneEffect | null {
    if (fine(effect)) {
        return effect;
    }

    let tooFast = effect.dur;

    while (tooFast < MAX_MS) {
        const dur = longer(tooFast);

        if (fine(withDur(effect, dur))) {
            let low = tooFast;
            let high = dur;

            while (high - low > 1) {
                const middle = Math.floor((low + high) / 2);

                if (fine(withDur(effect, middle))) {
                    high = middle;
                } else {
                    low = middle;
                }
            }

            return withDur(effect, high);
        }

        tooFast = dur;
    }

    return null;
}

/** At most this many of the candidates are tried: the earliest ones, and the last (which always works when it fits). */
const TRIES = 100;

const thinned = (ascending: number[]): number[] =>
    ascending.length > TRIES ? [...ascending.slice(0, TRIES - 1), ascending[ascending.length - 1]!] : ascending;

/**
 * The effect started later, at the earliest of the instants at which its first event lies a whole window after an
 * event that is already there, for which `fine` holds; null when none fits within 60 s. (Late enough, nothing it does
 * is in a window with anything that is there, so the last of the instants works whenever the effect is fine alone.)
 */
function startedLater(
    effect: SceneEffect,
    taken: readonly number[],
    fine: (candidate: SceneEffect) => boolean,
    latest = Infinity,
): SceneEffect | null {
    const own = effectEvents({ ...effect, delay: 0 });

    if (own.length === 0) {
        return null;
    }

    const first = Math.min(...own);
    const last = Math.max(...own);
    const shifts = new Set<number>();

    for (const event of taken) {
        const shift = Math.ceil(event + WINDOW - (effect.delay + first));

        // Not after `latest`: where the effects it is set beside are no longer looked at, a clash is only hidden.
        if (shift > 0 && effect.delay + shift <= MAX_MS && effect.delay + shift + last <= latest + EPSILON_MS) {
            shifts.add(shift);
        }
    }

    for (const shift of thinned([...shifts].sort((a, b) => a - b))) {
        const candidate = { ...effect, delay: effect.delay + shift };

        if (fine(candidate)) {
            return candidate;
        }
    }

    return null;
}

/**
 * Whether the rule looks at every event of an effect: it runs a fixed number of cycles, no more than the rule looks at
 * (`motionMaxCycles`). An endless effect, or one that goes round more often, runs on for as long as the slide is shown
 * after the cycles that are looked at.
 */
const endsInView = (effect: SceneEffect) =>
    effect.repeat !== 'indefinite' && effect.repeat <= SCENE_LIMITS.motionMaxCycles;

/**
 * Up to when the rule sees an effect that does not end in view: its delay and the cycles it looks at (a size change
 * that goes back takes two durations to the cycle). After that the effect goes on, and nothing the rule or the server
 * checks says what it does to what else happens there. Null for an effect that ends in view.
 */
function seenUntil(effect: SceneEffect): number | null {
    if (endsInView(effect)) {
        return null;
    }

    const cycle = effect.kind === 'scale' && effect.autoRev ? 2 * effect.dur : effect.dur;

    return effect.delay + SCENE_LIMITS.motionMaxCycles * cycle;
}

/** What `fitted` made of an effect, and whether it was set beside an effect that goes on past what the rule looks at. */
interface Fitted {
    /** The effect as it may run, or null when it cannot be made to. */
    effect: SceneEffect | null;
    /** The effect clashed with one that does not end in view (endless, or more cycles than the rule looks at). */
    beside: boolean;
    /** The effect ends in view, a whole window before the part of that other effect which the rule looks at ends. */
    within: boolean;
}

/**
 * The effect as it may run beside the events already `taken` on its timeline (at most `max` in a window of a second),
 * or null when it cannot be made to. Its own speed comes first: an effect that is too fast alone gets the shortest cycle
 * that is not. If it then still clashes with the others, a single beat waits for its turn (and slows down only if
 * waiting does not help), while an effect that goes on slows down (and waits only if slowing does not help).
 *
 * `seen` is where the part ends that the rule looks at of an effect already there that goes on past it (endless, or more
 * cycles than the rule looks at), else null. Beside such an effect a clash cannot be moved out of the way by waiting:
 * after `seen` that effect is still running, but nobody - not the rule, not the server, not the player's guard - can see
 * it, so a beat put there would only hide the clash. So an effect that ends in view is kept so that its last event lies
 * a whole window before `seen` (every window it takes part in is then looked at in full): a single beat waits only that
 * long, slows down within it, or is left out; an effect that repeats a few times slows down only as far as it still
 * ends there (the slowing cuts its cycles, and one cycle of a slow effect can reach far: M-2, residual), else it waits
 * within it, or is left out. An effect that itself goes on cannot be kept in view; it slows down as before, and waits
 * only within the looked-at part (two endless effects whose beats first line up later are not covered, on purpose, and
 * neither is an endless effect set after a fixed one whose events reach past the part of it that is looked at).
 */
function fitted(effect: SceneEffect, taken: readonly number[], max: number, seen: number | null = null): Fitted {
    const fine = (candidate: SceneEffect) => !isCrowded([...taken, ...effectEvents(candidate)], max);
    const base = slowed(effect, (candidate) => !isCrowded(effectEvents(candidate), max));

    if (base === null) {
        return { effect: null, beside: false, within: false };
    }

    if (fine(base)) {
        return { effect: base, beside: false, within: false };
    }

    if (seen === null) {
        return {
            effect:
                effect.repeat === 1
                    ? (startedLater(base, taken, fine) ?? slowed(base, fine))
                    : (slowed(base, fine) ?? startedLater(base, taken, fine)),
            beside: false,
            within: false,
        };
    }

    const latest = seen - WINDOW;
    const inView = (candidate: SceneEffect) => {
        const events = effectEvents(candidate);

        return events.length === 0 || Math.max(...events) <= latest + EPSILON_MS;
    };
    // A candidate that ends in view (a single beat, or a repeating effect cut down to a few cycles) must end a whole
    // window before the looked-at part of the effect beside it ends; one that goes on cannot be kept there.
    const stays = (candidate: SceneEffect) => fine(candidate) && (!endsInView(candidate) || inView(candidate));
    const made =
        effect.repeat === 1
            ? (startedLater(base, taken, fine, latest) ?? slowed(base, stays))
            : (slowed(base, stays) ?? startedLater(base, taken, fine, latest));

    return { effect: made, beside: true, within: made !== null && endsInView(made) && inView(made) };
}

function describeEffect(before: SceneEffect, after: SceneEffect | null, beside = false, within = false): string {
    const what = nounOf(before);
    const limit = `${verbOf(before)} more than 3 times a second`;

    if (after === null) {
        return beside
            ? `its ${what} was left out: within the first 16 cycles the rule checks of the effect on the same picture that goes on, it would ${limit} at any speed, and it is not put after them, where nothing could vouch for it`
            : `its ${what} was left out: it would ${limit} at any speed`;
    }

    const parts: string[] = [];

    if (after.dur !== before.dur) {
        const repeat =
            after.repeat !== before.repeat
                ? ` (repeated ${String(after.repeat)} times, not ${String(before.repeat)})`
                : '';

        parts.push(`its ${what} was slowed from a cycle of ${before.dur} ms to ${after.dur} ms${repeat}`);
    }

    if (after.delay !== before.delay) {
        parts.push(`its ${what} starts ${after.delay - before.delay} ms later, at ${after.delay} ms`);
    }

    // Beside an effect that goes on past the part the rule checks: what is vouched for, and what is not.
    const note = !beside
        ? ''
        : within
          ? ' (it ends within the first 16 cycles the rule checks of the effect on the same picture that goes on, not after them, where nothing could vouch for it)'
          : ' (the effect on the same picture that goes on is checked for its first 16 cycles only)';

    return `${parts.join('; ')}, so that it does not ${limit}${note}`;
}

// ——— Steps ———

/**
 * The toggles of one layer in a step list, in time order: of the steps at one instant only the last counts, and a step
 * that repeats the state is no toggle (the first step of a list always is one). This is `toggleTimes` of the player's
 * module with the steps kept.
 */
function togglesOf(steps: readonly SceneStep[], layer: string): SceneStep[] {
    const kept: SceneStep[] = [];
    const mine = steps
        .map((step, index) => ({ step, index }))
        .filter(({ step }) => step.layer === layer)
        .sort((a, b) => a.step.at - b.step.at || a.index - b.index);

    for (const { step } of mine) {
        if (kept.length > 0 && kept[kept.length - 1]!.at === step.at) {
            kept[kept.length - 1] = step;
        } else {
            kept.push(step);
        }
    }

    return kept.filter((step, index) => index === 0 || step.op !== kept[index - 1]!.op);
}

/**
 * The toggles, each at the earliest instant (not before its own, and after the one before it) at which it is not the 7th
 * within a window of a second; the ones that would come after 60 s are `left` out. The order of the toggles, and so the
 * state at the end, stay.
 */
function spaced(toggles: readonly SceneStep[]): { steps: SceneStep[]; left: number } {
    const max = SCENE_LIMITS.stepMaxToggles;
    const placed: SceneStep[] = [];

    for (const toggle of toggles) {
        let at = placed.length === 0 ? toggle.at : Math.max(toggle.at, placed[placed.length - 1]!.at + 1);

        if (placed.length >= max) {
            at = Math.max(at, placed[placed.length - max]!.at + WINDOW);
        }

        if (at > MAX_MS) {
            break;
        }

        placed.push({ ...toggle, at });
    }

    return { steps: placed, left: toggles.length - placed.length };
}

/**
 * A step list in which no layer toggles more than 6 times in a second: the layers that do are rebuilt from their
 * toggles, spaced; the other steps stay as they are. The same list when nothing needs changing.
 */
function calmList(steps: readonly SceneStep[], where: string, changes: MotionChange[]): SceneStep[] {
    const rebuilt = new Map<string, SceneStep[]>();

    for (const layer of new Set(steps.map((step) => step.layer))) {
        const toggles = togglesOf(steps, layer);

        if (
            !isCrowded(
                toggles.map((step) => step.at),
                SCENE_LIMITS.stepMaxToggles,
            )
        ) {
            continue;
        }

        const result = spaced(toggles);
        const moved = result.steps.filter((step, index) => step.at !== toggles[index]!.at).length;

        rebuilt.set(layer, result.steps);
        changes.push({
            layer,
            kind: result.left > 0 ? 'left_out' : 'spaced',
            detail:
                `its show and hide steps ${where} came faster than 3 flashes a second: ${moved} of ${toggles.length} were moved later` +
                (result.left > 0 ? ` and the last ${result.left} were left out` : ''),
        });
    }

    if (rebuilt.size === 0) {
        return steps as SceneStep[];
    }

    return [...steps.filter((step) => !rebuilt.has(step.layer)), ...[...rebuilt.values()].flat()].sort(
        (a, b) => a.at - b.at,
    );
}

// ——— The slide ———

/**
 * What is still unsafe after the changes above (they should leave nothing; this is the guarantee, not the plan): the
 * player's own way, an animation or the steps the check names are left out until it names nothing.
 */
export function leaveOutWhatIsStillUnsafe(parts: MotionParts, changes: MotionChange[]): CalmedMotion {
    const problems = slideMotionProblems(parts);

    if (problems.length === 0) {
        return { hotspots: parts.hotspots, animations: parts.animations, onEnter: parts.onEnter, changes };
    }

    const out = [...changes];

    for (const problem of problems) {
        for (const layer of problem.layers) {
            out.push({
                layer,
                kind: 'left_out',
                detail: `parts of its motion were left out: ${problem.code} at ${problem.path}`,
            });
        }
    }

    const { slide } = withoutUnsafeMotion(parts);

    return { hotspots: slide.hotspots, animations: slide.animations, onEnter: slide.onEnter, changes: out };
}

/** One change per layer and kind: the first one's words, and how many more are like it (a chain of 24 fades is one note). */
function merged(changes: readonly MotionChange[]): MotionChange[] {
    const groups = new Map<string, MotionChange[]>();

    for (const change of changes) {
        const key = `${change.layer}|${change.kind}`;

        groups.set(key, [...(groups.get(key) ?? []), change]);
    }

    return [...groups.values()].map(([first, ...more]) =>
        more.length === 0 ? first! : { ...first!, detail: `${first!.detail} (and ${more.length} more like it)` },
    );
}

/**
 * The motion of a slide, made to satisfy the rule of "Flicker and shake": the parts, and what was changed (nothing,
 * and the very same arrays, when the slide already passes). The step lists come first, each judged alone (a tap list
 * and the `onEnter` list: show and hide steps are what the author means to happen, so they keep their instants as far
 * as the rule allows). Then the effects of each layer, one after the other in the order of the slide's `animations`: a
 * fade against the `onEnter` toggles of its layer and the fades before it, a turn or a size change against those before
 * it.
 */
export function calmMotion(slide: MotionParts): CalmedMotion {
    if (slideMotionProblems(slide).length === 0) {
        return { hotspots: slide.hotspots, animations: slide.animations, onEnter: slide.onEnter, changes: [] };
    }

    const changes: MotionChange[] = [];
    const calmHotspots = slide.hotspots.map((hotspot) => {
        const steps = calmList(hotspot.steps, 'on a click', changes);

        return steps === hotspot.steps ? hotspot : { ...hotspot, steps };
    });
    const hotspots = calmHotspots.every((hotspot, index) => hotspot === slide.hotspots[index])
        ? slide.hotspots
        : calmHotspots;
    const onEnter = calmList(slide.onEnter, 'when the slide appears', changes);
    const toggles = toggleTimes(onEnter);
    const animations: (SceneAnimation | null)[] = [...slide.animations];

    for (const { key: layer } of slide.layers) {
        const taken = { flash: [...(toggles.get(layer) ?? [])], shake: [] as number[] };
        // Where the looked-at part ends of the earliest effect placed so far that goes on past it, by timeline (M-2).
        const seen: Record<'flash' | 'shake', number | null> = { flash: null, shake: null };

        slide.animations.forEach((animation, index) => {
            const { effect } = animation;

            if (animation.layer !== layer || !analysed(effect)) {
                return;
            }

            const timeline = timelineOf(effect);
            const {
                effect: result,
                beside,
                within,
            } = fitted(effect, taken[timeline], maxEventsOf(timeline), seen[timeline]);

            if (result === null) {
                animations[index] = null;
                changes.push({ layer, kind: 'left_out', detail: describeEffect(effect, null, beside) });

                return;
            }

            if (result !== effect) {
                animations[index] = { ...animation, effect: result };
                changes.push({
                    layer,
                    kind: result.dur !== effect.dur ? 'slowed' : 'delayed',
                    detail: describeEffect(effect, result, beside, within),
                });
            }

            taken[timeline].push(...effectEvents(result));

            const until = seenUntil(result);

            if (until !== null) {
                seen[timeline] = seen[timeline] === null ? until : Math.min(seen[timeline], until);
            }
        });
    }

    const kept = animations.filter((animation): animation is SceneAnimation => animation !== null);
    const settled = leaveOutWhatIsStillUnsafe(
        {
            layers: slide.layers,
            hotspots,
            animations:
                kept.every((animation, index) => animation === slide.animations[index]) &&
                kept.length === slide.animations.length
                    ? slide.animations
                    : kept,
            onEnter,
        },
        changes,
    );

    return { ...settled, changes: merged(settled.changes) };
}
