import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import {
    ADVANCE_GAP_MS,
    narrationOf,
    type PlaybackEnvironment,
    useSlidePlayback,
} from '@/components/slides/useSlidePlayback';
import type { DeliveredSlide } from '@/api/library';
import { makeImageSlide } from '@/test-utils/library';

import { sceneSlide } from '../scene/__tests__/sceneFixtures';

function setup(slides: DeliveredSlide[] = [sceneSlide()]) {
    let onHide: () => void = () => undefined;
    const environment: PlaybackEnvironment = {
        saveData: () => false,
        reducedMotion: () => false,
        onReducedMotionChange: () => () => undefined,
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

    return { playback, narration, onEnded, onModeChange, hide: () => onHide() };
}

describe('useSlidePlayback with an interactive scene deck (O-16)', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('starts at once in manual mode, with no start card and no mode choice reported', () => {
        const { playback, onModeChange } = setup();

        playback.reset(null);

        expect(playback.isScene.value).toBe(true);
        expect(playback.state.value).not.toBe('choosing');
        expect(playback.mode.value).toBe('manual');
        expect(playback.index.value).toBe(0);
        expect(onModeChange).not.toHaveBeenCalled();
    });

    it('plays manual even when the run chose autoplay, and does not report it', () => {
        const { playback, onModeChange } = setup();

        playback.reset('autoplay');

        expect(playback.mode.value).toBe('manual');
        expect(playback.autoRunning.value).toBe(false);
        expect(onModeChange).not.toHaveBeenCalled();
    });

    it('never advances by a timer or a narration', () => {
        const { playback, narration, onEnded } = setup();
        playback.reset('autoplay');

        vi.advanceTimersByTime(10 * 60_000 + ADVANCE_GAP_MS);

        expect(playback.index.value).toBe(0);
        expect(playback.ended.value).toBe(false);
        expect(onEnded).not.toHaveBeenCalled();
        expect(narration.play).not.toHaveBeenCalled();
        expect(playback.holdRemaining.value).toBe(0);
        expect(playback.lookAhead.value).toBeNull();
    });

    it('ignores the autoplay switch', () => {
        const { playback, onModeChange } = setup();
        playback.reset(null);

        playback.setMode('autoplay');
        vi.advanceTimersByTime(60_000);

        expect(playback.mode.value).toBe('manual');
        expect(playback.autoRunning.value).toBe(false);
        expect(playback.ended.value).toBe(false);
        expect(onModeChange).not.toHaveBeenCalled();
    });

    it('leaves the scene on next(), as at the last slide of a normal deck', () => {
        const { playback, onEnded } = setup();
        playback.reset(null);

        expect(playback.next()).toBe('end');

        expect(playback.ended.value).toBe(true);
        expect(playback.state.value).toBe('ended');
        expect(onEnded).toHaveBeenCalledTimes(1);
    });

    it('replays the scene from the end card', () => {
        const { playback } = setup();
        playback.reset(null);
        playback.next();

        expect(playback.play()).toBe('replay');

        expect(playback.ended.value).toBe(false);
        expect(playback.index.value).toBe(0);
        expect(playback.mode.value).toBe('manual');
    });

    it('asks the scene to stop its animations on pause(), without a notice or a held state', () => {
        const { playback } = setup();
        playback.reset(null);
        expect(playback.scenePause.value).toBe(0);

        playback.pause();
        playback.pause();

        expect(playback.scenePause.value).toBe(2);
        expect(playback.notice.value).toBeNull();
        expect(playback.userPaused.value).toBe(false);
    });

    it('leaves a hidden page to the scene: no pause request, no notice', () => {
        const { playback, hide } = setup();
        playback.reset(null);

        hide();

        expect(playback.scenePause.value).toBe(0);
        expect(playback.notice.value).toBeNull();
    });

    it('has no narration', () => {
        expect(narrationOf(sceneSlide())).toBe(false);
        const { playback } = setup();
        playback.reset(null);

        expect(playback.hasNarration.value).toBe(false);
    });

    it('keeps the start card and the choice for a deck that is not a scene', () => {
        const { playback, onModeChange } = setup([makeImageSlide(1), makeImageSlide(2)]);

        playback.reset(null);
        expect(playback.isScene.value).toBe(false);
        expect(playback.state.value).toBe('choosing');

        playback.start('autoplay');
        expect(playback.mode.value).toBe('autoplay');
        expect(onModeChange).toHaveBeenCalledWith('autoplay');
        playback.pause();
        expect(playback.scenePause.value).toBe(0);
        expect(playback.notice.value).toBe('paused');
    });
});
