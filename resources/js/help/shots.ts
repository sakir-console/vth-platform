import type { AppLocale } from '@/i18n';

import manifest from './shots.json';
import { HELP_ID_PATTERN, type HelpShotManifest } from './types';

/**
 * Where the capture writes the screenshots: public/help-shots/<lang>/<id>.webp (and <id>.phone.webp). Never under
 * public/help: a real public/help folder is served by the web server (php artisan serve, Apache's !-d, nginx's
 * $uri/) instead of the /help route, so a direct visit to /help would fail.
 */
export const HELP_SHOTS_BASE = '/help-shots';

/** The capture rewrites shots.json, so its literal type is not relied on. */
const SHOTS = manifest as unknown as Partial<HelpShotManifest>;

export interface HelpShotImage {
    src: string;
    width: number;
    height: number;
}

export interface HelpShot extends HelpShotImage {
    /** The phone capture, shown at narrow widths, when there is one. */
    phone: HelpShotImage | null;
}

/** The manifest the screenshots are looked up in. */
export function helpShotManifest(): Partial<HelpShotManifest> {
    return SHOTS;
}

/**
 * The screenshot files for an id in one language, or null when the manifest
 * has no such screenshot (the page then shows nothing in its place).
 */
export function helpShot(locale: AppLocale, id: string, shots: Partial<HelpShotManifest> = SHOTS): HelpShot | null {
    const entry = Object.hasOwn(shots[locale] ?? {}, id) ? shots[locale]?.[id] : undefined;

    if (entry === undefined || !HELP_ID_PATTERN.test(id) || !(entry.w > 0 && entry.h > 0)) {
        return null;
    }

    const base = `${HELP_SHOTS_BASE}/${locale}/${id}`;
    const phone = entry.phone !== undefined && entry.phone.w > 0 && entry.phone.h > 0 ? entry.phone : null;

    return {
        src: `${base}.webp`,
        width: entry.w,
        height: entry.h,
        phone: phone === null ? null : { src: `${base}.phone.webp`, width: phone.w, height: phone.h },
    };
}
