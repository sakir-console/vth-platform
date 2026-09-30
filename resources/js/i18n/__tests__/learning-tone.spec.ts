import { describe, expect, it } from 'vitest';

/**
 * The learner's words never scold and never compare (D-172, §10.6): every
 * string value of the `learning` and `slides` namespaces is checked against
 * a word list, in English and in Bangla.
 */
const FILES = import.meta.glob<Record<string, unknown>>('../locales/*/{learning,slides}.json', {
    eager: true,
    import: 'default',
});

const ENGLISH = /\b(wrong|incorrect|fail(ed|ure)?|bad|lazy|careless|stupid|lost|rank(ed|ing)?|leaderboard|beat)\b/i;
const BANGLA = [
    'ভুল করেছ',
    'পারোনি',
    'খারাপ',
    'ব্যর্থ',
    'অলস',
    'বোকা',
    'হারিয়েছ',
    'র‍্যাংক',
    'মেধাক্রম',
    'প্রথম হয়েছ',
];

function values(tree: unknown, path = ''): [string, string][] {
    if (typeof tree === 'string') {
        return [[path, tree]];
    }

    return Object.entries(tree as Record<string, unknown>).flatMap(([key, value]) =>
        values(value, path === '' ? key : `${path}.${key}`),
    );
}

function file(locale: string, namespace: string): [string, string][] {
    const tree = FILES[`../locales/${locale}/${namespace}.json`];

    if (tree === undefined) {
        throw new Error(`Missing ${locale}/${namespace}.json`);
    }

    return values(tree);
}

describe('learner tone', () => {
    it.each(['learning', 'slides'])('never scolds or compares in en/%s.json', (namespace) => {
        const entries = file('en', namespace);

        expect(entries.length).toBeGreaterThan(10);
        expect(entries.filter(([, value]) => ENGLISH.test(value))).toEqual([]);
    });

    it.each(['learning', 'slides'])('never scolds or compares in bn/%s.json', (namespace) => {
        const entries = file('bn', namespace);

        expect(entries.length).toBeGreaterThan(10);
        expect(entries.filter(([, value]) => BANGLA.some((word) => value.includes(word)))).toEqual([]);
    });

    it('checks values, not keys, and would catch a scolding word', () => {
        expect(ENGLISH.test('That answer was wrong')).toBe(true);
        expect(ENGLISH.test('You lost your streak')).toBe(true);
        expect(ENGLISH.test('Not yet — let’s see why')).toBe(false);
        expect(BANGLA.some((word) => 'তুমি ভুল করেছ'.includes(word))).toBe(true);
        // "probe_failed" is a key; its value is kind.
        expect(file('en', 'learning').find(([key]) => key.endsWith('outcomes.probe_failed'))?.[1]).toBe(
            'Needs a little more practice',
        );
        expect(file('bn', 'learning').find(([key]) => key.endsWith('outcomes.probe_failed'))?.[1]).toBe(
            'আরেকটু অনুশীলন দরকার',
        );
    });

    it.each(['learning', 'slides'])('spells এখনো one way in bn/%s.json', (namespace) => {
        expect(file('bn', namespace).filter(([, value]) => value.includes('এখনও'))).toEqual([]);
    });

    it('promises the dots only when the refresher goes well', () => {
        expect(file('bn', 'learning').find(([key]) => key.endsWith('result.dotsAfterRefresher'))?.[1]).toBe(
            'কালকের ছোট ঝালাইটা ঠিক হলে দাগ বাড়বে',
        );
    });
});
