import { describe, expect, it } from 'vitest';

/**
 * Staff and guardian words of Phase 5 never rank, compare or blame (D-213,
 * §9.5): every string value of `insights.json`, `assessments.json` and
 * `guardians.weekly`, in both languages. Staff and guardian copy speaks as
 * আপনি, so তুমি and তোমার are refused there too.
 */
const FILES = import.meta.glob<Record<string, unknown>>('../locales/*/{insights,assessments,guardians}.json', {
    eager: true,
    import: 'default',
});

const BANGLA_RANKING = [
    'প্রথম হয়েছে',
    'সবচেয়ে ভালো',
    'সবচেয়ে খারাপ',
    'র‍্যাংক',
    'মেধাক্রম',
    'অন্যদের চেয়ে',
    'তুলনায় পিছিয়ে',
];
/** "গড়" (average) only as a whole word, so "গড়ে তোলা" passes. */
const BANGLA_AVERAGE = /(^|\s)গড়(\s|$|।)/;
const BANGLA_BLAME = ['দুর্বল ছাত্র', 'খারাপ ছাত্র', 'অলস'];
const BANGLA_CHILD_ADDRESS = /(তুমি|তোমার)/;
const ENGLISH_RANKING =
    /\b(rank(ed|ing)?|top of the class|best|worst|average|percentile|compared|than others|behind)\b/i;
const ENGLISH_BLAME = /\b(weak student|lazy|failed)\b/i;

function values(tree: unknown, path = ''): [string, string][] {
    if (typeof tree === 'string') {
        return [[path, tree]];
    }

    return Object.entries(tree as Record<string, unknown>).flatMap(([key, value]) =>
        values(value, path === '' ? key : `${path}.${key}`),
    );
}

/** The checked strings of one locale: both Phase 5 staff namespaces and the guardian weekly summary. */
function entries(locale: string): [string, string][] {
    const tree = (name: string) => {
        const found = FILES[`../locales/${locale}/${name}.json`];

        if (found === undefined) {
            throw new Error(`Missing ${locale}/${name}.json`);
        }

        return found;
    };
    const guardians = tree('guardians') as { guardians?: { weekly?: unknown } };

    return [
        ...values(tree('insights')),
        ...values(tree('assessments')),
        ...(guardians.guardians?.weekly === undefined ? [] : values(guardians.guardians.weekly, 'guardians.weekly')),
    ];
}

describe('Phase 5 staff and guardian tone', () => {
    it('checks a real number of strings in both languages', () => {
        expect(entries('bn').length).toBeGreaterThan(150);
        expect(entries('en').length).toBe(entries('bn').length);
    });

    it('never ranks, compares or blames in Bangla', () => {
        const bad = entries('bn').filter(
            ([, value]) =>
                BANGLA_RANKING.some((word) => value.includes(word)) ||
                BANGLA_AVERAGE.test(value) ||
                BANGLA_BLAME.some((word) => value.includes(word)),
        );

        expect(bad).toEqual([]);
    });

    it('never ranks, compares or blames in English', () => {
        const bad = entries('en').filter(([, value]) => ENGLISH_RANKING.test(value) || ENGLISH_BLAME.test(value));

        expect(bad).toEqual([]);
    });

    it('speaks to staff and guardians as আপনি, never তুমি', () => {
        expect(entries('bn').filter(([, value]) => BANGLA_CHILD_ADDRESS.test(value))).toEqual([]);
    });

    it('would catch each kind of word, and lets "গড়ে তোলা" pass', () => {
        expect(BANGLA_AVERAGE.test('শ্রেণির গড় ৭')).toBe(true);
        expect(BANGLA_AVERAGE.test('অভ্যাস গড়ে তোলা')).toBe(false);
        expect(BANGLA_RANKING.some((word) => 'রিয়া প্রথম হয়েছে'.includes(word))).toBe(true);
        expect(BANGLA_BLAME.some((word) => 'অলস শিক্ষার্থী'.includes(word))).toBe(true);
        expect(ENGLISH_RANKING.test('Best in class')).toBe(true);
        expect(ENGLISH_RANKING.test('Behind the others')).toBe(true);
        expect(ENGLISH_BLAME.test('Saving failed')).toBe(true);
        expect(BANGLA_CHILD_ADDRESS.test('তোমার উত্তর')).toBe(true);
    });

    it('keeps the pinned notice and the staff save error', () => {
        const find = (locale: string, key: string) => entries(locale).find(([path]) => path === key)?.[1];

        expect(find('bn', 'insights.notice')).toBe(
            'এই তথ্য শুধু আপনার এই শ্রেণির জন্য। প্রতিটি শিশুকে আলাদাভাবে দেখানো হয়, রোল নম্বরের ক্রমে। আপনার প্রতিটি দেখা লিপিবদ্ধ থাকে।',
        );
        expect(find('en', 'insights.notice')).toBe(
            'This is only for your own class. Each child is shown on their own, in roll order. Every view you open is recorded.',
        );
        expect(find('en', 'assessments.marks.saveError')).toBe('Could not save. Please try again.');
        expect(find('bn', 'assessments.marks.saveError')).toBe('সংরক্ষণ করা যায়নি। আবার চেষ্টা করুন।');
        expect(find('bn', 'insights.overview.hidden')).toBe('দেখানো হয় না');
        expect(find('bn', 'assessments.builder.titleHint')).toBe('শিক্ষার্থীর নাম লিখবেন না');
    });
});
