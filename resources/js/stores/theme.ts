import { defineStore } from 'pinia';
import { ref } from 'vue';

/**
 * Light/dark theme, matching the approved design:
 * - the Blade shell applies the stored or system theme before first paint;
 * - toggling suppresses transitions for one frame so every token re-resolves;
 * - the choice persists under the same `vth-theme` key as the static site.
 */
export type Theme = 'light' | 'dark';

export const THEME_STORAGE_KEY = 'vth-theme';

const THEME_COLORS: Record<Theme, string> = { light: '#0b0714', dark: '#08050f' };

function isTheme(value: unknown): value is Theme {
    return value === 'light' || value === 'dark';
}

function initialTheme(): Theme {
    const applied = document.documentElement.dataset.theme;

    if (isTheme(applied)) {
        return applied;
    }

    try {
        const stored = window.localStorage.getItem(THEME_STORAGE_KEY);

        if (isTheme(stored)) {
            return stored;
        }
    } catch {
        // Storage blocked: fall through to the system preference.
    }

    return window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

export const useThemeStore = defineStore('theme', () => {
    const theme = ref<Theme>(initialTheme());
    let restoreTimer: number | undefined;

    function apply(next: Theme): void {
        const root = document.documentElement;

        root.classList.add('theme-switching');
        root.dataset.theme = next;
        void root.offsetWidth; // force a synchronous restyle

        // setTimeout rather than requestAnimationFrame: rAF does not run in a
        // hidden tab, which would leave transitions disabled.
        window.clearTimeout(restoreTimer);
        restoreTimer = window.setTimeout(() => root.classList.remove('theme-switching'), 60);

        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', THEME_COLORS[next]);
    }

    function setTheme(next: Theme): void {
        theme.value = next;
        apply(next);

        try {
            window.localStorage.setItem(THEME_STORAGE_KEY, next);
        } catch {
            // Private browsing or blocked storage: the choice lasts for this visit.
        }
    }

    function toggle(): void {
        setTheme(theme.value === 'dark' ? 'light' : 'dark');
    }

    return { theme, setTheme, toggle };
});
