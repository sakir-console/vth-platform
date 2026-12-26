import { afterEach, describe, expect, it, vi } from 'vitest';

import {
    isNarrowPortrait,
    lockLandscape,
    NARROW_PORTRAIT_MAX_WIDTH,
    onViewportChange,
    unlockOrientation,
} from '../viewport';

const original = { width: window.innerWidth, height: window.innerHeight };

function resizeTo(width: number, height: number): void {
    Object.defineProperty(window, 'innerWidth', { configurable: true, value: width });
    Object.defineProperty(window, 'innerHeight', { configurable: true, value: height });
}

function setOrientation(value: unknown): void {
    Object.defineProperty(screen, 'orientation', { configurable: true, value });
}

describe('viewport', () => {
    afterEach(() => {
        resizeTo(original.width, original.height);
        Reflect.deleteProperty(screen, 'orientation');
    });

    describe('isNarrowPortrait', () => {
        it('is true for a phone held upright', () => {
            resizeTo(360, 640);
            expect(isNarrowPortrait()).toBe(true);

            resizeTo(NARROW_PORTRAIT_MAX_WIDTH, 700);
            expect(isNarrowPortrait()).toBe(true);
        });

        it('is false for a phone on its side, a tablet and a computer', () => {
            for (const [width, height] of [
                [640, 360],
                [812, 375],
                [768, 1024],
                [1280, 720],
                [360, 360],
            ]) {
                resizeTo(width!, height!);

                expect(isNarrowPortrait(), `${width} x ${height}`).toBe(false);
            }
        });
    });

    it('tells a listener when the window is resized or turned, until it is told to stop', () => {
        const listener = vi.fn();
        const stop = onViewportChange(listener);

        window.dispatchEvent(new Event('resize'));
        window.dispatchEvent(new Event('orientationchange'));
        expect(listener).toHaveBeenCalledTimes(2);

        stop();
        window.dispatchEvent(new Event('resize'));
        window.dispatchEvent(new Event('orientationchange'));
        expect(listener).toHaveBeenCalledTimes(2);
    });

    describe('lockLandscape', () => {
        it('asks the browser to hold the screen sideways, and says it did', async () => {
            const lock = vi.fn().mockResolvedValue(undefined);
            setOrientation({ lock });

            await expect(lockLandscape()).resolves.toBe(true);
            expect(lock).toHaveBeenCalledWith('landscape');
        });

        it('says no, and throws nothing, when the browser refuses', async () => {
            setOrientation({ lock: vi.fn().mockRejectedValue(new DOMException('not now', 'NotSupportedError')) });
            await expect(lockLandscape()).resolves.toBe(false);

            setOrientation({
                lock: () => {
                    throw new Error('boom');
                },
            });
            await expect(lockLandscape()).resolves.toBe(false);
        });

        it('says no when the browser has no orientation lock at all', async () => {
            await expect(lockLandscape()).resolves.toBe(false);

            setOrientation({});
            await expect(lockLandscape()).resolves.toBe(false);
        });
    });

    describe('unlockOrientation', () => {
        it('lets the screen turn again', () => {
            const unlock = vi.fn();
            setOrientation({ unlock });

            unlockOrientation();

            expect(unlock).toHaveBeenCalledTimes(1);
        });

        it('throws nothing without a lock, or when the browser throws', () => {
            expect(() => unlockOrientation()).not.toThrow();

            setOrientation({
                unlock: () => {
                    throw new Error('boom');
                },
            });
            expect(() => unlockOrientation()).not.toThrow();
        });
    });
});
