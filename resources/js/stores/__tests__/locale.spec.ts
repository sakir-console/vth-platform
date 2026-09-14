import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { LOCALE_STORAGE_KEY, useLocaleStore } from '../locale';

describe('locale store', () => {
    beforeEach(() => {
        window.localStorage.clear();
        setActivePinia(createPinia());
    });

    it('defaults to Bangla', () => {
        expect(useLocaleStore().locale).toBe('bn');
    });

    it('restores a previously chosen supported locale', () => {
        window.localStorage.setItem(LOCALE_STORAGE_KEY, 'en');

        expect(useLocaleStore().locale).toBe('en');
    });

    it('ignores an unsupported stored locale', () => {
        window.localStorage.setItem(LOCALE_STORAGE_KEY, 'fr');

        expect(useLocaleStore().locale).toBe('bn');
    });

    it('switches and remembers a supported locale', () => {
        const store = useLocaleStore();

        expect(store.setLocale('en')).toBe(true);
        expect(store.locale).toBe('en');
        expect(window.localStorage.getItem(LOCALE_STORAGE_KEY)).toBe('en');
    });

    it('rejects an unsupported locale', () => {
        const store = useLocaleStore();

        expect(store.setLocale('fr')).toBe(false);
        expect(store.locale).toBe('bn');
    });

    it('keeps working when storage is unavailable', () => {
        vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
            throw new DOMException('blocked', 'SecurityError');
        });
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new DOMException('blocked', 'SecurityError');
        });

        const store = useLocaleStore();

        expect(store.locale).toBe('bn');
        expect(store.setLocale('en')).toBe(true);
        expect(store.locale).toBe('en');
    });
});
