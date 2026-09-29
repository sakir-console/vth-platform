import { describe, expect, it } from 'vitest';

import type { LearnerRewards } from '@/api/learning';
import StreakStrip from '@/components/learning/rewards/StreakStrip.vue';
import { LEARNING_TODAY, LEARNING_WEEK, makeLearnerRewards } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

function streak(overrides: Partial<LearnerRewards['streak']> = {}): LearnerRewards['streak'] {
    return { ...makeLearnerRewards().streak, ...overrides };
}

describe('StreakStrip', () => {
    it('marks the seven days as studied, rest or not yet, each as icon + text', () => {
        const days = LEARNING_WEEK.map((date, index) => ({
            date,
            studied: index === 4 || index === 6,
            rest: index === 5,
        }));
        const { wrapper } = mountWithApp(StreakStrip, {
            props: { streak: streak({ current: 2, best: 4, days }), today: LEARNING_TODAY },
        });
        const strip = wrapper.get('[data-testid="streak-strip"]');
        const marks = strip.findAll('.streak-day');

        expect(marks).toHaveLength(7);
        expect(marks.map((day) => day.attributes('data-mark'))).toEqual([
            'notYet',
            'notYet',
            'notYet',
            'notYet',
            'studied',
            'rest',
            'studied',
        ]);
        expect(marks[4]!.get('.streak-day__text').text()).toBe('শিখেছ');
        expect(marks[5]!.get('.streak-day__text').text()).toBe('বিশ্রাম');
        expect(marks[0]!.get('.streak-day__text').text()).toBe('এখনো নয়');
        expect(marks.every((day) => day.get('svg').attributes('aria-hidden') === 'true')).toBe(true);
        expect(marks[6]!.attributes('aria-current')).toBe('date');
        expect(strip.text()).toContain('টানা ২ দিন শিখেছ');
        expect(strip.text()).toContain('সবচেয়ে লম্বা ধারা: ৪ দিন');
        expect(strip.text()).toContain('বিশ্রামের দিনে না শিখলেও ধারা থামে না');
        expect(strip.text()).toContain('আজ শিখেছ');
    });

    it('says "not yet today" for today before any study', () => {
        const days = LEARNING_WEEK.map((date) => ({ date, studied: false, rest: false }));
        const { wrapper } = mountWithApp(StreakStrip, {
            locale: 'en',
            props: { streak: streak({ current: 1, best: 1, studied_today: false, days }), today: LEARNING_TODAY },
        });

        expect(wrapper.findAll('.streak-day')[6]!.get('.streak-day__text').text()).toBe('Still to come today');
    });

    it('shows a broken run of days only as an invitation to start again', () => {
        const days = LEARNING_WEEK.map((date) => ({ date, studied: false, rest: false }));
        const { wrapper } = mountWithApp(StreakStrip, {
            props: { streak: streak({ current: 0, best: 5, studied_today: false, days }), today: LEARNING_TODAY },
        });
        const text = wrapper.text();

        expect(text).toContain('আজ থেকে নতুন করে শুরু করো');
        expect(text).not.toContain('টানা ০ দিন');
        expect(text).not.toContain('সবচেয়ে লম্বা');
        expect(text).not.toMatch(/হারিয়েছ|হারিয়ে|ভেঙে/);
    });

    it('invites a child who never had a day in a row to a first day, not to start again', () => {
        const days = LEARNING_WEEK.map((date) => ({ date, studied: false, rest: false }));
        const { wrapper } = mountWithApp(StreakStrip, {
            props: { streak: streak({ current: 0, best: 0, studied_today: false, days }), today: LEARNING_TODAY },
        });
        const text = wrapper.text();

        expect(text).toContain('আজ তোমার প্রথম শেখার দিন হোক!');
        expect(text).not.toContain('নতুন করে শুরু');
    });
});
