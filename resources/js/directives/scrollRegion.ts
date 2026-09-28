import type { Directive } from 'vue';

interface Watchers {
    observer: ResizeObserver | null;
    onScroll: () => void;
}

const watchers = new WeakMap<HTMLElement, Watchers>();

/**
 * Which ends of an overflowing wrapper hide part of the table: `data-more-end`
 * while columns lie beyond the inline end (the row actions of most tables),
 * `data-more-start` once the table is scrolled away from its start. The panel
 * CSS draws an edge shadow for each, so a phone user sees that the table
 * continues sideways.
 */
function markEdges(element: HTMLElement, overflowing: boolean): void {
    const hidden = element.scrollWidth - element.clientWidth;
    // scrollLeft is negative in right-to-left layouts; its size is the distance from the start.
    const scrolled = Math.abs(element.scrollLeft);

    element.toggleAttribute('data-more-start', overflowing && scrolled > 1);
    element.toggleAttribute('data-more-end', overflowing && scrolled < hidden - 1);
}

/** Whether the table is wider than its wrapper, so part of it is only reachable by scrolling sideways. */
function update(element: HTMLElement): void {
    const overflowing = element.scrollWidth > element.clientWidth + 1;
    const label = element.querySelector('caption')?.textContent?.trim() ?? '';

    markEdges(element, overflowing);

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
 * that fits adds no extra tab stop. While part of the table is out of view,
 * the wrapper marks that edge (see markEdges) for the scroll shadow.
 */
export const vScrollRegion: Directive<HTMLElement> = {
    mounted(element) {
        const onScroll = () => markEdges(element, element.scrollWidth > element.clientWidth + 1);
        element.addEventListener('scroll', onScroll, { passive: true });
        update(element);

        let observer: ResizeObserver | null = null;

        if (typeof ResizeObserver !== 'undefined') {
            observer = new ResizeObserver(() => update(element));
            observer.observe(element);

            if (element.firstElementChild !== null) {
                observer.observe(element.firstElementChild);
            }
        }

        watchers.set(element, { observer, onScroll });
    },
    updated(element) {
        update(element);
    },
    unmounted(element) {
        const watcher = watchers.get(element);

        if (watcher !== undefined) {
            watcher.observer?.disconnect();
            element.removeEventListener('scroll', watcher.onScroll);
            watchers.delete(element);
        }
    },
};
