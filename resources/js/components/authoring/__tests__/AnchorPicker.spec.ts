import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { defineComponent, h, reactive } from 'vue';

import type { ContentAnchor } from '@/api/contentTypes';
import type { CurriculumVersionDetail } from '@/api/curriculum';
import AnchorPicker from '@/components/authoring/AnchorPicker.vue';
import {
    CONCEPT_MULTIPLY_ID,
    CONCEPT_TABLES_ID,
    EXERCISE_NODE_ID,
    makeVersionDetail,
    TOPIC_NODE_ID,
    TOPIC_NODE_TWO_ID,
} from '@/test-utils/curriculum';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

function mountPicker(
    anchor: ContentAnchor,
    outline: CurriculumVersionDetail | null = makeVersionDetail(),
    errors: Record<string, string> = {},
) {
    const state = reactive({ topic: '', exercise: '', concepts: [] as string[] });
    const Host = defineComponent({
        render: () =>
            h(AnchorPicker, {
                outline,
                anchor,
                errors,
                topic: state.topic,
                exercise: state.exercise,
                concepts: state.concepts,
                'onUpdate:topic': (value: string) => (state.topic = value),
                'onUpdate:exercise': (value: string) => (state.exercise = value),
                'onUpdate:concepts': (value: string[]) => (state.concepts = value),
            }),
    });

    return { ...mountWithApp(Host, { locale: 'en', attachTo: document.body }), state };
}

describe('AnchorPicker', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('offers the topics by chapter, then only the problems of the chosen topic', async () => {
        const { wrapper, state } = mountPicker('topic');
        const topic = wrapper.get('select[name="curriculum_topic_id"]');
        const exercise = wrapper.get('select[name="curriculum_exercise_id"]');

        expect(topic.get('optgroup').attributes('label')).toBe('Chapter 4: পরীক্ষামূলক অধ্যায় ৪');
        expect(topic.findAll('option').map((option) => option.text())).toEqual([
            'Choose a topic',
            'পরীক্ষামূলক বিষয় ১ (Pages 26–29)',
            'Topic 2 (Pages 30–35)',
        ]);
        expect(exercise.attributes('disabled')).toBeDefined();

        await topic.setValue(TOPIC_NODE_ID);
        expect(exercise.attributes('disabled')).toBeUndefined();
        expect(exercise.findAll('option').map((option) => option.text())).toEqual([
            'No particular problem',
            'Page 28 · Problem 3',
        ]);
        await exercise.setValue(EXERCISE_NODE_ID);
        expect(state).toMatchObject({ topic: TOPIC_NODE_ID, exercise: EXERCISE_NODE_ID });

        // A problem of another topic is never kept.
        await topic.setValue(TOPIC_NODE_TWO_ID);
        expect(state.exercise).toBe('');
        wrapper.unmount();
    });

    it('marks the concepts of the chosen topic and allows at most ten', async () => {
        const outline = makeVersionDetail({
            concepts: Array.from({ length: 11 }, (_, index) => ({
                learning_concept_id: index === 0 ? CONCEPT_MULTIPLY_ID : fixtureId('CNCPT', index + 10),
                key: index === 0 ? 'test_multiplication' : `test_concept_${index}`,
                role: 'taught' as const,
                level_number: null,
                position: index + 1,
                name: { bn: index === 0 ? 'গুণ' : `ধারণা ${index}`, en: null },
                description: { bn: null, en: null },
            })),
        });
        const { wrapper, state } = mountPicker('topic', outline);

        await wrapper.get('select[name="curriculum_topic_id"]').setValue(TOPIC_NODE_ID);
        const labels = wrapper.findAll('fieldset label');
        expect(labels[0]!.text()).toContain('in this topic');
        expect(labels[1]!.text()).not.toContain('in this topic');

        const boxes = wrapper.findAll('input[type="checkbox"]');
        for (const box of boxes.slice(0, 10)) {
            await box.setValue(true);
        }

        expect(state.concepts).toHaveLength(10);
        expect(state.concepts[0]).toBe(CONCEPT_MULTIPLY_ID);
        expect(boxes[10]!.attributes('disabled')).toBeDefined();

        await boxes[0]!.setValue(false);
        expect(state.concepts).not.toContain(CONCEPT_MULTIPLY_ID);
        expect(boxes[10]!.attributes('disabled')).toBeUndefined();
        wrapper.unmount();
    });

    it('asks only for concepts when the lesson belongs to a concept, and shows their error', async () => {
        const { wrapper, state } = mountPicker('concept', makeVersionDetail(), {
            'learning_concept_ids.0': 'This concept is not in the curriculum version.',
        });

        expect(wrapper.find('select[name="curriculum_topic_id"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('The lesson is shown under each chosen concept');
        expect(wrapper.text()).toContain('This concept is not in the curriculum version.');

        await wrapper.get(`input[value="${CONCEPT_TABLES_ID}"]`).setValue(true);
        expect(state.concepts).toEqual([CONCEPT_TABLES_ID]);
        wrapper.unmount();
    });

    it('says when the current curriculum version is not available', () => {
        const { wrapper } = mountPicker('topic', null);

        expect(wrapper.text()).toContain('The topics and concepts of the current curriculum version are not available');
        expect(wrapper.find('select').exists()).toBe(false);
        wrapper.unmount();
    });
});
