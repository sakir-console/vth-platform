/**
 * The phone's posture, for the interactive slide (O-16). A 16:9 slide is small on a phone held upright, so the
 * player says so in words and, in full screen, asks the browser to hold the screen sideways. Nothing here blocks the
 * lesson: every call may fail or be missing, and the child can always go on.
 */

/** A phone: this narrow, and taller than wide. */
export const NARROW_PORTRAIT_MAX_WIDTH = 640;

export function isNarrowPortrait(): boolean {
    return (
        typeof window !== 'undefined' &&
        window.innerWidth <= NARROW_PORTRAIT_MAX_WIDTH &&
        window.innerHeight > window.innerWidth
    );
}

/** Calls `listener` when the window is resized or turned; returns the way to stop listening. */
export function onViewportChange(listener: () => void): () => void {
    window.addEventListener('resize', listener);
    window.addEventListener('orientationchange', listener);

    return () => {
        window.removeEventListener('resize', listener);
        window.removeEventListener('orientationchange', listener);
    };
}

interface OrientationApi {
    lock?: (orientation: 'landscape') => Promise<void>;
    unlock?: () => void;
}

function orientation(): OrientationApi | undefined {
    return typeof screen === 'undefined' ? undefined : (screen.orientation as OrientationApi | undefined);
}

/** Asks the browser to hold the screen sideways (only allowed in full screen). Any refusal is ignored. */
export async function lockLandscape(): Promise<boolean> {
    try {
        const api = orientation();

        if (typeof api?.lock !== 'function') {
            return false;
        }

        await api.lock('landscape');

        return true;
    } catch {
        return false;
    }
}

/** Lets the screen turn freely again. Any failure is ignored. */
export function unlockOrientation(): void {
    try {
        orientation()?.unlock?.();
    } catch {
        // Nothing was locked, or the browser does not lock at all.
    }
}
