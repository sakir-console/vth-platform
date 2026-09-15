import type { Directive } from 'vue';

const observers = new WeakMap<HTMLElement, ResizeObserver>();

/** Whether the table is wider than its wrapper, so part of it is only reachable by scrolling sideways. */
function update(element: HTMLElement): void {
    const overflowing = element.scrollWidth > element.clientWidth + 1;
    const label = element.querySelector('caption')?.textContent?.trim() ?? '';

    if (overflowing && label !== '') {
        element.setAttribute('tabindex', '0');
        element.setAttribute('role', 'region');
        element.setAttribute('aria-label', label);

        return;
    }

    element.removeAttribute('tabindex');
    element.removeAttribute('role');
    element.removeAttribute('aria-label');
}

/**
 * Makes an overflowing table wrapper a focusable region named by the table's
 * caption, so keyboard users can scroll it with the arrow keys. A wrapper
 * that fits adds no extra tab stop.
 */
export const vScrollRegion: Directive<HTMLElement> = {
    mounted(element) {
        update(element);

        if (typeof ResizeObserver === 'undefined') {
            return;
        }

        const observer = new ResizeObserver(() => update(element));
        observer.observe(element);

        if (element.firstElementChild !== null) {
            observer.observe(element.firstElementChild);
        }

        observers.set(element, observer);
    },
    updated(element) {
        update(element);
    },
    unmounted(element) {
        observers.get(element)?.disconnect();
        observers.delete(element);
    },
};
