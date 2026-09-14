import { onBeforeUnmount, type Ref, watch } from 'vue';

/**
 * Reference-counted body scroll lock using the design's `.no-scroll` class,
 * so closing one overlay never unlocks scrolling another overlay still needs.
 */
let activeLocks = 0;

export function lockScroll(): () => void {
    activeLocks += 1;
    document.body.classList.add('no-scroll');

    let released = false;

    return () => {
        if (released) {
            return;
        }

        released = true;
        activeLocks = Math.max(0, activeLocks - 1);

        if (activeLocks === 0) {
            document.body.classList.remove('no-scroll');
        }
    };
}

export function useScrollLock(active: Ref<boolean>): void {
    let release: (() => void) | null = null;

    watch(
        active,
        (locked) => {
            if (locked && release === null) {
                release = lockScroll();
            } else if (!locked && release !== null) {
                release();
                release = null;
            }
        },
        { immediate: true },
    );

    onBeforeUnmount(() => {
        release?.();
        release = null;
    });
}
