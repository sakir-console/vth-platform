import { createI18n, type LocaleMessageValue, type VueMessageType } from 'vue-i18n';

/**
 * Bangla is the source language: every key must exist in the bn files.
 * Other locales may temporarily miss keys; those fall back to Bangla.
 */
export const SUPPORTED_LOCALES = ['bn', 'en'] as const;

export type AppLocale = (typeof SUPPORTED_LOCALES)[number];

export const DEFAULT_LOCALE: AppLocale = 'bn';

/** Tags used for Intl number formatting and Open Graph metadata. */
export const LOCALE_TAGS: Record<AppLocale, { intl: string; openGraph: string }> = {
    bn: { intl: 'bn-BD', openGraph: 'bn_BD' },
    en: { intl: 'en-BD', openGraph: 'en_GB' },
};

type MessageTree = Record<string, LocaleMessageValue<VueMessageType>>;

/**
 * Every locales/<locale>/*.json file is a namespace, registered by glob so new
 * namespaces need no edit here (D-144). Files are merged in sorted filename
 * order; each owns distinct top-level keys (checked in messages.spec.ts), so
 * the shallow merge never overwrites one namespace with another.
 */
function merge(files: Record<string, MessageTree>): MessageTree {
    return Object.keys(files)
        .sort()
        .reduce<MessageTree>((tree, path) => ({ ...tree, ...files[path] }), {});
}

const bn = merge(import.meta.glob<MessageTree>('./locales/bn/*.json', { eager: true, import: 'default' }));
const en = merge(import.meta.glob<MessageTree>('./locales/en/*.json', { eager: true, import: 'default' }));

export type MessageSchema = MessageTree;

export const messages: Record<AppLocale, MessageSchema> = { bn, en };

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
