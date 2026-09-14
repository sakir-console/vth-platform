import { createI18n } from 'vue-i18n';

import bn from './locales/bn.json';
import en from './locales/en.json';

/**
 * Bangla is the source language: every key must exist in bn.json.
 * Other locales may temporarily miss keys; those fall back to Bangla.
 */
export const SUPPORTED_LOCALES = ['bn', 'en'] as const;

export type AppLocale = (typeof SUPPORTED_LOCALES)[number];

export const DEFAULT_LOCALE: AppLocale = 'bn';

export type MessageSchema = typeof bn;

export const messages: Record<AppLocale, Partial<MessageSchema>> = { bn, en };

export function isSupportedLocale(value: unknown): value is AppLocale {
    return typeof value === 'string' && (SUPPORTED_LOCALES as readonly string[]).includes(value);
}

export function createAppI18n(locale: AppLocale = DEFAULT_LOCALE) {
    return createI18n({
        legacy: false,
        locale,
        fallbackLocale: DEFAULT_LOCALE,
        messages,
        // Falling back to Bangla is expected while English is reviewed.
        fallbackWarn: false,
        missingWarn: import.meta.env.DEV,
    });
}

export type AppI18n = ReturnType<typeof createAppI18n>;

/**
 * Apply a locale to vue-i18n and to <html lang>, so screen readers and
 * browsers pronounce and hyphenate the page correctly.
 */
export function applyLocale(i18n: AppI18n, locale: AppLocale, target: Document = document): void {
    i18n.global.locale.value = locale;
    target.documentElement.lang = locale;
}
