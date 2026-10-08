import { describe, expect, it, vi } from 'vitest';

import { createHelpGuideLoader, HelpGuideMissingError, type HelpGuideModules, loadHelpGuide } from '../content';
import type { HelpGuide } from '../types';

const SOURCE = import.meta.glob<string>('../content.ts', { eager: true, query: '?raw', import: 'default' });

function guide(title: string): HelpGuide {
    return {
        title,
        intro: `${title} intro`,
        sections: [{ id: 'sign-in', title: 'Sign in', blocks: [{ type: 'p', text: 'Text.' }] }],
    };
}

function modules(entries: Record<string, HelpGuide | unknown>): HelpGuideModules {
    return Object.fromEntries(
        Object.entries(entries).map(([path, value]) => [path, vi.fn(() => Promise.resolve(value as HelpGuide))]),
    );
}

describe('loadHelpGuide', () => {
    it('loads the guide of the role in the requested language, and only that file', async () => {
        const files = modules({
            '../i18n/help/bn/guardian.json': guide('অভিভাবক'),
            '../i18n/help/en/guardian.json': guide('Guardian'),
            '../i18n/help/en/student.json': guide('Student'),
        });
        const load = createHelpGuideLoader(files);

        const loaded = await load('guardian', 'en');

        expect(loaded.title).toBe('Guardian');
        expect(loaded.intro).toBe('Guardian intro');
        expect(loaded.sections).toHaveLength(1);
        expect(loaded.lang).toBe('en');
        expect(files['../i18n/help/en/guardian.json']).toHaveBeenCalledTimes(1);
        expect(files['../i18n/help/bn/guardian.json']).not.toHaveBeenCalled();
        expect(files['../i18n/help/en/student.json']).not.toHaveBeenCalled();
    });

    it('falls back to the Bangla guide when the language has none, and says so', async () => {
        const load = createHelpGuideLoader(modules({ '../i18n/help/bn/content.json': guide('কনটেন্ট') }));

        const loaded = await load('content', 'en');

        expect(loaded.title).toBe('কনটেন্ট');
        expect(loaded.lang).toBe('bn');
    });

    it('serves Bangla as Bangla', async () => {
        const load = createHelpGuideLoader(modules({ '../i18n/help/bn/start.json': guide('শুরু') }));

        expect((await load('start', 'bn')).lang).toBe('bn');
    });

    it('refuses a role with no guide in any language', async () => {
        const load = createHelpGuideLoader(modules({ '../i18n/help/en/student.json': guide('Student') }));

        await expect(load('global-admin', 'en')).rejects.toBeInstanceOf(HelpGuideMissingError);
        await expect(load('global-admin', 'bn')).rejects.toThrow('No help guide for "global-admin".');
    });

    it('refuses a file that is not a guide', async () => {
        const load = createHelpGuideLoader(modules({ '../i18n/help/bn/student.json': { title: 'x' } }));

        await expect(load('student', 'bn')).rejects.toBeInstanceOf(HelpGuideMissingError);
    });

    it('passes a failed download on, so the page can offer to try again', async () => {
        const load = createHelpGuideLoader({
            '../i18n/help/bn/student.json': () => Promise.reject(new TypeError('Failed to fetch')),
        });

        await expect(load('student', 'bn')).rejects.toThrow('Failed to fetch');
    });

    it('keeps the guide text out of the main bundle: the application loader is lazy', async () => {
        const source = Object.values(SOURCE)[0] ?? '';

        expect(source).toContain("import.meta.glob<HelpGuide>('../i18n/help/*/*.json', { import: 'default' })");
        expect(source).not.toMatch(/eager\s*:\s*true/);

        const pending = loadHelpGuide('guardian', 'bn');
        expect(pending).toBeInstanceOf(Promise);
        await pending.catch(() => undefined);
    });
});
