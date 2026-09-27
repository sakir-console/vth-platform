import { describe, expect, it } from 'vitest';

import { applyLocale, createAppI18n, DEFAULT_LOCALE, LOCALE_TAGS, messages, SUPPORTED_LOCALES } from '..';

/** Every namespace file, as the application registers them (D-144). */
const FILES = import.meta.glob<Record<string, unknown>>('../locales/*/*.json', { eager: true, import: 'default' });

function filesOf(locale: string): [string, Record<string, unknown>][] {
    return Object.entries(FILES)
        .filter(([path]) => path.startsWith(`../locales/${locale}/`))
        .map(([path, tree]): [string, Record<string, unknown>] => [path.split('/').pop() ?? path, tree])
        .sort(([a], [b]) => a.localeCompare(b));
}

function keySegments(tree: object): string[] {
    return Object.entries(tree).flatMap(([key, value]) =>
        typeof value === 'object' && value !== null ? [key, ...keySegments(value as object)] : [key],
    );
}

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
        expect(i18n.global.t('home.header.login')).toBe('Log in');
    });

    it('has messages and locale tags for every supported locale', () => {
        expect(Object.keys(messages).sort()).toEqual([...SUPPORTED_LOCALES].sort());
        expect(LOCALE_TAGS.bn.intl).toBe('bn-BD');
        expect(LOCALE_TAGS.en.openGraph).toBe('en_GB');
    });

    it('has no English keys that are missing from the Bangla source', () => {
        const banglaKeys = new Set(flatten(messages.bn));

        expect(flatten(messages.en).filter((key) => !banglaKeys.has(key))).toEqual([]);
    });

    it('translates every public-site string into English (drafts pending review)', () => {
        const englishKeys = new Set(flatten(messages.en));

        expect(flatten(messages.bn).filter((key) => !englishKeys.has(key))).toEqual([]);
    });

    it('keeps placeholders identical between Bangla and English', () => {
        const placeholders = (value: unknown) =>
            typeof value === 'string' ? [...value.matchAll(/\{(\w+)\}/g)].map((match) => match[1]).sort() : [];
        const lookup = (tree: object, path: string) =>
            path.split('.').reduce<unknown>((node, key) => (node as Record<string, unknown> | undefined)?.[key], tree);

        const mismatched = flatten(messages.bn).filter(
            (key) =>
                JSON.stringify(placeholders(lookup(messages.bn, key))) !==
                JSON.stringify(placeholders(lookup(messages.en, key))),
        );

        expect(mismatched).toEqual([]);
    });

    it('falls back to Bangla when an English translation is missing', () => {
        const i18n = createAppI18n('en');
        i18n.global.mergeLocaleMessage('bn', { review: { pending: 'শীঘ্রই চালু হচ্ছে' } });

        expect(i18n.global.t('review.pending')).toBe('শীঘ্রই চালু হচ্ছে');
    });

    it('uses the approved newsletter wording', () => {
        expect(createAppI18n('bn').global.t('home.footer.newsletter.comingSoon')).toBe('শীঘ্রই চালু হচ্ছে');
        expect(createAppI18n('en').global.t('home.footer.newsletter.comingSoon')).toBe('Coming soon');
    });

    it('applies the locale to vue-i18n and <html lang>', () => {
        const i18n = createAppI18n();

        applyLocale(i18n, 'en');

        expect(i18n.global.locale.value).toBe('en');
        expect(document.documentElement.lang).toBe('en');
    });

    describe.each(SUPPORTED_LOCALES)('namespace files (%s)', (locale) => {
        it('give every file its own top-level keys, so the merge never overwrites a namespace', () => {
            const keys = filesOf(locale).flatMap(([, tree]) => Object.keys(tree));

            expect(filesOf(locale).length).toBeGreaterThan(0);
            expect(new Set(keys).size).toBe(keys.length);
            expect(Object.keys(messages[locale])).toEqual(expect.arrayContaining(keys));
        });

        it('name each namespace after its file, except common.json', () => {
            const misnamed = filesOf(locale)
                .filter(([file]) => file !== 'common.json')
                .filter(
                    ([file, tree]) =>
                        JSON.stringify(Object.keys(tree)) !== JSON.stringify([file.replace(/\.json$/, '')]),
                )
                .map(([file]) => file);

            expect(misnamed).toEqual([]);
        });

        it('never use a dot inside a key', () => {
            const dotted = filesOf(locale).flatMap(([, tree]) => keySegments(tree).filter((key) => key.includes('.')));

            expect(dotted).toEqual([]);
        });
    });

    it('has the same namespace files in Bangla and English', () => {
        expect(filesOf('en').map(([file]) => file)).toEqual(filesOf('bn').map(([file]) => file));
    });
});
