import type { AppLocale } from '@/i18n';

/**
 * The in-app user guide (owner request 2026-10-08): one guide per role and
 * language in resources/js/i18n/help/<lang>/<role>.json, loaded lazily by
 * content.ts. All text is plain text and is rendered as text, never as HTML.
 */
export const HELP_ROLES = [
    'start',
    'guardian',
    'student',
    'instructor',
    'institute-admin',
    'content',
    'global-admin',
] as const;

export type HelpRole = (typeof HELP_ROLES)[number];

/** Section and screenshot ids: lower-case ASCII words joined by hyphens. */
export const HELP_ID_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

export function isHelpRole(value: unknown): value is HelpRole {
    return typeof value === 'string' && (HELP_ROLES as readonly string[]).includes(value);
}

/** The role's key in the help.json namespace (vue-i18n keys stay camelCase). */
export function helpRoleKey(role: HelpRole): string {
    return role.replace(/-([a-z])/g, (_, letter: string) => letter.toUpperCase());
}

export interface HelpParagraphBlock {
    type: 'p';
    text: string;
}

export interface HelpStepsBlock {
    type: 'steps';
    items: string[];
}

export interface HelpBulletsBlock {
    type: 'bullets';
    items: string[];
}

export interface HelpNoteBlock {
    type: 'note';
    text: string;
}

export interface HelpShotBlock {
    type: 'shot';
    /** A screenshot id from resources/js/help/shots.json. */
    id: string;
    /** What the screenshot shows, for screen readers. */
    alt: string;
    caption: string;
}

export interface HelpTableBlock {
    type: 'table';
    head: string[];
    rows: string[][];
}

export type HelpBlock =
    HelpParagraphBlock | HelpStepsBlock | HelpBulletsBlock | HelpNoteBlock | HelpShotBlock | HelpTableBlock;

export type HelpBlockType = HelpBlock['type'];

export interface HelpSection {
    /** Kebab-case ASCII, unique in the guide and identical in every language. */
    id: string;
    title: string;
    blocks: HelpBlock[];
}

export interface HelpGuide {
    title: string;
    intro: string;
    sections: HelpSection[];
}

/** A guide as served: `lang` is the language of its text (Bangla when the requested one is missing). */
export interface LoadedHelpGuide extends HelpGuide {
    lang: AppLocale;
}

export interface HelpShotSize {
    w: number;
    h: number;
}

export interface HelpShotEntry extends HelpShotSize {
    /** The optional phone capture, shown at narrow widths. */
    phone?: HelpShotSize;
}

/** resources/js/help/shots.json, written by the screenshot capture. */
export type HelpShotManifest = Record<AppLocale, Record<string, HelpShotEntry>>;
