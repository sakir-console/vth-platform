import { type AppLocale, DEFAULT_LOCALE } from '@/i18n';

import type { HelpGuide, HelpRole, LoadedHelpGuide } from './types';

/** A lazy guide module, as import.meta.glob returns it. */
export type HelpGuideModules = Record<string, () => Promise<HelpGuide>>;

/**
 * Every guide file, NOT eager: each one becomes its own chunk, fetched only
 * when its page is opened, so the guide text stays out of the main bundle.
 */
const GUIDES: HelpGuideModules = import.meta.glob<HelpGuide>('../i18n/help/*/*.json', { import: 'default' });

export class HelpGuideMissingError extends Error {
    readonly role: HelpRole;

    constructor(role: HelpRole) {
        super(`No help guide for "${role}".`);
        this.name = 'HelpGuideMissingError';
        this.role = role;
    }
}

function guidePath(role: HelpRole, locale: AppLocale): string {
    return `../i18n/help/${locale}/${role}.json`;
}

function looksLikeGuide(value: unknown): value is HelpGuide {
    const guide = value as Partial<HelpGuide> | null;

    return (
        typeof guide === 'object' &&
        guide !== null &&
        typeof guide.title === 'string' &&
        typeof guide.intro === 'string' &&
        Array.isArray(guide.sections)
    );
}

/**
 * A loader over the given guide modules (keys as in GUIDES). Falls back to
 * the Bangla guide when the requested language has none; the result's
 * `lang` says which language the text is in.
 */
export function createHelpGuideLoader(modules: HelpGuideModules) {
    return async function load(role: HelpRole, locale: AppLocale): Promise<LoadedHelpGuide> {
        const own = modules[guidePath(role, locale)];
        const lang: AppLocale = own === undefined ? DEFAULT_LOCALE : locale;
        const loader = own ?? modules[guidePath(role, DEFAULT_LOCALE)];

        if (loader === undefined) {
            throw new HelpGuideMissingError(role);
        }

        const guide = await loader();

        if (!looksLikeGuide(guide)) {
            throw new HelpGuideMissingError(role);
        }

        return { title: guide.title, intro: guide.intro, sections: guide.sections, lang };
    };
}

/** The guide for a role in the given language (Bangla when that language has none). */
export const loadHelpGuide: (role: HelpRole, locale: AppLocale) => Promise<LoadedHelpGuide> =
    createHelpGuideLoader(GUIDES);
