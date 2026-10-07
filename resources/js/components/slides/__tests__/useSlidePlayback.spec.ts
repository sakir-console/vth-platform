import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';

import type { DeliveredSlide } from '@/api/library';
import {
    ADVANCE_GAP_MS,
    LOTTIE_LOAD_WAIT_MS,
    type PlaybackEnvironment,
    useSlidePlayback,
} from '@/components/slides/useSlidePlayback';
import { makeImageSlide, makeLottieSlide, makeNarrationMedia } from '@/test-utils/library';

function narrated(index: number, hold_ms: number): DeliveredSlide {
    return makeImageSlide(index, {
        hold_ms,
        narration: makeNarrationMedia(index),
        transcript: `স্লাইড ${index} এর কথা`,
    });
}

function silent(index: number, hold_ms: number): DeliveredSlide {
    return makeImageSlide(index, { hold_ms });
}

function setup(slides: DeliveredSlide[], options: { saveData?: boolean; reduced?: boolean } = {}) {
    let reduced = options.reduced ?? false;
    let onReduce: (reduce: boolean) => void = () => undefined;
    let onHide: () => void = () => undefined;
    const environment: PlaybackEnvironment = {
        saveData: () => options.saveData ?? false,
        reducedMotion: () => reduced,
        onReducedMotionChange: (listener) => {
            onReduce = listener;

            return () => undefined;
        },
        onHidden: (listener) => {
            onHide = listener;

            return () => undefined;
        },
    };
    const narration = { play: vi.fn(), pause: vi.fn(), rewind: vi.fn() };
    const onEnded = vi.fn();
    const onModeChange = vi.fn();
    const playback = useSlidePlayback({
        slides: () => slides,
        environment,
        narration,
        onEnded,
        onModeChange,
        timers: {
            setTimeout: (callback, ms) => setTimeout(callback, ms),
            clearTimeout: (handle) => clearTimeout(handle as ReturnType<typeof setTimeout>),
            now: () => Date.now(),
        },
    });

    return {
        playback,
        narration,
        onEnded,
        onModeChange,
        reduce(value: boolean) {
            reduced = value;
            onReduce(value);
        },
        hide: () => onHide(),
        /** The browser reports the narration as playing. */
        playing: () => playback.onNarrationPlaying(),
    };
}

const advance = (ms: number) => vi.advanceTimersByTime(ms);

describe('useSlidePlayback', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('waits on the start card, then starts slide 1 in the chosen mode (rule 1)', () => {
        const { playback, narration, onModeChange } = setup([narrated(1, 3000), silent(2, 3000)]);

        expect(playback.state.value).toBe('choosing');
        advance(60_000);
        expect(narration.play).not.toHaveBeenCalled();

        playback.start('autoplay');

        expect(playback.mode.value).toBe('autoplay');
        expect(playback.index.value).toBe(0);
        expect(playback.state.value).toBe('playing');
        expect(narration.play).toHaveBeenCalledTimes(1);
        expect(onModeChange).toHaveBeenCalledWith('autoplay');
    });

    it('advances only when the hold has elapsed and the narration has ended, then after 800 ms (rule 2)', () => {
        const { playback, playing } = setup([narrated(1, 3000), silent(2, 3000)]);
        playback.start('autoplay');
        playing();

        advance(3000);
        expect(playback.index.value).toBe(0);
        expect(playback.narration.value).toBe('playing');

        advance(2000);
        playback.onNarrationEnded();
        advance(ADVANCE_GAP_MS - 1);
        expect(playback.index.value).toBe(0);
        advance(1);
        expect(playback.index.value).toBe(1);
    });

    it('waits for the hold when the narration ends first', () => {
        const { playback, playing } = setup([narrated(1, 3000), silent(2, 3000)]);
        playback.start('autoplay');
        playing();

        advance(1000);
        playback.onNarrationEnded();
        advance(2000 + ADVANCE_GAP_MS - 1);
        expect(playback.index.value).toBe(0);
        advance(1);
        expect(playback.index.value).toBe(1);
    });

    it('holds a slide with hold 0 until its narration ends', () => {
        const { playback, playing } = setup([narrated(1, 0), silent(2, 3000)]);
        playback.start('autoplay');
        playing();

        advance(30_000);
        expect(playback.index.value).toBe(0);
        expect(playback.state.value).toBe('playing');

        playback.onNarrationEnded();
        advance(ADVANCE_GAP_MS);
        expect(playback.index.value).toBe(1);
    });

    it('holds a slide without narration for its hold time', () => {
        const { playback } = setup([silent(1, 4000), silent(2, 3000)]);
        playback.start('autoplay');

        advance(4000 + ADVANCE_GAP_MS - 1);
        expect(playback.index.value).toBe(0);
        advance(1);
        expect(playback.index.value).toBe(1);
    });

    it('stops at the end card, reports the end once and never goes further', () => {
        const { playback, onEnded } = setup([silent(1, 3000), silent(2, 3000)]);
        playback.start('autoplay');

        advance(2 * (3000 + ADVANCE_GAP_MS));

        expect(playback.ended.value).toBe(true);
        expect(playback.state.value).toBe('ended');
        expect(playback.notice.value).toBe('ended');
        expect(playback.autoRunning.value).toBe(false);
        expect(onEnded).toHaveBeenCalledTimes(1);

        advance(60_000);
        expect(onEnded).toHaveBeenCalledTimes(1);
        expect(playback.next()).toBeNull();
    });

    it('pauses narration, animation and timer together and keeps the remaining time (rule 3)', () => {
        const { playback, narration, playing } = setup([narrated(1, 3000), silent(2, 3000)]);
        playback.start('autoplay');
        playing();
        playback.onNarrationEnded();

        advance(1000);
        playback.pause();

        expect(playback.state.value).toBe('paused');
        expect(playback.userPaused.value).toBe(true);
        advance(60_000);
        expect(playback.index.value).toBe(0);

        playback.play();
        expect(narration.play).toHaveBeenCalledTimes(1); // an ended narration is not played again in autoplay
        advance(2000 - 1);
        expect(playback.index.value).toBe(0);
        advance(1 + ADVANCE_GAP_MS);
        expect(playback.index.value).toBe(1);
    });

    it('pauses a playing narration and resumes it with Play', () => {
        const { playback, narration, playing } = setup([narrated(1, 3000), silent(2, 3000)]);
        playback.start('autoplay');
        playing();

        playback.togglePlay();
        expect(narration.pause).toHaveBeenCalledTimes(1);
        expect(playback.narration.value).toBe('paused');
        expect(playback.notice.value).toBe('paused');

        playback.togglePlay();
        expect(narration.play).toHaveBeenCalledTimes(2);
        expect(narration.rewind).toHaveBeenCalledTimes(1); // only on entering the slide
        playing();
        expect(playback.state.value).toBe('playing');
    });

    it('replays from slide 1 in the current mode when Play is pressed on the end card', () => {
        const { playback } = setup([silent(1, 3000), silent(2, 3000)]);
        playback.start('autoplay');
        advance(2 * (3000 + ADVANCE_GAP_MS));

        expect(playback.play()).toBe('replay');
        expect(playback.ended.value).toBe(false);
        expect(playback.index.value).toBe(0);
        expect(playback.state.value).toBe('playing');
        expect(playback.mode.value).toBe('autoplay');
    });

    it('keeps mode and playing with Previous and Next (rule 4)', () => {
        const { playback, narration } = setup([silent(1, 3000), narrated(2, 3000), silent(3, 3000)]);
        playback.start('autoplay');

        expect(playback.previous()).toBeNull();
        expect(playback.next()).toBe('slide');
        expect(playback.index.value).toBe(1);
        expect(playback.state.value).toBe('playing');
        expect(narration.play).toHaveBeenCalledTimes(1);

        playback.pause();
        expect(playback.previous()).toBe('slide');
        expect(playback.state.value).toBe('paused');
        expect(playback.next()).toBe('slide');
        expect(playback.state.value).toBe('paused');
        expect(narration.play).toHaveBeenCalledTimes(1);

        expect(playback.next()).toBe('slide');
        expect(playback.next()).toBe('end');
        expect(playback.ended.value).toBe(true);
        expect(playback.notice.value).toBeNull(); // a Next onto the end card moves focus instead of announcing
        expect(playback.previous()).toBe('slide');
        expect(playback.index.value).toBe(2);
    });

    it('never advances by itself in manual mode; narration plays only on Play (rule 5)', () => {
        const { playback, narration, playing } = setup([narrated(1, 3000), silent(2, 3000)]);
        playback.start('manual');

        advance(60_000);
        expect(playback.index.value).toBe(0);
        expect(narration.play).not.toHaveBeenCalled();
        expect(playback.narration.value).toBe('idle');
        expect(playback.state.value).toBe('paused');

        playback.play();
        playing();
        expect(playback.state.value).toBe('playing');
        playback.onNarrationEnded();
        advance(60_000);
        expect(playback.index.value).toBe(0);
        expect(playback.state.value).toBe('paused');

        playback.play();
        expect(narration.rewind).toHaveBeenCalledTimes(1);
        expect(narration.play).toHaveBeenCalledTimes(2);
    });

    it('starts a Lottie by itself in manual mode and plays it once, or loops it until Pause', () => {
        const once = setup([makeLottieSlide(1), silent(2, 3000)]);
        once.playback.start('manual');

        expect(once.playback.animationWanted.value).toBe(true);
        expect(once.playback.state.value).toBe('playing');
        once.playback.onAnimationState('playing');
        expect(once.playback.state.value).toBe('playing');
        expect(once.playback.narration.value).toBe('idle');
        once.playback.onAnimationState('ended');
        expect(once.playback.animationWanted.value).toBe(false);
        expect(once.playback.state.value).toBe('paused');

        const looping = setup([makeLottieSlide(1, { loop: true })]);
        looping.playback.start('manual');
        looping.playback.onAnimationState('playing');
        advance(60_000);
        expect(looping.playback.state.value).toBe('playing');
        looping.playback.togglePlay();
        expect(looping.playback.animationWanted.value).toBe(false);
        looping.playback.onAnimationState('paused');
        expect(looping.playback.state.value).toBe('paused');

        looping.playback.togglePlay();
        expect(looping.playback.animationWanted.value).toBe(true);
    });

    it('keeps a Lottie still when the player is held paused and the child moves on', () => {
        const { playback } = setup([silent(1, 3000), makeLottieSlide(2)]);
        playback.start('manual');
        playback.pause();

        playback.next();
        expect(playback.animationWanted.value).toBe(false);
        playback.onAnimationState('still');
        expect(playback.state.value).toBe('paused');

        playback.play();
        expect(playback.animationWanted.value).toBe(true);
    });

    it('pauses on a narration failure, keeps the slide and never skips it (rule 6)', () => {
        const { playback } = setup([narrated(1, 3000), silent(2, 3000)]);
        playback.start('autoplay');

        playback.onNarrationError();

        expect(playback.narration.value).toBe('failed');
        expect(playback.notice.value).toBe('audioFailed');
        expect(playback.state.value).toBe('paused');
        advance(60_000);
        expect(playback.index.value).toBe(0);
    });

    it('keeps captions shown after the narration ends; only hiding them hides them', () => {
        const { playback, playing } = setup([narrated(1, 3000), narrated(2, 3000)]);
        playback.start('manual');
        playback.play();
        playing();
        playback.onNarrationEnded();

        expect(playback.captionsHidden.value).toBe(false);
        playback.hideCaptions();
        playback.next();
        expect(playback.captionsHidden.value).toBe(true);
        playback.showCaptions();
        expect(playback.captionsHidden.value).toBe(false);
    });

    it('pauses when the page is hidden and does not resume by itself (rule 7)', () => {
        const { playback, hide } = setup([silent(1, 3000), silent(2, 3000)]);
        playback.start('autoplay');

        hide();
        expect(playback.state.value).toBe('paused');
        advance(60_000);
        expect(playback.index.value).toBe(0);
        expect(playback.state.value).toBe('paused');
    });

    it('stops playback when asked from outside (rule 8)', () => {
        const { playback, narration, playing } = setup([narrated(1, 3000)]);
        playback.start('autoplay');
        playing();

        playback.pause();

        expect(narration.pause).toHaveBeenCalled();
        expect(playback.state.value).toBe('paused');
    });

    it('switches mode at any time and reports it (rule 9)', () => {
        const { playback, narration, onModeChange, playing } = setup([narrated(1, 3000), silent(2, 3000)]);
        playback.start('autoplay');
        playing();

        playback.setMode('manual');
        expect(onModeChange).toHaveBeenLastCalledWith('manual');
        expect(playback.lookAhead.value).toBeNull();
        expect(narration.pause).not.toHaveBeenCalled(); // a playing narration finishes
        playback.onNarrationEnded();
        advance(60_000);
        expect(playback.index.value).toBe(0);

        playback.setMode('autoplay');
        expect(onModeChange).toHaveBeenLastCalledWith('autoplay');
        expect(playback.state.value).toBe('playing');
        advance(3000 + ADVANCE_GAP_MS);
        expect(playback.index.value).toBe(1);
    });

    it('sends a playing Lottie to its still frame when reduced motion turns on, leaving narration and timer (rule 10)', () => {
        const { playback, reduce, narration, playing } = setup([
            makeLottieSlide(1, { narration: makeNarrationMedia(1), transcript: 'গোনা', hold_ms: 4000 }),
            silent(2, 3000),
        ]);
        playback.start('autoplay');
        playing();
        playback.onAnimationState('playing');
        expect(playback.animationWanted.value).toBe(true);

        reduce(true);

        expect(playback.animationWanted.value).toBe(false);
        expect(narration.pause).not.toHaveBeenCalled();
        playback.onAnimationState('still');
        expect(playback.state.value).toBe('playing');
        playback.onNarrationEnded();
        advance(4000 + ADVANCE_GAP_MS);
        expect(playback.index.value).toBe(1);

        reduce(false);
        expect(playback.animationWanted.value).toBe(false);
    });

    it('waits in autoplay for a non-looping animation whose file arrived late, so it is never cut off', () => {
        const { playback } = setup([makeLottieSlide(1, { hold_ms: 5000 }), silent(2, 3000)]);
        playback.start('autoplay');
        expect(playback.animationWanted.value).toBe(true);
        expect(playback.state.value).toBe('playing');

        // The file arrives 4.5 s late: the 2 s animation plays from 4.5 s to 6.5 s, past the slide's 5 s.
        advance(4500);
        playback.onAnimationState('playing');
        advance(500 + ADVANCE_GAP_MS + 500);
        expect(playback.index.value).toBe(0);
        expect(playback.state.value).toBe('playing');

        playback.onAnimationState('ended');
        expect(playback.state.value).toBe('playing'); // the 800 ms gap
        advance(ADVANCE_GAP_MS - 1);
        expect(playback.index.value).toBe(0);
        advance(1);
        expect(playback.index.value).toBe(1);
    });

    it('waits in autoplay while the wanted animation is still loading past the hold, within 10 s, then for its end', () => {
        const { playback } = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)]);
        playback.start('autoplay');

        // The file arrives on the last millisecond of the wait: the animation then plays, however long it lasts.
        advance(4000 + LOTTIE_LOAD_WAIT_MS - 1);
        expect(playback.index.value).toBe(0);
        expect(playback.animation.value).toBe('loading');
        expect(playback.state.value).toBe('playing');

        playback.onAnimationState('still');
        playback.onAnimationState('playing');
        advance(60_000);
        expect(playback.index.value).toBe(0);
        expect(playback.state.value).toBe('playing');
        playback.onAnimationState('ended');
        advance(ADVANCE_GAP_MS - 1);
        expect(playback.index.value).toBe(0);
        advance(1);
        expect(playback.index.value).toBe(1);
    });

    it('stops waiting for a Lottie file that never arrives 10 s after the hold, then moves on 800 ms later', () => {
        const { playback } = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)]);
        playback.start('autoplay');
        expect(playback.animationWanted.value).toBe(true);

        advance(4000 + LOTTIE_LOAD_WAIT_MS - 1);
        expect(playback.index.value).toBe(0);
        expect(playback.animation.value).toBe('loading');
        expect(playback.state.value).toBe('playing');

        advance(1); // the wait is over: the 800 ms gap follows
        expect(playback.state.value).toBe('playing');
        advance(ADVANCE_GAP_MS - 1);
        expect(playback.index.value).toBe(0);
        advance(1);
        expect(playback.index.value).toBe(1);
        expect(playback.animation.value).toBeNull();
    });

    it('starts the 10 s wait for a missing Lottie file only once the hold is over, whatever runs during the hold', () => {
        const { playback } = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)]);
        playback.start('autoplay');

        // Pause, Play and the animation's own toggle all re-check the slide while the hold still runs.
        advance(1000);
        playback.pause();
        playback.play();
        playback.setAnimation(true);
        expect(playback.animation.value).toBe('loading');

        advance(3000 + LOTTIE_LOAD_WAIT_MS - 1);
        expect(playback.index.value).toBe(0);
        expect(playback.state.value).toBe('playing');
        advance(1 + ADVANCE_GAP_MS - 1);
        expect(playback.index.value).toBe(0);
        advance(1);
        expect(playback.index.value).toBe(1);
    });

    it('moves on when reduced motion turns on while the wanted Lottie file is still loading past the hold', () => {
        const { playback, reduce } = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)]);
        playback.start('autoplay');
        advance(5000);
        expect(playback.index.value).toBe(0);
        expect(playback.animation.value).toBe('loading');

        // A still picture does not hold the slide, so it need not wait for the file.
        reduce(true);
        expect(playback.animationWanted.value).toBe(false);
        advance(ADVANCE_GAP_MS - 1);
        expect(playback.index.value).toBe(0);
        advance(1);
        expect(playback.index.value).toBe(1);
    });

    it('waits afresh for the next Lottie file after giving up on one, and again on a replay', () => {
        const { playback, onEnded } = setup([
            makeLottieSlide(1, { hold_ms: 4000 }),
            makeLottieSlide(2, { hold_ms: 3000 }),
        ]);
        playback.start('autoplay');
        advance(4000 + LOTTIE_LOAD_WAIT_MS + ADVANCE_GAP_MS);
        expect(playback.index.value).toBe(1);
        expect(playback.animation.value).toBe('loading');
        expect(playback.animationWanted.value).toBe(true);

        // Slide 2's file never arrives either: its own hold, then a whole 10 s again.
        advance(3000 + LOTTIE_LOAD_WAIT_MS + ADVANCE_GAP_MS - 1);
        expect(playback.index.value).toBe(1);
        expect(playback.ended.value).toBe(false);
        advance(1);
        expect(playback.ended.value).toBe(true);
        expect(onEnded).toHaveBeenCalledTimes(1);

        // Replay from the end card: slide 1 waits its hold and a whole 10 s once more.
        expect(playback.play()).toBe('replay');
        expect(playback.index.value).toBe(0);
        advance(4000 + LOTTIE_LOAD_WAIT_MS + ADVANCE_GAP_MS - 1);
        expect(playback.index.value).toBe(0);
        advance(1);
        expect(playback.index.value).toBe(1);
    });

    it('keeps what is left of the wait for a Lottie file across Pause, and waits afresh after a mode change', () => {
        const paused = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)]);
        paused.playback.start('autoplay');
        advance(4000 + 6000); // 6 s into the wait
        paused.playback.pause();
        advance(60_000);
        expect(paused.playback.index.value).toBe(0);
        expect(paused.playback.state.value).toBe('paused');

        paused.playback.play();
        expect(paused.playback.animationWanted.value).toBe(true);
        advance(LOTTIE_LOAD_WAIT_MS - 6000 + ADVANCE_GAP_MS - 1);
        expect(paused.playback.index.value).toBe(0);
        advance(1);
        expect(paused.playback.index.value).toBe(1);

        const switched = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)]);
        switched.playback.start('autoplay');
        advance(4000 + 6000);
        switched.playback.setMode('manual');
        advance(60_000);
        expect(switched.playback.index.value).toBe(0);

        switched.playback.setMode('autoplay');
        advance(LOTTIE_LOAD_WAIT_MS + ADVANCE_GAP_MS - 1);
        expect(switched.playback.index.value).toBe(0);
        advance(1);
        expect(switched.playback.index.value).toBe(1);
    });

    it('clears the wait for a Lottie file when the deck ends or the player goes away', () => {
        const ended = setup([makeLottieSlide(1, { hold_ms: 4000 })]);
        ended.playback.start('autoplay');
        advance(4000 + 2000);
        expect(vi.getTimerCount()).toBe(1); // the wait for the file
        expect(ended.playback.next()).toBe('end');
        expect(vi.getTimerCount()).toBe(0);

        const disposed = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)]);
        disposed.playback.start('autoplay');
        advance(4000 + 2000);
        expect(vi.getTimerCount()).toBe(1);
        disposed.playback.dispose();
        expect(vi.getTimerCount()).toBe(0);
        advance(60_000);
        expect(disposed.playback.index.value).toBe(0);
    });

    it('still moves on after the hold when the animation ended first, failed, loops, is still or was paused by its toggle', () => {
        const ended = setup([makeLottieSlide(1, { hold_ms: 5000 }), silent(2, 3000)]);
        ended.playback.start('autoplay');
        ended.playback.onAnimationState('playing');
        advance(2000);
        ended.playback.onAnimationState('ended');
        advance(3000 + ADVANCE_GAP_MS - 1);
        expect(ended.playback.index.value).toBe(0);
        advance(1);
        expect(ended.playback.index.value).toBe(1);

        const failed = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)]);
        failed.playback.start('autoplay');
        failed.playback.onAnimationState('failed');
        advance(4000 + ADVANCE_GAP_MS);
        expect(failed.playback.index.value).toBe(1);

        const looping = setup([makeLottieSlide(1, { hold_ms: 4000, loop: true }), silent(2, 3000)]);
        looping.playback.start('autoplay');
        looping.playback.onAnimationState('playing');
        advance(4000 + ADVANCE_GAP_MS);
        expect(looping.playback.index.value).toBe(1);

        const still = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)], { reduced: true });
        still.playback.start('autoplay');
        expect(still.playback.animationWanted.value).toBe(false);
        still.playback.onAnimationState('still');
        advance(4000 + ADVANCE_GAP_MS);
        expect(still.playback.index.value).toBe(1);

        const toggled = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)]);
        toggled.playback.start('autoplay');
        toggled.playback.onAnimationState('playing');
        advance(4500);
        expect(toggled.playback.index.value).toBe(0);
        toggled.playback.setAnimation(false); // the picture's own "বিরতি": the animation alone pauses
        toggled.playback.onAnimationState('paused');
        advance(ADVANCE_GAP_MS);
        expect(toggled.playback.index.value).toBe(1);
    });

    it('moves on once reduced motion stills an animation that held its slide past the hold', () => {
        const { playback, reduce } = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)]);
        playback.start('autoplay');
        advance(3000);
        playback.onAnimationState('playing');
        advance(1000 + ADVANCE_GAP_MS);
        expect(playback.index.value).toBe(0);

        reduce(true);
        playback.onAnimationState('still');
        advance(ADVANCE_GAP_MS);
        expect(playback.index.value).toBe(1);
    });

    it('keeps a late animation paused by Pause and its slide with it, and waits for its end after Play', () => {
        const { playback } = setup([makeLottieSlide(1, { hold_ms: 4000 }), silent(2, 3000)]);
        playback.start('autoplay');
        advance(3500);
        playback.onAnimationState('playing');
        advance(1000); // the hold is over; the animation plays on

        playback.pause();
        expect(playback.animationWanted.value).toBe(false);
        playback.onAnimationState('paused');
        advance(60_000);
        expect(playback.index.value).toBe(0);
        expect(playback.state.value).toBe('paused');

        playback.play();
        expect(playback.animationWanted.value).toBe(true);
        playback.onAnimationState('playing');
        advance(ADVANCE_GAP_MS + 500);
        expect(playback.index.value).toBe(0);
        playback.onAnimationState('ended');
        advance(ADVANCE_GAP_MS);
        expect(playback.index.value).toBe(1);
    });

    it('never starts a Lottie by itself under reduced motion, but Play starts it', () => {
        const { playback } = setup([makeLottieSlide(1)], { reduced: true });
        playback.start('manual');

        expect(playback.animationWanted.value).toBe(false);
        playback.play();
        expect(playback.animationWanted.value).toBe(true);
    });

    describe('look-ahead (D-171, D-190)', () => {
        it('looks one slide ahead when autoplay enters a slide, never in manual mode or under Save-Data', () => {
            const auto = setup([silent(1, 3000), silent(2, 3000), silent(3, 3000)]);
            auto.playback.start('autoplay');
            expect(auto.playback.lookAhead.value).toBe(1);
            advance(3000 + ADVANCE_GAP_MS);
            expect(auto.playback.lookAhead.value).toBe(2);
            advance(3000 + ADVANCE_GAP_MS);
            expect(auto.playback.lookAhead.value).toBeNull(); // nothing after the last slide

            const manual = setup([silent(1, 3000), silent(2, 3000)]);
            manual.playback.start('manual');
            manual.playback.next();
            manual.playback.previous();
            expect(manual.playback.lookAhead.value).toBeNull();

            const saving = setup([silent(1, 3000), silent(2, 3000)], { saveData: true });
            saving.playback.start('autoplay');
            expect(saving.playback.lookAhead.value).toBeNull();
        });

        it('starts when autoplay is switched on mid-slide and when Play resumes after Pause', () => {
            const switched = setup([silent(1, 3000), silent(2, 3000)]);
            switched.playback.start('manual');
            expect(switched.playback.lookAhead.value).toBeNull();
            switched.playback.setMode('autoplay');
            expect(switched.playback.lookAhead.value).toBe(1);

            const resumed = setup([silent(1, 3000), silent(2, 3000), silent(3, 3000)]);
            resumed.playback.start('autoplay');
            resumed.playback.pause();
            resumed.playback.next();
            expect(resumed.playback.lookAhead.value).toBeNull();
            resumed.playback.play();
            expect(resumed.playback.lookAhead.value).toBe(2);
        });

        it('preloads the next narration only when the current one has 5 s or less left', () => {
            const { playback, playing } = setup([narrated(1, 3000), narrated(2, 3000)]);
            playback.start('autoplay');
            playing();

            playback.onNarrationTime(6000);
            expect(playback.preloadNextNarration.value).toBe(false);
            playback.onNarrationTime(5000);
            expect(playback.preloadNextNarration.value).toBe(true);
        });

        it('preloads the next narration 5 s before the hold ends when the current slide is silent', () => {
            const { playback } = setup([silent(1, 8000), narrated(2, 3000)]);
            playback.start('autoplay');

            advance(2999);
            expect(playback.preloadNextNarration.value).toBe(false);
            advance(1);
            expect(playback.preloadNextNarration.value).toBe(true);
        });
    });

    it('derives data-state: choosing, playing while anything runs, paused otherwise, ended', () => {
        const { playback } = setup([silent(1, 3000)]);
        expect(playback.state.value).toBe('choosing');

        playback.start('manual');
        expect(playback.state.value).toBe('paused');
        expect(playback.userPaused.value).toBe(false);

        playback.setMode('autoplay');
        expect(playback.state.value).toBe('playing');

        advance(3000);
        expect(playback.state.value).toBe('playing'); // the 800 ms gap still runs
        advance(ADVANCE_GAP_MS);
        expect(playback.state.value).toBe('ended');
    });

    it('starts a later deck at slide 1 in the chosen mode, playing at once in autoplay', () => {
        const slides = ref([silent(1, 3000), silent(2, 3000)]);
        const playback = useSlidePlayback({
            slides: () => slides.value,
            narration: { play: vi.fn(), pause: vi.fn(), rewind: vi.fn() },
            environment: {
                saveData: () => false,
                reducedMotion: () => false,
                onReducedMotionChange: () => () => undefined,
                onHidden: () => () => undefined,
            },
        });
        playback.start('autoplay');
        playback.next();
        playback.pause();

        slides.value = [silent(5, 3000), silent(6, 3000)];
        playback.reset('autoplay');

        expect(playback.index.value).toBe(0);
        expect(playback.state.value).toBe('playing');
        expect(playback.userPaused.value).toBe(false);

        playback.reset(null);
        expect(playback.state.value).toBe('choosing');
    });
});
