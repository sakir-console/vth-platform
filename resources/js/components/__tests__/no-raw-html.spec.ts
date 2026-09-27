import { describe, expect, it } from 'vitest';

/**
 * Author-provided content is plain text (D-135): no component or script may
 * turn a string into markup or code. Tests are excluded, since they name the
 * patterns they look for.
 */
const SOURCES = import.meta.glob<string>('../../**/*.{vue,ts}', { eager: true, query: '?raw', import: 'default' });

const FORBIDDEN: [string, RegExp][] = [
    ['v-html', /\bv-html\b/],
    ['innerHTML', /\binnerHTML\b/],
    ['outerHTML', /\bouterHTML\b/],
    ['insertAdjacentHTML', /\binsertAdjacentHTML\b/],
    ['document.write', /\bdocument\s*\.\s*write(ln)?\b/],
    ['new Function(', /\bnew\s+Function\s*\(/],
];

describe('raw HTML', () => {
    const files = Object.entries(SOURCES).filter(
        ([path]) => !path.includes('/__tests__/') && !path.endsWith('.spec.ts'),
    );

    it('scans the application sources', () => {
        expect(files.length).toBeGreaterThan(100);
        expect(files.some(([path]) => path.endsWith('/lesson/LessonView.vue'))).toBe(true);
    });

    it('is never rendered or evaluated from a string', () => {
        const hits = files.flatMap(([path, source]) =>
            FORBIDDEN.filter(([, pattern]) => pattern.test(source)).map(([name]) => `${path}: ${name}`),
        );

        expect(hits).toEqual([]);
    });
});
