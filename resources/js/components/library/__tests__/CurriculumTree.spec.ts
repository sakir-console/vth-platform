import { describe, expect, it } from 'vitest';

import CurriculumTree from '@/components/library/CurriculumTree.vue';
import { fixtureId, LESSON_CONTENT_ID, makeLibrarySubject } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

describe('CurriculumTree', () => {
    it('marks curriculum text with its language and leaves interface labels in the interface language', () => {
        const curriculum = makeLibrarySubject().curriculum!;
        const { wrapper } = mountWithApp(CurriculumTree, {
            locale: 'en',
            props: { curriculum, linkFor: () => '/' },
        });
        const lang = (element: Element) => element.closest('[lang]')?.getAttribute('lang') ?? null;

        expect(wrapper.get('.library-tree').attributes('lang')).toBeUndefined();

        // "Chapter 4" is an interface label, the title is curriculum text.
        const chapter = wrapper.get('.library-chapter__title');
        expect(chapter.text()).toBe('Chapter 4: পরীক্ষামূলক অধ্যায় ৪');
        expect(lang(chapter.element)).toBeNull();
        expect(chapter.get('span').attributes('lang')).toBe('bn');

        expect(wrapper.get('.library-topic__title').attributes('lang')).toBe('bn');

        const chip = wrapper.get('.lesson-chip');
        expect(chip.text()).toBe('গুণ (new concept)');
        expect(chip.get('span').attributes('lang')).toBe('bn');
        expect(lang(chip.element)).toBeNull();

        const problems = wrapper.findAll('.library-meta').find((meta) => meta.text().startsWith('Textbook problems'));
        expect(problems).toBeDefined();
        expect(lang(problems!.element)).toBeNull();

        expect(wrapper.get('.library-lesson a').attributes('lang')).toBe('bn');
        expect(lang(wrapper.get('.library-lesson .library-meta').element)).toBeNull();
        expect(lang(wrapper.get('#library-concept-lessons').element)).toBeNull();
    });

    it('renders a learner status after each lesson title only when statusFor is given', () => {
        const curriculum = makeLibrarySubject().curriculum!;
        const statuses: Record<string, string> = { [LESSON_CONTENT_ID]: 'নতুন' };
        const withStatus = mountWithApp(CurriculumTree, {
            props: { curriculum, linkFor: () => '/', statusFor: (id: string) => statuses[id] ?? null },
        }).wrapper;

        const labels = withStatus.findAll('.library-status');
        expect(labels.map((label) => label.text())).toEqual(['নতুন']);
        // Right after the title link, and only for lessons with a status (the refresher has none).
        expect(labels[0]!.element.previousElementSibling?.tagName).toBe('A');
        expect(withStatus.findAll('.library-lesson')).toHaveLength(2);
        expect(fixtureId('CNTNT', 2) in statuses).toBe(false);

        // The library pages pass no statusFor: nothing is added to the tree.
        const library = mountWithApp(CurriculumTree, { props: { curriculum, linkFor: () => '/' } }).wrapper;
        expect(library.find('.library-status').exists()).toBe(false);
        expect(library.findAll('.library-lesson').map((lesson) => lesson.element.children.length)).toEqual([2, 2]);
        withStatus.findAll('.library-status').forEach((label) => label.element.remove());
        expect(library.text()).toBe(withStatus.text());
    });
});
