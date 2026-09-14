interface FocusWhenReadyOptions {
    /** Milliseconds to wait before the first attempt; 0 attempts synchronously. */
    delay?: number;
    /** Stop retrying after this many milliseconds. */
    timeout?: number;
}

/**
 * Focuses the resolved element as soon as the browser allows it.
 *
 * Elements inside a panel revealed through a CSS `visibility` transition
 * cannot receive focus until the transition's first frame, which may arrive
 * later than any fixed delay on a busy device. Failed attempts are retried on
 * each animation frame until focus lands, the timeout passes, or the user
 * moves focus somewhere else. Returns a function that cancels pending attempts.
 */
export function focusWhenReady(
    resolve: () => HTMLElement | null | undefined,
    { delay = 0, timeout = 1000 }: FocusWhenReadyOptions = {},
): () => void {
    let timer: number | undefined;
    let frame: number | undefined;
    let deadline = 0;
    let startedFrom: Element | null = null;

    function attempt(): void {
        frame = undefined;
        const target = resolve();
        const current = document.activeElement;

        if (!target || (current !== startedFrom && current !== document.body && current !== null)) {
            return;
        }

        target.focus();

        if (document.activeElement !== target && performance.now() < deadline) {
            frame = window.requestAnimationFrame(attempt);
        }
    }

    function start(): void {
        timer = undefined;
        deadline = performance.now() + timeout;
        startedFrom = document.activeElement;
        attempt();
    }

    if (delay > 0) {
        timer = window.setTimeout(start, delay);
    } else {
        start();
    }

    return () => {
        window.clearTimeout(timer);

        if (frame !== undefined) {
            window.cancelAnimationFrame(frame);
        }
    };
}
