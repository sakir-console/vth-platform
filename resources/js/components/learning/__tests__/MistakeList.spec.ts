import { describe, expect, it } from 'vitest';

import MistakeList from '@/components/learning/MistakeList.vue';
import { makeStaffMisconceptionRef } from '@/test-utils/assessments';
import {
    LEARNING_INSTITUTE_ID,
    makeLearnerMisconception,
    makeMistakeProgress,
    makePracticeOffer,
} from '@/test-utils/learning';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

describe('MistakeList', () => {
    it('lists the mistakes to practise with their practice card, then those no longer hard', () => {
        const fading = makeLearnerMisconception({
            learning_misconception_id: fixtureId('MSCN', 2),
            learner_title: 'দশক আর একক আলাদা করা',
        });
        const { wrapper } = mountWithApp(MistakeList, {
            props: {
                instituteId: LEARNING_INSTITUTE_ID,
                mistakes: [
                    makeMistakeProgress({ offer: makePracticeOffer({ estimated_minutes: 3 }) }),
                    makeMistakeProgress({ misconception: fading, state: 'fading', offer: null }),
                ],
            },
        });

        const titles = wrapper.findAll('.panel-card__title').map((title) => title.text());
        expect(titles).toEqual(['যা একটু অনুশীলন করব', 'যা এখন আর কঠিন লাগছে না']);
        const recurring = wrapper.get('[data-testid="mistake-recurring"]');
        expect(recurring.text()).toContain('ক্ষ আর ক্ত আলাদা করে চেনা');
        expect(recurring.text()).toContain('৩ মিনিটের অনুশীলন');
        expect(recurring.find('[data-testid="practice-offer"]').exists()).toBe(true);
        expect(wrapper.get('[data-testid="mistake-fading"]').text()).toBe('দশক আর একক আলাদা করা');
        expect(wrapper.get('[data-testid="mistake-fading"]').find('[data-testid="practice-offer"]').exists()).toBe(
            false,
        );
    });

    it('never shows the staff title, and shows nothing without mistakes', () => {
        const staff = makeStaffMisconceptionRef();
        const { wrapper } = mountWithApp(MistakeList, {
            props: { instituteId: LEARNING_INSTITUTE_ID, mistakes: [makeMistakeProgress({ offer: null })] },
        });

        expect(wrapper.text()).not.toContain(staff.title);
        expect(wrapper.find('[data-testid="practice-offer"]').exists()).toBe(false);

        const empty = mountWithApp(MistakeList, {
            props: { instituteId: LEARNING_INSTITUTE_ID, mistakes: [] },
        }).wrapper;
        expect(empty.find('[data-testid="mistake-list"]').exists()).toBe(false);
    });
});
