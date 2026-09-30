import { describe, expect, it } from 'vitest';

import BadgeGrid from '@/components/learning/rewards/BadgeGrid.vue';
import BadgeIcon from '@/components/learning/rewards/BadgeIcon.vue';
import { makeBadgeView, makeLearnerRewards } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

describe('BadgeGrid', () => {
    it('lists the earned badges with their day, then how to earn the others', () => {
        const rewards = makeLearnerRewards({
            badges: [
                makeBadgeView({ key: 'topic_mastered', topic: { title: 'গুণের নামতা', lang: 'bn' } }),
                makeBadgeView({ key: 'foundation_fixed' }),
            ],
        });
        const { wrapper } = mountWithApp(BadgeGrid, {
            props: { badges: rewards.badges, next: rewards.next_badges },
        });

        const earned = wrapper.findAll('[data-testid="badge-earned"]');
        expect(earned.map((badge) => badge.attributes('data-badge'))).toEqual(['topic_mastered', 'foundation_fixed']);
        // A topic badge is named by its topic, which keeps its language.
        expect(earned[0]!.get('.badge-grid__name').text()).toBe('গুণের নামতা শেখা হয়েছে');
        expect(earned[0]!.get('.badge-grid__name [lang="bn"]').text()).toBe('গুণের নামতা');
        expect(earned[1]!.text()).toContain('আগের ধাপ ঠিক করেছি');
        expect(earned[1]!.text()).toContain('পেয়েছ');
        expect(earned.every((badge) => badge.get('svg').attributes('aria-hidden') === 'true')).toBe(true);

        const next = wrapper.findAll('[data-testid="badge-next"]');
        expect(next.map((badge) => badge.attributes('data-badge'))).toEqual([...rewards.next_badges, 'topic_mastered']);
        expect(next[0]!.text()).toContain('৫টি পাঠ শেষ');
        expect(next[0]!.text()).toContain('৫টি পাঠ শেষ করো');
        expect(next[0]!.get('svg').classes()).toContain('badge-icon--open');
        // Never another child, a position or a comparison.
        expect(wrapper.text()).not.toMatch(/র‍্যাংক|মেধাক্রম|প্রথম হয়েছ|%/);
    });

    it('invites the first badge when none is earned yet', () => {
        const { wrapper } = mountWithApp(BadgeGrid, {
            locale: 'en',
            props: { badges: [], next: ['first_lesson'] },
        });

        expect(wrapper.text()).toContain('Finish your first lesson to get your first badge!');
        expect(wrapper.text()).toContain('First lesson finished');
        expect(wrapper.text()).not.toMatch(/\b(rank|ranked|ranking|leaderboard|beat)\b/i);
    });

    it('writes the number on a count medal in the interface language’s digits', () => {
        const count = (locale: 'bn' | 'en') =>
            mountWithApp(BadgeIcon, { locale, props: { badge: 'streak_30' } })
                .wrapper.get('.badge-icon__count')
                .text();

        expect(count('bn')).toBe('৩০');
        expect(count('en')).toBe('30');
        expect(
            mountWithApp(BadgeIcon, { props: { badge: 'first_lesson' } })
                .wrapper.find('.badge-icon__count')
                .exists(),
        ).toBe(false);
    });
});
