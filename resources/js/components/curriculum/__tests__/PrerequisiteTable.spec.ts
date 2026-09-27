import { flushPromises } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';

import { documentInput, draftFromVersion } from '@/components/curriculum/draft';
import PrerequisiteTable from '@/components/curriculum/PrerequisiteTable.vue';
import { makeVersionDetail } from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

function setup(props: { cycle?: string[] | null; errors?: Record<string, string> } = {}, locale: 'bn' | 'en' = 'en') {
    const draft = reactive(draftFromVersion(makeVersionDetail()));
    const { wrapper } = mountWithApp(PrerequisiteTable, { locale, props: { draft, ...props } });

    return { draft, wrapper };
}

describe('PrerequisiteTable', () => {
    it('lists, adds and removes edges between concepts', async () => {
        const { draft, wrapper } = setup();

        expect(wrapper.findAll('tbody tr')).toHaveLength(1);

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'Add a prerequisite')!
            .trigger('click');
        const row = wrapper.findAll('tbody tr')[1]!;
        await row.get('select[name="prerequisite_concept"]').setValue(draft.concepts[1]!.uid);
        await row.get('select[name="prerequisite_requires"]').setValue(draft.concepts[0]!.uid);

        expect(documentInput(draft, 1).prerequisites).toEqual([
            { concept: 'test_multiplication', requires: 'test_times_tables' },
            { concept: 'test_times_tables', requires: 'test_multiplication' },
        ]);

        await wrapper.find('button[aria-label="Remove the prerequisite “নামতা” of “গুণ”"]').trigger('click');
        await flushPromises();
        expect(documentInput(draft, 1).prerequisites).toEqual([
            { concept: 'test_times_tables', requires: 'test_multiplication' },
        ]);
        expect(wrapper.text()).toContain('Prerequisite 1 has been removed.');
    });

    it('names the concepts of a refused cycle', () => {
        const { wrapper } = setup({ cycle: ['test_multiplication', 'test_times_tables', 'test_multiplication'] }, 'bn');

        expect(wrapper.get('[data-testid="prerequisite-cycle"]').text()).toContain('গুণ → নামতা → গুণ');
        expect(wrapper.get('[data-testid="prerequisite-cycle"]').attributes('role')).toBe('alert');
    });

    it('falls back to the key for a concept that is no longer listed', () => {
        const { wrapper } = setup({ cycle: ['gone_concept', 'test_times_tables', 'gone_concept'] });

        expect(wrapper.get('[data-testid="prerequisite-cycle"]').text()).toContain(
            'gone_concept → নামতা → gone_concept',
        );
    });

    it('needs two concepts before an edge can be added', () => {
        const draft = reactive(draftFromVersion(makeVersionDetail({ concepts: [], prerequisites: [] })));
        const { wrapper } = mountWithApp(PrerequisiteTable, { locale: 'en', props: { draft } });

        expect(wrapper.text()).toContain('At least two concepts are needed to add a prerequisite.');
        expect(
            wrapper
                .findAll('button')
                .find((button) => button.text() === 'Add a prerequisite')!
                .attributes('disabled'),
        ).toBeDefined();
    });

    it('shows server errors on the edge they name', () => {
        const { wrapper } = setup({ errors: { 'prerequisites.0.requires': 'Choose a different concept.' } });

        expect(wrapper.get('select[name="prerequisite_requires"]').attributes('aria-invalid')).toBe('true');
        expect(wrapper.text()).toContain('Choose a different concept.');
    });
});
