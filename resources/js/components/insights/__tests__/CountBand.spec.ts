import { describe, expect, it } from 'vitest';

import CountBand from '@/components/insights/CountBand.vue';
import { makeCountBand } from '@/test-utils/insights';
import { mountWithApp } from '@/test-utils/mount';

describe('CountBand', () => {
    it('prints an exact count in text beside a decorative bar', () => {
        const { wrapper } = mountWithApp(CountBand, { props: { band: makeCountBand(7), of: 12 } });

        expect(wrapper.text()).toBe('৭ জন');
        expect(wrapper.get('.count-band__bar').attributes('aria-hidden')).toBe('true');
        expect(wrapper.get('.count-band__fill').attributes('style')).toContain('width: 58%');
    });

    it('reads "দেখানো হয় না" for a suppressed count, never a number, bar or range', () => {
        const { wrapper } = mountWithApp(CountBand, { props: { band: makeCountBand(null), of: 32 } });

        expect(wrapper.text()).toBe('দেখানো হয় না');
        expect(wrapper.find('.count-band__bar').exists()).toBe(false);
        expect(wrapper.text()).not.toMatch(/[0-9০-৯]/);
        expect(wrapper.text()).not.toContain('৫');
    });

    it('treats a suppressed flag as hidden even if a value slipped through', () => {
        const { wrapper } = mountWithApp(CountBand, { props: { band: { value: 3, suppressed: true } } });

        expect(wrapper.get('[data-testid="count-hidden"]').text()).toBe('দেখানো হয় না');
        expect(wrapper.text()).not.toContain('৩');
    });

    it('shows zero and the whole group exactly, and "Not shown" in English', () => {
        expect(mountWithApp(CountBand, { props: { band: makeCountBand(0) } }).wrapper.text()).toBe('০ জন');
        expect(mountWithApp(CountBand, { props: { band: makeCountBand(null) }, locale: 'en' }).wrapper.text()).toBe(
            'Not shown',
        );
    });
});
