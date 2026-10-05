import { beforeEach, describe, expect, it } from 'vitest';
import { defineComponent, h, reactive, ref } from 'vue';

import type { ContentKind, Variant } from '@/api/contentTypes';
import { draftFromVersion, emptySlide, type LessonDraft, MAX_REFRESHER_SLIDES } from '@/components/authoring/draft';
import VariantEditorTabs from '@/components/authoring/VariantEditorTabs.vue';
import { makeContentVersion } from '@/test-utils/content';
import { mountWithApp } from '@/test-utils/mount';

function mountTabs(kind: ContentKind, prepare: (draft: LessonDraft) => void = () => {}) {
    const draft = reactive(draftFromVersion(makeContentVersion({ kind }))) as LessonDraft;
    prepare(draft);
    const selected = ref<Variant>('primary');
    const { wrapper } = mountWithApp(
        defineComponent({
            render: () =>
                h(VariantEditorTabs, {
                    modelValue: selected.value,
                    'onUpdate:modelValue': (value: Variant) => {
                        selected.value = value;
                    },
                    variants: draft.variants,
                    slides: draft.slides,
                    sources: draft.sources,
                    kind,
                }),
        }),
        { locale: 'en', attachTo: document.body },
    );

    return { wrapper, draft };
}

const tabs = (wrapper: ReturnType<typeof mountTabs>['wrapper']) => wrapper.findAll('[role="tab"]');

describe('VariantEditorTabs', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('shows every way of explaining for a lesson', () => {
        const { wrapper } = mountTabs('lesson');

        expect(tabs(wrapper)).toHaveLength(5);
        expect(wrapper.text()).not.toContain('A refresher has only the main explanation.');
    });

    it.each(['refresher', 'practice'] as const)('shows the main explanation only for a %s', (kind) => {
        const { wrapper } = mountTabs(kind);

        expect(tabs(wrapper)).toHaveLength(0);
        expect(wrapper.findAll('section.authoring-variant')).toHaveLength(1);
        expect(wrapper.get('section.authoring-variant').attributes('aria-label')).toBe('Main explanation');
        expect(wrapper.text()).toContain(
            kind === 'refresher'
                ? 'A refresher has only the main explanation.'
                : 'A practice set has only the main explanation, of at most 12 slides.',
        );
    });

    it.each(['refresher', 'practice'] as const)(
        'keeps another way of a %s visible while it still holds blocks to remove',
        (kind) => {
            const { wrapper } = mountTabs(kind, (draft) => {
                draft.variants.drawing = draftFromVersion(makeContentVersion()).variants.primary;
            });

            expect(tabs(wrapper).map((tab) => tab.text())).toHaveLength(2);
        },
    );

    it.each([
        ['lesson', false],
        ['refresher', true],
        ['practice', true],
    ] as const)(
        'with 12 main slides, a %s is full: %s (refreshers and practice sets are capped at 12)',
        (kind, full) => {
            const { wrapper } = mountTabs(kind, (draft) => {
                draft.sources.primary = 'slides';
                draft.slides.primary = Array.from({ length: MAX_REFRESHER_SLIDES }, () => emptySlide('image'));
            });
            const add = wrapper.get('section.authoring-variant').get('[data-action="add-slide"]');

            expect(add.attributes('disabled') !== undefined).toBe(full);
        },
    );

    it('lets a practice set add slides below the cap of 12', () => {
        const { wrapper } = mountTabs('practice', (draft) => {
            draft.sources.primary = 'slides';
            draft.slides.primary = Array.from({ length: MAX_REFRESHER_SLIDES - 1 }, () => emptySlide('image'));
        });

        expect(wrapper.get('[data-action="add-slide"]').attributes('disabled')).toBeUndefined();
    });
});
