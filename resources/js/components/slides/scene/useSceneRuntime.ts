/**
 * The scene player's state machine (O-16, docs/interactive-slides.md), free of the DOM so that Vitest drives every
 * rule with fake timers. `SceneSlide.vue` draws what it reports and calls it for every tap.
 *
 * - The scene is data: the runtime only follows `jump`s and `steps`. It never evaluates anything from it.
 * - A slide starts with its `hidden` layers off and runs its `onEnter` steps. A tap on a hotspot runs its `steps`
 *   (`at` ms after the tap) and then its `jump`. A tap on a hotspot whose steps are still running is ignored
 *   (PowerPoint's "restart when not active"). Steps at 0 ms take effect at once, inside the tap.
 * - A hotspot that names a `layer` is inert while that layer is hidden: it cannot be activated (`isActive`).
 * - Jumps: `to` a slide, `rel` next/previous (no move past the ends), first, last, back (the slide viewed before
 *   this one; two `back`s in a row swap, as PowerPoint's "last slide viewed" does), or `end`, which leaves the
 *   scene (`onContinue`: the lesson goes on). A jump to the slide already shown shows it afresh.
 * - Settling: for `SCENE_SETTLE_MS` after a jump a pointer tap on a button that jumps again is ignored, so a double
 *   tap (or a tap a cheap phone fires twice) cannot carry the child past the slide it just reached. Answer feedback
 *   (steps only) stays instant, the keyboard and assistive technology are never held back, and a second tap after the
 *   settle works as always. Only a tap is held back: `jump()` itself, the `onEnter` steps and `restart()` are not.
 *   The window also starts again when the slide's base picture arrives after a wait (`markShown`, called by the
 *   board): the slide is only then visible to the child. While that picture is on its way, or lost, the board does
 *   not pass a pointer tap on at all (P3-1/P3-4); this runtime does not know about pictures.
 * - Reduced motion: animations do not start by themselves (`animationsPaused` begins true; the child may press
 *   play), but steps still run, because the feedback of an answer must appear, never later than 2.5 s. Waiting no longer
 *   than 2.5 s squeezes a long list together, so what the squeeze would make too busy (more than 6 toggles of one layer
 *   in a second, D-248) is played as the layer's last step alone: the squeezed list never flashes faster than the
 *   original, which the server accepted.
 * - Motion safety (D-244/D-248, `sceneMotion.ts`): the slide that is played is the scene's slide without what the
 *   "Flicker and shake" check names (an animation, steps), a second wall behind the guard for a scene handed over
 *   directly. Steps that fall due at the same instant run in one go, so no picture is drawn between them: the server
 *   counts them as one toggle and so does the screen.
 * - A hidden page freezes the steps and the animations; coming back thaws them. "Pause animations" stops the
 *   animations only: a "try again" note still goes away by itself.
 * - Nothing is sent anywhere. Revealed layers are announced by their `label`.
 */
import { computed, getCurrentScope, onScopeDispose, ref, shallowRef } from 'vue';

import { onReducedMotionChange, reducedMotionNow } from '../motion';
import { crowdedLayers, playableSlide } from './sceneMotion';
import type { Scene, SceneHotspot, SceneJump, SceneSlide, SceneStep } from './types';

/** No step waits longer than this when the child prefers reduced motion. */
export const REDUCED_MOTION_STEP_MAX_MS = 2500;
/** How many earlier slides `back` can walk through. */
export const HISTORY_LIMIT = 200;
/**
 * After a slide appears, a pointer tap on a button that jumps is ignored for this long (a human double tap is about
 * 100 to 300 ms apart). Steps, the keyboard and assistive technology are not held back.
 */
export const SCENE_SETTLE_MS = 350;
/**
 * After a game hands over to the end card of the player, the card's buttons ignore a finger or a mouse for this long
 * (the second tap of a double tap on the last slide would otherwise land on "I didn't understand" or "Show me", which
 * write to the server). Keyboard and assistive technology are not held. The player owns it (`SlidePlayer.vue`).
 */
export const SCENE_END_HOLD_MS = 600;
/**
 * How long a slide's base picture may be on its way with no answer at all (neither `load` nor `error`) before the board
 * calls it lost: the calm sentence with "Try again", and the tap areas inert. The request is not cancelled: if the
 * picture still arrives, the slide plays on as for any picture that arrives. The board owns it (`SceneBoard.vue`).
 */
export const SCENE_PICTURE_STALL_MS = 10_000;

export interface SceneTimers {
    setTimeout(callback: () => void, ms: number): unknown;
    clearTimeout(handle: unknown): void;
    now(): number;
}

export interface SceneEnvironment {
    saveData(): boolean;
    reducedMotion(): boolean;
    onReducedMotionChange(listener: (reduce: boolean) => void): () => void;
    pageHidden(): boolean;
    onHidden(listener: () => void): () => void;
    onVisible(listener: () => void): () => void;
}

export interface SceneRuntimeOptions {
    scene: () => Scene;
    timers?: SceneTimers;
    environment?: SceneEnvironment;
    /** A jump of `{ end: true }`: the scene is left and the lesson goes on (`continue`). */
    onContinue?: () => void;
}

/** What a polite live region should say next; `id` changes with every message, even a repeated one. */
export interface SceneAnnouncement {
    id: number;
    text: string;
}

/**
 * `none`: no such hotspot on this slide, or it sits on a hidden layer. `ignored`: its steps are still running, or the
 * slide has only just appeared and a pointer tap on a button that jumps came too soon (see `SCENE_SETTLE_MS`).
 */
export type SceneActivation = 'none' | 'ignored' | 'ran';

/**
 * What activated a hotspot. `pointer`: a finger or a mouse (the default). `keyboard`: a key press or an assistive
 * technology (a click with no pointer), which is deliberate and is never held back by the settle time.
 */
export type SceneInput = 'pointer' | 'keyboard';

const browserTimers: SceneTimers = {
    setTimeout: (callback, ms) => window.setTimeout(callback, ms),
    clearTimeout: (handle) => window.clearTimeout(handle as number),
    now: () => Date.now(),
};

export const browserSceneEnvironment: SceneEnvironment = {
    saveData: () => (navigator as Navigator & { connection?: { saveData?: boolean } }).connection?.saveData === true,
    reducedMotion: reducedMotionNow,
    onReducedMotionChange,
    pageHidden: () => typeof document !== 'undefined' && document.visibilityState === 'hidden',
    onHidden(listener) {
        const handler = () => {
            if (document.visibilityState === 'hidden') {
                listener();
            }
        };
        document.addEventListener('visibilitychange', handler);

        return () => document.removeEventListener('visibilitychange', handler);
    },
    onVisible(listener) {
        const handler = () => {
            if (document.visibilityState !== 'hidden') {
                listener();
            }
        };
        document.addEventListener('visibilitychange', handler);

        return () => document.removeEventListener('visibilitychange', handler);
    },
};

/**
 * What a tap or the slide's own `onEnter` list would do under reduced motion: no step waits longer than
 * `REDUCED_MOTION_STEP_MAX_MS`. The steps are put in the order they would run in (by time, equal times in the order of
 * the list) before their waits are cut, so that steps squeezed to the same instant still end in the state the last of
 * them leaves. Squeezing can also pile toggles of one layer up (a list the server accepts: 6 toggles a second at most,
 * but spread over 20 s), so a layer whose squeezed toggles are crowded keeps only its last step: the answer still
 * appears, in one change.
 */
function reducedPlan(steps: readonly SceneStep[]): SceneStep[] {
    const squeezed = steps
        .map((step, index) => ({ step, index }))
        .sort((a, b) => a.step.at - b.step.at || a.index - b.index)
        .map(({ step }) => (step.at > REDUCED_MOTION_STEP_MAX_MS ? { ...step, at: REDUCED_MOTION_STEP_MAX_MS } : step));
    const crowded = new Set(crowdedLayers(squeezed));

    if (crowded.size === 0) {
        return squeezed;
    }

    const last = new Map<string, number>();

    squeezed.forEach((step, index) => last.set(step.layer, index));

    return squeezed.filter((step, index) => !crowded.has(step.layer) || last.get(step.layer) === index);
}

/** Steps that fall due at the same instant, which run in one go (nothing is drawn between them). */
interface Pending {
    steps: SceneStep[];
    /** The hotspot whose tap started it (`slide:hotspot`), or null for the slide's own `onEnter` steps. */
    owner: string | null;
    handle: unknown;
    /** When it is due, while its timer runs. */
    due: number;
    /** What is left of its wait while frozen. */
    remaining: number;
}

export function useSceneRuntime(options: SceneRuntimeOptions) {
    const timers = options.timers ?? browserTimers;
    const environment = options.environment ?? browserSceneEnvironment;

    const scene = computed(() => options.scene());
    const slides = computed(() => scene.value.slides);
    const index = ref(0);
    /** Counts every showing of a slide, also a repeat of the same one: what a view keys its drawing on. */
    const visits = ref(0);
    /** Indexes of the slides viewed before the current one, oldest first. */
    const history = ref<number[]>([]);
    const visible = shallowRef<ReadonlySet<string>>(new Set());
    const announcement = ref<SceneAnnouncement | null>(null);
    const reducedMotion = ref(environment.reducedMotion());
    const pageHidden = ref(environment.pageHidden());
    /** The "Pause animations" toggle. Reduced motion starts it on: nothing moves until the child asks. */
    const animationsPaused = ref(reducedMotion.value);

    /** The slide that is played: the scene's, without what the motion check names (a wall behind the guard). */
    const slide = computed<SceneSlide>(() => playableSlide(slides.value[index.value] ?? slides.value[0]!));
    const total = computed(() => slides.value.length);
    const frozen = computed(() => pageHidden.value);
    /** Whether the slide's animations should be running right now. */
    const animationsRunning = computed(() => !animationsPaused.value && !frozen.value);

    const pending = new Set<Pending>();
    const running = new Map<string, number>();
    let sequence = 0;
    /** When the slide last changed by a jump (or `restart`), for the settle time; null before the first. */
    let changedAt: number | null = null;

    function slideIndex(key: string): number {
        return slides.value.findIndex((candidate) => candidate.key === key);
    }

    function startIndex(): number {
        return Math.max(0, slideIndex(scene.value.start));
    }

    // ------------------------------------------------------------- steps --

    function announce(text: string): void {
        sequence += 1;
        announcement.value = { id: sequence, text };
    }

    function apply(step: SceneStep): void {
        const layer = slide.value.layers.find((candidate) => candidate.key === step.layer);

        if (layer === undefined) {
            return;
        }

        const next = new Set(visible.value);

        if (step.op === 'show') {
            if (next.has(layer.key)) {
                return;
            }

            next.add(layer.key);
            visible.value = next;

            if (layer.label !== null && layer.label !== '') {
                announce(layer.label);
            }
        } else if (next.delete(layer.key)) {
            visible.value = next;
        }
    }

    /**
     * Steps of one instant: of the steps on one layer only the last counts (the others are undone at the same moment,
     * and the screen, the live region and the server's count of toggles all see one change).
     */
    function applyTogether(steps: readonly SceneStep[]): void {
        const last = new Map<string, number>();

        steps.forEach((step, index) => last.set(step.layer, index));
        steps.forEach((step, index) => {
            if (last.get(step.layer) === index) {
                apply(step);
            }
        });
    }

    function release(entry: Pending): void {
        pending.delete(entry);

        if (entry.owner !== null) {
            const left = (running.get(entry.owner) ?? 1) - 1;

            if (left > 0) {
                running.set(entry.owner, left);
            } else {
                running.delete(entry.owner);
            }
        }
    }

    function arm(entry: Pending): void {
        entry.due = timers.now() + entry.remaining;
        entry.handle = timers.setTimeout(() => {
            entry.handle = null;
            release(entry);
            applyTogether(entry.steps);
        }, entry.remaining);
    }

    function run(steps: readonly SceneStep[], owner: string | null): void {
        const plan = environment.reducedMotion() ? reducedPlan(steps) : steps;
        /** The steps that wait, by how long: one timer for all the steps due at the same instant, in list order. */
        const waiting = new Map<number, Pending>();
        const now: SceneStep[] = [];

        for (const step of plan) {
            if (step.at <= 0) {
                now.push(step);
                continue;
            }

            const known = waiting.get(step.at);

            if (known !== undefined) {
                known.steps.push(step);
                continue;
            }

            const entry: Pending = { steps: [step], owner, handle: null, due: 0, remaining: step.at };
            waiting.set(step.at, entry);
            pending.add(entry);

            if (owner !== null) {
                running.set(owner, (running.get(owner) ?? 0) + 1);
            }
        }

        applyTogether(now);

        // Armed after the whole list is read, so a step later in the list can still join the one due at its instant.
        if (!frozen.value) {
            waiting.forEach(arm);
        }
    }

    function clearPending(): void {
        pending.forEach((entry) => {
            if (entry.handle !== null) {
                timers.clearTimeout(entry.handle);
            }
        });
        pending.clear();
        running.clear();
    }

    function freeze(): void {
        const now = timers.now();

        pending.forEach((entry) => {
            if (entry.handle !== null) {
                timers.clearTimeout(entry.handle);
                entry.handle = null;
                entry.remaining = Math.max(0, entry.due - now);
            }
        });
    }

    function thaw(): void {
        pending.forEach((entry) => {
            if (entry.handle === null) {
                arm(entry);
            }
        });
    }

    /** Applies a change to what freezes the scene, freezing or thawing the waiting steps when that changes. */
    function change(update: () => void): void {
        const before = frozen.value;
        update();

        if (frozen.value && !before) {
            freeze();
        } else if (!frozen.value && before) {
            thaw();
        }
    }

    // ------------------------------------------------------------- slides --

    function targetOf(jump: SceneJump): number | null {
        if ('end' in jump) {
            return null;
        }

        const last = total.value - 1;

        if ('to' in jump) {
            const target = slideIndex(jump.to);

            return target < 0 ? null : target;
        }

        switch (jump.rel) {
            case 'next':
                return index.value < last ? index.value + 1 : null;
            case 'previous':
                return index.value > 0 ? index.value - 1 : null;
            case 'first':
                return 0;
            case 'last':
                return last;
            case 'back':
                return history.value.length > 0 ? history.value[history.value.length - 1]! : null;
        }
    }

    function enter(target: number, remember: boolean): void {
        clearPending();

        if (remember && target !== index.value) {
            history.value = [...history.value, index.value].slice(-HISTORY_LIMIT);
        }

        index.value = target;
        visits.value += 1;
        visible.value = new Set(slide.value.layers.filter((layer) => !layer.hidden).map((layer) => layer.key));
        run(slide.value.onEnter, null);
    }

    function jump(to: SceneJump): void {
        if ('end' in to) {
            options.onContinue?.();

            return;
        }

        const target = targetOf(to);

        if (target !== null) {
            enter(target, true);
            changedAt = timers.now();
        }
    }

    /**
     * Whether the slide appeared so lately that a pointer tap on a button that jumps is a double tap. A clock set
     * back (a negative wait) never holds a tap: it can only be wrong, and a held tap would not end.
     */
    function settling(): boolean {
        if (changedAt === null) {
            return false;
        }

        const waited = timers.now() - changedAt;

        return waited >= 0 && waited < SCENE_SETTLE_MS;
    }

    /** Whether a hotspot can be used now: it sits on no layer, or on a layer that is shown. */
    function isActive(hotspot: SceneHotspot): boolean {
        return hotspot.layer === null || visible.value.has(hotspot.layer);
    }

    /**
     * A tap or key press on a hotspot of the current slide. A button that jumps is not used by a pointer tap during
     * the settle time after the slide appeared (its steps do not run either: the jump and its feedback go together);
     * a button with steps only answers at once.
     */
    function activate(hotspotKey: string, input: SceneInput = 'pointer'): SceneActivation {
        const hotspot = slide.value.hotspots.find((candidate) => candidate.key === hotspotKey);

        if (hotspot === undefined || !isActive(hotspot)) {
            return 'none';
        }

        const owner = `${slide.value.key}:${hotspot.key}`;

        if (running.has(owner)) {
            return 'ignored';
        }

        if (input === 'pointer' && hotspot.jump !== null && settling()) {
            return 'ignored';
        }

        run(hotspot.steps, owner);

        if (hotspot.jump !== null) {
            jump(hotspot.jump);
        }

        return 'ran';
    }

    /**
     * The slide on show has only now become visible to the child (its base picture arrived after a wait): the settle
     * time starts again from this moment, so that a tap aimed at the slide before cannot hit this one the instant it
     * appears. Nothing but a pointer tap on a button that jumps is held, as after a jump. A picture the browser
     * already holds is visible at once and never calls this.
     */
    function markShown(): void {
        changedAt = timers.now();
    }

    /** The start slide with nothing viewed before: how a scene begins. */
    function begin(): void {
        history.value = [];
        enter(startIndex(), false);
    }

    /** Back to the start slide with nothing viewed before (a game that ended, played again). */
    function restart(): void {
        begin();
        changedAt = timers.now();
    }

    /** The other slides one tap on this slide can lead to: what is worth loading ahead. */
    const reachable = computed<number[]>(() => {
        const found = new Set<number>();

        for (const hotspot of slide.value.hotspots) {
            const target = hotspot.jump === null ? null : targetOf(hotspot.jump);

            if (target !== null && target !== index.value) {
                found.add(target);
            }
        }

        return [...found];
    });

    // ------------------------------------------------------------- pause --

    function setAnimationsPaused(value: boolean): void {
        animationsPaused.value = value;
    }

    function toggleAnimations(): void {
        animationsPaused.value = !animationsPaused.value;
    }

    const unsubscribe = [
        environment.onHidden(() =>
            change(() => {
                pageHidden.value = true;
            }),
        ),
        environment.onVisible(() =>
            change(() => {
                pageHidden.value = false;
            }),
        ),
        environment.onReducedMotionChange((reduce) => {
            reducedMotion.value = reduce;

            if (reduce) {
                animationsPaused.value = true;
            }
        }),
    ];

    function dispose(): void {
        clearPending();
        unsubscribe.splice(0).forEach((stop) => {
            stop();
        });
    }

    if (getCurrentScope()) {
        onScopeDispose(dispose);
    }

    begin();

    return {
        scene,
        index,
        visits,
        total,
        slide,
        history,
        visible,
        announcement,
        reducedMotion,
        pageHidden,
        animationsPaused,
        animationsRunning,
        reachable,
        isActive,
        activate,
        jump,
        restart,
        markShown,
        setAnimationsPaused,
        toggleAnimations,
        dispose,
    };
}

export type SceneRuntime = ReturnType<typeof useSceneRuntime>;
