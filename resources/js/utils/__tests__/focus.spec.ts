import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { focusWhenReady } from '@/utils/focus';

describe('focusWhenReady', () => {
    let trigger: HTMLButtonElement;
    let target: HTMLInputElement;

    beforeEach(() => {
        vi.useFakeTimers();
        trigger = document.createElement('button');
        target = document.createElement('input');
        document.body.append(trigger, target);
        trigger.focus();
    });

    afterEach(() => {
        document.body.replaceChildren();
        vi.restoreAllMocks();
        vi.useRealTimers();
    });

    /** Simulates an element that refuses focus until it has become visible. */
    function refuseFocus(times: number): void {
        const focus = HTMLElement.prototype.focus;
        let refusals = times;

        vi.spyOn(target, 'focus').mockImplementation(function (this: HTMLElement) {
            if (refusals > 0) {
                refusals -= 1;

                return;
            }

            focus.call(this);
        });
    }

    it('focuses synchronously when no delay is given', () => {
        focusWhenReady(() => target);

        expect(document.activeElement).toBe(target);
    });

    it('waits for the delay before the first attempt', () => {
        focusWhenReady(() => target, { delay: 60 });

        vi.advanceTimersByTime(59);
        expect(document.activeElement).toBe(trigger);

        vi.advanceTimersByTime(1);
        expect(document.activeElement).toBe(target);
    });

    it('retries on animation frames until the element accepts focus', () => {
        refuseFocus(2);

        focusWhenReady(() => target);
        expect(document.activeElement).toBe(trigger);

        vi.advanceTimersToNextFrame();
        expect(document.activeElement).toBe(trigger);

        vi.advanceTimersToNextFrame();
        expect(document.activeElement).toBe(target);
    });

    it('stops retrying once the user moves focus elsewhere', () => {
        refuseFocus(1);
        const other = document.createElement('button');
        document.body.append(other);

        focusWhenReady(() => target);
        other.focus();
        vi.advanceTimersToNextFrame();

        expect(document.activeElement).toBe(other);
    });

    it('can be cancelled', () => {
        const cancel = focusWhenReady(() => target, { delay: 60 });

        cancel();
        vi.advanceTimersByTime(100);

        expect(document.activeElement).toBe(trigger);
    });
});
