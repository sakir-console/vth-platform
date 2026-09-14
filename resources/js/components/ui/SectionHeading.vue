<script setup lang="ts">
/**
 * The design's centred section header: eyebrow, heading with one highlighted
 * phrase, and a lede. All text comes from translation keys.
 */
import { useI18n } from 'vue-i18n';

import { vReveal } from '@/directives/reveal';

withDefaults(
    defineProps<{
        eyebrow: string;
        eyebrowClass?: string;
        title: string;
        highlight: string;
        highlightClass?: string;
        lede: string;
    }>(),
    { eyebrowClass: '', highlightClass: 'grad-text' },
);

const { t } = useI18n();
</script>

<template>
    <div v-reveal class="sec-head reveal">
        <span class="eyebrow" :class="eyebrowClass">{{ t(eyebrow) }}</span>
        <i18n-t :keypath="title" tag="h2" scope="global">
            <template #highlight>
                <span :class="highlightClass">{{ t(highlight) }}</span>
            </template>
        </i18n-t>
        <p>{{ t(lede) }}</p>
    </div>
</template>
