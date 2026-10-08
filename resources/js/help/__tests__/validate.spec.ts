import { describe, expect, it } from 'vitest';

import type { HelpGuide } from '../types';
import { helpGuideOutline, helpGuideProblems, helpGuideSectionIds, helpGuideShotIds } from '../validate';

function guide(): HelpGuide {
    return {
        title: 'অভিভাবকের নির্দেশিকা',
        intro: 'সন্তানের ভর্তি থেকে শেখার খোঁজ পর্যন্ত।',
        sections: [
            {
                id: 'register',
                title: 'অ্যাকাউন্ট খোলা',
                blocks: [
                    { type: 'p', text: 'প্রথমে অ্যাকাউন্ট খুলুন।' },
                    { type: 'steps', items: ['“লগইন” চাপুন।', '“অভিভাবক হিসেবে নিবন্ধন” চাপুন।'] },
                    { type: 'shot', id: 'guardian-register', alt: 'নিবন্ধনের ফর্ম', caption: 'নিবন্ধন' },
                ],
            },
            {
                id: 'child-week',
                title: 'সন্তানের সপ্তাহ',
                blocks: [
                    { type: 'bullets', items: ['কোন পাঠ পড়েছে', 'কোথায় সাহায্য লাগবে'] },
                    { type: 'note', text: 'শেখার অংশ চালু থাকলে তবেই দেখা যায়।' },
                    { type: 'table', head: ['চিহ্ন', 'মানে'], rows: [['“পড়েছে”', 'পাঠটি শেষ করেছে।']] },
                    { type: 'shot', id: 'guardian-child-week', alt: 'সপ্তাহের সারাংশ', caption: 'সপ্তাহ' },
                ],
            },
        ],
    };
}

/** A guide changed by `edit`, for one broken rule at a time. */
function broken(edit: (value: Record<string, any>) => void): unknown {
    const value = JSON.parse(JSON.stringify(guide())) as Record<string, any>;
    edit(value);

    return value;
}

describe('helpGuideProblems', () => {
    it('accepts a guide that follows the schema', () => {
        expect(helpGuideProblems(guide())).toEqual([]);
    });

    it.each<[string, (value: Record<string, any>) => void, string]>([
        ['a missing title', (g) => delete g.title, 'title: must be a non-empty string'],
        ['a blank intro', (g) => (g.intro = '   '), 'intro: must be a non-empty string'],
        ['no sections', (g) => (g.sections = []), 'sections: must be a non-empty list'],
        ['an unknown top-level key', (g) => (g.extra = 1), 'guide: unknown key "extra"'],
        ['a section id that is not kebab-case', (g) => (g.sections[0].id = 'Register_1'), 'sections[0].id'],
        ['a non-ASCII section id', (g) => (g.sections[0].id = 'নিবন্ধন'), 'sections[0].id'],
        ['a repeated section id', (g) => (g.sections[1].id = 'register'), 'is used twice'],
        ['a section id the layout uses', (g) => (g.sections[0].id = 'main'), 'reserved by the page layout'],
        ['a homepage anchor of the header', (g) => (g.sections[0].id = 'features'), 'reserved by the page layout'],
        ['a section id with the page prefix', (g) => (g.sections[0].id = 'help-title'), 'reserved'],
        ['a section without blocks', (g) => (g.sections[0].blocks = []), 'sections[0].blocks: must be'],
        ['an unknown block type', (g) => (g.sections[0].blocks[0].type = 'html'), 'unknown block type'],
        ['an unknown block key', (g) => (g.sections[0].blocks[0].html = '<b>'), 'unknown key "html"'],
        ['an empty step', (g) => (g.sections[0].blocks[1].items[1] = ''), 'blocks[1].items[1]'],
        ['empty steps', (g) => (g.sections[0].blocks[1].items = []), 'blocks[1].items: must be a non-empty'],
        ['a shot without alt text', (g) => (g.sections[0].blocks[2].alt = ''), 'blocks[2].alt'],
        ['a shot id with spaces', (g) => (g.sections[0].blocks[2].id = 'guardian register'), 'blocks[2].id'],
        ['a table row of the wrong width', (g) => g.sections[1].blocks[2].rows[0].push('x'), 'has 3 cells'],
        ['a table without rows', (g) => (g.sections[1].blocks[2].rows = []), 'rows: must be a non-empty'],
        ['HTML in text', (g) => (g.sections[0].blocks[0].text = 'Press <b>OK</b>.'), 'an HTML tag'],
        ['markdown emphasis', (g) => (g.sections[0].blocks[0].text = 'Press **OK**.'), 'markdown emphasis'],
        ['a markdown link', (g) => (g.sections[0].blocks[0].text = 'See [this](x).'), 'a markdown link'],
        ['a line break', (g) => (g.sections[0].blocks[0].text = 'One.\nTwo.'), 'a line break'],
        ['straight quotes', (g) => (g.sections[0].blocks[0].text = 'Press "OK".'), 'straight double quote'],
        ['padding spaces', (g) => (g.sections[0].title = ' অ্যাকাউন্ট '), 'leading or trailing spaces'],
    ])('reports %s', (_, edit, problem) => {
        const problems = helpGuideProblems(broken(edit));

        expect(problems.some((line) => line.includes(problem))).toBe(true);
    });

    it('reports a guide that is not an object', () => {
        expect(helpGuideProblems(null)).toEqual(['guide: must be an object']);
        expect(helpGuideProblems([])).toEqual(['guide: must be an object']);
    });
});

describe('guide outlines', () => {
    it('lists section ids, screenshot ids and the block structure in order', () => {
        expect(helpGuideSectionIds(guide())).toEqual(['register', 'child-week']);
        expect(helpGuideShotIds(guide())).toEqual(['guardian-register', 'guardian-child-week']);
        expect(helpGuideOutline(guide())).toEqual([
            'register: p, steps, shot guardian-register',
            'child-week: bullets, note, table, shot guardian-child-week',
        ]);
    });

    it('ignores the words, so two languages of one guide compare equal', () => {
        const english = broken((g) => {
            g.title = 'Guardian guide';
            g.sections[0].title = 'Opening an account';
            g.sections[0].blocks[0].text = 'First open an account.';
        });

        expect(helpGuideOutline(english)).toEqual(helpGuideOutline(guide()));
        expect(helpGuideOutline(broken((g) => g.sections[0].blocks.reverse()))).not.toEqual(helpGuideOutline(guide()));
    });

    it('returns nothing for something that is not a guide', () => {
        expect(helpGuideSectionIds(undefined)).toEqual([]);
        expect(helpGuideShotIds({ sections: 'x' })).toEqual([]);
        expect(helpGuideOutline(42)).toEqual([]);
    });
});
