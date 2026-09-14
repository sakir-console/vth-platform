import type { Directive } from 'vue';

import { prefersReducedMotion } from '@/composables/useReducedMotion';

/**
 * Scroll reveal from the approved design. The element carries the static
 * `reveal` class in its template; this directive adds `is-in` once it enters
 * the viewport (immediately under reduced motion) and disconnects its
 * observer on unmount. The optional value is the stagger delay in ms.
 *
 * `is-in` is re-applied after component updates, because Vue re-patches the
 * class attribute of elements with dynamic classes.
 */
const observers = new WeakMap<HTMLElement, IntersectionObserver>();
const revealed = new WeakSet<HTMLElement>();

function reveal(element: HTMLElement): void {
    revealed.add(element);
    element.classList.add('is-in');
}

export const vReveal: Directive<HTMLElement, number | undefined> = {
    mounted(element, binding) {
        if (binding.value !== undefined) {
            element.style.setProperty('--reveal-delay', `${binding.value}ms`);
        }

        if (prefersReducedMotion() || !('IntersectionObserver' in window)) {
            reveal(element);

            return;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    reveal(element);
                    observer.disconnect();
                    observers.delete(element);
                }
            },
            { threshold: 0.12, rootMargin: '0px 0px -8% 0px' },
        );

        observer.observe(element);
        observers.set(element, observer);
    },

    updated(element) {
        if (revealed.has(element)) {
            element.classList.add('is-in');
        }
    },

    unmounted(element) {
        observers.get(element)?.disconnect();
        observers.delete(element);
    },
};
