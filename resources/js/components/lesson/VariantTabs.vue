<script setup lang="ts">
/**
 * The explanation variants of a lesson as ARIA tabs. Arrow keys move between
 * tabs (and show them), Home and End jump to the first and last, and only the
 * selected tab is in the tab order (roving tabindex).
 */
import { nextTick } from 'vue';
import { useI18n } from 'vue-i18n';

import type { Variant } from '@/api/contentTypes';

const props = defineProps<{ variants: Variant[]; modelValue: Variant; idPrefix: string }>();
const emit = defineEmits<{ 'update:modelValue': [variant: Variant] }>();

const { t, locale } = useI18n();

function select(index: number): void {
    const variant = props.variants[index];

    if (variant === undefined) {
        return;
    }

    emit('update:modelValue', variant);
    void nextTick(() => document.getElementById(`${props.idPrefix}-tab-${variant}`)?.focus());
}

function onKeydown(event: KeyboardEvent, index: number): void {
    const last = props.variants.length - 1;
    const targets: Record<string, number> = {
        ArrowRight: index === last ? 0 : index + 1,
        ArrowLeft: index === 0 ? last : index - 1,
        Home: 0,
        End: last,
    };
    const target = targets[event.key];

    if (target !== undefined) {
        event.preventDefault();
        select(target);
    }
}
</script>

<template>
    <div class="lesson-tabs" role="tablist" :aria-label="t('lessons.view.variantsLabel')" :lang="locale">
        <button
            v-for="(variant, index) in variants"
            :id="`${idPrefix}-tab-${variant}`"
            :key="variant"
            type="button"
            role="tab"
            class="lesson-tabs__tab"
            :aria-selected="variant === modelValue ? 'true' : 'false'"
            :aria-controls="`${idPrefix}-panel-${variant}`"
            :tabindex="variant === modelValue ? 0 : -1"
            @click="select(index)"
            @keydown="onKeydown($event, index)"
        >
            {{ t(`lessons.variants.${variant}`) }}
        </button>
    </div>
</template>
