import { onBeforeUnmount, onMounted } from 'vue';

import { prefersReducedMotion } from './useReducedMotion';

/**
 * Focus a login step's first control after its entrance animation, as the
 * approved design does (220 ms, skipped under reduced motion).
 */
export function useStepFocus(target: () => HTMLElement | null | undefined, enabled = true): void {
    let timer: number | undefined;

    onMounted(() => {
        if (!enabled || prefersReducedMotion()) {
            return;
        }

        timer = window.setTimeout(() => target()?.focus(), 220);
    });

    onBeforeUnmount(() => {
        window.clearTimeout(timer);
    });
}
