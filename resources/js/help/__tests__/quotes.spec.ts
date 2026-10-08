import { describe, expect, it } from 'vitest';

import { SUPPORTED_LOCALES } from '@/i18n';

import { HELP_ROLES } from '../types';

/**
 * The guides quote buttons, page names and messages exactly as the screen
 * shows them, in “ ” quotes. Every quote must still be on screen: it is
 * part of some interface string of the same language
 * (resources/js/i18n/locales/<lang>/*.json), with “…” standing for an
 * omitted end, “(…)” for an explanation, and an interface placeholder such
 * as {position} for any value. A locale change that renames a label makes
 * this fail, so the guide is updated with it.
 */
const GUIDES = import.meta.glob<unknown>('../../i18n/help/*/*.json', { eager: true, import: 'default' });
const LOCALES = import.meta.glob<unknown>('../../i18n/locales/*/*.json', { eager: true, import: 'default' });

/** Quotes that are not interface text: a guide's own section name, or a worked example of a value. */
const NOT_INTERFACE: Record<string, readonly string[]> = {
    bn: ['আগের ধাপে ফেরা'],
    en: [],
};

interface Block {
    type: string;
    text?: string;
    items?: string[];
    alt?: string;
    caption?: string;
    head?: string[];
    rows?: string[][];
}

interface Guide {
    title: string;
    intro: string;
    sections: { title: string; blocks: Block[] }[];
}

function interfaceStrings(locale: string): string[] {
    const found: string[] = [];
    const walk = (value: unknown): void => {
        if (typeof value === 'string') {
            // vue-i18n plural forms are separated by " | ".
            found.push(...value.split(' | '));
        } else if (typeof value === 'object' && value !== null) {
            Object.values(value).forEach(walk);
        }
    };

    for (const [path, messages] of Object.entries(LOCALES)) {
        if (path.startsWith(`../../i18n/locales/${locale}/`)) {
            walk(messages);
        }
    }

    // A literal in vue-i18n syntax ({'@'}) is shown as the character itself.
    return found.map((text) => text.replace(/\{'([^']*)'\}/g, '$1'));
}

const escape = (text: string) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

/**
 * A string with placeholders matches a quote of the whole string, or of its
 * start up to any of its placeholders; each placeholder stands for any text.
 */
function placeholderPatterns(strings: string[]): RegExp[] {
    return strings
        .filter((text) => /\{[^}]*\}/.test(text))
        .flatMap((text) => {
            const parts = text.split(/(\{[^}]*\})/);
            const variants = parts
                .map((part, index) => (/^\{[^}]*\}$/.test(part) ? parts.slice(0, index + 1) : null))
                .filter((variant): variant is string[] => variant !== null);

            return (
                [parts, ...variants]
                    // A variant that is (almost) only placeholders would match any quote.
                    .filter(
                        (variant) =>
                            variant
                                .filter((part) => !/^\{[^}]*\}$/.test(part))
                                .join('')
                                .trim().length >= 2,
                    )
                    .map(
                        (variant) =>
                            new RegExp(
                                `^${variant.map((part) => (/^\{[^}]*\}$/.test(part) ? '.+?' : escape(part))).join('')}$`,
                                's',
                            ),
                    )
            );
        });
}

function guideTexts(guide: Guide): string[] {
    return [
        guide.title,
        guide.intro,
        ...guide.sections.flatMap((section) => [
            section.title,
            ...section.blocks.flatMap((block) => [
                ...(block.text === undefined ? [] : [block.text]),
                ...(block.items ?? []),
                ...(block.alt === undefined ? [] : [block.alt]),
                ...(block.caption === undefined ? [] : [block.caption]),
                ...(block.head ?? []),
                ...(block.rows ?? []).flat(),
            ]),
        ]),
    ];
}

/** The outermost “…” quotes of a text (a quote may hold another, as a button that names a label). */
export function quotesOf(text: string): string[] {
    const quotes: string[] = [];
    let depth = 0;
    let start = 0;

    for (const [index, character] of [...text].entries()) {
        if (character === '“') {
            if (depth === 0) {
                start = index + 1;
            }

            depth += 1;
        } else if (character === '”' && depth > 0) {
            depth -= 1;

            if (depth === 0) {
                quotes.push([...text].slice(start, index).join(''));
            }
        }
    }

    return quotes;
}

/** The parts of a quote that must be on screen: without “…”, “(…)” and a leading dash. */
function quotedParts(quote: string): string[] {
    return quote
        .split(/…|\([^)]*\)/)
        .map((part) => part.trim().replace(/^[—–-]\s*/, ''))
        .filter((part) => part.replace(/[“”]/g, '').length > 1);
}

describe('quotes in the help guides', () => {
    it.each(SUPPORTED_LOCALES.flatMap((locale) => HELP_ROLES.map((role) => [locale, role] as const)))(
        'are interface text in %s: the %s guide',
        (locale, role) => {
            const guide = GUIDES[`../../i18n/help/${locale}/${role}.json`] as Guide;
            const strings = interfaceStrings(locale);
            const patterns = placeholderPatterns(strings);
            const allowed = NOT_INTERFACE[locale] ?? [];
            const missing = new Set<string>();

            for (const text of guideTexts(guide)) {
                for (const quote of quotesOf(text)) {
                    if (allowed.includes(quote)) {
                        continue;
                    }

                    for (const part of quotedParts(quote)) {
                        // An inner quote is a label inside the label (“Lessons with the most “I don’t get it””)
                        // or a quoted label inside a sentence; either form counts.
                        const forms = [part, part.replace(/[“”]/g, '')];
                        const shown = forms.some(
                            (form) =>
                                strings.some((value) => value.includes(form)) ||
                                patterns.some((pattern) => pattern.test(form)),
                        );

                        if (!shown) {
                            missing.add(quote);
                        }
                    }
                }
            }

            expect([...missing]).toEqual([]);
        },
    );

    it('finds the outermost quotes of a text', () => {
        expect(quotesOf('Press “Save”, then “Publish “Draft””.')).toEqual(['Save', 'Publish “Draft”']);
    });
});
