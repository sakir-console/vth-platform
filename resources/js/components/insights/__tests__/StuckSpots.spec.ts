import { describe, expect, it } from 'vitest';

import StuckSpots from '@/components/insights/StuckSpots.vue';
import { ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_INSTITUTE_ID } from '@/test-utils/assessments';
import { makeStuckSpot } from '@/test-utils/insights';
import { fixtureId, LESSON_CONTENT_ID } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

function mountSpots(spots = [makeStuckSpot()], min = 3) {
    return mountWithApp(StuckSpots, {
        props: { spots, days: 28, min, instituteId: ASSESSMENT_INSTITUTE_ID, assignmentId: ASSESSMENT_ASSIGNMENT_ID },
    });
}

describe('StuckSpots', () => {
    it('shows children and taps in text, never names, and links a lesson to the class lesson page', () => {
        const { wrapper } = mountSpots();
        const row = wrapper.get('[data-testid="stuck-spot"]');

        expect(wrapper.get('caption').text()).toBe('যে পাঠে বেশি ‘বুঝিনি’');
        expect(row.text()).toContain('৫ জন শিক্ষার্থী · ৯ বার');
        expect(row.get('a').text()).toBe('যুক্তবর্ণ চিনি');
        expect(row.get('a').attributes('href')).toBe(
            `/instructor/${ASSESSMENT_INSTITUTE_ID}/classes/${ASSESSMENT_ASSIGNMENT_ID}/lessons/${LESSON_CONTENT_ID}`,
        );
    });

    it('links a refresher but shows a practice spot without a link', () => {
        const { wrapper } = mountSpots([
            makeStuckSpot({ kind: 'refresher', content_id: fixtureId('CNTNT', 2), title: 'ঝালাই: যুক্তবর্ণ' }),
            makeStuckSpot({
                kind: 'practice',
                content_id: fixtureId('PRCT'),
                title: 'ক্ষ আর ক্ত অনুশীলন',
                students: 3,
            }),
        ]);
        const rows = wrapper.findAll('[data-testid="stuck-spot"]');

        expect(rows[0]!.find('a').exists()).toBe(true);
        expect(rows[0]!.text()).toContain('ঝালাই পাঠ');
        expect(rows[1]!.find('a').exists()).toBe(false);
        expect(rows[1]!.text()).toContain('ক্ষ আর ক্ত অনুশীলন');
        expect(rows[1]!.text()).toContain('অনুশীলন-সেট');
        expect(rows[1]!.text()).toContain('৩ জন শিক্ষার্থী');
    });

    it('explains an empty list without a table', () => {
        const { wrapper } = mountSpots([]);

        expect(wrapper.find('table').exists()).toBe(false);
        expect(wrapper.text()).toBe('অন্তত ৩ জন শিশু ‘বুঝিনি’ চেপেছে এমন কোনো পাঠ গত ২৮ দিনে নেই।');
    });

    it('names the minimum the server applied, not a fixed number', () => {
        const { wrapper } = mountSpots([], 4);

        expect(wrapper.text()).toBe('অন্তত ৪ জন শিশু ‘বুঝিনি’ চেপেছে এমন কোনো পাঠ গত ২৮ দিনে নেই।');
    });
});
