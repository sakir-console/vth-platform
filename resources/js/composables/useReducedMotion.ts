/**
 * Whether the user prefers reduced motion. Evaluated when called, like the
 * approved static scripts, which read it once on load.
 */
export function prefersReducedMotion(): boolean {
    return typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}
