import { beforeEach, describe, expect, it } from 'vitest';
import { defineComponent, h, reactive } from 'vue';

import { documentInput, draftFromVersion, type LessonDraft } from '@/components/authoring/draft';
import PracticeTargetField from '@/components/authoring/PracticeTargetField.vue';
import { makeAvailableMisconception, makeContentVersion } from '@/test-utils/content';
import {
    CONCEPT_TABLES_ID,
    MISCONCEPTION_ONE_ID,
    MISCONCEPTION_THREE_ID,
    MISCONCEPTION_TWO_ID,
} from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

const AVAILABLE = [makeAvailableMisconception(1), makeAvailableMisconception(3)];

function practiceDraft(target: string | null): LessonDraft {
    return reactive(
        draftFromVersion(
            makeContentVersion({
                kind: 'practice',
                anchor: 'concept',
                estimated_minutes: 5,
                practice_target: target === null ? null : { learning_misconception_id: target },
                available_misconceptions: AVAILABLE,
            }),
        ),
    ) as LessonDraft;
}

function mountField(draft: LessonDraft, props: Record<string, unknown> = {}, locale: 'bn' | 'en' = 'bn') {
    return mountWithApp(
        defineComponent({
            render: () =>
                h(PracticeTargetField, {
                    modelValue: draft.practice_target,
                    'onUpdate:modelValue': (value: string) => {
                        draft.practice_target = value;
                    },
                    misconceptions: AVAILABLE,
                    conceptIds: draft.learning_concept_ids,
                    ...props,
                }),
        }),
        { locale, attachTo: document.body },
    ).wrapper;
}

describe('PracticeTargetField', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('chooses the target from the available misconceptions and sends it', async () => {
        const draft = practiceDraft(null);
        const wrapper = mountField(draft);
        const select = wrapper.get('[data-testid="practice-target-select"]');

        expect(documentInput(draft, 3).practice_target).toBeNull();
        expect(select.findAll('option').map((option) => option.text())).toEqual([
            'ভুল ধারণা বেছে নিন',
            'গুণকে যোগ ভাবা',
            'নামতা বাদ দিয়ে গোনা',
        ]);

        await select.setValue(MISCONCEPTION_THREE_ID);
        expect(documentInput(draft, 3).practice_target).toEqual({ learning_misconception_id: MISCONCEPTION_THREE_ID });
        expect(wrapper.get('[data-testid="practice-target-learner"]').text()).toContain('শিশু দেখবে:');
    });

    it('shows a target the current edition dropped as "will be dropped on save" and sends null', () => {
        const draft = practiceDraft(MISCONCEPTION_TWO_ID);
        const wrapper = mountField(draft);

        expect((wrapper.get('select').element as HTMLSelectElement).value).toBe(MISCONCEPTION_TWO_ID);
        expect(wrapper.text()).toContain('সংরক্ষণ করলে বাদ যাবে');
        expect(documentInput(draft, 3).practice_target).toBeNull();
    });

    it('puts the misconceptions of the set’s own concepts first', () => {
        const draft = practiceDraft(MISCONCEPTION_ONE_ID);
        const wrapper = mountField(draft, { conceptIds: [CONCEPT_TABLES_ID] }, 'en');

        expect(
            wrapper
                .findAll('option')
                .slice(1)
                .map((option) => option.attributes('value')),
        ).toEqual([MISCONCEPTION_THREE_ID, MISCONCEPTION_ONE_ID]);
        expect(wrapper.text()).toContain('Once published, a practice set keeps its target.');
    });

    it('shows the server error for the target', () => {
        const draft = practiceDraft(MISCONCEPTION_ONE_ID);
        const wrapper = mountField(draft, { errors: { practice_target: 'The target cannot change.' } }, 'en');

        expect(wrapper.get('select').attributes('aria-invalid')).toBe('true');
        expect(wrapper.text()).toContain('The target cannot change.');
    });

    it('never sends a target for a lesson', () => {
        const lesson = draftFromVersion(makeContentVersion({ available_misconceptions: AVAILABLE }));
        lesson.practice_target = MISCONCEPTION_ONE_ID;

        expect(documentInput(lesson, 3)).not.toHaveProperty('practice_target');
    });
});
