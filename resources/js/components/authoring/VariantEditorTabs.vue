<script setup lang="ts">
/**
 * The five ways of explaining a lesson as ARIA tabs (the renderer's
 * `VariantTabs`). Each panel first says how the way of explaining becomes
 * slides (from its blocks, or a deck of ready-made slides, Phase 4 D-185),
 * then holds its blocks or its slides. A refresher only has the main
 * explanation, so its other tabs appear only when they still hold blocks or
 * slides the author has to remove. A practice set (Phase 5) follows the same
 * rule: the main explanation only, of at most 12 slides.
 */
import '@css/panel/lesson.css';

import { computed, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';

import type { ContentKind, Variant } from '@/api/contentTypes';
import { VARIANTS } from '@/api/contentTypes';
import VariantTabs from '@/components/lesson/VariantTabs.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import BlockEditor from './BlockEditor.vue';
import {
    deckSlideCount,
    type DeckSource,
    type DraftBlock,
    MAX_REFRESHER_SLIDES,
    primaryOnly,
    slideCap,
    type SlideDraft,
    slideTotal,
} from './draft';
import SlideDeckEditor from './slides/SlideDeckEditor.vue';

const MAX_PER_VARIANT = 40;
const MAX_TOTAL = 120;

const props = withDefaults(
    defineProps<{
        variants: Record<Variant, DraftBlock[]>;
        slides: Record<Variant, SlideDraft[]>;
        sources: Record<Variant, DeckSource>;
        kind: ContentKind;
        errors?: Record<string, string>;
        previewTo?: RouteLocationRaw | null;
    }>(),
    { errors: () => ({}), previewTo: null },
);
const selected = defineModel<Variant>({ required: true });
const emit = defineEmits<{
    /** A PowerPoint file was chosen for the deck at `path`: the errors the last save found in it are out of date. */
    sceneChanged: [path: string];
}>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const idPrefix = useId();

const onlyPrimary = computed(() => primaryOnly(props.kind));
const shown = computed(() =>
    onlyPrimary.value
        ? VARIANTS.filter(
              (variant) =>
                  variant === 'primary' || props.variants[variant].length > 0 || props.slides[variant].length > 0,
          )
        : [...VARIANTS],
);
const total = computed(() => VARIANTS.reduce((sum, variant) => sum + props.variants[variant].length, 0));

function maxFor(variant: Variant): number {
    return Math.min(MAX_PER_VARIANT, MAX_TOTAL - (total.value - props.variants[variant].length));
}

/** How many more slides a way of explaining may take; a refresher's or practice set's main explanation has at most 12. */
function slideCapFor(variant: Variant): number {
    const count = props.slides[variant].length;
    const cap = slideCap(count, slideTotal(props.slides));

    return onlyPrimary.value ? Math.max(0, Math.min(cap, MAX_REFRESHER_SLIDES - count)) : cap;
}

function errorCount(variant: Variant): number {
    return Object.keys(props.errors).filter((path) =>
        [`variants.${variant}`, `slides.${variant}`].some((prefix) => path === prefix || path.startsWith(`${prefix}.`)),
    ).length;
}
</script>

<template>
    <div class="authoring-variants">
        <p v-if="kind === 'refresher'" class="p-note">{{ t('authoring.editor.refresherNote') }}</p>
        <p v-else-if="kind === 'practice'" class="p-note">{{ t('authoring.practice.primaryOnly') }}</p>
        <VariantTabs v-if="shown.length > 1" v-model="selected" :variants="shown" :id-prefix="idPrefix" />
        <section
            v-for="variant in shown"
            :id="`${idPrefix}-panel-${variant}`"
            :key="variant"
            class="authoring-variant"
            :role="shown.length > 1 ? 'tabpanel' : undefined"
            :aria-labelledby="shown.length > 1 ? `${idPrefix}-tab-${variant}` : undefined"
            :aria-label="shown.length > 1 ? undefined : t(`lessons.variants.${variant}`)"
            :hidden="shown.length > 1 && variant !== selected"
        >
            <p class="authoring-variant__hint">
                {{ t(`authoring.variantHints.${variant}`) }}
                <span class="authoring-variant__count">{{
                    sources[variant] === 'slides'
                        ? t('authoring.slides.count', { count: formatInteger(deckSlideCount(slides[variant])) })
                        : t('authoring.editor.blockCount', { count: formatInteger(variants[variant].length) })
                }}</span>
            </p>
            <p v-if="errorCount(variant) > 0" class="p-field__error">
                {{ t('authoring.editor.variantErrors', { count: formatInteger(errorCount(variant)) }) }}
            </p>
            <SlideDeckEditor
                v-model:source="sources[variant]"
                :variant="variant"
                :slides="slides[variant]"
                :blocks="variants[variant]"
                :cap="slideCapFor(variant)"
                :max-scene-slides="onlyPrimary ? MAX_REFRESHER_SLIDES : null"
                :errors="errors"
                :preview-to="previewTo"
                @scene-changed="emit('sceneChanged', $event)"
            />
            <BlockEditor
                v-if="sources[variant] === 'blocks'"
                :blocks="variants[variant]"
                :variant="variant"
                :errors="errors"
                :max="maxFor(variant)"
            />
        </section>
    </div>
</template>
