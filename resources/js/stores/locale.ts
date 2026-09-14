import { defineStore } from 'pinia';
import { ref } from 'vue';

import { type AppLocale, DEFAULT_LOCALE, isSupportedLocale, SUPPORTED_LOCALES } from '@/i18n';

/**
 * The display language is a non-sensitive preference, so it may live in
 * localStorage until accounts store it server-side (Phase 1C).
 */
export const LOCALE_STORAGE_KEY = 'vth-locale';

function readStoredLocale(): AppLocale | null {
    try {
        const stored = window.localStorage.getItem(LOCALE_STORAGE_KEY);

        return isSupportedLocale(stored) ? stored : null;
    } catch {
        return null;
    }
}

function storeLocale(locale: AppLocale): void {
    try {
        window.localStorage.setItem(LOCALE_STORAGE_KEY, locale);
    } catch {
        // Private browsing or blocked storage: the choice lasts for this visit.
    }
}

export const useLocaleStore = defineStore('locale', () => {
    const locale = ref<AppLocale>(readStoredLocale() ?? DEFAULT_LOCALE);

    function setLocale(next: string): boolean {
        if (!isSupportedLocale(next)) {
            return false;
        }

        locale.value = next;
        storeLocale(next);

        return true;
    }

    return { locale, supported: SUPPORTED_LOCALES, setLocale };
});
