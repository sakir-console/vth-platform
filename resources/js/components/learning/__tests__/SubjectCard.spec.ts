import { describe, expect, it } from 'vitest';

import SubjectCard from '@/components/learning/SubjectCard.vue';
import { LEARNING_INSTITUTE_ID, makeLearnerSubjectRow } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

const NO_LESSONS = 'এই বিষয়ের পাঠ এখনো তৈরি হচ্ছে।';

describe('SubjectCard', () => {
    it('counts the lessons finished out of the placed lessons, never out of every placed content', () => {
        const row = makeLearnerSubjectRow({ lessons_placed: 3, lessons_finished: 1 });
        // The library's lesson_count also counts a placed refresher.
        row.curriculum = { ...row.curriculum!, lesson_count: 4 };
        const { wrapper } = mountWithApp(SubjectCard, { props: { row, instituteId: LEARNING_INSTITUTE_ID } });

        expect(wrapper.text()).toContain('৩টি পাঠের ১টি শেষ');
        expect(wrapper.text()).not.toContain('৪টি পাঠের');
        expect(wrapper.find('[data-testid="subject-no-lessons"]').exists()).toBe(false);
        expect(wrapper.findAll('.learn-counts__item')).toHaveLength(2);
    });

    it.each([
        ['without a textbook', { curriculum: null }],
        ['with a textbook but no placed lesson', { lessons_placed: 0, lessons_finished: 0 }],
    ] as const)('says the lessons are still being made %s, never "0 of 0"', (_, overrides) => {
        const row = makeLearnerSubjectRow({
            ...overrides,
            concepts: { not_started: 3, learning: 0, provisional: 0, mastered: 0, struggling: 0 },
        });
        const { wrapper } = mountWithApp(SubjectCard, { props: { row, instituteId: LEARNING_INSTITUTE_ID } });

        expect(wrapper.get('[data-testid="subject-no-lessons"]').text()).toBe(NO_LESSONS);
        expect(wrapper.text()).not.toContain('পাঠের');
        // Ideas nobody can start yet are not counted.
        expect(wrapper.find('.learn-counts').exists()).toBe(false);
    });

    it('still counts ideas the child has started when no lesson is placed any more', () => {
        const row = makeLearnerSubjectRow({
            lessons_placed: 0,
            lessons_finished: 0,
            concepts: { not_started: 2, learning: 1, provisional: 0, mastered: 0, struggling: 0 },
        });
        const { wrapper } = mountWithApp(SubjectCard, { props: { row, instituteId: LEARNING_INSTITUTE_ID } });

        expect(wrapper.get('[data-testid="subject-no-lessons"]').text()).toBe(NO_LESSONS);
        const counts = wrapper.findAll('.learn-counts__item');
        expect(counts).toHaveLength(1);
        expect(counts[0]!.text()).toContain('শিখছি');
    });
});
