import { describe, expect, it } from 'vitest';

import ConceptStateBadge from '@/components/learning/ConceptStateBadge.vue';
import { mountWithApp } from '@/test-utils/mount';

describe('ConceptStateBadge', () => {
    it.each([
        ['not_started', 0, 'এখনো শুরু হয়নি'],
        ['learning', 1, 'শিখছি'],
        ['struggling', 1, 'আরেকটু সাহায্য লাগবে'],
        ['provisional', 2, 'প্রায় শিখে ফেলেছি — কাল আবার দেখব'],
        ['mastered', 3, 'শিখে ফেলেছি'],
    ] as const)('shows %s as text with %i filled dots, never stars', (state, dots, text) => {
        const { wrapper } = mountWithApp(ConceptStateBadge, { props: { state } });

        expect(wrapper.text()).toBe(text);
        expect(wrapper.findAll('.concept-state__dot')).toHaveLength(3);
        expect(wrapper.findAll('.concept-state__dot.is-filled')).toHaveLength(dots);
        expect(wrapper.get('svg').attributes('aria-hidden')).toBe('true');
        expect(wrapper.find('.learn-icon--star').exists()).toBe(false);
        expect(wrapper.text()).not.toMatch(/%|⭐/);
    });

    it('uses the English label in English', () => {
        const { wrapper } = mountWithApp(ConceptStateBadge, { locale: 'en', props: { state: 'struggling' } });

        expect(wrapper.text()).toBe('Needs a little help');
    });
});
