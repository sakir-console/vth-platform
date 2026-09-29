import { afterEach, describe, expect, it, vi } from 'vitest';

import Celebration from '@/components/learning/Celebration.vue';
import { makeRewardDelta } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

function reducedMotion(reduce: boolean): void {
    vi.stubGlobal(
        'matchMedia',
        vi.fn().mockImplementation((query: string) => ({
            matches: reduce && query.includes('reduce'),
            media: query,
            addEventListener: vi.fn(),
            removeEventListener: vi.fn(),
        })),
    );
}

const ONE_STAR = makeRewardDelta({ stars: 1, awards: [{ reason: 'correct_answer', amount: 1 }] });

describe('Celebration', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('says the answer is right and shows "+{count} stars!" beside a hidden star icon, as a status', () => {
        reducedMotion(false);
        const { wrapper } = mountWithApp(Celebration, { props: { rewards: ONE_STAR } });

        const root = wrapper.get('[data-testid="celebration"]');
        expect(root.attributes('role')).toBe('status');
        expect(root.text()).toContain('ঠিক হয়েছে!');
        expect(wrapper.get('.celebration__stars').text()).toBe('+১ তারা!');
        expect(wrapper.get('.celebration__stars svg').attributes('aria-hidden')).toBe('true');
        expect(wrapper.find('.celebration__pop').exists()).toBe(true);
    });

    it('stays still under reduced motion', () => {
        reducedMotion(true);
        const { wrapper } = mountWithApp(Celebration, { locale: 'en', props: { rewards: ONE_STAR } });

        expect(wrapper.get('[data-testid="celebration"]').classes()).toContain('celebration--still');
        expect(wrapper.find('.celebration__pop').exists()).toBe(false);
        expect(wrapper.get('.celebration__stars').text()).toBe('+1 stars!');
    });

    it('shows noStarRepeat when the answer earned no correct_answer star, whatever else its transaction wrote', () => {
        reducedMotion(false);
        const { wrapper } = mountWithApp(Celebration, {
            props: { rewards: makeRewardDelta({ stars: 3, awards: [{ reason: 'lesson_finished', amount: 3 }] }) },
        });

        expect(wrapper.find('.celebration__stars').exists()).toBe(false);
        expect(wrapper.text()).toContain('এবার এই প্রশ্নে তারা নেই — নতুন প্রশ্নে তারা পাবে');
    });
});
