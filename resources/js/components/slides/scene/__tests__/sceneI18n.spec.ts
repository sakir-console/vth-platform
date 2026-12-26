import { describe, expect, it } from 'vitest';

import bn from '@/i18n/locales/bn/slides.json';
import en from '@/i18n/locales/en/slides.json';

/*
 * No hard-coded visible text in the player (CLAUDE.md): every string an interactive slide shows or announces comes
 * from `slides.*` in Bangla (default and fallback) and English, with the same keys. This reads the player's own
 * sources, collects every static `t('slides.…')` key and checks both languages have it.
 */
const FILES = import.meta.glob<string>('/resources/js/components/slides/**/*.{vue,ts}', {
    eager: true,
    query: '?raw',
    import: 'default',
});

const SOURCES = Object.entries(FILES)
    .filter(([path]) => !path.includes('__tests__/') && !path.endsWith('.spec.ts'))
    .map(([path, source]): [string, string] => [path.replace('/resources/js/components/slides/', ''), source]);

const SCENE_SOURCES = SOURCES.filter(([path]) => path.startsWith('scene/'));
const KEY_CALL = /\bt\(\s*['"`](slides\.[A-Za-z0-9_.]+)['"`]/g;

function keysOf(sources: [string, string][]): string[] {
    const found = new Set<string>();

    for (const [, source] of sources) {
        for (const match of source.matchAll(KEY_CALL)) {
            found.add(match[1]!);
        }
    }

    return [...found].sort();
}

function lookup(messages: unknown, key: string): unknown {
    return key.split('.').reduce<unknown>((node, part) => {
        return typeof node === 'object' && node !== null ? (node as Record<string, unknown>)[part] : undefined;
    }, messages);
}

function leaves(node: unknown, prefix = ''): string[] {
    if (typeof node === 'string') {
        return [prefix];
    }

    return typeof node === 'object' && node !== null
        ? Object.entries(node).flatMap(([name, child]) => leaves(child, prefix === '' ? name : `${prefix}.${name}`))
        : [];
}

const BANGLA = /[ঀ-৿]/;

describe('the player’s strings', () => {
    it('finds the sources it scans', () => {
        expect(SCENE_SOURCES.map(([path]) => path)).toEqual(
            expect.arrayContaining(['scene/SceneBoard.vue', 'scene/SceneSlide.vue']),
        );
        expect(SOURCES.map(([path]) => path)).toEqual(
            expect.arrayContaining(['SlideControls.vue', 'SlidePlayer.vue', 'SlideStage.vue']),
        );
    });

    it('uses the keys of the interactive slide that the tests below expect', () => {
        expect(keysOf(SCENE_SOURCES)).toEqual(
            expect.arrayContaining([
                'slides.controls.description',
                'slides.controls.slideOf',
                'slides.scene.animationsPause',
                'slides.scene.controls',
                'slides.scene.fullscreenEnter',
                'slides.scene.fullscreenExit',
                'slides.scene.hotspotFallback',
                'slides.scene.malformed',
                'slides.scene.leave.question',
                'slides.scene.leave.yes',
                'slides.scene.leave.no',
                'slides.scene.rotateHint',
                'slides.scene.endedHere',
                // Continue lives inside the game now, so that it is there in full screen too
                'slides.controls.continue',
            ]),
        );
    });

    it.each([
        ['Bangla', bn],
        ['English', en],
    ])('has every key the player uses, as text, in %s', (_name, messages) => {
        const missing = keysOf(SOURCES).filter((key) => {
            const value = lookup(messages, key);

            return typeof value !== 'string' || value.trim() === '';
        });

        expect(missing).toEqual([]);
    });

    it('has the same keys in both languages', () => {
        expect(leaves(bn).sort()).toEqual(leaves(en).sort());
    });

    it('has no string of the interactive slide that no source uses', () => {
        const used = new Set(keysOf(SOURCES));
        const unused = leaves(bn)
            .filter((key) => key.startsWith('slides.scene.') || key === 'slides.controls.continue')
            .filter((key) => !used.has(key));

        expect(unused).toEqual([]);
    });

    it('writes the interactive slide’s controls in Bangla for the default language, and in English for English', () => {
        const keys = leaves(bn).filter((key) => key.startsWith('slides.scene.') || key === 'slides.controls.continue');

        expect(keys.length).toBeGreaterThanOrEqual(7);

        for (const key of keys) {
            const inBangla = lookup(bn, key) as string;
            const inEnglish = lookup(en, key) as string;

            expect(inBangla, key).toMatch(BANGLA);
            expect(inEnglish, key).not.toMatch(BANGLA);
            expect(inBangla, key).not.toBe(inEnglish);
        }
    });

    it('names the three controls as the owner asked: Continue, Pause animations, Full screen', () => {
        expect(lookup(en, 'slides.controls.continue')).toBe('Continue');
        expect(lookup(en, 'slides.scene.animationsPause')).toBe('Pause animations');
        expect(lookup(en, 'slides.scene.fullscreenEnter')).toBe('Full screen');
        expect(lookup(en, 'slides.scene.fullscreenExit')).toBe('Exit full screen');
    });

    it('keeps visible text out of the scene templates: no literal text between tags', () => {
        for (const [path, source] of SCENE_SOURCES.filter(([name]) => name.endsWith('.vue'))) {
            const template = source.slice(source.indexOf('<template>'));
            const literal = [...template.matchAll(/>\s*([^<>{}\s][^<>{}]*)\s*</g)].map((match) => match[1]!.trim());

            expect(literal, path).toEqual([]);
        }
    });
});
