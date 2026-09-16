import { createI18n } from 'vue-i18n';

import bnAcademics from './locales/bn/academics.json';
import bnAdmin from './locales/bn/admin.json';
import bnApplications from './locales/bn/applications.json';
import bnAuth from './locales/bn/auth.json';
import bnCommon from './locales/bn/common.json';
import bnFeatures from './locales/bn/features.json';
import bnGuardians from './locales/bn/guardians.json';
import bnHome from './locales/bn/home.json';
import bnInstitute from './locales/bn/institute.json';
import bnInstructors from './locales/bn/instructors.json';
import bnMeta from './locales/bn/meta.json';
import bnPanel from './locales/bn/panel.json';
import enAcademics from './locales/en/academics.json';
import enAdmin from './locales/en/admin.json';
import enApplications from './locales/en/applications.json';
import enAuth from './locales/en/auth.json';
import enCommon from './locales/en/common.json';
import enFeatures from './locales/en/features.json';
import enGuardians from './locales/en/guardians.json';
import enHome from './locales/en/home.json';
import enInstitute from './locales/en/institute.json';
import enInstructors from './locales/en/instructors.json';
import enMeta from './locales/en/meta.json';
import enPanel from './locales/en/panel.json';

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

const bn = {
    ...bnCommon,
    ...bnHome,
    ...bnAuth,
    ...bnMeta,
    ...bnPanel,
    ...bnApplications,
    ...bnAdmin,
    ...bnInstitute,
    ...bnInstructors,
    ...bnGuardians,
    ...bnFeatures,
    ...bnAcademics,
};
const en = {
    ...enCommon,
    ...enHome,
    ...enAuth,
    ...enMeta,
    ...enPanel,
    ...enApplications,
    ...enAdmin,
    ...enInstitute,
    ...enInstructors,
    ...enGuardians,
    ...enFeatures,
    ...enAcademics,
};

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
