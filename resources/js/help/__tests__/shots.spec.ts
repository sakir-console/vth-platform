import { describe, expect, it } from 'vitest';

import { HELP_SHOTS_BASE, helpShot, helpShotManifest } from '../shots';
import type { HelpShotManifest } from '../types';

const MANIFEST: HelpShotManifest = {
    bn: {
        'guardian-panel': { w: 1280, h: 760, phone: { w: 390, h: 844 } },
        'staff-login': { w: 1280, h: 700 },
        'broken-size': { w: 0, h: 700 },
    },
    en: {
        'staff-login': { w: 1280, h: 702 },
    },
};

describe('helpShot', () => {
    it('gives the desktop file and its size, and the phone file when there is one', () => {
        expect(helpShot('bn', 'guardian-panel', MANIFEST)).toEqual({
            src: '/help-shots/bn/guardian-panel.webp',
            width: 1280,
            height: 760,
            phone: { src: '/help-shots/bn/guardian-panel.phone.webp', width: 390, height: 844 },
        });
        expect(helpShot('bn', 'staff-login', MANIFEST)?.phone).toBeNull();
    });

    it('looks the screenshot up in the language asked for', () => {
        expect(helpShot('en', 'staff-login', MANIFEST)).toMatchObject({
            src: '/help-shots/en/staff-login.webp',
            height: 702,
        });
        expect(helpShot('en', 'guardian-panel', MANIFEST)).toBeNull();
    });

    it('has nothing for an id the manifest does not list, or lists without a size', () => {
        expect(helpShot('bn', 'no-such-shot', MANIFEST)).toBeNull();
        expect(helpShot('bn', 'broken-size', MANIFEST)).toBeNull();
        expect(helpShot('bn', 'constructor', MANIFEST)).toBeNull();
        expect(helpShot('bn', 'toString', {})).toBeNull();
    });

    it('never builds a path from an id that is not kebab-case', () => {
        const manifest = { bn: { '../secret': { w: 1, h: 1 } } } as unknown as HelpShotManifest;

        expect(helpShot('bn', '../secret', manifest)).toBeNull();
    });

    it('serves the files from public/help-shots', () => {
        expect(HELP_SHOTS_BASE).toBe('/help-shots');
    });

    it('reads the application manifest (resources/js/help/shots.json) with both languages', () => {
        const manifest = helpShotManifest();

        expect(Object.keys(manifest).sort()).toEqual(['bn', 'en']);
    });
});
