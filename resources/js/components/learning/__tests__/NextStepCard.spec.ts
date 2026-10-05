import { flushPromises } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';

import NextStepCard from '@/components/learning/NextStepCard.vue';
import { setLearningApi } from '@/composables/useLearningApi';
import {
    fakeLearningApi,
    LEARNING_CLASS_SUBJECT_ID,
    LEARNING_CONTENT_ID,
    LEARNING_INSTITUTE_ID,
    makeFoundationConcept,
    makeLearnerMisconception,
    makeRemediation,
    MISCONCEPTION_ID,
    REMEDIATION_ID,
} from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

const base = `/student/${LEARNING_INSTITUTE_ID}/learn`;

describe('NextStepCard', () => {
    afterEach(() => setLearningApi(null));

    it('links the next lesson to its launcher', () => {
        const { wrapper } = mountWithApp(NextStepCard, {
            props: {
                instituteId: LEARNING_INSTITUTE_ID,
                next: {
                    type: 'next_lesson',
                    class_subject_id: LEARNING_CLASS_SUBJECT_ID,
                    content_id: LEARNING_CONTENT_ID,
                    title: 'ভাগের পাঠ',
                    lang: 'bn',
                },
            },
        });

        expect(wrapper.get('[data-testid="next-step"]').attributes('data-next')).toBe('next_lesson');
        expect(wrapper.text()).toContain('পরের পাঠ: ভাগের পাঠ');
        expect(wrapper.get('a').attributes('href')).toBe(
            `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/lessons/${LEARNING_CONTENT_ID}`,
        );
    });

    it('offers an earlier step and starts the walk (L11), then opens it', async () => {
        const api = fakeLearningApi({ startRemediation: vi.fn().mockResolvedValue(makeRemediation()) });
        setLearningApi(api);
        const concept = makeFoundationConcept();
        const { wrapper, router } = mountWithApp(NextStepCard, {
            props: {
                instituteId: LEARNING_INSTITUTE_ID,
                next: { type: 'foundation_offer', class_subject_id: LEARNING_CLASS_SUBJECT_ID, concept },
            },
        });
        // Stubbed: a real navigation would load the walk page after this test has ended.
        const push = vi.spyOn(router, 'push').mockResolvedValue(undefined);

        expect(wrapper.text()).toContain('চলো দেখি “নামতা”-এর আগের কোন ধাপটা ঝালিয়ে নিলে সহজ হবে');
        await wrapper.get('button').trigger('click');
        await flushPromises();

        expect(api.startRemediation).toHaveBeenCalledWith(LEARNING_INSTITUTE_ID, LEARNING_CLASS_SUBJECT_ID, {
            request_key: expect.any(String),
            learning_concept_id: concept.learning_concept_id,
        });
        expect(push).toHaveBeenCalledWith({
            name: 'student-learn-remediation',
            params: { instituteId: LEARNING_INSTITUTE_ID, remediationId: REMEDIATION_ID },
        });
    });

    it("returns to the walk, or to the subject with tomorrow's refresher", () => {
        const walk = mountWithApp(NextStepCard, {
            props: {
                instituteId: LEARNING_INSTITUTE_ID,
                next: { type: 'continue_remediation', remediation_id: REMEDIATION_ID },
            },
        }).wrapper;
        expect(walk.get('a').attributes('href')).toBe(`${base}/remediations/${REMEDIATION_ID}`);

        const refresher = mountWithApp(NextStepCard, {
            locale: 'en',
            props: {
                instituteId: LEARNING_INSTITUTE_ID,
                next: { type: 'refresher_tomorrow', class_subject_id: LEARNING_CLASS_SUBJECT_ID, due_on: '2026-10-04' },
            },
        }).wrapper;
        expect(refresher.text()).toMatch(/A short refresher is waiting on .*2026./);
        expect(refresher.get('a').attributes('href')).toBe(`${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}`);
    });

    it('offers a short practice of a returning mistake through the practice launcher', () => {
        const { wrapper } = mountWithApp(NextStepCard, {
            props: {
                instituteId: LEARNING_INSTITUTE_ID,
                next: {
                    type: 'practice_offer',
                    class_subject_id: LEARNING_CLASS_SUBJECT_ID,
                    misconception: makeLearnerMisconception(),
                },
            },
        });

        expect(wrapper.get('[data-testid="next-step"]').attributes('data-next')).toBe('practice_offer');
        expect(wrapper.text()).toContain('এবার ‘ক্ষ আর ক্ত আলাদা করে চেনা’ একটু অনুশীলন করে নিই?');
        expect(wrapper.get('span[lang="bn"]').text()).toBe('ক্ষ আর ক্ত আলাদা করে চেনা');
        const link = wrapper.get('[data-testid="next-practice"]');
        expect(link.text()).toBe('অনুশীলন শুরু করো');
        expect(link.attributes('href')).toBe(
            `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/practice/${MISCONCEPTION_ID}`,
        );
    });

    it('never offers a next lesson after a practice run: back to the subject instead', () => {
        const { wrapper } = mountWithApp(NextStepCard, {
            props: {
                instituteId: LEARNING_INSTITUTE_ID,
                practice: true,
                next: {
                    type: 'next_lesson',
                    class_subject_id: LEARNING_CLASS_SUBJECT_ID,
                    content_id: LEARNING_CONTENT_ID,
                    title: 'ভাগের পাঠ',
                    lang: 'bn',
                },
            },
        });

        expect(wrapper.text()).not.toContain('পরের পাঠ');
        expect(wrapper.get('a').attributes('href')).toBe(`${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}`);
    });
});
