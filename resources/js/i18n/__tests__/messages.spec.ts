import { describe, expect, it } from 'vitest';

import { applyLocale, createAppI18n, DEFAULT_LOCALE, messages, SUPPORTED_LOCALES } from '..';
import bn from '../locales/bn.json';
import en from '../locales/en.json';

function flatten(tree: object, prefix = ''): string[] {
    return Object.entries(tree).flatMap(([key, value]) => {
        const path = prefix === '' ? key : `${prefix}.${key}`;

        return typeof value === 'object' && value !== null ? flatten(value as object, path) : [path];
    });
}

describe('i18n', () => {
    it('is Bangla-first', () => {
        const i18n = createAppI18n();

        expect(DEFAULT_LOCALE).toBe('bn');
        expect(SUPPORTED_LOCALES[0]).toBe('bn');
        expect(i18n.global.locale.value).toBe('bn');
        expect(i18n.global.fallbackLocale.value).toBe('bn');
        expect(i18n.global.t('app.fullName')).toBe('ভার্চুয়াল টিউটোরিয়াল হোম');
    });

    it('can switch to English', () => {
        const i18n = createAppI18n('en');

        expect(i18n.global.t('app.fullName')).toBe('Virtual Tutorial Home');
    });

    it('has a message file for every supported locale', () => {
        expect(Object.keys(messages).sort()).toEqual([...SUPPORTED_LOCALES].sort());
    });

    it('has no English keys that are missing from the Bangla source', () => {
        const banglaKeys = new Set(flatten(bn));

        expect(flatten(en).filter((key) => !banglaKeys.has(key))).toEqual([]);
    });

    it('translates every Phase 1A foundation string into English', () => {
        const englishKeys = new Set(flatten(en));

        expect(flatten(bn).filter((key) => !englishKeys.has(key))).toEqual([]);
    });

    it('falls back to Bangla when an English translation is missing', () => {
        const i18n = createAppI18n('en');
        i18n.global.mergeLocaleMessage('bn', { review: { pending: 'শীঘ্রই চালু হচ্ছে' } });

        expect(i18n.global.t('review.pending')).toBe('শীঘ্রই চালু হচ্ছে');
    });

    it('applies the locale to vue-i18n and <html lang>', () => {
        const i18n = createAppI18n();

        applyLocale(i18n, 'en');

        expect(i18n.global.locale.value).toBe('en');
        expect(document.documentElement.lang).toBe('en');
    });
});
