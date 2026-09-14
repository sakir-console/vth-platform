import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { THEME_STORAGE_KEY, useThemeStore } from '../theme';

describe('theme store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        window.localStorage.clear();
        document.documentElement.dataset.theme = 'light';
        document.head.innerHTML = '<meta name="theme-color" content="#0b0714">';
        vi.useFakeTimers();
    });

    afterEach(() => {
        vi.useRealTimers();
    });

    it('starts from the theme the pre-paint script applied', () => {
        document.documentElement.dataset.theme = 'dark';

        expect(useThemeStore().theme).toBe('dark');
    });

    it('toggles, persists and updates the theme colour', () => {
        const store = useThemeStore();

        store.toggle();

        expect(store.theme).toBe('dark');
        expect(document.documentElement.dataset.theme).toBe('dark');
        expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('dark');
        expect(document.querySelector('meta[name="theme-color"]')?.getAttribute('content')).toBe('#08050f');

        store.toggle();
        expect(window.localStorage.getItem(THEME_STORAGE_KEY)).toBe('light');
    });

    it('suppresses transitions for one frame while switching', () => {
        useThemeStore().toggle();

        expect(document.documentElement.classList.contains('theme-switching')).toBe(true);
        vi.advanceTimersByTime(60);
        expect(document.documentElement.classList.contains('theme-switching')).toBe(false);
    });
});
