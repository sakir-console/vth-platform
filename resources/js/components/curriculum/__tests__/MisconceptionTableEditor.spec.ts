import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { reactive } from 'vue';

import CurriculumDocumentEditor from '@/components/curriculum/CurriculumDocumentEditor.vue';
import {
    type CurriculumDraft,
    documentInput,
    draftFromVersion,
    problemFieldPaths,
} from '@/components/curriculum/draft';
import MisconceptionTableEditor from '@/components/curriculum/MisconceptionTableEditor.vue';
import OutlineView from '@/components/curriculum/OutlineView.vue';
import {
    makeInReviewVersion,
    makeVersionDetail,
    makeVersionMisconception,
    MISCONCEPTION_ONE_ID,
} from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

function setup(misconceptions = [makeVersionMisconception(1)], errors: Record<string, string> = {}, locale = 'en') {
    const draft = reactive(draftFromVersion(makeVersionDetail({ misconceptions }))) as CurriculumDraft;
    const { wrapper } = mountWithApp(MisconceptionTableEditor, {
        locale: locale as 'bn' | 'en',
        attachTo: document.body,
        props: { draft, errors },
    });

    return { draft, wrapper };
}

const rows = (wrapper: ReturnType<typeof setup>['wrapper']) => wrapper.findAll('[data-testid="misconception-row"]');

describe('MisconceptionTableEditor', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('loads the catalogue and always sends it, naming the concept by its key', () => {
        const { draft, wrapper } = setup([makeVersionMisconception(1), makeVersionMisconception(3)]);

        expect(rows(wrapper)).toHaveLength(2);
        expect((rows(wrapper)[1]!.get('select').element as HTMLSelectElement).selectedOptions[0]!.text).toBe('নামতা');
        expect(documentInput(draft, 3).misconceptions).toEqual([
            {
                key: 'test_mistake_1',
                concept: 'test_multiplication',
                title: { bn: 'গুণকে যোগ ভাবা', en: null },
                learner_title: { bn: 'গুণ আর যোগ আলাদা করে চেনা', en: null },
                teacher_tip: { bn: 'বস্তু সাজিয়ে সারি গুনতে দিন।', en: null },
                guardian_tip: { bn: 'বাসায় চামচ সাজিয়ে গুনে দেখুন।', en: null },
            },
            expect.objectContaining({ key: 'test_mistake_3', concept: 'test_times_tables' }),
        ]);
        // An empty catalogue is sent as an empty list, never left out.
        expect(documentInput(draftFromVersion(makeVersionDetail()), 3).misconceptions).toEqual([]);
    });

    it('adds a row with every text in both languages, counters and the child-name hint', async () => {
        const { draft, wrapper } = setup([], {}, 'bn');

        await wrapper.get('[data-action="add-misconception"]').trigger('click');
        await flushPromises();
        const row = rows(wrapper)[0]!;

        expect(draft.misconceptions).toHaveLength(1);
        expect(wrapper.get('[data-testid="misconception-announcement"]').text()).toBe('ভুলের ধরন ১ যোগ করা হয়েছে।');
        for (const field of ['title', 'learner_title', 'teacher_tip', 'guardian_tip']) {
            expect(row.find(`[name="misconception_${field}_bn"]`).exists()).toBe(true);
            expect(row.find(`[name="misconception_${field}_en"]`).exists()).toBe(true);
        }
        expect(row.text()).toContain('শিশুর জন্য নাম: যে দক্ষতা অনুশীলন করবে, শিশুকে কোনো তকমা নয়');
        expect(row.get('[name="misconception_learner_title_bn"]').attributes('maxlength')).toBe('80');
        expect(row.get('[name="misconception_teacher_tip_bn"]').attributes('maxlength')).toBe('400');

        await row.get('[name="misconception_key"]').setValue('test_new_mistake');
        await row.get('select').setValue(draft.concepts[1]!.uid);
        await row.get('[name="misconception_title_bn"]').setValue('নতুন ভুল');
        await row.get('[name="misconception_learner_title_bn"]').setValue('নামতা');
        expect(row.text()).toContain('৮০টির মধ্যে ৫টি অক্ষর।');

        expect(documentInput(draft, 3).misconceptions![0]).toEqual({
            key: 'test_new_mistake',
            concept: 'test_times_tables',
            title: { bn: 'নতুন ভুল', en: null },
            learner_title: { bn: 'নামতা', en: null },
            teacher_tip: { bn: null, en: null },
            guardian_tip: { bn: null, en: null },
        });
    });

    it('moves and removes rows with buttons and announcements', async () => {
        const { draft, wrapper } = setup([makeVersionMisconception(1), makeVersionMisconception(2)]);

        await wrapper.find('button[aria-label="Move সারি আর কলাম গুলিয়ে ফেলা up"]').trigger('click');
        await flushPromises();
        expect(draft.misconceptions.map((entry) => entry.key)).toEqual(['test_mistake_2', 'test_mistake_1']);
        expect(wrapper.get('[data-testid="misconception-announcement"]').text()).toBe(
            'সারি আর কলাম গুলিয়ে ফেলা is now at position 1 of 2.',
        );

        await wrapper.find('button[aria-label="Remove গুণকে যোগ ভাবা"]').trigger('click');
        await flushPromises();
        expect(draft.misconceptions.map((entry) => entry.key)).toEqual(['test_mistake_2']);
        expect(wrapper.get('[data-testid="misconception-announcement"]').text()).toBe('গুণকে যোগ ভাবা removed.');
    });

    it('drops a concept’s misconceptions with the concept', async () => {
        const { draft } = setup([makeVersionMisconception(1), makeVersionMisconception(3)]);
        const { removeConcept } = await import('@/components/curriculum/draft');

        removeConcept(draft, draft.concepts[1]!.uid);
        expect(documentInput(draft, 3).misconceptions!.map((entry) => entry.key)).toEqual(['test_mistake_1']);
    });

    it('warns when a concept has more than six misconceptions', () => {
        const many = Array.from({ length: 7 }, (_, index) =>
            makeVersionMisconception(index + 4, { key: `test_many_${index}`, concept: 'test_multiplication' }),
        );
        const { wrapper } = setup(many);

        expect(rows(wrapper)[0]!.text()).toContain('A concept can have at most 6 mistakes.');
    });

    it('shows server errors at their fields and marks a missing Bangla text after a refused submit', () => {
        const { wrapper } = setup([makeVersionMisconception(1)], {
            'misconceptions.0.key': 'The key format is invalid.',
        });

        expect(wrapper.get('[name="misconception_key"]').attributes('aria-invalid')).toBe('true');
        expect(wrapper.text()).toContain('The key format is invalid.');

        const version = makeVersionDetail({
            misconceptions: [makeVersionMisconception(1, { guardian_tip: { bn: null, en: null } })],
        });
        const draft = draftFromVersion(version);
        expect(
            problemFieldPaths(
                { code: 'misconception_texts_missing', learning_misconception_id: MISCONCEPTION_ONE_ID, locale: 'bn' },
                version,
                draft,
            ),
        ).toEqual(['misconceptions.0.guardian_tip.bn']);
    });

    it('is part of the document editor, and read-only in the outline view', () => {
        const draft = reactive(
            draftFromVersion(makeVersionDetail({ misconceptions: [makeVersionMisconception(1)] })),
        ) as CurriculumDraft;
        const editor = mountWithApp(CurriculumDocumentEditor, { props: { draft } }).wrapper;
        expect(editor.find('[data-testid="misconception-editor"]').exists()).toBe(true);

        const view = mountWithApp(OutlineView, {
            props: { version: makeInReviewVersion({ misconceptions: [makeVersionMisconception(1)] }) },
        }).wrapper;
        expect(view.find('[data-testid="misconception-editor"]').exists()).toBe(false);
        expect(view.findAll('[data-testid="misconception-view-row"]')).toHaveLength(1);
        expect(view.get('[data-testid="misconception-view"]').text()).toContain('শিশুর জন্য নাম');
        expect(view.get('[data-testid="misconception-view"]').text()).toContain('গুণ আর যোগ আলাদা করে চেনা');
        expect(view.find('input, select, textarea').exists()).toBe(false);
    });
});
