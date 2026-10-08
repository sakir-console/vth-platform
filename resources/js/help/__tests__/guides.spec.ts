import { describe, expect, it } from 'vitest';

import { SUPPORTED_LOCALES } from '@/i18n';

import { helpShotManifest } from '../shots';
import { HELP_ID_PATTERN, HELP_ROLES } from '../types';
import { helpGuideOutline, helpGuideProblems, helpGuideSectionIds, helpGuideShotIds } from '../validate';

/**
 * Content validation for the user guide: every guide file in
 * resources/js/i18n/help/<lang>/<role>.json, the screenshot manifest
 * resources/js/help/shots.json and the screenshot files in
 * public/help-shots/<lang>/. Both languages of a guide have the same
 * sections and screenshots in the same places; only the words differ.
 */
const GUIDES = import.meta.glob<unknown>('../../i18n/help/*/*.json', { eager: true, import: 'default' });

/** Only the file names are read; the screenshots are never imported. */
const SHOT_FILES = new Set(
    Object.keys(import.meta.glob('../../../../public/help-shots/*/*.webp')).map((path) =>
        path.replace('../../../../public', ''),
    ),
);

const SHOTS = helpShotManifest();

function guideOf(locale: string, role: string): unknown {
    return GUIDES[`../../i18n/help/${locale}/${role}.json`];
}

describe('help guide files', () => {
    it('are exactly one per role and language', () => {
        const expected = SUPPORTED_LOCALES.flatMap((locale) =>
            HELP_ROLES.map((role) => `../../i18n/help/${locale}/${role}.json`),
        );

        expect(Object.keys(GUIDES).sort()).toEqual(expected.sort());
    });
});

describe.each(HELP_ROLES)('the %s guide', (role) => {
    it.each(SUPPORTED_LOCALES)('follows the guide schema in %s', (locale) => {
        const guide = guideOf(locale, role);

        expect(guide, `resources/js/i18n/help/${locale}/${role}.json is missing`).toBeDefined();
        expect(helpGuideProblems(guide)).toEqual([]);
    });

    it('has the same sections in the same order in Bangla and English', () => {
        expect(helpGuideSectionIds(guideOf('en', role))).toEqual(helpGuideSectionIds(guideOf('bn', role)));
    });

    it('shows the same screenshots in the same order in Bangla and English', () => {
        expect(helpGuideShotIds(guideOf('en', role))).toEqual(helpGuideShotIds(guideOf('bn', role)));
    });

    it('has the same structure in Bangla and English: only the words differ', () => {
        expect(helpGuideOutline(guideOf('en', role))).toEqual(helpGuideOutline(guideOf('bn', role)));
    });

    it.each(SUPPORTED_LOCALES)('has every screenshot it shows in the %s manifest', (locale) => {
        const listed = SHOTS[locale] ?? {};
        const missing = helpGuideShotIds(guideOf(locale, role)).filter((id) => !Object.hasOwn(listed, id));

        expect(missing).toEqual([]);
    });
});

/** Guides whose readers mostly use a phone: guardians, students, and everyone's first guide. */
const PHONE_GUIDES = ['start', 'guardian', 'student'] as const;

describe.each(PHONE_GUIDES)('the %s guide on a phone', (role) => {
    it.each(SUPPORTED_LOCALES)('has a phone capture of every screenshot in %s', (locale) => {
        const withoutPhone = helpGuideShotIds(guideOf(locale, role)).filter(
            (id) => SHOTS[locale]?.[id]?.phone === undefined,
        );

        expect(withoutPhone).toEqual([]);
    });
});

describe('the screenshot manifest', () => {
    it('has both languages', () => {
        expect(Object.keys(SHOTS).sort()).toEqual([...SUPPORTED_LOCALES].sort());
    });

    it.each(SUPPORTED_LOCALES)('lists %s screenshots with kebab-case ids and whole-pixel sizes', (locale) => {
        const size = (value: unknown) => Number.isInteger(value) && (value as number) > 0;
        const invalid = Object.entries(SHOTS[locale] ?? {})
            .filter(
                ([id, entry]) =>
                    !HELP_ID_PATTERN.test(id) ||
                    !size(entry.w) ||
                    !size(entry.h) ||
                    (entry.phone !== undefined && (!size(entry.phone.w) || !size(entry.phone.h))) ||
                    Object.keys(entry).some((key) => !['w', 'h', 'phone'].includes(key)),
            )
            .map(([id]) => id);

        expect(invalid).toEqual([]);
    });

    it.each(SUPPORTED_LOCALES)('has a file for every %s screenshot it lists', (locale) => {
        const missing = Object.entries(SHOTS[locale] ?? {}).flatMap(([id, entry]) => [
            ...(SHOT_FILES.has(`/help-shots/${locale}/${id}.webp`) ? [] : [`${id}.webp`]),
            ...(entry.phone === undefined || SHOT_FILES.has(`/help-shots/${locale}/${id}.phone.webp`)
                ? []
                : [`${id}.phone.webp`]),
        ]);

        expect(missing).toEqual([]);
    });
});
