import { describe, expect, it } from 'vitest';

import StateCounts from '@/components/insights/StateCounts.vue';
import { mountWithApp } from '@/test-utils/mount';

const counts = { not_started: 26, learning: 3, provisional: 2, mastered: 1, struggling: 4 };

describe('StateCounts', () => {
    it('prints every count in text with Bengali digits, the bar being decoration only', () => {
        const { wrapper } = mountWithApp(StateCounts, { props: { counts, label: 'যুক্তবর্ণ চেনা' } });

        expect(wrapper.findAll('.state-counts__list li').map((item) => item.text())).toEqual([
            'সাহায্য দরকার: ৪ জন',
            'শিখছে: ৩ জন',
            'প্রায় পেরেছে: ২ জন',
            'পেরেছে: ১ জন',
            'এখনো শুরু হয়নি: ২৬ জন',
        ]);
        expect(wrapper.get('.state-bar').attributes('aria-hidden')).toBe('true');
        // Only non-zero states draw a segment, sized by their count.
        expect(wrapper.findAll('.state-bar__seg')).toHaveLength(5);
        expect(wrapper.get('.state-bar__seg.state--not_started').attributes('style')).toContain('flex-grow: 26');
    });

    it('shows the same numbers as a table behind an accessible toggle', async () => {
        const { wrapper } = mountWithApp(StateCounts, {
            props: { counts: { ...counts, mastered: 0 }, label: 'যুক্তবর্ণ চেনা' },
            attachTo: document.body,
        });
        const toggle = wrapper.get('[data-testid="state-table-toggle"]');
        const table = wrapper.get('table');

        expect(toggle.text()).toBe('টেবিল হিসেবে দেখুন');
        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(toggle.attributes('aria-controls')).toBe(table.element.parentElement?.id);
        expect(table.isVisible()).toBe(false);

        await toggle.trigger('click');

        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(toggle.text()).toBe('টেবিল লুকান');
        expect(table.isVisible()).toBe(true);
        expect(table.get('caption').text()).toBe('যুক্তবর্ণ চেনা: শিশুদের অবস্থা');
        expect(table.findAll('th[scope="col"]')).toHaveLength(2);
        expect(table.findAll('tbody tr').map((row) => row.text())).toEqual([
            'সাহায্য দরকার৪',
            'শিখছে৩',
            'প্রায় পেরেছে২',
            'পেরেছে০',
            'এখনো শুরু হয়নি২৬',
            'শিশু৩৫',
        ]);
        expect(wrapper.findAll('.state-bar__seg')).toHaveLength(4);
        wrapper.unmount();
    });

    it('uses Latin digits in English', () => {
        const { wrapper } = mountWithApp(StateCounts, { props: { counts, label: 'Joined letters' }, locale: 'en' });

        expect(wrapper.get('.state-counts__list li').text()).toBe('Needs help: 4');
    });
});
