import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';

import { documentInput, draftFromVersion } from '@/components/curriculum/draft';
import OutlineEditor from '@/components/curriculum/OutlineEditor.vue';
import { makeVersionDetail, TOPIC_NODE_ID, TOPIC_NODE_TWO_ID } from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

function setup(errors: Record<string, string> = {}) {
    const draft = reactive(draftFromVersion(makeVersionDetail()));
    const { wrapper } = mountWithApp(OutlineEditor, {
        locale: 'en',
        attachTo: document.body,
        props: { draft, errors },
    });

    return { draft, wrapper };
}

function button(wrapper: VueWrapper, label: string, index = 0) {
    const found = wrapper.findAll('button').filter((candidate) => candidate.text() === label);

    if (found[index] === undefined) {
        throw new Error(`No button "${label}"`);
    }

    return found[index];
}

async function announced(wrapper: VueWrapper): Promise<string> {
    await flushPromises();

    return wrapper.get('[data-testid="outline-announcement"]').text();
}

describe('OutlineEditor', () => {
    it('moves topics with buttons and announces the new position', async () => {
        const { draft, wrapper } = setup();

        const moveDown = wrapper.find('button[aria-label="Move পরীক্ষামূলক বিষয় ১ down"]');
        await moveDown.trigger('click');

        expect(draft.chapters[0]!.topics.map((topic) => topic.id)).toEqual([TOPIC_NODE_TWO_ID, TOPIC_NODE_ID]);
        expect(await announced(wrapper)).toBe('পরীক্ষামূলক বিষয় ১ is now at position 2 of 2.');
        // The first row cannot move further up, the last cannot move down.
        expect(button(wrapper, 'Move up', 1).attributes('disabled')).toBeDefined();
        expect(button(wrapper, 'Move up', 2).attributes('disabled')).toBeUndefined();
        expect(button(wrapper, 'Move down', 2).attributes('disabled')).toBeDefined();
    });

    it('adds a chapter with the next number, focuses it and reorders chapters', async () => {
        const { draft, wrapper } = setup();

        await wrapper
            .findAll('button')
            .find((candidate) => candidate.text() === 'Add a chapter')!
            .trigger('click');
        await flushPromises();

        expect(draft.chapters).toHaveLength(2);
        expect(draft.chapters[1]!.number).toBe('5');
        expect(await announced(wrapper)).toBe('Chapter 5 has been added.');
        expect((document.activeElement as HTMLInputElement | null)?.value).toBe('5');

        await wrapper.find('button[aria-label="Move Chapter 5 up"]').trigger('click');
        expect(draft.chapters.map((chapter) => chapter.number)).toEqual(['5', '4']);
        expect(await announced(wrapper)).toBe('Chapter 5 is now at position 1 of 2.');
    });

    it('accepts Bengali digits for pages and problems and sends Latin numbers', async () => {
        const { draft, wrapper } = setup();
        const secondTopic = wrapper.findAll('fieldset.studio-row--topic')[1]!;

        await secondTopic.get('input[name="topic_title_bn"]').setValue('পরীক্ষামূলক বিষয় ২');
        await secondTopic.get('input[name="topic_page_start"]').setValue('৩০');
        await secondTopic
            .findAll('button')
            .find((candidate) => candidate.text() === 'Add a problem')!
            .trigger('click');
        await secondTopic.get('input[name="exercise_page"]').setValue('৩২');
        await secondTopic.get('input[name="exercise_label"]').setValue('অনুশীলনী ৫');

        const input = documentInput(draft, 3);
        const topic = input.chapters[0]!.topics[1]!;

        expect(topic.title).toEqual({ bn: 'পরীক্ষামূলক বিষয় ২', en: null });
        expect(topic.page_start).toBe(30);
        expect(topic.exercises).toEqual([{ id: null, page_number: 32, label: 'অনুশীলনী 5' }]);
    });

    it('links a concept to a topic by key and removes rows', async () => {
        const { draft, wrapper } = setup();
        const secondTopic = wrapper.findAll('fieldset.studio-row--topic')[1]!;

        await secondTopic
            .findAll('button')
            .find((candidate) => candidate.text() === 'Link a concept')!
            .trigger('click');
        await secondTopic.get('select[name="topic_concept"]').setValue(draft.concepts[0]!.uid);
        await secondTopic.get('select[name="topic_relation"]').setValue('introduces');

        expect(documentInput(draft, 3).chapters[0]!.topics[1]!.concepts).toEqual([
            { key: 'test_multiplication', relation: 'introduces' },
        ]);

        await wrapper.find('button[aria-label="Remove পরীক্ষামূলক বিষয় ১"]').trigger('click');
        expect(draft.chapters[0]!.topics.map((topic) => topic.id)).toEqual([TOPIC_NODE_TWO_ID]);
        expect(await announced(wrapper)).toBe('পরীক্ষামূলক বিষয় ১ has been removed.');

        await wrapper.find('button[aria-label="Remove Chapter 4"]').trigger('click');
        expect(draft.chapters).toEqual([]);
        expect(wrapper.text()).toContain('There are no chapters yet.');
    });

    it('shows a server error at the field its path names', () => {
        const { wrapper } = setup({ 'chapters.0.topics.1.title.bn': 'The Bangla title is required.' });
        const field = wrapper.findAll('fieldset.studio-row--topic')[1]!.get('input[name="topic_title_bn"]');

        expect(field.attributes('aria-invalid')).toBe('true');
        const errorId = field.attributes('aria-describedby')!.split(' ').at(-1)!;
        expect(wrapper.get(`#${errorId}`).text()).toBe('The Bangla title is required.');
    });

    it('keeps keyboard focus on the moved row and moves it to the Add button after a removal', async () => {
        const { wrapper } = setup();
        const focused = () => document.activeElement as HTMLElement | null;

        await wrapper
            .findAll('button')
            .find((candidate) => candidate.text() === 'Add a chapter')!
            .trigger('click');
        await flushPromises();

        const up = wrapper.get('button[aria-label="Move Chapter 5 up"]');
        (up.element as HTMLButtonElement).focus();
        await up.trigger('click');
        await flushPromises();
        // Chapter 5 is now first: its Move up is disabled, so focus is on its Move down.
        expect(focused()?.getAttribute('aria-label')).toBe('Move Chapter 5 down');

        const topicDown = wrapper.get('button[aria-label="Move পরীক্ষামূলক বিষয় ১ down"]');
        await topicDown.trigger('click');
        await flushPromises();
        expect(focused()?.getAttribute('aria-label')).toBe('Move পরীক্ষামূলক বিষয় ১ up');

        await wrapper.get('button[aria-label="Remove পরীক্ষামূলক বিষয় ১"]').trigger('click');
        await flushPromises();
        expect(focused()?.textContent?.trim()).toBe('Add a topic');
        expect(focused()?.closest('fieldset')?.querySelector('legend')?.textContent).toContain('Chapter 4');

        await wrapper.get('button[aria-label="Remove Chapter 4"]').trigger('click');
        await flushPromises();
        expect(focused()?.textContent?.trim()).toBe('Add a chapter');
        wrapper.unmount();
    });
});
