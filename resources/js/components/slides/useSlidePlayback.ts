/**
 * The slide player's state machine (§10.8, D-190), free of the DOM so that
 * Vitest drives every rule with fake timers and fake media. The component
 * (`SlidePlayer.vue`) connects the one narration `<audio>` element and the
 * current slide's `LottieView` to it through the adapters and callbacks.
 *
 * - `mode` is chosen on the start card and then kept for the run.
 * - Autoplay: a slide advances when its hold time has elapsed and its
 *   narration has ended, then 800 ms later; the end card stops everything.
 *   A non-looping Lottie that plays (or is about to) holds its slide until
 *   it has ended too: its hold covers its length (§5.8) from the slide's
 *   start, and a file that arrives late must not cut the animation off.
 *   Only a file that never arrives is not waited for without end: once the
 *   hold has elapsed, a wanted Lottie still loading holds its slide for at
 *   most `LOTTIE_LOAD_WAIT_MS` more of autoplay (paused with the player),
 *   then the slide moves on as usual. An animation that has started playing
 *   holds its slide until it ends or fails, as its length is bounded. Every
 *   slide, mode change and restart waits afresh.
 * - Manual: nothing advances by itself; narration plays when asked; a Lottie
 *   starts by itself when its slide appears, unless reduced motion is on or
 *   the child holds the player paused (`userPaused`).
 * - Pause stops the narration, the animation and the timer together; Play
 *   resumes them. A hidden page, a narration failure and the learner's
 *   "I didn't understand" pause it too; nothing resumes by itself.
 * - Look-ahead (autoplay only, never under Save-Data): the next slide's
 *   picture and Lottie data whenever autoplay playback begins or resumes on a
 *   slide, and its narration once the current one has 5 s or less left.
 * - A deck of an interactive scene (O-16) is not played by this machine: it
 *   starts at once in manual mode (no start card, no mode choice, nothing
 *   reported to the parent), never advances by a timer or narration, and
 *   ignores the autoplay switch. The scene runs itself (`SceneSlide`); the
 *   child's Continue is `next()`. `pause()` asks the scene to stop its
 *   animations (`scenePause` counts the requests) and leaves no notice.
 */
import { computed, getCurrentScope, onScopeDispose, ref } from 'vue';

import type { DeliveredSlide } from '@/api/library';

import { onReducedMotionChange, reducedMotionNow } from './motion';

export type PlayMode = 'autoplay' | 'manual';
export type NarrationState = 'idle' | 'loading' | 'playing' | 'paused' | 'ended' | 'failed';
export type AnimationState = 'loading' | 'still' | 'playing' | 'paused' | 'ended' | 'failed';
export type PlayerState = 'choosing' | 'playing' | 'paused' | 'ended';
export type PlaybackNotice = 'audioFailed' | 'paused' | 'ended' | null;

/** The gap after a slide has finished before autoplay moves on. */
export const ADVANCE_GAP_MS = 800;
/** The next narration is preloaded once the current one has this little left. */
export const LOOK_AHEAD_NARRATION_MS = 5000;
/** How long past its hold autoplay waits for a wanted Lottie whose file has not arrived. */
export const LOTTIE_LOAD_WAIT_MS = 10_000;

export interface PlaybackTimers {
    setTimeout(callback: () => void, ms: number): unknown;
    clearTimeout(handle: unknown): void;
    now(): number;
}

/** The one narration element. `play()` may reject when the browser refuses; the component reports it. */
export interface NarrationAdapter {
    play(): void;
    pause(): void;
    /** Back to the start of the current narration. */
    rewind(): void;
}

export interface PlaybackEnvironment {
    saveData(): boolean;
    reducedMotion(): boolean;
    onReducedMotionChange(listener: (reduce: boolean) => void): () => void;
    onHidden(listener: () => void): () => void;
}

export interface SlidePlaybackOptions {
    slides: () => DeliveredSlide[];
    timers?: PlaybackTimers;
    environment?: PlaybackEnvironment;
    narration?: NarrationAdapter;
    onModeChange?: (mode: PlayMode) => void;
    onEnded?: () => void;
}

const browserTimers: PlaybackTimers = {
    setTimeout: (callback, ms) => window.setTimeout(callback, ms),
    clearTimeout: (handle) => window.clearTimeout(handle as number),
    now: () => Date.now(),
};

export const browserEnvironment: PlaybackEnvironment = {
    saveData: () => (navigator as Navigator & { connection?: { saveData?: boolean } }).connection?.saveData === true,
    reducedMotion: reducedMotionNow,
    onReducedMotionChange,
    onHidden(listener) {
        const handler = () => {
            if (document.visibilityState === 'hidden') {
                listener();
            }
        };
        document.addEventListener('visibilitychange', handler);

        return () => document.removeEventListener('visibilitychange', handler);
    },
};

const silentNarration: NarrationAdapter = { play: () => undefined, pause: () => undefined, rewind: () => undefined };

export function narrationOf(slide: DeliveredSlide | undefined): boolean {
    if (slide === undefined) {
        return false;
    }

    if (slide.kind === 'scene') {
        return false;
    }

    return slide.kind === 'blocks' ? slide.narration_lineage_id !== null : slide.narration !== null;
}

export function useSlidePlayback(options: SlidePlaybackOptions) {
    const timers = options.timers ?? browserTimers;
    const environment = options.environment ?? browserEnvironment;
    let narrationAdapter = options.narration ?? silentNarration;

    const mode = ref<PlayMode | null>(null);
    const index = ref(0);
    const ended = ref(false);
    /** Autoplay is running (the `playing` of §10.8 in autoplay). */
    const autoRunning = ref(false);
    /** Held paused by Pause, a hidden page, a narration failure or an outside stop (rule 5). */
    const userPaused = ref(false);
    const narration = ref<NarrationState>('idle');
    const animation = ref<AnimationState | null>(null);
    /** Whether the current Lottie should play; the view reports what it actually does. */
    const animationWanted = ref(false);
    const holdRemaining = ref(0);
    const holdRunning = ref(false);
    const gapRunning = ref(false);
    const captionsHidden = ref(false);
    const notice = ref<PlaybackNotice>(null);
    /** The slide looked ahead (index), and whether its narration may now preload. */
    const lookAhead = ref<number | null>(null);
    const preloadNextNarration = ref(false);
    /** How many times the page asked a scene deck to stop its animations (see `pause()`). */
    const scenePause = ref(0);

    let holdDone = false;
    let holdHandle: unknown = null;
    let holdStartedAt = 0;
    let gapHandle: unknown = null;
    let preloadHandle: unknown = null;
    /** The wait for a Lottie file past the hold: what is left of it, and whether the slide stopped waiting. */
    let loadWaitHandle: unknown = null;
    let loadWaitStartedAt = 0;
    let loadWaitRemaining = LOTTIE_LOAD_WAIT_MS;
    let loadGivenUp = false;

    const slides = computed(() => options.slides());
    const slide = computed<DeliveredSlide | undefined>(() => slides.value[index.value]);
    const total = computed(() => slides.value.length);
    const hasNarration = computed(() => narrationOf(slide.value));
    const isLottie = computed(() => slide.value?.kind === 'lottie');
    /** The deck is an interactive scene (O-16): it holds only that slide and plays itself. */
    const isScene = computed(() => slides.value.some((candidate) => candidate.kind === 'scene'));

    const state = computed<PlayerState>(() => {
        if (mode.value === null) {
            return 'choosing';
        }

        if (ended.value) {
            return 'ended';
        }

        const narrating = narration.value === 'playing' || narration.value === 'loading';
        const animating =
            isLottie.value &&
            (animation.value === 'playing' || (animationWanted.value && animation.value === 'loading'));

        return narrating || holdRunning.value || gapRunning.value || animating ? 'playing' : 'paused';
    });

    // ------------------------------------------------------------ timers --

    function clearHold(): void {
        if (holdHandle !== null) {
            timers.clearTimeout(holdHandle);
            holdHandle = null;
        }

        holdRunning.value = false;
    }

    function pauseHold(): void {
        if (holdHandle !== null) {
            holdRemaining.value = Math.max(0, holdRemaining.value - (timers.now() - holdStartedAt));
        }

        clearHold();
    }

    function clearGap(): void {
        if (gapHandle !== null) {
            timers.clearTimeout(gapHandle);
            gapHandle = null;
        }

        gapRunning.value = false;
    }

    function clearPreload(): void {
        if (preloadHandle !== null) {
            timers.clearTimeout(preloadHandle);
            preloadHandle = null;
        }
    }

    /** Stops the wait for a Lottie file, keeping what is left of it (like the hold). */
    function pauseLoadWait(): void {
        if (loadWaitHandle !== null) {
            timers.clearTimeout(loadWaitHandle);
            loadWaitHandle = null;
            loadWaitRemaining = Math.max(0, loadWaitRemaining - (timers.now() - loadWaitStartedAt));
        }
    }

    /** A new slide, mode or start: the wait for a Lottie file begins afresh. */
    function resetLoadWait(): void {
        pauseLoadWait();
        loadWaitRemaining = LOTTIE_LOAD_WAIT_MS;
        loadGivenUp = false;
    }

    function stopTimers(): void {
        pauseHold();
        pauseLoadWait();
        clearGap();
        clearPreload();
    }

    function startHold(): void {
        if (holdDone || holdHandle !== null) {
            return;
        }

        if (holdRemaining.value <= 0) {
            holdDone = true;
            maybeAdvance();

            return;
        }

        holdStartedAt = timers.now();
        holdRunning.value = true;
        holdHandle = timers.setTimeout(() => {
            holdHandle = null;
            holdRunning.value = false;
            holdRemaining.value = 0;
            holdDone = true;
            maybeAdvance();
        }, holdRemaining.value);
    }

    function nonLoopingLottie(): boolean {
        const current = slide.value;

        return current?.kind === 'lottie' && !current.loop;
    }

    /** A wanted, non-looping animation whose file has not arrived yet. */
    function waitingForFile(): boolean {
        return nonLoopingLottie() && animationWanted.value && animation.value === 'loading';
    }

    /**
     * A non-looping animation that plays, or is about to (wanted while its file loads or it is being started):
     * autoplay waits for its end, so an animation whose file arrived late is never cut off. One that is still
     * (reduced motion), paused by its own toggle, ended or failed does not hold the slide, and neither does a file
     * that has not arrived within `LOTTIE_LOAD_WAIT_MS` after the hold.
     */
    function animationPending(): boolean {
        if (!nonLoopingLottie()) {
            return false;
        }

        const value = animation.value;

        return (
            value === 'playing' ||
            (animationWanted.value &&
                ((value === 'loading' && !loadGivenUp) || value === 'still' || value === 'paused'))
        );
    }

    /**
     * Runs the wait for a Lottie file while autoplay runs past the hold and the file is still awaited; stops it
     * (keeping what is left) otherwise. When it runs out, the slide no longer waits for that file.
     */
    function syncLoadWait(): void {
        if (!autoRunning.value || !holdDone || loadGivenUp || ended.value || !waitingForFile()) {
            pauseLoadWait();

            return;
        }

        if (loadWaitHandle !== null) {
            return;
        }

        loadWaitStartedAt = timers.now();
        loadWaitHandle = timers.setTimeout(() => {
            loadWaitHandle = null;
            loadWaitRemaining = 0;
            loadGivenUp = true;
            maybeAdvance();
        }, loadWaitRemaining);
    }

    function maybeAdvance(): void {
        syncLoadWait();

        const narrationDone = !hasNarration.value || narration.value === 'ended';

        if (
            !autoRunning.value ||
            !holdDone ||
            !narrationDone ||
            animationPending() ||
            gapHandle !== null ||
            ended.value
        ) {
            return;
        }

        gapRunning.value = true;
        gapHandle = timers.setTimeout(() => {
            gapHandle = null;
            gapRunning.value = false;

            if (index.value >= total.value - 1) {
                finish(false);
            } else {
                enter(index.value + 1);
            }
        }, ADVANCE_GAP_MS);
    }

    // -------------------------------------------------------- look-ahead --

    /** Autoplay playback began or resumed on the current slide: look one slide ahead (D-171, D-190). */
    function beginLookAhead(): void {
        clearPreload();

        if (mode.value !== 'autoplay' || environment.saveData() || index.value >= total.value - 1) {
            return;
        }

        lookAhead.value = index.value + 1;

        if (!narrationOf(slides.value[index.value + 1]) || preloadNextNarration.value) {
            return;
        }

        if (!hasNarration.value) {
            // Without a current narration, the hold time is what is left of the slide.
            const wait = holdDone ? 0 : holdRemaining.value - LOOK_AHEAD_NARRATION_MS;

            if (wait <= 0) {
                preloadNextNarration.value = true;
            } else {
                preloadHandle = timers.setTimeout(() => {
                    preloadHandle = null;
                    preloadNextNarration.value = true;
                }, wait);
            }
        }
    }

    function stopLookAhead(): void {
        clearPreload();
        lookAhead.value = null;
    }

    // ---------------------------------------------------------- narration --

    function playNarration(fromStart: boolean): void {
        if (!hasNarration.value) {
            return;
        }

        if (fromStart) {
            narrationAdapter.rewind();
        }

        narration.value = 'loading';
        narrationAdapter.play();
    }

    function pauseNarration(): void {
        if (narration.value === 'playing' || narration.value === 'loading') {
            narrationAdapter.pause();
            narration.value = 'paused';
        }
    }

    // ------------------------------------------------------------ slides --

    /** Shows slide `target` in the current mode, keeping whether the player plays (rule 4). */
    function enter(target: number): void {
        stopTimers();
        resetLoadWait();
        pauseNarration();
        index.value = Math.max(0, Math.min(target, total.value - 1));
        ended.value = false;
        narration.value = 'idle';
        animation.value = isLottie.value ? 'loading' : null;
        animationWanted.value = false;
        holdDone = false;
        holdRemaining.value = slide.value?.hold_ms ?? 0;
        lookAhead.value = null;
        preloadNextNarration.value = false;

        if (mode.value === 'autoplay' && autoRunning.value) {
            animationWanted.value = isLottie.value && !environment.reducedMotion();
            startHold();
            playNarration(true);
            beginLookAhead();
        } else if (mode.value === 'manual' && !userPaused.value) {
            // The one thing that starts by itself in manual mode (rule 5).
            animationWanted.value = isLottie.value && !environment.reducedMotion();
        }
    }

    function finish(byUser: boolean): 'end' {
        stopTimers();
        stopLookAhead();
        pauseNarration();
        animationWanted.value = false;
        autoRunning.value = false;
        ended.value = true;
        notice.value = byUser ? null : 'ended';
        options.onEnded?.();

        return 'end';
    }

    /** Starts a deck from its first slide in `chosen` mode (the start card, or a later deck of the run). */
    function start(chosen: PlayMode, report = true): void {
        // A scene deck plays itself: always manual, and the choice is neither asked for nor reported.
        const scene = isScene.value;
        const effective: PlayMode = scene ? 'manual' : chosen;
        const changed = mode.value !== effective;
        mode.value = effective;
        userPaused.value = false;
        autoRunning.value = effective === 'autoplay';
        notice.value = null;
        enter(0);

        if (report && changed && !scene) {
            options.onModeChange?.(effective);
        }
    }

    /**
     * A new deck (another variant): slide 1 in the chosen mode; the start card while none is chosen (rule 1),
     * except for a scene deck, which starts at once and leaves the run's choice alone.
     */
    function reset(chosen: PlayMode | null): void {
        stopTimers();
        resetLoadWait();
        pauseNarration();
        stopLookAhead();
        ended.value = false;
        notice.value = null;

        if (chosen === null && isScene.value) {
            start('manual', false);

            return;
        }

        if (chosen === null) {
            mode.value = null;
            autoRunning.value = false;
            userPaused.value = false;
            index.value = 0;
            narration.value = 'idle';
            animation.value = null;
            animationWanted.value = false;

            return;
        }

        start(chosen, false);
    }

    function pause(reason: PlaybackNotice = 'paused'): void {
        if (mode.value === null || ended.value) {
            return;
        }

        if (isScene.value) {
            // The scene stops its own animations; there is no play button or notice to bring them back.
            scenePause.value += 1;

            return;
        }

        userPaused.value = true;
        autoRunning.value = false;
        stopTimers();
        clearPreload();
        pauseNarration();
        animationWanted.value = false;
        notice.value = reason;
    }

    /** Play: resumes narration, animation and (in autoplay) the timer; on the end card, replays from slide 1. */
    function play(): 'replay' | 'resume' | null {
        if (mode.value === null) {
            return null;
        }

        notice.value = null;

        if (ended.value) {
            userPaused.value = false;
            autoRunning.value = mode.value === 'autoplay';
            enter(0);

            return 'replay';
        }

        userPaused.value = false;
        const manual = mode.value === 'manual';

        if (isLottie.value && animation.value !== 'failed' && (manual || animation.value !== 'ended')) {
            animationWanted.value = true;
        }

        if (hasNarration.value && (manual || narration.value !== 'ended')) {
            playNarration(narration.value === 'ended');
        }

        if (!manual) {
            autoRunning.value = true;
            startHold();
            maybeAdvance();
            beginLookAhead();
        }

        return 'resume';
    }

    function togglePlay(): 'replay' | 'resume' | null {
        if (state.value === 'playing') {
            pause();

            return null;
        }

        return play();
    }

    function next(): 'end' | 'slide' | null {
        if (mode.value === null || ended.value) {
            return null;
        }

        notice.value = null;

        if (index.value >= total.value - 1) {
            return finish(true);
        }

        enter(index.value + 1);

        return 'slide';
    }

    function previous(): 'slide' | null {
        if (mode.value === null) {
            return null;
        }

        notice.value = null;

        if (ended.value) {
            enter(total.value - 1);

            return 'slide';
        }

        if (index.value === 0) {
            return null;
        }

        enter(index.value - 1);

        return 'slide';
    }

    /** The autoplay switch (rule 9). */
    function setMode(chosen: PlayMode, report = true): void {
        if (mode.value === null) {
            start(chosen, report);

            return;
        }

        if (mode.value === chosen || isScene.value) {
            return;
        }

        mode.value = chosen;
        resetLoadWait();

        if (report) {
            options.onModeChange?.(chosen);
        }

        if (ended.value) {
            return;
        }

        if (chosen === 'autoplay') {
            userPaused.value = false;
            autoRunning.value = true;
            notice.value = null;

            if (isLottie.value && (animation.value === 'still' || animation.value === 'paused')) {
                animationWanted.value = !environment.reducedMotion();
            }

            if (hasNarration.value && narration.value !== 'ended' && narration.value !== 'playing') {
                playNarration(false);
            }

            startHold();
            maybeAdvance();
            beginLookAhead();
        } else {
            // A narration that is playing finishes unless paused.
            autoRunning.value = false;
            pauseHold();
            clearGap();
            stopLookAhead();
        }
    }

    // ------------------------------------------------ media and the view --

    function attachNarration(adapter: NarrationAdapter): void {
        narrationAdapter = adapter;
    }

    function onNarrationPlaying(): void {
        if (narration.value === 'loading' || narration.value === 'paused') {
            narration.value = 'playing';
        }
    }

    function onNarrationEnded(): void {
        narration.value = 'ended';
        maybeAdvance();
    }

    /** A load error, or `play()` refused by the browser: pause, keep the transcript, never skip (rule 6). */
    function onNarrationError(): void {
        if (narration.value === 'idle' || narration.value === 'ended' || narration.value === 'failed') {
            return;
        }

        pause('audioFailed');
        narration.value = 'failed';
    }

    function onNarrationTime(remainingMs: number): void {
        if (lookAhead.value !== null && remainingMs <= LOOK_AHEAD_NARRATION_MS) {
            preloadNextNarration.value = true;
        }
    }

    function onAnimationState(value: AnimationState): void {
        animation.value = value;

        if (value === 'ended' || value === 'failed') {
            animationWanted.value = false;
        }

        // An animation that has ended (or stopped holding the slide) lets a slide whose time is over move on.
        maybeAdvance();
    }

    /** The Lottie's own toggle ("ছবি চালু"), or another animation on the page taking over. */
    function setAnimation(play: boolean): void {
        animationWanted.value = play && isLottie.value;
        maybeAdvance();
    }

    function hideCaptions(): void {
        captionsHidden.value = true;
    }

    function showCaptions(): void {
        captionsHidden.value = false;
    }

    const unsubscribe = [
        // A scene freezes itself while the page is hidden and goes on when it is back.
        environment.onHidden(() => {
            if (!isScene.value) {
                pause();
            }
        }),
        environment.onReducedMotionChange((reduce) => {
            // Narration and the timer go on; a playing Lottie goes still and waits (rule 10).
            if (reduce && animationWanted.value) {
                animationWanted.value = false;
                maybeAdvance();
            }
        }),
    ];

    function dispose(): void {
        stopTimers();
        unsubscribe.splice(0).forEach((stop) => {
            stop();
        });
    }

    if (getCurrentScope()) {
        onScopeDispose(dispose);
    }

    return {
        mode,
        index,
        ended,
        autoRunning,
        userPaused,
        narration,
        animation,
        animationWanted,
        holdRemaining,
        captionsHidden,
        notice,
        lookAhead,
        preloadNextNarration,
        scenePause,
        isScene,
        slide,
        total,
        state,
        hasNarration,
        start,
        reset,
        pause,
        play,
        togglePlay,
        next,
        previous,
        setMode,
        attachNarration,
        onNarrationPlaying,
        onNarrationEnded,
        onNarrationError,
        onNarrationTime,
        onAnimationState,
        setAnimation,
        hideCaptions,
        showCaptions,
        dispose,
    };
}

export type SlidePlayback = ReturnType<typeof useSlidePlayback>;
