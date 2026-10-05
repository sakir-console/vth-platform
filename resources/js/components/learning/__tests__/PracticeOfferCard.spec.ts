import { describe, expect, it } from 'vitest';

import PracticeOfferCard from '@/components/learning/PracticeOfferCard.vue';
import {
    LEARNING_CLASS_SUBJECT_ID,
    LEARNING_INSTITUTE_ID,
    makeLearnerMisconception,
    makePracticeOffer,
    MISCONCEPTION_ID,
    RUN_ID,
} from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

const base = `/student/${LEARNING_INSTITUTE_ID}/learn`;

function mountOffer(offer = makePracticeOffer(), locale: 'bn' | 'en' = 'bn') {
    return mountWithApp(PracticeOfferCard, { locale, props: { offer, instituteId: LEARNING_INSTITUTE_ID } }).wrapper;
}

describe('PracticeOfferCard', () => {
    it('reads "৩ মিনিটের অনুশীলন" with the child-facing title and starts through the launcher', () => {
        const wrapper = mountOffer();

        expect(wrapper.text()).toContain('৩ মিনিটের অনুশীলন');
        expect(wrapper.text()).toContain('চলো ‘ক্ষ আর ক্ত আলাদা করে চেনা’ আরেকটু অনুশীলন করি');
        expect(wrapper.get('span[lang="bn"]').text()).toBe('ক্ষ আর ক্ত আলাদা করে চেনা');
        const link = wrapper.get('[data-testid="practice-offer-go"]');
        expect(link.text()).toBe('অনুশীলন শুরু করো');
        expect(link.attributes('href')).toBe(
            `${base}/subjects/${LEARNING_CLASS_SUBJECT_ID}/practice/${MISCONCEPTION_ID}`,
        );
    });

    it('continues an open practice run directly', () => {
        const wrapper = mountOffer(makePracticeOffer({ open_run_id: RUN_ID }));

        const link = wrapper.get('[data-testid="practice-offer-go"]');
        expect(link.text()).toBe('অনুশীলন চালিয়ে যাও');
        expect(link.attributes('href')).toBe(`${base}/runs/${RUN_ID}`);
    });

    it('says calmly that today’s practice is done, or that today had plenty, with no button', () => {
        const today = mountOffer(makePracticeOffer({ available: false, reason: 'practised_today' }));
        expect(today.get('[data-testid="practice-offer-wait"]').text()).toBe('আজকের অনুশীলন হয়ে গেছে — কাল আবার দেখব');
        expect(today.find('[data-testid="practice-offer-go"]').exists()).toBe(false);
        expect(today.find('[role="alert"]').exists()).toBe(false);

        const limit = mountOffer(makePracticeOffer({ available: false, reason: 'daily_limit' }));
        expect(limit.get('[data-testid="practice-offer-wait"]').text()).toBe('আজ অনেক অনুশীলন হলো!');
        expect(limit.find('[data-testid="practice-offer-go"]').exists()).toBe(false);
    });

    it('reads in English with Latin digits and keeps the title’s own language', () => {
        const wrapper = mountOffer(
            makePracticeOffer({ estimated_minutes: 4, misconception: makeLearnerMisconception() }),
            'en',
        );

        expect(wrapper.text()).toContain('4-minute practice');
        expect(wrapper.get('span[lang="bn"]').text()).toBe('ক্ষ আর ক্ত আলাদা করে চেনা');
    });
});
