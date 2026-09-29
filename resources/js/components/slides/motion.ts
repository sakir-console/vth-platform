/**
 * `prefers-reduced-motion`, read now and followed while a slide is shown
 * (§10.8 rule 10): subscribers hear every change until they unsubscribe.
 */
function query(): MediaQueryList | null {
    return typeof window !== 'undefined' && typeof window.matchMedia === 'function'
        ? window.matchMedia('(prefers-reduced-motion: reduce)')
        : null;
}

export function reducedMotionNow(): boolean {
    return query()?.matches ?? false;
}

export function onReducedMotionChange(listener: (reduce: boolean) => void): () => void {
    const list = query();

    if (list === null) {
        return () => undefined;
    }

    const handler = (event: MediaQueryListEvent) => listener(event.matches);
    list.addEventListener('change', handler);

    return () => list.removeEventListener('change', handler);
}
