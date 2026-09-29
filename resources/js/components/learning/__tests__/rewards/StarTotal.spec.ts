import { describe, expect, it } from 'vitest';

import StarTotal from '@/components/learning/rewards/StarTotal.vue';
import { makeLearnerRewards } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

describe('StarTotal', () => {
    it("shows the child's own total, this week's stars and what the latest were for, in Bengali numerals", () => {
        const { wrapper } = mountWithApp(StarTotal, { props: { stars: makeLearnerRewards().stars } });
        const card = wrapper.get('[data-testid="star-total"]');

        expect(card.get('.star-total__number').text()).toBe('১৩');
        expect(card.text()).toContain('মোট ১৩টি তারা');
        expect(card.text()).toContain('এই সপ্তাহে ১৩টি তারা');
        const recent = card.findAll('.star-total__recent').map((row) => row.text().replace(/\s+/g, ' '));
        expect(recent[0]).toContain('আগের ধাপ ঠিক করা +৩');
        expect(recent[2]).toContain('প্রশ্নের ঠিক উত্তর +১');
        // Reasons only: no answers, other children, ranks or comparisons.
        expect(card.text()).not.toMatch(/র‍্যাংক|মেধাক্রম|প্রথম হয়েছ|%/);
        expect(card.findAll('svg').every((icon) => icon.attributes('aria-hidden') === 'true')).toBe(true);
    });

    it('uses Latin digits in English', () => {
        const { wrapper } = mountWithApp(StarTotal, { locale: 'en', props: { stars: makeLearnerRewards().stars } });

        expect(wrapper.get('.star-total__number').text()).toBe('13');
        expect(wrapper.text()).toContain('13 stars this week');
    });
});
