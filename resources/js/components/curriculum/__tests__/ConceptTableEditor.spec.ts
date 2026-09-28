import { flushPromises } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';

import ConceptTableEditor from '@/components/curriculum/ConceptTableEditor.vue';
import { documentInput, draftFromVersion } from '@/components/curriculum/draft';
import { makeVersionDetail } from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

function setup(errors: Record<string, string> = {}) {
    const draft = reactive(draftFromVersion(makeVersionDetail()));
    const { wrapper } = mountWithApp(ConceptTableEditor, {
        locale: 'en',
        attachTo: document.body,
        props: { draft, errors },
    });

    return { draft, wrapper };
}

describe('ConceptTableEditor', () => {
    it('adds a concept and asks for a class level only for foundation concepts', async () => {
        const { draft, wrapper } = setup();

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'Add a concept')!
            .trigger('click');
        await flushPromises();
        const row = wrapper.findAll('fieldset').at(2)!;

        expect(draft.concepts).toHaveLength(3);
        expect(wrapper.get('[data-testid="concept-announcement"]').text()).toBe('Concept 3 has been added.');
        expect(row.find('input[name="concept_level"]').exists()).toBe(false);

        await row.get('input[name="concept_key"]').setValue('test_division');
        await row.get('input[name="concept_name_bn"]').setValue('ভাগ');
        await row.get('select[name="concept_role"]').setValue('foundation');
        await row.get('input[name="concept_level"]').setValue('২');

        expect(documentInput(draft, 1).concepts[2]).toEqual({
            key: 'test_division',
            role: 'foundation',
            level_number: 2,
            name: { bn: 'ভাগ', en: null },
            description: { bn: null, en: null },
        });

        await row.get('select[name="concept_role"]').setValue('taught');
        expect(documentInput(draft, 1).concepts[2]!.level_number).toBeNull();
    });

    it('removes a concept together with its topic links and prerequisites', async () => {
        const { draft, wrapper } = setup();

        await wrapper.find('button[aria-label="Remove গুণ"]').trigger('click');
        await flushPromises();

        const input = documentInput(draft, 1);
        expect(input.concepts.map((concept) => concept.key)).toEqual(['test_times_tables']);
        expect(input.chapters[0]!.topics[0]!.concepts).toEqual([]);
        expect(input.prerequisites).toEqual([]);
        expect(wrapper.get('[data-testid="concept-announcement"]').text()).toBe('গুণ and its links have been removed.');
    });

    it('keeps topic links and prerequisites when a key is renamed, and orders concepts', async () => {
        const { draft, wrapper } = setup();

        await wrapper.findAll('input[name="concept_key"]')[1]!.setValue('test_tables');
        await wrapper.find('button[aria-label="Move নামতা up"]').trigger('click');
        await flushPromises();

        const input = documentInput(draft, 1);
        expect(input.concepts.map((concept) => concept.key)).toEqual(['test_tables', 'test_multiplication']);
        expect(input.prerequisites).toEqual([{ concept: 'test_multiplication', requires: 'test_tables' }]);
        expect(wrapper.get('[data-testid="concept-announcement"]').text()).toBe('নামতা is now at position 1 of 2.');
    });

    it('shows a server error on the concept key', () => {
        const { wrapper } = setup({ 'concepts.1.key': 'The key format is invalid.' });
        const key = wrapper.findAll('input[name="concept_key"]')[1]!;

        expect(key.attributes('aria-invalid')).toBe('true');
        expect(key.attributes('dir')).toBe('ltr');
        expect(wrapper.text()).toContain('The key format is invalid.');
    });

    it('keeps keyboard focus on a moved concept and moves it to Add after a removal', async () => {
        const { wrapper } = setup();
        const focused = () => document.activeElement as HTMLElement | null;

        await wrapper.get('button[aria-label="Move নামতা up"]').trigger('click');
        await flushPromises();
        // নামতা is now first, so its Move up is disabled and focus is on its Move down.
        expect(focused()?.getAttribute('aria-label')).toBe('Move নামতা down');

        await wrapper.get('button[aria-label="Remove গুণ"]').trigger('click');
        await flushPromises();
        expect(focused()?.textContent?.trim()).toBe('Add a concept');
        wrapper.unmount();
    });
});
