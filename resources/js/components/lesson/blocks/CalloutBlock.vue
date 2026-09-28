<script setup lang="ts">
/** A highlighted note; its tone is named in text, never by colour alone. */
import { useI18n } from 'vue-i18n';

import type { DeliveredBlock } from '@/api/library';

defineProps<{ block: Extract<DeliveredBlock, { type: 'callout' }> }>();

const { t, locale } = useI18n();
</script>

<template>
    <div class="lesson-callout" :class="`lesson-callout--${block.tone}`" role="note">
        <p class="lesson-callout__tone" :lang="locale">{{ t(`lessons.blocks.tones.${block.tone}`) }}</p>
        <p class="lesson-text">{{ block.text }}</p>
    </div>
</template>
