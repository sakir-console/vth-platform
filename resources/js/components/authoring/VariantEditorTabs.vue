<script setup lang="ts">
/**
 * The five ways of explaining a lesson as ARIA tabs (the renderer's
 * `VariantTabs`), each panel holding that variant's blocks. A refresher only
 * has the main explanation, so its other tabs appear only when they still
 * hold blocks the author has to remove.
 */
import '@css/panel/lesson.css';

import { computed, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { ContentKind, Variant } from '@/api/contentTypes';
import { VARIANTS } from '@/api/contentTypes';
import VariantTabs from '@/components/lesson/VariantTabs.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import BlockEditor from './BlockEditor.vue';
import type { DraftBlock } from './draft';

const MAX_PER_VARIANT = 40;
const MAX_TOTAL = 120;

const props = withDefaults(
    defineProps<{ variants: Record<Variant, DraftBlock[]>; kind: ContentKind; errors?: Record<string, string> }>(),
    { errors: () => ({}) },
);
const selected = defineModel<Variant>({ required: true });

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const idPrefix = useId();

const shown = computed(() =>
    props.kind === 'refresher'
        ? VARIANTS.filter((variant) => variant === 'primary' || props.variants[variant].length > 0)
        : [...VARIANTS],
);
const total = computed(() => VARIANTS.reduce((sum, variant) => sum + props.variants[variant].length, 0));

function maxFor(variant: Variant): number {
    return Math.min(MAX_PER_VARIANT, MAX_TOTAL - (total.value - props.variants[variant].length));
}

function errorCount(variant: Variant): number {
    return Object.keys(props.errors).filter(
        (path) => path === `variants.${variant}` || path.startsWith(`variants.${variant}.`),
    ).length;
}
</script>

<template>
    <div class="authoring-variants">
        <p v-if="kind === 'refresher'" class="p-note">{{ t('authoring.editor.refresherNote') }}</p>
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
                    t('authoring.editor.blockCount', { count: formatInteger(variants[variant].length) })
                }}</span>
            </p>
            <p v-if="errorCount(variant) > 0" class="p-field__error">
                {{ t('authoring.editor.variantErrors', { count: formatInteger(errorCount(variant)) }) }}
            </p>
            <BlockEditor :blocks="variants[variant]" :variant="variant" :errors="errors" :max="maxFor(variant)" />
        </section>
    </div>
</template>
