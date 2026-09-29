import { flushPromises } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';

import ChildLearningCard from '@/components/learning/ChildLearningCard.vue';
import { setLearningApi } from '@/composables/useLearningApi';
import { STUDENT_ID } from '@/test-utils/guardians';
import { fakeLearningApi, makeBadgeView, makeGuardianChildLearning } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

async function mountCard(data = makeGuardianChildLearning(), locale: 'bn' | 'en' = 'bn') {
    const api = fakeLearningApi({ childLearning: vi.fn().mockResolvedValue(data) });
    setLearningApi(api);
    const { wrapper } = mountWithApp(ChildLearningCard, { locale, props: { studentId: STUDENT_ID } });
    await flushPromises();

    return { wrapper, api };
}

describe('ChildLearningCard', () => {
    afterEach(() => setLearningApi(null));

    it("shows this week's figures in plain sentences, with this week's stars and badges", async () => {
        const { wrapper, api } = await mountCard(
            makeGuardianChildLearning({
                rewards: {
                    stars_week: 1,
                    badges_week: [makeBadgeView(), makeBadgeView({ key: 'foundation_fixed' })],
                },
            }),
        );

        expect(api.childLearning).toHaveBeenCalledWith(STUDENT_ID, expect.any(AbortSignal));
        const card = wrapper.get('[data-testid="child-learning-card"]');
        expect(card.text()).toContain('গত ৭ দিনের ২ দিন শিখেছে');
        expect(card.text()).toContain('এই সপ্তাহে ১টি পাঠ শেষ করেছে');
        expect(card.text()).toContain('এই সপ্তাহে ১টি তারা পেয়েছে');
        expect(card.text()).toContain('প্রথম পাঠ শেষ');
        expect(card.text()).toContain('আগের ধাপ ঠিক করেছি');
        expect(card.text()).toContain('ভালো করছে: গুণ');
        expect(card.text()).toContain('১টি ঝালাই অপেক্ষায় আছে');
        // No percentages, scores or ranks, and every figure has its icon.
        expect(card.text()).not.toMatch(/%|rank|র‍্যাংক|মেধাক্রম|স্কোর/);
        expect(card.findAll('.child-learning__figure svg[aria-hidden="true"]')).toHaveLength(3);
        expect(card.find('[data-testid="child-learning-paused"]').exists()).toBe(false);
    });

    it('shows the paused note first and keeps the figures', async () => {
        const { wrapper } = await mountCard(makeGuardianChildLearning({ paused: true }));

        const card = wrapper.get('[data-testid="child-learning-card"]');
        expect(card.get('[data-testid="child-learning-paused"]').text()).toBe(
            'প্রতিষ্ঠান এখন শেখার অংশটি বন্ধ রেখেছে।',
        );
        expect(card.text()).toContain('গত ৭ দিনের ২ দিন শিখেছে');
        expect(card.text().indexOf('বন্ধ রেখেছে')).toBeLessThan(card.text().indexOf('গত ৭ দিনের'));
    });

    it('says when the child no longer studies at this institute, and shows no figures', async () => {
        const { wrapper } = await mountCard(
            makeGuardianChildLearning({ available: false, paused: true, subjects: [] }),
            'en',
        );

        const card = wrapper.get('[data-testid="child-learning-card"]');
        expect(card.get('[data-testid="child-learning-paused"]').text()).toBe('The school has paused lessons for now.');
        expect(card.get('[data-testid="child-learning-not-here"]').text()).toBe(
            'Your child does not study at this school now, so nothing new is shown here.',
        );
        expect(card.find('.child-learning__figures').exists()).toBe(false);
    });
});
