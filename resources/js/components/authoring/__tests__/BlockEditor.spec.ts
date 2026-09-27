import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, reactive } from 'vue';

import type { Variant } from '@/api/contentTypes';
import BlockEditor from '@/components/authoring/BlockEditor.vue';
import {
    blockFrom,
    documentInput,
    type DraftBlock,
    draftFromVersion,
    emptyBlock,
    type LessonDraft,
} from '@/components/authoring/draft';
import LessonDocumentEditor from '@/components/authoring/LessonDocumentEditor.vue';
import { setContentApi } from '@/composables/useContentApi';
import { fakeContentApi, IMAGE_ID, makeContentVersion, primaryBlocks } from '@/test-utils/content';
import { makeVersionDetail } from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

function mountEditor(blocks: DraftBlock[], errors: Record<string, string> = {}, variant: Variant = 'primary') {
    const state = reactive({ blocks });
    const Host = defineComponent({
        render: () => h(BlockEditor, { blocks: state.blocks, variant, errors }),
    });

    return { ...mountWithApp(Host, { locale: 'en', attachTo: document.body }), state };
}

const legends = (wrapper: VueWrapper) =>
    wrapper.findAll('legend.authoring-block__legend').map((legend) => legend.text());
const announcement = (wrapper: VueWrapper) => wrapper.get('[data-testid="block-announcement"]').text();

function button(wrapper: VueWrapper, label: string) {
    const found = wrapper
        .findAll('button')
        .find((candidate) => candidate.text() === label || candidate.attributes('aria-label') === label);

    if (found === undefined) {
        throw new Error(`No button "${label}"`);
    }

    return found;
}

describe('BlockEditor', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        setContentApi(fakeContentApi());
    });

    afterEach(() => {
        setContentApi(null);
        vi.restoreAllMocks();
    });

    it('adds a block of the chosen type, announces it and focuses its first field', async () => {
        const { wrapper, state } = mountEditor([]);

        expect(wrapper.text()).toContain('This way of explaining has no blocks yet.');
        await wrapper.get('select[name="block_type"]').setValue('heading');
        await wrapper.get('[data-action="add-block"]').trigger('click');
        await flushPromises();

        expect(state.blocks.map((block) => block.type)).toEqual(['heading']);
        expect(legends(wrapper)).toEqual(['Block 1 of 1: Heading']);
        expect(announcement(wrapper)).toBe('Heading block added as block 1 of 1.');
        expect(document.activeElement).toBe(
            wrapper.get('[data-path="variants.primary.0.translations.bn.text"]').element,
        );
        wrapper.unmount();
    });

    it('moves blocks with buttons and announces the new position', async () => {
        const { wrapper, state } = mountEditor([emptyBlock('heading'), emptyBlock('paragraph')]);

        expect(button(wrapper, 'Move block 1 up').attributes('disabled')).toBeDefined();
        await button(wrapper, 'Move block 2 up').trigger('click');
        await flushPromises();

        expect(state.blocks.map((block) => block.type)).toEqual(['paragraph', 'heading']);
        expect(legends(wrapper)).toEqual(['Block 1 of 2: Paragraph', 'Block 2 of 2: Heading']);
        expect(announcement(wrapper)).toBe('Paragraph block moved to position 1 of 2.');
        // The moved block is now first, so focus stays on its other move button.
        expect(document.activeElement?.getAttribute('aria-label')).toBe('Move block 1 down');
        wrapper.unmount();
    });

    it('removes a block only after confirming', async () => {
        const { wrapper, state } = mountEditor([emptyBlock('heading'), emptyBlock('steps')]);

        await button(wrapper, 'Remove block 1').trigger('click');
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('Remove this block?');
        expect(dialog.text()).toContain('Block 1 (Heading)');

        await dialog
            .findAll('button')
            .find((candidate) => candidate.text() === 'Cancel')!
            .trigger('click');
        expect(state.blocks).toHaveLength(2);

        await button(wrapper, 'Remove block 1').trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();

        expect(state.blocks.map((block) => block.type)).toEqual(['steps']);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(announcement(wrapper)).toBe('Heading block 1 has been removed.');
        wrapper.unmount();
    });

    it('stacks English under Bangla once it is added, and removes it again', async () => {
        const { wrapper, state } = mountEditor([emptyBlock('callout')]);
        const toggle = wrapper.get('[data-action="toggle-english"]');

        expect(toggle.text()).toBe('Add English');
        expect(toggle.attributes('aria-expanded')).toBe('false');
        expect(wrapper.find('[data-path="variants.primary.0.translations.en.text"]').exists()).toBe(false);

        await toggle.trigger('click');
        await flushPromises();

        const english = wrapper.get('[data-path="variants.primary.0.translations.en.text"]');
        expect(english.attributes('lang')).toBe('en');
        expect(wrapper.get('[data-path="variants.primary.0.translations.bn.text"]').attributes('lang')).toBe('bn');
        expect(toggle.text()).toBe('Remove English');
        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(document.activeElement).toBe(english.element);
        await english.setValue('Remember this');
        expect(state.blocks[0]!.en?.text).toBe('Remember this');

        await toggle.trigger('click');
        expect(state.blocks[0]!.en).toBeNull();
        expect(announcement(wrapper)).toBe('English removed from block 1.');
        wrapper.unmount();
    });

    it('shows a server error at the field its path names', async () => {
        const { wrapper } = mountEditor([blockFrom(primaryBlocks()[2]!)], {
            'variants.primary.0.translations.bn.alt': 'The alternative text is required.',
            'variants.primary.0.type': 'The type of a block cannot change.',
        });

        const alt = wrapper.get('[data-path="variants.primary.0.translations.bn.alt"]');
        expect(alt.attributes('aria-invalid')).toBe('true');
        const describedBy = alt.attributes('aria-describedby')!.split(' ');
        const described = describedBy.map((id) => document.getElementById(id)?.textContent ?? '').join(' ');
        expect(described).toContain('The alternative text is required.');
        // An error about the block itself is shown on the block.
        expect(wrapper.get('.authoring-block__errors').text()).toBe('The type of a block cannot change.');
        wrapper.unmount();
    });
});

describe('LessonDocumentEditor', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        setContentApi(fakeContentApi());
    });

    afterEach(() => {
        setContentApi(null);
    });

    function mountDocument(draft: LessonDraft, errors: Record<string, string>) {
        return mountWithApp(LessonDocumentEditor, {
            locale: 'en',
            attachTo: document.body,
            props: {
                draft,
                errors,
                kind: 'lesson',
                anchor: 'topic',
                outline: makeVersionDetail(),
                media: makeContentVersion().media,
            },
        });
    }

    it('lists server errors by place and moves focus to the field, opening its tab', async () => {
        const version = makeContentVersion({
            variants: {
                primary: primaryBlocks(),
                simpler_words: [],
                drawing: [primaryBlocks()[2]!],
                real_life: [],
                small_steps: [],
            },
        });
        const draft = reactive(draftFromVersion(version)) as LessonDraft;
        const { wrapper } = mountDocument(draft, {
            'variants.drawing.0.translations.bn.alt': 'The alternative text is required.',
            'title.en': 'The English title is too long.',
        });
        await flushPromises();

        const items = wrapper.findAll('[data-testid="error-summary"] li').map((item) => item.text());
        expect(items).toEqual([
            'With drawings · Block 1 · Bangla · Alternative text: The alternative text is required.',
            'Title · English: The English title is too long.',
        ]);

        const drawingPanel = () =>
            wrapper.get('[data-path="variants.drawing"]').element.closest('[role="tabpanel"]') as HTMLElement;
        expect(drawingPanel().hidden).toBe(true);

        await wrapper.get('[data-target="variants.drawing.0.translations.bn.alt"]').trigger('click');
        await flushPromises();

        expect(drawingPanel().hidden).toBe(false);
        expect(document.activeElement).toBe(
            wrapper.get('[data-path="variants.drawing.0.translations.bn.alt"]').element,
        );
        // The chosen image keeps its label from the version's media list.
        expect(wrapper.get('[data-path="variants.drawing"]').text()).toContain('পরীক্ষার ছবি');
        wrapper.unmount();
    });

    it('sends the draft as typed blocks in the order shown', () => {
        const draft = draftFromVersion(makeContentVersion());
        draft.variants.primary[1]!.en = { ...draft.variants.primary[1]!.bn, spans: [] };
        const audio = emptyBlock('audio');
        audio.bn.transcript = 'অডিওর লিখিত রূপ';
        const empty = emptyBlock('audio');
        draft.variants.real_life.push(audio, empty);
        draft.page_start = '২৭';

        const input = documentInput(draft, 3);

        expect(input.version).toBe(3);
        expect(input.page_start).toBe(27);
        expect(input.variants.primary.map((block) => block.type)).toEqual(['heading', 'paragraph', 'image']);
        expect(input.variants.primary[1]).toMatchObject({
            type: 'paragraph',
            settings: {},
            image_media_id: null,
            translations: {
                bn: {
                    spans: [
                        { text: 'গুণ মানে ', strong: false },
                        { text: 'বারবার যোগ', strong: true },
                    ],
                },
                en: { spans: [] },
            },
        });
        expect(input.variants.primary[2]).toMatchObject({
            type: 'image',
            settings: { decorative: false },
            image_media_id: IMAGE_ID,
            translations: { bn: { alt: 'তিনটি আপেলের দুটি সারি', caption: null }, en: null },
        });
        // Audio without a recording is still sent when it has a transcript; an empty one has no translation.
        expect(input.variants.real_life.map((block) => block.translations.bn)).toEqual([
            { transcript: 'অডিওর লিখিত রূপ', audio_media_id: '' },
            null,
        ]);
    });
});
