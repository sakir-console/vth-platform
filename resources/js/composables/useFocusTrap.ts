import { nextTick, onBeforeUnmount, type Ref, watch } from 'vue';

import { focusWhenReady } from '@/utils/focus';

const FOCUSABLE = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(',');

export function focusableWithin(container: HTMLElement): HTMLElement[] {
    return Array.from(container.querySelectorAll<HTMLElement>(FOCUSABLE)).filter((element) => {
        if (element.closest('[inert]') || element.getAttribute('aria-hidden') === 'true') {
            return false;
        }

        // Skip hidden elements where the browser can tell us (not in jsdom).
        return typeof element.checkVisibility === 'function' ? element.checkVisibility() : true;
    });
}

interface FocusTrapOptions {
    /** Element to focus when the trap activates; defaults to the first focusable element. */
    initialFocus?: () => HTMLElement | null | undefined;
    /**
     * Delay before moving focus in (the approved search panel waits 60 ms).
     * Focus is retried on each frame until a visibility transition allows it.
     */
    initialFocusDelay?: number;
}

/**
 * While `active` is true, keeps Tab and Shift+Tab inside `container`, moves
 * focus into it, and restores focus to the previously focused element when
 * the trap deactivates.
 */
export function useFocusTrap(container: Ref<HTMLElement | null>, active: Ref<boolean>, options: FocusTrapOptions = {}) {
    let previouslyFocused: HTMLElement | null = null;
    let cancelInitialFocus: (() => void) | undefined;

    function initialTarget(): HTMLElement | null | undefined {
        return options.initialFocus?.() ?? (container.value ? focusableWithin(container.value)[0] : undefined);
    }

    function onKeydown(event: KeyboardEvent): void {
        if (event.key !== 'Tab' || container.value === null) {
            return;
        }

        const items = focusableWithin(container.value);
        const first = items[0];
        const last = items[items.length - 1];

        if (first === undefined || last === undefined) {
            event.preventDefault();

            return;
        }

        const current = document.activeElement;
        const outside = !container.value.contains(current);

        if (event.shiftKey && (current === first || outside)) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (current === last || outside)) {
            event.preventDefault();
            first.focus();
        }
    }

    watch(active, async (isActive) => {
        if (isActive) {
            previouslyFocused = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            document.addEventListener('keydown', onKeydown);
            await nextTick();

            cancelInitialFocus?.();
            cancelInitialFocus = focusWhenReady(initialTarget, { delay: options.initialFocusDelay ?? 0 });

            return;
        }

        cancelInitialFocus?.();
        document.removeEventListener('keydown', onKeydown);

        if (previouslyFocused !== null && previouslyFocused.isConnected) {
            previouslyFocused.focus();
        }

        previouslyFocused = null;
    });

    onBeforeUnmount(() => {
        cancelInitialFocus?.();
        document.removeEventListener('keydown', onKeydown);
    });
}
